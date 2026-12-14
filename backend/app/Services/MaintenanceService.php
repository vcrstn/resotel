<?php

namespace App\Services;

use App\Enums\EmploymentStatus;
use App\Enums\MaintenanceCategory;
use App\Enums\MaintenanceLocationType;
use App\Enums\MaintenancePriority;
use App\Enums\MaintenanceRequestStatus;
use App\Enums\RoomStatus;
use App\Enums\StaffDepartment;
use App\Models\ActivityLog;
use App\Models\HousekeepingTask;
use App\Models\MaintenanceRequest;
use App\Models\Room;
use App\Models\RoomStatusLog;
use App\Models\StaffProfile;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class MaintenanceService
{
    public function __construct(
        private readonly RoomStatusService $roomStatusService,
        private readonly HousekeepingService $housekeepingService,
    ) {}

    /**
     * Log a new guest room or common area maintenance request.
     *
     * @param  array{
     *     location_type: string,
     *     room_id?: int|null,
     *     common_location?: string|null,
     *     category: string,
     *     description: string,
     *     priority?: string|null,
     *     room_out_of_service?: bool,
     *     assigned_staff_id?: int|null,
     *     notes?: string|null
     * }  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function createRequest(array $data, User $actor): MaintenanceRequest
    {
        return DB::transaction(function () use ($data, $actor): MaintenanceRequest {
            $locationType = MaintenanceLocationType::from($data['location_type']);
            $category = MaintenanceCategory::from($data['category']);
            $priority = isset($data['priority']) && $data['priority'] !== null
                ? MaintenancePriority::from($data['priority'])
                : MaintenancePriority::NORMAL;

            /** @var Room|null $lockedRoom */
            $lockedRoom = null;
            $roomId = null;
            $commonLocation = null;
            $roomOutOfService = false;

            if ($locationType === MaintenanceLocationType::GUEST_ROOM) {
                $roomId = isset($data['room_id']) ? (int) $data['room_id'] : null;
                if ($roomId === null) {
                    throw ValidationException::withMessages([
                        'room_id' => ['Room is required for guest room maintenance requests.'],
                    ]);
                }

                $lockedRoom = Room::query()->whereKey($roomId)->lockForUpdate()->first();
                if (! $lockedRoom) {
                    throw ValidationException::withMessages([
                        'room_id' => ['Selected room does not exist or has been archived.'],
                    ]);
                }

                if ($lockedRoom->status === RoomStatus::INACTIVE) {
                    throw ValidationException::withMessages([
                        'room_id' => ["Cannot log a maintenance request for inactive room {$lockedRoom->room_number}."],
                    ]);
                }

                $roomOutOfService = (bool) ($data['room_out_of_service'] ?? false);

                if (
                    $roomOutOfService
                    && ($lockedRoom->status === RoomStatus::OCCUPIED || $this->roomStatusService->hasActiveCheckedInStay($lockedRoom))
                ) {
                    throw ValidationException::withMessages([
                        'room_out_of_service' => ["Room {$lockedRoom->room_number} is currently occupied and cannot be placed out of service until guest check-out."],
                    ]);
                }
            } else {
                $commonLocation = isset($data['common_location']) ? trim((string) $data['common_location']) : '';
                if ($commonLocation === '') {
                    throw ValidationException::withMessages([
                        'common_location' => ['Common location is required for common area maintenance requests.'],
                    ]);
                }
            }

            $assignedStaff = null;
            $assignedBy = null;
            $assignedAt = null;

            if (isset($data['assigned_staff_id']) && $data['assigned_staff_id'] !== null) {
                if (! $actor->can('maintenance.assign')) {
                    throw new AuthorizationException(
                        'You do not have permission to assign maintenance staff.'
                    );
                }

                $assignedStaff = $this->findEligibleMaintenanceStaff((int) $data['assigned_staff_id'], 'assigned_staff_id');
                $assignedBy = $actor->id;
                $assignedAt = now();
            }

            $now = now();
            $request = $this->createRequestWithUniqueCode([
                'location_type' => $locationType,
                'room_id' => $roomId,
                'common_location' => $commonLocation,
                'category' => $category,
                'description' => trim($data['description']),
                'priority' => $priority,
                'status' => MaintenanceRequestStatus::PENDING,
                'room_out_of_service' => $roomOutOfService,
                'assigned_staff_id' => $assignedStaff?->id,
                'assigned_by' => $assignedBy,
                'assigned_at' => $assignedAt,
                'reported_by' => $actor->id,
                'reported_at' => $now,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
            ]);

            if (
                $lockedRoom !== null
                && $roomOutOfService
                && in_array($lockedRoom->status, [RoomStatus::AVAILABLE, RoomStatus::CLEANING], true)
            ) {
                $this->roomStatusService->transitionForWorkflow(
                    room: $lockedRoom,
                    targetStatus: RoomStatus::MAINTENANCE,
                    actor: $actor,
                    reason: "Out-of-service maintenance request {$request->request_code} logged for Room {$lockedRoom->room_number}.",
                    source: $request,
                );
            }

            ActivityLog::query()->create([
                'subject_type' => MaintenanceRequest::class,
                'subject_id' => $request->id,
                'event' => 'created',
                'description' => $lockedRoom !== null
                    ? "Maintenance request {$request->request_code} logged for Room {$lockedRoom->room_number}."
                    : "Maintenance request {$request->request_code} logged for {$commonLocation}.",
                'properties' => [
                    'request_code' => $request->request_code,
                    'location_type' => $locationType->value,
                    'room_id' => $roomId,
                    'common_location' => $commonLocation,
                    'category' => $category->value,
                    'priority' => $priority->value,
                    'room_out_of_service' => $roomOutOfService,
                    'assigned_staff_id' => $assignedStaff?->id,
                    'room_status_after' => $lockedRoom?->status->value,
                ],
                'causer_id' => $actor->id,
            ]);

            return $request;
        });
    }

    /**
     * Assign or reassign an active non-login maintenance employee (staff_profiles) to an open request.
     *
     * @throws ValidationException
     */
    public function assignStaff(MaintenanceRequest $request, int $staffProfileId, User $actor): MaintenanceRequest
    {
        return DB::transaction(function () use ($request, $staffProfileId, $actor): MaintenanceRequest {
            if ($request->room_id !== null) {
                Room::query()->whereKey($request->room_id)->lockForUpdate()->first();
            }

            /** @var MaintenanceRequest $lockedRequest */
            $lockedRequest = MaintenanceRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($lockedRequest->status, [
                MaintenanceRequestStatus::PENDING,
                MaintenanceRequestStatus::IN_PROGRESS,
                MaintenanceRequestStatus::AWAITING_VERIFICATION,
            ], true)) {
                throw ValidationException::withMessages([
                    'request' => ["Cannot assign staff to a maintenance request with status '{$lockedRequest->status->value}'."],
                ]);
            }

            $staff = $this->findEligibleMaintenanceStaff($staffProfileId, 'assigned_staff_id');
            $previousStaffId = $lockedRequest->assigned_staff_id;

            $lockedRequest->forceFill([
                'assigned_staff_id' => $staff->id,
                'assigned_by' => $actor->id,
                'assigned_at' => now(),
            ])->save();

            ActivityLog::query()->create([
                'subject_type' => MaintenanceRequest::class,
                'subject_id' => $lockedRequest->id,
                'event' => $previousStaffId === null ? 'assigned' : 'reassigned',
                'description' => "Maintenance request {$lockedRequest->request_code} assigned to {$staff->full_name}.",
                'properties' => [
                    'request_code' => $lockedRequest->request_code,
                    'previous_assigned_staff_id' => $previousStaffId,
                    'assigned_staff_id' => $staff->id,
                    'assigned_staff_name' => $staff->full_name,
                    'assigned_by' => $actor->id,
                ],
                'causer_id' => $actor->id,
            ]);

            return $lockedRequest;
        });
    }

    /**
     * Start work on a pending maintenance request (pending -> in_progress).
     *
     * @throws ValidationException
     */
    public function startRequest(MaintenanceRequest $request, User $actor, ?string $notes = null): MaintenanceRequest
    {
        return DB::transaction(function () use ($request, $actor, $notes): MaintenanceRequest {
            if ($request->room_id !== null) {
                Room::query()->whereKey($request->room_id)->lockForUpdate()->first();
            }

            /** @var MaintenanceRequest $lockedRequest */
            $lockedRequest = MaintenanceRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRequest->status !== MaintenanceRequestStatus::PENDING) {
                throw ValidationException::withMessages([
                    'status' => ["Only pending maintenance requests can be started. Current status is '{$lockedRequest->status->value}'."],
                ]);
            }

            if ($lockedRequest->assigned_staff_id === null) {
                throw ValidationException::withMessages([
                    'assigned_staff_id' => ['Assign an eligible maintenance staff member before starting work.'],
                ]);
            }

            $this->findEligibleMaintenanceStaff((int) $lockedRequest->assigned_staff_id, 'assigned_staff_id');

            $now = now();
            $payload = [
                'status' => MaintenanceRequestStatus::IN_PROGRESS,
                'started_at' => $now,
            ];

            if ($notes !== null && trim($notes) !== '') {
                $payload['notes'] = trim($notes);
            }

            $lockedRequest->forceFill($payload)->save();

            ActivityLog::query()->create([
                'subject_type' => MaintenanceRequest::class,
                'subject_id' => $lockedRequest->id,
                'event' => 'started',
                'description' => "Maintenance request {$lockedRequest->request_code} started.",
                'properties' => [
                    'request_code' => $lockedRequest->request_code,
                    'from_status' => MaintenanceRequestStatus::PENDING->value,
                    'to_status' => MaintenanceRequestStatus::IN_PROGRESS->value,
                    'assigned_staff_id' => $lockedRequest->assigned_staff_id,
                    'started_at' => $now->toIso8601String(),
                ],
                'causer_id' => $actor->id,
            ]);

            return $lockedRequest;
        });
    }

    /**
     * Record technician-reported repair completion (in_progress -> awaiting_verification).
     * Requires resolution_notes; does NOT release room out of maintenance until Manager/Admin verification.
     *
     * @throws ValidationException
     */
    public function reportCompletion(
        MaintenanceRequest $request,
        string $resolutionNotes,
        User $actor,
        ?string $notes = null,
    ): MaintenanceRequest {
        $cleanResolution = trim($resolutionNotes);
        if ($cleanResolution === '') {
            throw ValidationException::withMessages([
                'resolution_notes' => ['Resolution notes are required when reporting repair completion.'],
            ]);
        }

        return DB::transaction(function () use ($request, $cleanResolution, $actor, $notes): MaintenanceRequest {
            if ($request->room_id !== null) {
                Room::query()->whereKey($request->room_id)->lockForUpdate()->first();
            }

            /** @var MaintenanceRequest $lockedRequest */
            $lockedRequest = MaintenanceRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRequest->status !== MaintenanceRequestStatus::IN_PROGRESS) {
                throw ValidationException::withMessages([
                    'status' => ["Only in-progress maintenance requests can be reported completed. Current status is '{$lockedRequest->status->value}'."],
                ]);
            }

            $now = now();
            if ($lockedRequest->started_at !== null && $now->lt($lockedRequest->started_at)) {
                $now = $lockedRequest->started_at->copy();
            }

            $payload = [
                'status' => MaintenanceRequestStatus::AWAITING_VERIFICATION,
                'completed_at' => $now,
                'completed_by' => $actor->id,
                'resolution_notes' => $cleanResolution,
            ];

            if ($notes !== null && trim($notes) !== '') {
                $payload['notes'] = trim($notes);
            }

            $lockedRequest->forceFill($payload)->save();

            ActivityLog::query()->create([
                'subject_type' => MaintenanceRequest::class,
                'subject_id' => $lockedRequest->id,
                'event' => 'completion_reported',
                'description' => "Maintenance request {$lockedRequest->request_code} reported completed and awaiting verification.",
                'properties' => [
                    'request_code' => $lockedRequest->request_code,
                    'from_status' => MaintenanceRequestStatus::IN_PROGRESS->value,
                    'to_status' => MaintenanceRequestStatus::AWAITING_VERIFICATION->value,
                    'completed_by' => $actor->id,
                    'completed_at' => $now->toIso8601String(),
                    'resolution_notes' => $cleanResolution,
                ],
                'causer_id' => $actor->id,
            ]);

            return $lockedRequest;
        });
    }

    /**
     * Verify repair completion, close the maintenance request (awaiting_verification -> completed),
     * and synchronize room availability according to Approved Decision D10.
     *
     * @param  array{
     *     resolution_notes?: string|null,
     *     verification_notes?: string|null,
     *     mark_room_available_directly?: bool
     * }  $data
     * @return array{
     *     maintenance_request: MaintenanceRequest,
     *     room: Room|null,
     *     post_repair_task: HousekeepingTask|null
     * }
     *
     * @throws ValidationException
     */
    public function verifyAndClose(MaintenanceRequest $request, array $data, User $actor): array
    {
        return DB::transaction(function () use ($request, $data, $actor): array {
            /** @var Room|null $lockedRoom */
            $lockedRoom = $request->room_id !== null
                ? Room::query()->whereKey($request->room_id)->lockForUpdate()->first()
                : null;

            /** @var MaintenanceRequest $lockedRequest */
            $lockedRequest = MaintenanceRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRequest->status === MaintenanceRequestStatus::COMPLETED) {
                throw ValidationException::withMessages([
                    'status' => ['This maintenance request is already verified and closed.'],
                ]);
            }

            if ($lockedRequest->status !== MaintenanceRequestStatus::AWAITING_VERIFICATION) {
                throw ValidationException::withMessages([
                    'status' => ["Only maintenance requests awaiting verification can be verified and closed. Current status is '{$lockedRequest->status->value}'."],
                ]);
            }

            $resolutionNotes = isset($data['resolution_notes']) && trim((string) $data['resolution_notes']) !== ''
                ? trim((string) $data['resolution_notes'])
                : trim((string) $lockedRequest->resolution_notes);

            if ($resolutionNotes === '') {
                throw ValidationException::withMessages([
                    'resolution_notes' => ['Resolution details are required before closing a maintenance request.'],
                ]);
            }

            $verificationNotes = isset($data['verification_notes']) && trim((string) $data['verification_notes']) !== ''
                ? trim((string) $data['verification_notes'])
                : null;

            $markAvailableDirectly = (bool) ($data['mark_room_available_directly'] ?? false);

            if ($markAvailableDirectly && $lockedRoom !== null) {
                if ($verificationNotes === null) {
                    throw ValidationException::withMessages([
                        'verification_notes' => ['Verification notes confirming no post-repair cleaning is required must be provided when marking a room directly available.'],
                    ]);
                }

                if ($lockedRoom->status === RoomStatus::OCCUPIED || $this->roomStatusService->hasActiveCheckedInStay($lockedRoom)) {
                    throw ValidationException::withMessages([
                        'mark_room_available_directly' => ['Cannot mark an occupied room as available through maintenance closure.'],
                    ]);
                }

                if ($this->roomStatusService->hasOpenHousekeepingTask($lockedRoom)) {
                    throw ValidationException::withMessages([
                        'mark_room_available_directly' => ['Cannot mark this room directly available while open housekeeping tasks exist.'],
                    ]);
                }
            }

            $now = now();
            $completedAt = $lockedRequest->completed_at ?? $now;
            if ($now->lt($completedAt)) {
                $now = $completedAt->copy();
            }

            $lockedRequest->forceFill([
                'status' => MaintenanceRequestStatus::COMPLETED,
                'completed_at' => $completedAt,
                'completed_by' => $lockedRequest->completed_by ?? $actor->id,
                'resolution_notes' => $resolutionNotes,
                'verified_at' => $now,
                'verified_by' => $actor->id,
                'verification_notes' => $verificationNotes,
            ])->save();

            /** @var HousekeepingTask|null $postRepairTask */
            $postRepairTask = null;

            // D10 room readiness sync for guest-room maintenance
            if (
                $lockedRoom !== null
                && $lockedRoom->status === RoomStatus::MAINTENANCE
                && ! $this->roomStatusService->hasActiveCheckedInStay($lockedRoom)
            ) {
                $hasOtherOpenOos = $this->roomStatusService->hasOpenOutOfServiceMaintenance($lockedRoom);
                $hasAnyOtherOpenMaint = $this->roomStatusService->hasAnyOpenMaintenance($lockedRoom);
                $hasOpenHousekeeping = $this->roomStatusService->hasOpenHousekeepingTask($lockedRoom);

                if (! $hasOtherOpenOos) {
                    if ($markAvailableDirectly && ! $hasAnyOtherOpenMaint && ! $hasOpenHousekeeping) {
                        $this->roomStatusService->transitionForWorkflow(
                            room: $lockedRoom,
                            targetStatus: RoomStatus::AVAILABLE,
                            actor: $actor,
                            reason: "Maintenance request {$lockedRequest->request_code} verified closed (no post-repair cleaning required): {$verificationNotes}",
                            source: $lockedRequest,
                        );
                    } elseif (! $hasAnyOtherOpenMaint || ! $markAvailableDirectly) {
                        // Default D10 path: move maintenance -> cleaning and auto-create an unassigned cleaning task
                        $this->roomStatusService->transitionForWorkflow(
                            room: $lockedRoom,
                            targetStatus: RoomStatus::CLEANING,
                            actor: $actor,
                            reason: "Maintenance request {$lockedRequest->request_code} verified closed; room queued for post-repair cleaning.",
                            source: $lockedRequest,
                        );

                        $postRepairTask = $this->housekeepingService->createPostRepairTask(
                            lockedRoom: $lockedRoom,
                            maintenanceRequest: $lockedRequest,
                            actor: $actor,
                        );
                    }
                }
            }

            ActivityLog::query()->create([
                'subject_type' => MaintenanceRequest::class,
                'subject_id' => $lockedRequest->id,
                'event' => 'verified_closed',
                'description' => "Maintenance request {$lockedRequest->request_code} verified and closed.",
                'properties' => [
                    'request_code' => $lockedRequest->request_code,
                    'room_id' => $lockedRoom?->id,
                    'from_status' => MaintenanceRequestStatus::AWAITING_VERIFICATION->value,
                    'to_status' => MaintenanceRequestStatus::COMPLETED->value,
                    'verified_by' => $actor->id,
                    'verified_at' => $now->toIso8601String(),
                    'resolution_notes' => $resolutionNotes,
                    'verification_notes' => $verificationNotes,
                    'mark_room_available_directly' => $markAvailableDirectly,
                    'room_status_after' => $lockedRoom?->status->value,
                    'post_repair_task_id' => $postRepairTask?->id,
                    'post_repair_task_code' => $postRepairTask?->task_code,
                ],
                'causer_id' => $actor->id,
            ]);

            return [
                'maintenance_request' => $lockedRequest,
                'room' => $lockedRoom,
                'post_repair_task' => $postRepairTask,
            ];
        });
    }

    /**
     * Cancel an open maintenance request and safely update room status if it was held in maintenance solely by this request.
     *
     * @return array{maintenance_request: MaintenanceRequest, room: Room|null}
     *
     * @throws ValidationException
     */
    public function cancelRequest(MaintenanceRequest $request, User $actor, ?string $reason = null): array
    {
        return DB::transaction(function () use ($request, $actor, $reason): array {
            /** @var Room|null $lockedRoom */
            $lockedRoom = $request->room_id !== null
                ? Room::query()->whereKey($request->room_id)->lockForUpdate()->first()
                : null;

            /** @var MaintenanceRequest $lockedRequest */
            $lockedRequest = MaintenanceRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($lockedRequest->status, [
                MaintenanceRequestStatus::COMPLETED,
                MaintenanceRequestStatus::CANCELLED,
            ], true)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot cancel a maintenance request that is already '{$lockedRequest->status->value}'."],
                ]);
            }

            $previousStatus = $lockedRequest->status->value;
            $wasPendingUnstarted = $lockedRequest->status === MaintenanceRequestStatus::PENDING
                && $lockedRequest->started_at === null;
            $cleanReason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;

            $lockedRequest->forceFill([
                'status' => MaintenanceRequestStatus::CANCELLED,
                'notes' => $cleanReason !== null
                    ? trim(implode("\n", array_filter([$lockedRequest->notes, "Cancelled: {$cleanReason}"])))
                    : $lockedRequest->notes,
            ])->save();

            if (
                $lockedRoom !== null
                && $lockedRequest->room_out_of_service
                && $lockedRoom->status === RoomStatus::MAINTENANCE
                && ! $this->roomStatusService->hasActiveCheckedInStay($lockedRoom)
                && ! $this->roomStatusService->hasOpenOutOfServiceMaintenance($lockedRoom)
            ) {
                $entryLog = RoomStatusLog::query()
                    ->where('room_id', $lockedRoom->id)
                    ->where('source_type', $lockedRequest->getMorphClass())
                    ->where('source_id', $lockedRequest->id)
                    ->where('to_status', RoomStatus::MAINTENANCE->value)
                    ->orderBy('id')
                    ->first();

                $hasOpenHousekeeping = $this->roomStatusService->hasOpenHousekeepingTask($lockedRoom);
                $hasAnyOtherOpenMaintenance = $this->roomStatusService->hasAnyOpenMaintenance($lockedRoom);

                $canRestoreDirectlyToAvailable = $wasPendingUnstarted
                    && $entryLog !== null
                    && $entryLog->from_status === RoomStatus::AVAILABLE
                    && ! $hasOpenHousekeeping
                    && ! $hasAnyOtherOpenMaintenance;

                if ($canRestoreDirectlyToAvailable) {
                    $this->roomStatusService->transitionForWorkflow(
                        room: $lockedRoom,
                        targetStatus: RoomStatus::AVAILABLE,
                        actor: $actor,
                        reason: "Maintenance request {$lockedRequest->request_code} cancelled before repair work started; room restored to available.",
                        source: $lockedRequest,
                    );
                } else {
                    $this->roomStatusService->transitionForWorkflow(
                        room: $lockedRoom,
                        targetStatus: RoomStatus::CLEANING,
                        actor: $actor,
                        reason: "Maintenance request {$lockedRequest->request_code} cancelled; room moved to cleaning for readiness confirmation.",
                        source: $lockedRequest,
                    );
                }
            }

            ActivityLog::query()->create([
                'subject_type' => MaintenanceRequest::class,
                'subject_id' => $lockedRequest->id,
                'event' => 'cancelled',
                'description' => "Maintenance request {$lockedRequest->request_code} cancelled.",
                'properties' => [
                    'request_code' => $lockedRequest->request_code,
                    'room_id' => $lockedRoom?->id,
                    'from_status' => $previousStatus,
                    'to_status' => MaintenanceRequestStatus::CANCELLED->value,
                    'reason' => $cleanReason,
                    'room_status_after' => $lockedRoom?->status->value,
                ],
                'causer_id' => $actor->id,
            ]);

            return [
                'maintenance_request' => $lockedRequest,
                'room' => $lockedRoom,
            ];
        });
    }

    /**
     * Dispatch a validated status transition from the unified status endpoint without bypassing workflow rules or RBAC.
     *
     * @param  array{
     *     status: string,
     *     notes?: string|null,
     *     resolution_notes?: string|null,
     *     verification_notes?: string|null,
     *     mark_room_available_directly?: bool
     * }  $data
     * @return array{
     *     maintenance_request: MaintenanceRequest,
     *     post_repair_task: HousekeepingTask|null
     * }
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function updateStatus(MaintenanceRequest $request, array $data, User $actor): array
    {
        $target = MaintenanceRequestStatus::from($data['status']);

        return match ($target) {
            MaintenanceRequestStatus::IN_PROGRESS => [
                'maintenance_request' => $this->startRequest($request, $actor, $data['notes'] ?? null),
                'post_repair_task' => null,
            ],
            MaintenanceRequestStatus::AWAITING_VERIFICATION => [
                'maintenance_request' => $this->reportCompletion(
                    request: $request,
                    resolutionNotes: (string) ($data['resolution_notes'] ?? ''),
                    actor: $actor,
                    notes: $data['notes'] ?? null,
                ),
                'post_repair_task' => null,
            ],
            MaintenanceRequestStatus::COMPLETED => (function () use ($request, $data, $actor): array {
                if (! $actor->can('maintenance.verify_close')) {
                    throw new AuthorizationException(
                        'You do not have permission to verify and close maintenance requests.'
                    );
                }

                $result = $this->verifyAndClose($request, $data, $actor);

                return [
                    'maintenance_request' => $result['maintenance_request'],
                    'post_repair_task' => $result['post_repair_task'],
                ];
            })(),
            MaintenanceRequestStatus::CANCELLED => (function () use ($request, $data, $actor): array {
                if (! $actor->can('maintenance.cancel')) {
                    throw new AuthorizationException(
                        'You do not have permission to cancel maintenance requests.'
                    );
                }

                $result = $this->cancelRequest($request, $actor, $data['notes'] ?? null);

                return [
                    'maintenance_request' => $result['maintenance_request'],
                    'post_repair_task' => null,
                ];
            })(),
            MaintenanceRequestStatus::PENDING => throw ValidationException::withMessages([
                'status' => ['Cannot transition a maintenance request back to pending.'],
            ]),
        };
    }

    /**
     * @throws ValidationException
     */
    private function findEligibleMaintenanceStaff(int $staffProfileId, string $errorKey): StaffProfile
    {
        $staff = StaffProfile::query()->whereKey($staffProfileId)->first();

        if (! $staff) {
            throw ValidationException::withMessages([
                $errorKey => ['Selected staff profile does not exist or has been archived.'],
            ]);
        }

        if ($staff->department !== StaffDepartment::MAINTENANCE) {
            throw ValidationException::withMessages([
                $errorKey => ["{$staff->full_name} belongs to '{$staff->department->label()}' and cannot be assigned maintenance requests."],
            ]);
        }

        if ($staff->employment_status !== EmploymentStatus::ACTIVE) {
            throw ValidationException::withMessages([
                $errorKey => ["{$staff->full_name} is currently '{$staff->employment_status->label()}' and cannot be assigned maintenance work."],
            ]);
        }

        return $staff;
    }

    /**
     * Insert a maintenance request with collision-safe sequential request_code generation.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function createRequestWithUniqueCode(array $attributes, int $maxAttempts = 10): MaintenanceRequest
    {
        $minSequence = 0;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $code = $this->generateNextRequestCode($minSequence);

            try {
                return DB::transaction(static fn (): MaintenanceRequest => MaintenanceRequest::query()->create([
                    ...$attributes,
                    'request_code' => $code,
                ]));
            } catch (QueryException $exception) {
                if (! $this->isRequestCodeUniqueViolation($exception)) {
                    throw $exception;
                }

                if ($attempt === $maxAttempts) {
                    throw new RuntimeException(
                        "Unable to generate a unique maintenance request code after {$maxAttempts} attempts.",
                        0,
                        $exception
                    );
                }

                $attemptedSequence = $this->extractRequestCodeSequence($code);
                $minSequence = max($minSequence + 1, $attemptedSequence ?? 0);
            }
        }

        throw new RuntimeException('Unable to generate a unique maintenance request code.');
    }

    protected function generateNextRequestCode(int $minSequence = 0): string
    {
        $existingCodes = MaintenanceRequest::query()
            ->where('request_code', 'like', 'MNT-%')
            ->pluck('request_code');

        $max = $minSequence;
        foreach ($existingCodes as $code) {
            $sequence = $this->extractRequestCodeSequence((string) $code);
            if ($sequence !== null) {
                $max = max($max, $sequence);
            }
        }

        do {
            $max++;
            $candidate = sprintf('MNT-%06d', $max);
        } while (MaintenanceRequest::query()->where('request_code', $candidate)->exists());

        return $candidate;
    }

    private function extractRequestCodeSequence(string $code): ?int
    {
        if (preg_match('/^MNT-(\d+)$/', $code, $matches) === 1) {
            return (int) $matches[1];
        }

        return null;
    }

    private function isRequestCodeUniqueViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        if ($sqlState !== '23000') {
            return false;
        }

        $driverCode = isset($exception->errorInfo[1]) ? (int) $exception->errorInfo[1] : null;
        $message = strtolower($exception->getMessage());

        if ($driverCode === 1062) {
            return str_contains($message, 'maintenance_requests_request_code_unique')
                || str_contains($message, 'request_code');
        }

        if ($driverCode === 19) {
            return str_contains($message, 'unique constraint failed')
                && str_contains($message, 'request_code');
        }

        return false;
    }
}
