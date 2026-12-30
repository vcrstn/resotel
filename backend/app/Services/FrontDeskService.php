<?php

namespace App\Services;

use App\Enums\HousekeepingPriority;
use App\Enums\HousekeepingTaskStatus;
use App\Enums\HousekeepingTaskType;
use App\Enums\ReservationRoomStatus;
use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Models\ActivityLog;
use App\Models\HousekeepingTask;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class FrontDeskService
{
    public function __construct(
        private readonly RoomAvailabilityService $availabilityService,
        private readonly RoomStatusService $roomStatusService,
        private readonly PaymentService $paymentService,
    ) {}

    /**
     * Assign or reassign physical rooms to reservation room lines before check-in.
     *
     * @param  list<array{reservation_room_id: int, room_id: int}>  $assignments
     *
     * @throws ValidationException
     */
    public function assignRooms(Reservation $reservation, array $assignments, User $actor): Reservation
    {
        if ($assignments === []) {
            throw ValidationException::withMessages([
                'assignments' => ['At least one room assignment is required.'],
            ]);
        }

        return DB::transaction(function () use ($reservation, $assignments, $actor): Reservation {
            /** @var Reservation $lockedReservation */
            $lockedReservation = Reservation::query()
                ->whereKey($reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($lockedReservation->status, [
                ReservationStatus::PENDING,
                ReservationStatus::CONFIRMED,
            ], true)) {
                throw ValidationException::withMessages([
                    'reservation' => ["Room assignments can only be modified before check-in. Reservation status is '{$lockedReservation->status->value}'."],
                ]);
            }

            $requestedByLineId = $this->indexAssignments($assignments, 'assignments');

            // Collect all candidate room IDs before locking rooms to maintain strict global lock order:
            // reservations -> rooms (by id) -> reservation_rooms (by id)
            $existingRoomIds = ReservationRoom::query()
                ->where('reservation_id', $lockedReservation->id)
                ->whereNotNull('room_id')
                ->pluck('room_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $sortedRoomIds = collect(array_values($requestedByLineId))
                ->merge($existingRoomIds)
                ->unique()
                ->sort()
                ->values()
                ->all();

            /** @var Collection<int, Room> $lockedRooms */
            $lockedRooms = $sortedRoomIds !== []
                ? Room::query()
                    ->whereIn('id', $sortedRoomIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id')
                : collect();

            /** @var Collection<int, ReservationRoom> $lockedLines */
            $lockedLines = ReservationRoom::query()
                ->where('reservation_id', $lockedReservation->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $activeLines = $lockedLines->filter(
                static fn (ReservationRoom $rr): bool => $rr->status !== ReservationRoomStatus::CANCELLED
            );

            $nonReservedExists = $activeLines->contains(
                static fn (ReservationRoom $rr): bool => $rr->status !== ReservationRoomStatus::RESERVED
            );
            if ($nonReservedExists) {
                throw ValidationException::withMessages([
                    'reservation' => ['Cannot reassign rooms after a room line has already checked in or checked out.'],
                ]);
            }

            // Validate every requested reservation_room_id belongs to this reservation and is reserved
            $requestedIndexByLineId = [];
            foreach ($assignments as $index => $item) {
                $lineId = (int) $item['reservation_room_id'];
                $requestedIndexByLineId[$lineId] = $index;

                $line = $lockedLines->get($lineId);
                if (! $line || $line->status !== ReservationRoomStatus::RESERVED) {
                    throw ValidationException::withMessages([
                        "assignments.{$index}.reservation_room_id" => ['Selected reservation room line is not an active reserved room on this reservation.'],
                    ]);
                }
            }

            // Ensure resulting room assignments across all active lines on this reservation contain no duplicate physical rooms
            $resolvedRoomIdsByLine = [];
            foreach ($activeLines as $line) {
                $resolvedRoomId = $requestedByLineId[$line->id] ?? ($line->room_id !== null ? (int) $line->room_id : null);
                if ($resolvedRoomId !== null) {
                    if (in_array($resolvedRoomId, $resolvedRoomIdsByLine, true)) {
                        throw ValidationException::withMessages([
                            'assignments' => ['The same physical room cannot be assigned to multiple room lines in the same reservation.'],
                        ]);
                    }
                    $resolvedRoomIdsByLine[$line->id] = $resolvedRoomId;
                }
            }

            $checkInDate = $lockedReservation->check_in_date->toDateString();
            $checkOutDate = $lockedReservation->check_out_date->toDateString();

            $changes = [];
            foreach ($requestedByLineId as $lineId => $roomId) {
                $index = $requestedIndexByLineId[$lineId];
                /** @var ReservationRoom $line */
                $line = $lockedLines->get($lineId);
                $room = $lockedRooms->get($roomId);

                $this->assertRoomReadyForAssignment(
                    room: $room,
                    line: $line,
                    reservation: $lockedReservation,
                    checkInDate: $checkInDate,
                    checkOutDate: $checkOutDate,
                    errorKey: "assignments.{$index}.room_id",
                );

                $previousRoomId = $line->room_id !== null ? (int) $line->room_id : null;
                if ($previousRoomId !== $room->id) {
                    $line->forceFill(['room_id' => $room->id])->save();
                }

                $changes[] = [
                    'reservation_room_id' => $line->id,
                    'previous_room_id' => $previousRoomId,
                    'room_id' => $room->id,
                    'room_number' => $room->room_number,
                ];
            }

            ActivityLog::query()->create([
                'subject_type' => Reservation::class,
                'subject_id' => $lockedReservation->id,
                'event' => 'rooms_assigned',
                'description' => "Assigned physical room(s) for reservation {$lockedReservation->reservation_code}.",
                'properties' => [
                    'reservation_code' => $lockedReservation->reservation_code,
                    'assignments' => $changes,
                ],
                'causer_id' => $actor->id,
            ]);

            return $lockedReservation;
        });
    }

    /**
     * Atomically check in an entire confirmed reservation on or after its check-in date
     * (and before its check-out date) in Asia/Manila timezone.
     *
     * @param  list<array{reservation_room_id: int, room_id: int}>  $roomAssignments
     *
     * @throws ValidationException
     */
    public function checkIn(Reservation $reservation, array $roomAssignments, User $actor): Reservation
    {
        return DB::transaction(function () use ($reservation, $roomAssignments, $actor): Reservation {
            /** @var Reservation $lockedReservation */
            $lockedReservation = Reservation::query()
                ->whereKey($reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedReservation->status === ReservationStatus::CHECKED_IN) {
                throw ValidationException::withMessages([
                    'reservation' => ['This reservation is already checked in.'],
                ]);
            }

            if ($lockedReservation->status !== ReservationStatus::CONFIRMED) {
                throw ValidationException::withMessages([
                    'reservation' => ["Only confirmed reservations can be checked in. Current status is '{$lockedReservation->status->value}'."],
                ]);
            }

            $today = now('Asia/Manila')->toDateString();
            $checkInDate = $lockedReservation->check_in_date->toDateString();
            $checkOutDate = $lockedReservation->check_out_date->toDateString();

            if ($today < $checkInDate) {
                throw ValidationException::withMessages([
                    'check_in_date' => ["Early check-in is not allowed. Check-in is only permitted starting on {$checkInDate}."],
                ]);
            }

            if ($today >= $checkOutDate) {
                throw ValidationException::withMessages([
                    'check_in_date' => ["Cannot check in a reservation on or after its check-out date ({$checkOutDate})."],
                ]);
            }

            $inlineByLineId = $roomAssignments !== []
                ? $this->indexAssignments($roomAssignments, 'room_assignments')
                : [];

            // Collect involved room_type_ids and room_ids to lock in strict global order:
            // reservations -> room_types (id) -> rooms (id) -> reservation_rooms (id)
            $lineSnapshot = ReservationRoom::query()
                ->where('reservation_id', $lockedReservation->id)
                ->get(['id', 'room_type_id', 'room_id', 'status']);

            $sortedRoomTypeIds = $lineSnapshot
                ->pluck('room_type_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values()
                ->all();

            $sortedRoomIds = $lineSnapshot
                ->pluck('room_id')
                ->filter(static fn ($id): bool => $id !== null)
                ->map(static fn ($id): int => (int) $id)
                ->merge(array_values($inlineByLineId))
                ->unique()
                ->sort()
                ->values()
                ->all();

            if ($sortedRoomTypeIds !== []) {
                RoomType::query()
                    ->whereIn('id', $sortedRoomTypeIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
            }

            /** @var Collection<int, Room> $lockedRooms */
            $lockedRooms = $sortedRoomIds !== []
                ? Room::query()
                    ->whereIn('id', $sortedRoomIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id')
                : collect();

            /** @var Collection<int, ReservationRoom> $lockedLines */
            $lockedLines = ReservationRoom::query()
                ->where('reservation_id', $lockedReservation->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $activeLines = $lockedLines->filter(
                static fn (ReservationRoom $rr): bool => $rr->status !== ReservationRoomStatus::CANCELLED
            );

            if ($activeLines->isEmpty()) {
                throw ValidationException::withMessages([
                    'reservation' => ['Cannot check in a reservation with no active room bookings.'],
                ]);
            }

            if ($activeLines->contains(static fn (ReservationRoom $rr): bool => $rr->status !== ReservationRoomStatus::RESERVED)) {
                throw ValidationException::withMessages([
                    'reservation' => ['One or more rooms in this reservation are already checked in or checked out.'],
                ]);
            }

            // Verify any inline assignments target active reserved lines of this reservation
            foreach ($roomAssignments as $index => $item) {
                $lineId = (int) $item['reservation_room_id'];
                $line = $lockedLines->get($lineId);
                if (! $line || $line->status !== ReservationRoomStatus::RESERVED) {
                    throw ValidationException::withMessages([
                        "room_assignments.{$index}.reservation_room_id" => ['Selected reservation room line does not belong to an active reserved line on this reservation.'],
                    ]);
                }
            }

            // Resolve and validate every active room line has a unique, ready, available physical room
            $resolvedRoomsByLineId = [];
            $usedRoomIds = [];

            foreach ($activeLines as $line) {
                $roomId = $inlineByLineId[$line->id] ?? ($line->room_id !== null ? (int) $line->room_id : null);

                if ($roomId === null) {
                    throw ValidationException::withMessages([
                        'room_assignments' => ['All reservation room lines must have a physical room assigned before check-in.'],
                    ]);
                }

                if (in_array($roomId, $usedRoomIds, true)) {
                    throw ValidationException::withMessages([
                        'room_assignments' => ['The same physical room cannot be assigned to multiple room lines in the same reservation.'],
                    ]);
                }

                $room = $lockedRooms->get($roomId);
                $this->assertRoomReadyForAssignment(
                    room: $room,
                    line: $line,
                    reservation: $lockedReservation,
                    checkInDate: $checkInDate,
                    checkOutDate: $checkOutDate,
                    errorKey: 'room_assignments',
                );

                $usedRoomIds[] = $room->id;
                $resolvedRoomsByLineId[$line->id] = $room;
            }

            $now = now();
            $checkedInRoomDetails = [];

            foreach ($activeLines as $line) {
                /** @var Room $room */
                $room = $resolvedRoomsByLineId[$line->id];

                $line->forceFill([
                    'room_id' => $room->id,
                    'status' => ReservationRoomStatus::CHECKED_IN,
                    'checked_in_at' => $now,
                    'checked_in_by' => $actor->id,
                ])->save();

                $this->roomStatusService->transitionForWorkflow(
                    room: $room,
                    targetStatus: RoomStatus::OCCUPIED,
                    actor: $actor,
                    reason: "Guest checked in for reservation {$lockedReservation->reservation_code}.",
                    source: $line,
                );

                $checkedInRoomDetails[] = [
                    'reservation_room_id' => $line->id,
                    'room_id' => $room->id,
                    'room_number' => $room->room_number,
                ];
            }

            $lockedReservation->forceFill([
                'status' => ReservationStatus::CHECKED_IN,
            ])->save();

            ActivityLog::query()->create([
                'subject_type' => Reservation::class,
                'subject_id' => $lockedReservation->id,
                'event' => 'checked_in',
                'description' => "Reservation {$lockedReservation->reservation_code} checked in (".count($checkedInRoomDetails).' room(s)).',
                'properties' => [
                    'reservation_code' => $lockedReservation->reservation_code,
                    'checked_in_at' => $now->toIso8601String(),
                    'checked_in_by' => $actor->id,
                    'rooms' => $checkedInRoomDetails,
                ],
                'causer_id' => $actor->id,
            ]);

            return $lockedReservation;
        });
    }

    /**
     * Atomically check out an entire checked-in reservation, enforce settlement (or authorized
     * unpaid checkout override), move assigned rooms to cleaning, and create one unassigned
     * cleaning housekeeping task per checked-out room.
     *
     * @param  array{
     *     allow_unpaid_override?: bool,
     *     override_reason?: string|null
     * }  $data
     * @return array{
     *     reservation: Reservation,
     *     housekeeping_tasks: EloquentCollection<int, HousekeepingTask>,
     *     summary: array<string, mixed>,
     *     unpaid_override: bool
     * }
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function checkOut(Reservation $reservation, array $data, User $actor): array
    {
        return DB::transaction(function () use ($reservation, $data, $actor): array {
            /** @var Reservation $lockedReservation */
            $lockedReservation = Reservation::query()
                ->whereKey($reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedReservation->status === ReservationStatus::CHECKED_OUT) {
                throw ValidationException::withMessages([
                    'reservation' => ['This reservation is already checked out.'],
                ]);
            }

            if ($lockedReservation->status !== ReservationStatus::CHECKED_IN) {
                throw ValidationException::withMessages([
                    'reservation' => ["Only checked-in reservations can be checked out. Current status is '{$lockedReservation->status->value}'."],
                ]);
            }

            // Collect assigned room IDs to preserve strict global lock order:
            // reservations -> rooms (id) -> reservation_rooms (id) -> payments (id)
            $sortedRoomIds = ReservationRoom::query()
                ->where('reservation_id', $lockedReservation->id)
                ->where('status', ReservationRoomStatus::CHECKED_IN->value)
                ->whereNotNull('room_id')
                ->pluck('room_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values()
                ->all();

            /** @var Collection<int, Room> $lockedRooms */
            $lockedRooms = $sortedRoomIds !== []
                ? Room::query()
                    ->whereIn('id', $sortedRoomIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id')
                : collect();

            /** @var Collection<int, ReservationRoom> $lockedLines */
            $lockedLines = ReservationRoom::query()
                ->where('reservation_id', $lockedReservation->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $checkedInLines = $lockedLines->filter(
                static fn (ReservationRoom $rr): bool => $rr->status === ReservationRoomStatus::CHECKED_IN
            )->values();

            if ($checkedInLines->isEmpty()) {
                throw ValidationException::withMessages([
                    'reservation' => ['No checked-in room lines were found for this reservation.'],
                ]);
            }

            foreach ($checkedInLines as $line) {
                if ($line->room_id === null || ! $lockedRooms->has((int) $line->room_id)) {
                    throw ValidationException::withMessages([
                        'reservation' => ['One or more checked-in room lines do not reference a valid physical room.'],
                    ]);
                }
            }

            /** @var Collection<int, Payment> $lockedPayments */
            $lockedPayments = Payment::query()
                ->where('reservation_id', $lockedReservation->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $summary = $this->paymentService->getReservationSummary($lockedReservation, $lockedPayments);

            $allowUnpaidOverride = (bool) ($data['allow_unpaid_override'] ?? false);
            $overrideReason = isset($data['override_reason']) && trim((string) $data['override_reason']) !== ''
                ? trim((string) $data['override_reason'])
                : null;
            $unpaidOverrideUsed = false;

            if ($summary['outstanding_balance_cents'] > 0) {
                if (! $allowUnpaidOverride) {
                    $formattedBalance = number_format($summary['outstanding_balance'], 2);
                    throw ValidationException::withMessages([
                        'payment' => ["Cannot check out with an outstanding balance of {$formattedBalance}. Settle the balance or provide an authorized unpaid checkout override."],
                    ]);
                }

                // Approved Decision D5: unpaid balance checkout override requires payments.void permission (Admin / Manager)
                if (! $actor->can('payments.void')) {
                    throw new AuthorizationException(
                        'You do not have permission to authorize check-out with an outstanding balance.'
                    );
                }

                if ($overrideReason === null) {
                    throw ValidationException::withMessages([
                        'override_reason' => ['An override reason is required when checking out a reservation with an outstanding balance.'],
                    ]);
                }

                $unpaidOverrideUsed = true;
            }

            $now = now();
            $todayManila = now('Asia/Manila')->toDateString();
            $checkedOutRoomDetails = [];
            /** @var EloquentCollection<int, HousekeepingTask> $createdTasks */
            $createdTasks = new EloquentCollection;

            foreach ($checkedInLines as $line) {
                /** @var Room $room */
                $room = $lockedRooms->get((int) $line->room_id);

                $line->forceFill([
                    'status' => ReservationRoomStatus::CHECKED_OUT,
                    'checked_out_at' => $now,
                    'checked_out_by' => $actor->id,
                ])->save();

                $this->roomStatusService->transitionForWorkflow(
                    room: $room,
                    targetStatus: RoomStatus::CLEANING,
                    actor: $actor,
                    reason: "Guest checked out from reservation {$lockedReservation->reservation_code}.",
                    source: $line,
                );

                $existingOpenCleaningTask = HousekeepingTask::query()
                    ->where('reservation_room_id', $line->id)
                    ->where('task_type', HousekeepingTaskType::CLEANING->value)
                    ->whereIn('status', [
                        HousekeepingTaskStatus::PENDING->value,
                        HousekeepingTaskStatus::IN_PROGRESS->value,
                        HousekeepingTaskStatus::AWAITING_INSPECTION->value,
                    ])
                    ->first();

                if ($existingOpenCleaningTask) {
                    $task = $existingOpenCleaningTask;
                } else {
                    $task = $this->createHousekeepingTaskWithUniqueCode([
                        'room_id' => $room->id,
                        'task_type' => HousekeepingTaskType::CLEANING,
                        'priority' => HousekeepingPriority::NORMAL,
                        'status' => HousekeepingTaskStatus::PENDING,
                        'assigned_staff_id' => null,
                        'created_by' => $actor->id,
                        'reservation_room_id' => $line->id,
                        'scheduled_for' => $todayManila,
                        'notes' => "Post-checkout cleaning for reservation {$lockedReservation->reservation_code} (Room {$room->room_number}).",
                    ]);

                    ActivityLog::query()->create([
                        'subject_type' => HousekeepingTask::class,
                        'subject_id' => $task->id,
                        'event' => 'created',
                        'description' => "Housekeeping task {$task->task_code} automatically created for Room {$room->room_number} upon check-out.",
                        'properties' => [
                            'task_code' => $task->task_code,
                            'room_id' => $room->id,
                            'room_number' => $room->room_number,
                            'reservation_id' => $lockedReservation->id,
                            'reservation_room_id' => $line->id,
                            'task_type' => $task->task_type->value,
                            'status' => $task->status->value,
                            'assigned_staff_id' => null,
                        ],
                        'causer_id' => $actor->id,
                    ]);
                }

                $createdTasks->push($task);

                $checkedOutRoomDetails[] = [
                    'reservation_room_id' => $line->id,
                    'room_id' => $room->id,
                    'room_number' => $room->room_number,
                    'housekeeping_task_id' => $task->id,
                    'housekeeping_task_code' => $task->task_code,
                ];
            }

            $lockedReservation->forceFill([
                'status' => ReservationStatus::CHECKED_OUT,
            ])->save();

            $summaryAfter = $this->paymentService->syncReservationPaymentStatus($lockedReservation, $lockedPayments);

            $financialSnapshot = [
                'total_amount' => $summaryAfter['total_amount'],
                'total_paid' => $summaryAfter['total_paid'],
                'total_refunded' => $summaryAfter['total_refunded'],
                'net_paid' => $summaryAfter['net_paid'],
                'outstanding_balance' => $summaryAfter['outstanding_balance'],
                'payment_status' => $summaryAfter['derived_payment_status']->value,
            ];

            ActivityLog::query()->create([
                'subject_type' => Reservation::class,
                'subject_id' => $lockedReservation->id,
                'event' => 'checked_out',
                'description' => $unpaidOverrideUsed
                    ? "Reservation {$lockedReservation->reservation_code} checked out with unpaid balance override."
                    : "Reservation {$lockedReservation->reservation_code} checked out (".count($checkedOutRoomDetails).' room(s)).',
                'properties' => [
                    'reservation_code' => $lockedReservation->reservation_code,
                    'checked_out_at' => $now->toIso8601String(),
                    'checked_out_by' => $actor->id,
                    'rooms' => $checkedOutRoomDetails,
                    'unpaid_override' => $unpaidOverrideUsed,
                    'override_reason' => $unpaidOverrideUsed ? $overrideReason : null,
                    'authorized_by' => $unpaidOverrideUsed ? $actor->id : null,
                    'financial_state' => $financialSnapshot,
                ],
                'causer_id' => $actor->id,
            ]);

            if ($unpaidOverrideUsed) {
                ActivityLog::query()->create([
                    'subject_type' => Reservation::class,
                    'subject_id' => $lockedReservation->id,
                    'event' => 'unpaid_checkout_override',
                    'description' => "Unpaid checkout override authorized for {$lockedReservation->reservation_code} (outstanding balance: ".number_format($summaryAfter['outstanding_balance'], 2).').',
                    'properties' => [
                        'reservation_code' => $lockedReservation->reservation_code,
                        'authorized_by' => $actor->id,
                        'override_reason' => $overrideReason,
                        'financial_state' => $financialSnapshot,
                    ],
                    'causer_id' => $actor->id,
                ]);
            }

            return [
                'reservation' => $lockedReservation,
                'housekeeping_tasks' => $createdTasks,
                'summary' => $summaryAfter,
                'unpaid_override' => $unpaidOverrideUsed,
            ];
        });
    }

    /**
     * Index assignment payload by reservation_room_id and reject duplicates.
     *
     * @param  list<array{reservation_room_id: int, room_id: int}>  $assignments
     * @return array<int, int>
     *
     * @throws ValidationException
     */
    private function indexAssignments(array $assignments, string $fieldName): array
    {
        $byLineId = [];

        foreach ($assignments as $index => $item) {
            $lineId = (int) $item['reservation_room_id'];
            $roomId = (int) $item['room_id'];

            if (array_key_exists($lineId, $byLineId)) {
                throw ValidationException::withMessages([
                    "{$fieldName}.{$index}.reservation_room_id" => ['Duplicate reservation room line in assignment payload.'],
                ]);
            }

            $byLineId[$lineId] = $roomId;
        }

        return $byLineId;
    }

    /**
     * Validate that a locked physical room is available, matches the booked room type,
     * has no open housekeeping/out-of-service maintenance work, and has no overlapping booking.
     *
     * @throws ValidationException
     */
    private function assertRoomReadyForAssignment(
        ?Room $room,
        ReservationRoom $line,
        Reservation $reservation,
        string $checkInDate,
        string $checkOutDate,
        string $errorKey,
    ): void {
        if (! $room) {
            throw ValidationException::withMessages([
                $errorKey => ['Selected physical room does not exist or has been archived.'],
            ]);
        }

        if ((int) $room->room_type_id !== (int) $line->room_type_id) {
            throw ValidationException::withMessages([
                $errorKey => ["Room {$room->room_number} does not match the booked room type."],
            ]);
        }

        if ($room->status !== RoomStatus::AVAILABLE) {
            throw ValidationException::withMessages([
                $errorKey => ["Room {$room->room_number} is currently '{$room->status->value}' and is not available for assignment or check-in."],
            ]);
        }

        if ($this->roomStatusService->hasActiveCheckedInStay($room)) {
            throw ValidationException::withMessages([
                $errorKey => ["Room {$room->room_number} already has an active checked-in stay."],
            ]);
        }

        if ($this->roomStatusService->hasOpenHousekeepingTask($room)) {
            throw ValidationException::withMessages([
                $errorKey => ["Room {$room->room_number} has an open housekeeping task and is not ready."],
            ]);
        }

        if ($this->roomStatusService->hasOpenOutOfServiceMaintenance($room)) {
            throw ValidationException::withMessages([
                $errorKey => ["Room {$room->room_number} has an open out-of-service maintenance request."],
            ]);
        }

        if ($this->availabilityService->hasPhysicalRoomOverlap(
            roomId: $room->id,
            checkInDate: $checkInDate,
            checkOutDate: $checkOutDate,
            excludeReservationId: $reservation->id,
        )) {
            throw ValidationException::withMessages([
                $errorKey => ["Room {$room->room_number} is already assigned to another overlapping reservation ({$checkInDate} to {$checkOutDate})."],
            ]);
        }
    }

    /**
     * Insert a housekeeping task row with collision-safe sequential task_code generation.
     * Retries only on unique-constraint violations for housekeeping_tasks.task_code.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function createHousekeepingTaskWithUniqueCode(array $attributes, int $maxAttempts = 10): HousekeepingTask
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

        // MySQL: 1062 Duplicate entry '...' for key 'housekeeping_tasks.housekeeping_tasks_task_code_unique'
        if ($driverCode === 1062) {
            return str_contains($message, 'housekeeping_tasks_task_code_unique')
                || str_contains($message, 'task_code');
        }

        // SQLite: 19 UNIQUE constraint failed: housekeeping_tasks.task_code
        if ($driverCode === 19) {
            return str_contains($message, 'unique constraint failed')
                && str_contains($message, 'task_code');
        }

        return false;
    }
}
