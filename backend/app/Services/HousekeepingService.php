<?php

namespace App\Services;

use App\Enums\EmploymentStatus;
use App\Enums\HousekeepingPriority;
use App\Enums\HousekeepingTaskStatus;
use App\Enums\HousekeepingTaskType;
use App\Enums\RoomStatus;
use App\Enums\StaffDepartment;
use App\Models\ActivityLog;
use App\Models\HousekeepingTask;
use App\Models\MaintenanceRequest;
use App\Models\Room;
use App\Models\StaffProfile;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class HousekeepingService
{
    public function __construct(
        private readonly RoomStatusService $roomStatusService,
    ) {}

    /**
     * Create a new housekeeping task for a room, optionally assigning an active housekeeping employee
     * when the actor holds housekeeping.assign.
     *
     * @param  array{
     *     room_id: int,
     *     task_type: string,
     *     priority?: string|null,
     *     assigned_staff_id?: int|null,
     *     scheduled_for?: string|null,
     *     notes?: string|null
     * }  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function createTask(array $data, User $actor): HousekeepingTask
    {
        return DB::transaction(function () use ($data, $actor): HousekeepingTask {
            /** @var Room|null $lockedRoom */
            $lockedRoom = Room::query()
                ->whereKey((int) $data['room_id'])
                ->lockForUpdate()
                ->first();

            if (! $lockedRoom) {
                throw ValidationException::withMessages([
                    'room_id' => ['Selected room does not exist or has been archived.'],
                ]);
            }

            if ($lockedRoom->status === RoomStatus::INACTIVE) {
                throw ValidationException::withMessages([
                    'room_id' => ["Cannot create a housekeeping task for inactive room {$lockedRoom->room_number}."],
                ]);
            }

            $taskType = HousekeepingTaskType::from($data['task_type']);
            $priority = isset($data['priority']) && $data['priority'] !== null
                ? HousekeepingPriority::from($data['priority'])
                : HousekeepingPriority::NORMAL;

            // Prevent duplicate active tasks of the same type on the same room
            $hasDuplicateOpenTask = HousekeepingTask::query()
                ->where('room_id', $lockedRoom->id)
                ->where('task_type', $taskType->value)
                ->whereIn('status', $this->openStatuses())
                ->exists();

            if ($hasDuplicateOpenTask) {
                throw ValidationException::withMessages([
                    'task_type' => ["Room {$lockedRoom->room_number} already has an open '{$taskType->value}' housekeeping task."],
                ]);
            }

            $assignedStaff = null;
            $assignedBy = null;
            $assignedAt = null;

            if (isset($data['assigned_staff_id']) && $data['assigned_staff_id'] !== null) {
                if (! $actor->can('housekeeping.assign')) {
                    throw new AuthorizationException(
                        'You do not have permission to assign housekeeping staff.'
                    );
                }

                $assignedStaff = $this->findEligibleHousekeepingStaff((int) $data['assigned_staff_id'], 'assigned_staff_id');
                $assignedBy = $actor->id;
                $assignedAt = now();
            }

            $scheduledFor = isset($data['scheduled_for']) && $data['scheduled_for'] !== null
                ? (string) $data['scheduled_for']
                : now('Asia/Manila')->toDateString();

            $task = $this->createTaskWithUniqueCode([
                'room_id' => $lockedRoom->id,
                'task_type' => $taskType,
                'priority' => $priority,
                'status' => HousekeepingTaskStatus::PENDING,
                'assigned_staff_id' => $assignedStaff?->id,
                'assigned_by' => $assignedBy,
                'assigned_at' => $assignedAt,
                'created_by' => $actor->id,
                'scheduled_for' => $scheduledFor,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
            ]);

            // If an available room with no active checked-in stay receives a cleaning task, move it to cleaning
            if (
                $taskType === HousekeepingTaskType::CLEANING
                && $lockedRoom->status === RoomStatus::AVAILABLE
                && ! $this->roomStatusService->hasActiveCheckedInStay($lockedRoom)
            ) {
                $this->roomStatusService->transitionForWorkflow(
                    room: $lockedRoom,
                    targetStatus: RoomStatus::CLEANING,
                    actor: $actor,
                    reason: "Cleaning housekeeping task {$task->task_code} created for Room {$lockedRoom->room_number}.",
                    source: $task,
                );
            }

            ActivityLog::query()->create([
                'subject_type' => HousekeepingTask::class,
                'subject_id' => $task->id,
                'event' => 'created',
                'description' => "Housekeeping task {$task->task_code} ({$taskType->label()}) created for Room {$lockedRoom->room_number}.",
                'properties' => [
                    'task_code' => $task->task_code,
                    'room_id' => $lockedRoom->id,
                    'room_number' => $lockedRoom->room_number,
                    'task_type' => $taskType->value,
                    'priority' => $priority->value,
                    'status' => $task->status->value,
                    'assigned_staff_id' => $assignedStaff?->id,
                    'scheduled_for' => $scheduledFor,
                ],
                'causer_id' => $actor->id,
            ]);

            return $task;
        });
    }

    /**
     * Create an unassigned post-repair cleaning task inside an existing locked Maintenance transaction (Decision D10).
     */
    public function createPostRepairTask(Room $lockedRoom, MaintenanceRequest $maintenanceRequest, User $actor): HousekeepingTask
    {
        $existingOpen = HousekeepingTask::query()
            ->where('maintenance_request_id', $maintenanceRequest->id)
            ->where('task_type', HousekeepingTaskType::CLEANING->value)
            ->whereIn('status', $this->openStatuses())
            ->first();

        if ($existingOpen) {
            return $existingOpen;
        }

        $task = $this->createTaskWithUniqueCode([
            'room_id' => $lockedRoom->id,
            'task_type' => HousekeepingTaskType::CLEANING,
            'priority' => HousekeepingPriority::NORMAL,
            'status' => HousekeepingTaskStatus::PENDING,
            'assigned_staff_id' => null,
            'created_by' => $actor->id,
            'maintenance_request_id' => $maintenanceRequest->id,
            'scheduled_for' => now('Asia/Manila')->toDateString(),
            'notes' => "Post-repair cleaning after maintenance request {$maintenanceRequest->request_code} (Room {$lockedRoom->room_number}).",
        ]);

        ActivityLog::query()->create([
            'subject_type' => HousekeepingTask::class,
            'subject_id' => $task->id,
            'event' => 'created',
            'description' => "Post-repair housekeeping task {$task->task_code} automatically created for Room {$lockedRoom->room_number} after {$maintenanceRequest->request_code}.",
            'properties' => [
                'task_code' => $task->task_code,
                'room_id' => $lockedRoom->id,
                'room_number' => $lockedRoom->room_number,
                'maintenance_request_id' => $maintenanceRequest->id,
                'maintenance_request_code' => $maintenanceRequest->request_code,
                'task_type' => $task->task_type->value,
                'status' => $task->status->value,
                'assigned_staff_id' => null,
            ],
            'causer_id' => $actor->id,
        ]);

        return $task;
    }

    /**
     * Assign or reassign an active non-login housekeeping employee (staff_profiles) to an open task.
     *
     * @throws ValidationException
     */
    public function assignStaff(HousekeepingTask $task, int $staffProfileId, User $actor): HousekeepingTask
    {
        return DB::transaction(function () use ($task, $staffProfileId, $actor): HousekeepingTask {
            // Strict global lock order: rooms -> housekeeping_tasks
            Room::query()->whereKey($task->room_id)->lockForUpdate()->first();

            /** @var HousekeepingTask $lockedTask */
            $lockedTask = HousekeepingTask::query()
                ->whereKey($task->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($lockedTask->status, [
                HousekeepingTaskStatus::PENDING,
                HousekeepingTaskStatus::IN_PROGRESS,
                HousekeepingTaskStatus::AWAITING_INSPECTION,
            ], true)) {
                throw ValidationException::withMessages([
                    'task' => ["Cannot assign staff to a housekeeping task with status '{$lockedTask->status->value}'."],
                ]);
            }

            $staff = $this->findEligibleHousekeepingStaff($staffProfileId, 'assigned_staff_id');
            $previousStaffId = $lockedTask->assigned_staff_id;

            $lockedTask->forceFill([
                'assigned_staff_id' => $staff->id,
                'assigned_by' => $actor->id,
                'assigned_at' => now(),
            ])->save();

            ActivityLog::query()->create([
                'subject_type' => HousekeepingTask::class,
                'subject_id' => $lockedTask->id,
                'event' => $previousStaffId === null ? 'assigned' : 'reassigned',
                'description' => "Housekeeping task {$lockedTask->task_code} assigned to {$staff->full_name}.",
                'properties' => [
                    'task_code' => $lockedTask->task_code,
                    'previous_assigned_staff_id' => $previousStaffId,
                    'assigned_staff_id' => $staff->id,
                    'assigned_staff_name' => $staff->full_name,
                    'assigned_by' => $actor->id,
                ],
                'causer_id' => $actor->id,
            ]);

            return $lockedTask;
        });
    }

    /**
     * Start a pending housekeeping task (pending -> in_progress).
     *
     * @throws ValidationException
     */
    public function startTask(HousekeepingTask $task, User $actor, ?string $notes = null): HousekeepingTask
    {
        return DB::transaction(function () use ($task, $actor, $notes): HousekeepingTask {
            Room::query()->whereKey($task->room_id)->lockForUpdate()->first();

            /** @var HousekeepingTask $lockedTask */
            $lockedTask = HousekeepingTask::query()
                ->whereKey($task->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTask->status !== HousekeepingTaskStatus::PENDING) {
                throw ValidationException::withMessages([
                    'status' => ["Only pending housekeeping tasks can be started. Current status is '{$lockedTask->status->value}'."],
                ]);
            }

            if ($lockedTask->assigned_staff_id === null) {
                throw ValidationException::withMessages([
                    'assigned_staff_id' => ['Assign an eligible housekeeping staff member before starting this task.'],
                ]);
            }

            // Re-verify assigned staff is still active and in housekeeping department
            $this->findEligibleHousekeepingStaff((int) $lockedTask->assigned_staff_id, 'assigned_staff_id');

            $now = now();
            $payload = [
                'status' => HousekeepingTaskStatus::IN_PROGRESS,
                'started_at' => $now,
            ];

            if ($notes !== null && trim($notes) !== '') {
                $payload['notes'] = trim($notes);
            }

            $lockedTask->forceFill($payload)->save();

            ActivityLog::query()->create([
                'subject_type' => HousekeepingTask::class,
                'subject_id' => $lockedTask->id,
                'event' => 'started',
                'description' => "Housekeeping task {$lockedTask->task_code} started.",
                'properties' => [
                    'task_code' => $lockedTask->task_code,
                    'from_status' => HousekeepingTaskStatus::PENDING->value,
                    'to_status' => HousekeepingTaskStatus::IN_PROGRESS->value,
                    'assigned_staff_id' => $lockedTask->assigned_staff_id,
                    'started_at' => $now->toIso8601String(),
                ],
                'causer_id' => $actor->id,
            ]);

            return $lockedTask;
        });
    }

    /**
     * Record employee-reported completion (in_progress -> awaiting_inspection).
     * Does NOT mark the room available until readiness confirmation is recorded.
     *
     * @throws ValidationException
     */
    public function reportCompletion(HousekeepingTask $task, User $actor, ?string $completionNotes = null): HousekeepingTask
    {
        return DB::transaction(function () use ($task, $actor, $completionNotes): HousekeepingTask {
            Room::query()->whereKey($task->room_id)->lockForUpdate()->first();

            /** @var HousekeepingTask $lockedTask */
            $lockedTask = HousekeepingTask::query()
                ->whereKey($task->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTask->status !== HousekeepingTaskStatus::IN_PROGRESS) {
                throw ValidationException::withMessages([
                    'status' => ["Only in-progress housekeeping tasks can be reported completed. Current status is '{$lockedTask->status->value}'."],
                ]);
            }

            $now = now();
            if ($lockedTask->started_at !== null && $now->lt($lockedTask->started_at)) {
                $now = $lockedTask->started_at->copy();
            }

            $cleanNotes = $completionNotes !== null && trim($completionNotes) !== ''
                ? trim($completionNotes)
                : $lockedTask->completion_notes;

            $lockedTask->forceFill([
                'status' => HousekeepingTaskStatus::AWAITING_INSPECTION,
                'completed_at' => $now,
                'completed_by' => $actor->id,
                'completion_notes' => $cleanNotes,
            ])->save();

            ActivityLog::query()->create([
                'subject_type' => HousekeepingTask::class,
                'subject_id' => $lockedTask->id,
                'event' => 'completion_reported',
                'description' => "Housekeeping task {$lockedTask->task_code} reported completed and awaiting inspection.",
                'properties' => [
                    'task_code' => $lockedTask->task_code,
                    'from_status' => HousekeepingTaskStatus::IN_PROGRESS->value,
                    'to_status' => HousekeepingTaskStatus::AWAITING_INSPECTION->value,
                    'completed_by' => $actor->id,
                    'completed_at' => $now->toIso8601String(),
                    'completion_notes' => $cleanNotes,
                ],
                'causer_id' => $actor->id,
            ]);

            return $lockedTask;
        });
    }

    /**
     * Verify inspection and finalize completion (awaiting_inspection -> completed),
     * transitioning the room from cleaning to available ONLY when no other open housekeeping tasks,
     * open maintenance requests, or active occupied stays prevent readiness.
     *
     * @return array{task: HousekeepingTask, room: Room, room_marked_available: bool}
     *
     * @throws ValidationException
     */
    public function confirmReadiness(
        HousekeepingTask $task,
        User $actor,
        ?string $verificationNotes = null,
        ?string $completionNotes = null,
    ): array {
        return DB::transaction(function () use ($task, $actor, $verificationNotes, $completionNotes): array {
            /** @var Room $lockedRoom */
            $lockedRoom = Room::query()
                ->whereKey($task->room_id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var HousekeepingTask $lockedTask */
            $lockedTask = HousekeepingTask::query()
                ->whereKey($task->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTask->status === HousekeepingTaskStatus::COMPLETED) {
                throw ValidationException::withMessages([
                    'status' => ['This housekeeping task is already completed and verified.'],
                ]);
            }

            if ($lockedTask->status !== HousekeepingTaskStatus::AWAITING_INSPECTION) {
                throw ValidationException::withMessages([
                    'status' => ["Only housekeeping tasks awaiting inspection can be confirmed ready. Current status is '{$lockedTask->status->value}'."],
                ]);
            }

            $now = now();
            $completedAt = $lockedTask->completed_at ?? $now;
            if ($now->lt($completedAt)) {
                $now = $completedAt->copy();
            }

            $cleanVerificationNotes = $verificationNotes !== null && trim($verificationNotes) !== ''
                ? trim($verificationNotes)
                : null;

            $cleanCompletionNotes = $completionNotes !== null && trim($completionNotes) !== ''
                ? trim($completionNotes)
                : $lockedTask->completion_notes;

            $lockedTask->forceFill([
                'status' => HousekeepingTaskStatus::COMPLETED,
                'completed_at' => $completedAt,
                'completed_by' => $lockedTask->completed_by ?? $actor->id,
                'completion_notes' => $cleanCompletionNotes,
                'verified_at' => $now,
                'verified_by' => $actor->id,
                'verification_notes' => $cleanVerificationNotes,
            ])->save();

            // Re-evaluate room readiness ONLY after marking this task completed
            $roomMarkedAvailable = false;
            $hasRemainingHousekeeping = $this->roomStatusService->hasOpenHousekeepingTask($lockedRoom);
            $hasOpenMaintenance = $this->roomStatusService->hasAnyOpenMaintenance($lockedRoom);
            $hasCheckedInStay = $this->roomStatusService->hasActiveCheckedInStay($lockedRoom);

            if (
                $lockedRoom->status === RoomStatus::CLEANING
                && ! $hasRemainingHousekeeping
                && ! $hasOpenMaintenance
                && ! $hasCheckedInStay
            ) {
                $this->roomStatusService->transitionForWorkflow(
                    room: $lockedRoom,
                    targetStatus: RoomStatus::AVAILABLE,
                    actor: $actor,
                    reason: "Room {$lockedRoom->room_number} verified ready via housekeeping task {$lockedTask->task_code}.",
                    source: $lockedTask,
                );
                $roomMarkedAvailable = true;
            }

            ActivityLog::query()->create([
                'subject_type' => HousekeepingTask::class,
                'subject_id' => $lockedTask->id,
                'event' => 'readiness_confirmed',
                'description' => "Housekeeping task {$lockedTask->task_code} verified completed for Room {$lockedRoom->room_number}.",
                'properties' => [
                    'task_code' => $lockedTask->task_code,
                    'room_id' => $lockedRoom->id,
                    'room_number' => $lockedRoom->room_number,
                    'from_status' => HousekeepingTaskStatus::AWAITING_INSPECTION->value,
                    'to_status' => HousekeepingTaskStatus::COMPLETED->value,
                    'verified_by' => $actor->id,
                    'verified_at' => $now->toIso8601String(),
                    'verification_notes' => $cleanVerificationNotes,
                    'room_marked_available' => $roomMarkedAvailable,
                    'room_status_after' => $lockedRoom->status->value,
                    'remaining_open_housekeeping' => $hasRemainingHousekeeping,
                    'open_maintenance_blocking' => $hasOpenMaintenance,
                ],
                'causer_id' => $actor->id,
            ]);

            return [
                'task' => $lockedTask,
                'room' => $lockedRoom,
                'room_marked_available' => $roomMarkedAvailable,
            ];
        });
    }

    /**
     * Cancel an open housekeeping task. Does NOT automatically flip a cleaning room to available.
     *
     * @throws ValidationException
     */
    public function cancelTask(HousekeepingTask $task, User $actor, ?string $reason = null): HousekeepingTask
    {
        return DB::transaction(function () use ($task, $actor, $reason): HousekeepingTask {
            Room::query()->whereKey($task->room_id)->lockForUpdate()->first();

            /** @var HousekeepingTask $lockedTask */
            $lockedTask = HousekeepingTask::query()
                ->whereKey($task->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($lockedTask->status, [
                HousekeepingTaskStatus::COMPLETED,
                HousekeepingTaskStatus::CANCELLED,
            ], true)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot cancel a housekeeping task that is already '{$lockedTask->status->value}'."],
                ]);
            }

            $previousStatus = $lockedTask->status->value;
            $cleanReason = $reason !== null ? trim($reason) : '';

            if ($cleanReason === '') {
                throw ValidationException::withMessages([
                    'reason' => ['A cancellation reason is required.'],
                ]);
            }

            $lockedTask->forceFill([
                'status' => HousekeepingTaskStatus::CANCELLED,
                'notes' => trim(implode("\n", array_filter([$lockedTask->notes, "Cancelled: {$cleanReason}"]))),
            ])->save();

            ActivityLog::query()->create([
                'subject_type' => HousekeepingTask::class,
                'subject_id' => $lockedTask->id,
                'event' => 'cancelled',
                'description' => "Housekeeping task {$lockedTask->task_code} cancelled.",
                'properties' => [
                    'task_code' => $lockedTask->task_code,
                    'from_status' => $previousStatus,
                    'to_status' => HousekeepingTaskStatus::CANCELLED->value,
                    'reason' => $cleanReason,
                ],
                'causer_id' => $actor->id,
            ]);

            return $lockedTask;
        });
    }

    /**
     * Soft-delete an eligible pending housekeeping task while preserving its audit trail.
     * Restricted to users holding housekeeping.delete (System Admin only).
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function deleteTask(HousekeepingTask $task, User $actor): HousekeepingTask
    {
        if (! $actor->can('housekeeping.delete')) {
            throw new AuthorizationException(
                'You do not have permission to delete housekeeping tasks.'
            );
        }

        return DB::transaction(function () use ($task, $actor): HousekeepingTask {
            /** @var Room|null $lockedRoom */
            $lockedRoom = Room::query()->whereKey($task->room_id)->lockForUpdate()->first();

            /** @var HousekeepingTask $lockedTask */
            $lockedTask = HousekeepingTask::query()
                ->whereKey($task->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTask->status !== HousekeepingTaskStatus::PENDING) {
                throw ValidationException::withMessages([
                    'status' => ["Only pending housekeeping tasks can be deleted. Current status is '{$lockedTask->status->value}'."],
                ]);
            }

            $lockedTask->delete();

            $roomNumber = $lockedRoom?->room_number ?? "#{$lockedTask->room_id}";

            ActivityLog::query()->create([
                'subject_type' => HousekeepingTask::class,
                'subject_id' => $lockedTask->id,
                'event' => 'deleted',
                'description' => "Housekeeping task {$lockedTask->task_code} deleted (archived) for Room {$roomNumber}.",
                'properties' => [
                    'task_code' => $lockedTask->task_code,
                    'room_id' => $lockedTask->room_id,
                    'room_number' => $lockedRoom?->room_number,
                    'status' => $lockedTask->status->value,
                    'assigned_staff_id' => $lockedTask->assigned_staff_id,
                ],
                'causer_id' => $actor->id,
            ]);

            return $lockedTask;
        });
    }

    /**
     * Dispatch a validated status transition from the unified status endpoint without bypassing workflow rules.
     *
     * @param  array{
     *     status: string,
     *     notes?: string|null,
     *     completion_notes?: string|null,
     *     verification_notes?: string|null
     * }  $data
     * @return array{task: HousekeepingTask, room_marked_available: bool}
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function updateStatus(HousekeepingTask $task, array $data, User $actor): array
    {
        $target = HousekeepingTaskStatus::from($data['status']);

        return match ($target) {
            HousekeepingTaskStatus::IN_PROGRESS => [
                'task' => $this->startTask($task, $actor, $data['notes'] ?? null),
                'room_marked_available' => false,
            ],
            HousekeepingTaskStatus::AWAITING_INSPECTION => [
                'task' => $this->reportCompletion($task, $actor, $data['completion_notes'] ?? null),
                'room_marked_available' => false,
            ],
            HousekeepingTaskStatus::COMPLETED => (function () use ($task, $data, $actor): array {
                if (! $actor->can('housekeeping.confirm_readiness')) {
                    throw new AuthorizationException(
                        'You do not have permission to confirm room readiness and complete housekeeping tasks.'
                    );
                }

                $result = $this->confirmReadiness(
                    task: $task,
                    actor: $actor,
                    verificationNotes: $data['verification_notes'] ?? null,
                    completionNotes: $data['completion_notes'] ?? null,
                );

                return [
                    'task' => $result['task'],
                    'room_marked_available' => $result['room_marked_available'],
                ];
            })(),
            HousekeepingTaskStatus::CANCELLED => (function () use ($task, $data, $actor): array {
                if (! $actor->can('housekeeping.cancel')) {
                    throw new AuthorizationException(
                        'You do not have permission to cancel housekeeping tasks.'
                    );
                }

                return [
                    'task' => $this->cancelTask($task, $actor, $data['reason'] ?? $data['notes'] ?? null),
                    'room_marked_available' => false,
                ];
            })(),
            HousekeepingTaskStatus::PENDING => throw ValidationException::withMessages([
                'status' => ['Cannot transition a housekeeping task back to pending.'],
            ]),
        };
    }

    /**
     * @return list<string>
     */
    private function openStatuses(): array
    {
        return [
            HousekeepingTaskStatus::PENDING->value,
            HousekeepingTaskStatus::IN_PROGRESS->value,
            HousekeepingTaskStatus::AWAITING_INSPECTION->value,
        ];
    }

    /**
     * @throws ValidationException
     */
    private function findEligibleHousekeepingStaff(int $staffProfileId, string $errorKey): StaffProfile
    {
        $staff = StaffProfile::query()->whereKey($staffProfileId)->first();

        if (! $staff) {
            throw ValidationException::withMessages([
                $errorKey => ['Selected staff profile does not exist or has been archived.'],
            ]);
        }

        if ($staff->department !== StaffDepartment::HOUSEKEEPING) {
            throw ValidationException::withMessages([
                $errorKey => ["{$staff->full_name} belongs to '{$staff->department->label()}' and cannot be assigned housekeeping tasks."],
            ]);
        }

        if ($staff->employment_status !== EmploymentStatus::ACTIVE) {
            throw ValidationException::withMessages([
                $errorKey => ["{$staff->full_name} is currently '{$staff->employment_status->label()}' and cannot be assigned tasks."],
            ]);
        }

        return $staff;
    }

    /**
     * Insert a housekeeping task row with collision-safe sequential task_code generation.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function createTaskWithUniqueCode(array $attributes, int $maxAttempts = 10): HousekeepingTask
    {
        $minSequence = 0;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $code = $this->generateNextTaskCode($minSequence);

            try {
                return DB::transaction(static fn (): HousekeepingTask => HousekeepingTask::query()->create([
                    ...$attributes,
                    'task_code' => $code,
                ]));
            } catch (QueryException $exception) {
                if (! $this->isTaskCodeUniqueViolation($exception)) {
                    throw $exception;
                }

                if ($attempt === $maxAttempts) {
                    throw new RuntimeException(
                        "Unable to generate a unique housekeeping task code after {$maxAttempts} attempts.",
                        0,
                        $exception
                    );
                }

                $attemptedSequence = $this->extractTaskCodeSequence($code);
                $minSequence = max($minSequence + 1, $attemptedSequence ?? 0);
            }
        }

        throw new RuntimeException('Unable to generate a unique housekeeping task code.');
    }

    protected function generateNextTaskCode(int $minSequence = 0): string
    {
        $existingCodes = HousekeepingTask::withTrashed()
            ->where('task_code', 'like', 'HK-%')
            ->pluck('task_code');

        $max = $minSequence;
        foreach ($existingCodes as $code) {
            $sequence = $this->extractTaskCodeSequence((string) $code);
            if ($sequence !== null) {
                $max = max($max, $sequence);
            }
        }

        do {
            $max++;
            $candidate = sprintf('HK-%06d', $max);
        } while (HousekeepingTask::withTrashed()->where('task_code', $candidate)->exists());

        return $candidate;
    }

    private function extractTaskCodeSequence(string $code): ?int
    {
        if (preg_match('/^HK-(\d+)$/', $code, $matches) === 1) {
            return (int) $matches[1];
        }

        return null;
    }

    private function isTaskCodeUniqueViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        if ($sqlState !== '23000') {
            return false;
        }

        $driverCode = isset($exception->errorInfo[1]) ? (int) $exception->errorInfo[1] : null;
        $message = strtolower($exception->getMessage());

        if ($driverCode === 1062) {
            return str_contains($message, 'housekeeping_tasks_task_code_unique')
                || str_contains($message, 'task_code');
        }

        if ($driverCode === 19) {
            return str_contains($message, 'unique constraint failed')
                && str_contains($message, 'task_code');
        }

        return false;
    }
}
