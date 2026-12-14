<?php

namespace App\Services;

use App\Enums\HousekeepingTaskStatus;
use App\Enums\MaintenanceRequestStatus;
use App\Enums\ReservationRoomStatus;
use App\Enums\RoomStatus;
use App\Models\ActivityLog;
use App\Models\Room;
use App\Models\RoomStatusLog;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RoomStatusService
{
    /**
     * Perform a validated manual operational status transition on a room,
     * preserving workflow boundaries and recording full audit history.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function transitionManually(
        Room $room,
        RoomStatus $targetStatus,
        User $actor,
        ?string $reason = null,
        ?Model $source = null,
    ): RoomStatusLog {
        $currentStatus = $room->status;

        if ($currentStatus === $targetStatus) {
            throw ValidationException::withMessages([
                'status' => ["Room {$room->room_number} is already in '{$targetStatus->value}' status."],
            ]);
        }

        $this->assertManualTransitionAllowed($room, $currentStatus, $targetStatus, $actor, $reason);

        return DB::transaction(function () use ($room, $currentStatus, $targetStatus, $actor, $reason, $source): RoomStatusLog {
            $room->forceFill([
                'status' => $targetStatus,
            ])->save();

            $log = RoomStatusLog::query()->create([
                'room_id' => $room->id,
                'from_status' => $currentStatus,
                'to_status' => $targetStatus,
                'reason' => $reason,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'changed_by' => $actor->id,
            ]);

            ActivityLog::query()->create([
                'subject_type' => Room::class,
                'subject_id' => $room->id,
                'event' => 'status_changed',
                'description' => "Room {$room->room_number} status changed from '{$currentStatus->value}' to '{$targetStatus->value}'.",
                'properties' => [
                    'from_status' => $currentStatus->value,
                    'to_status' => $targetStatus->value,
                    'reason' => $reason,
                    'room_status_log_id' => $log->id,
                ],
                'causer_id' => $actor->id,
            ]);

            return $log;
        });
    }

    /**
     * Perform a trusted domain workflow status transition (e.g., Check-In to occupied,
     * Check-Out to cleaning) inside the caller's locked transaction, recording full audit history.
     */
    public function transitionForWorkflow(
        Room $room,
        RoomStatus $targetStatus,
        User $actor,
        string $reason,
        Model $source,
    ): RoomStatusLog {
        $currentStatus = $room->status;

        $execute = static function () use ($room, $currentStatus, $targetStatus, $actor, $reason, $source): RoomStatusLog {
            if ($currentStatus !== $targetStatus) {
                $room->forceFill([
                    'status' => $targetStatus,
                ])->save();
            }

            $log = RoomStatusLog::query()->create([
                'room_id' => $room->id,
                'from_status' => $currentStatus,
                'to_status' => $targetStatus,
                'reason' => $reason,
                'source_type' => $source->getMorphClass(),
                'source_id' => $source->getKey(),
                'changed_by' => $actor->id,
            ]);

            ActivityLog::query()->create([
                'subject_type' => Room::class,
                'subject_id' => $room->id,
                'event' => 'status_changed',
                'description' => "Room {$room->room_number} status changed from '{$currentStatus->value}' to '{$targetStatus->value}'.",
                'properties' => [
                    'from_status' => $currentStatus->value,
                    'to_status' => $targetStatus->value,
                    'reason' => $reason,
                    'source_type' => $source->getMorphClass(),
                    'source_id' => $source->getKey(),
                    'room_status_log_id' => $log->id,
                ],
                'causer_id' => $actor->id,
            ]);

            return $log;
        };

        return DB::transactionLevel() > 0
            ? $execute()
            : DB::transaction($execute);
    }

    /**
     * Validate manual status transitions against D4, D5–D6, D10, and workflow integrity rules.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    private function assertManualTransitionAllowed(
        Room $room,
        RoomStatus $from,
        RoomStatus $to,
        User $actor,
        ?string $reason,
    ): void {
        // Never allow manual assignment of occupied status (must occur via Check-In workflow)
        if ($to === RoomStatus::OCCUPIED) {
            throw ValidationException::withMessages([
                'status' => ['Room status cannot be manually set to occupied. Use the check-in workflow instead.'],
            ]);
        }

        // Never allow manual release of an occupied room (must occur via Check-Out workflow)
        if ($from === RoomStatus::OCCUPIED || $this->hasActiveCheckedInStay($room)) {
            throw ValidationException::withMessages([
                'status' => ['Cannot manually change the status of an occupied room. Process guest check-out first.'],
            ]);
        }

        // Deactivating or reactivating inventory requires rooms.manage permission
        if (($to === RoomStatus::INACTIVE || $from === RoomStatus::INACTIVE) && ! $actor->can('rooms.manage')) {
            throw new AuthorizationException(
                'You do not have permission to deactivate or reactivate physical rooms.'
            );
        }

        // Leaving cleaning state must respect active housekeeping tasks (D5-D6)
        if ($from === RoomStatus::CLEANING) {
            if ($this->hasOpenHousekeepingTask($room) && in_array($to, [RoomStatus::AVAILABLE, RoomStatus::INACTIVE], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Cannot manually transition this room out of cleaning while an open housekeeping task exists. Complete and verify the housekeeping task instead.'],
                ]);
            }

            if ($to === RoomStatus::AVAILABLE) {
                if (! $actor->can('housekeeping.confirm_readiness')) {
                    throw new AuthorizationException(
                        'You do not have permission to confirm room readiness.'
                    );
                }

                if ($reason === null || trim($reason) === '') {
                    throw ValidationException::withMessages([
                        'reason' => ['A reason is required when manually marking a cleaning room as available.'],
                    ]);
                }
            }
        }

        // Leaving maintenance state must respect open out-of-service repairs and D10 readiness rules
        if ($from === RoomStatus::MAINTENANCE) {
            if ($this->hasOpenOutOfServiceMaintenance($room)) {
                throw ValidationException::withMessages([
                    'status' => ['Cannot manually change status while an open out-of-service maintenance request exists. Verify and close the maintenance request first.'],
                ]);
            }

            if ($to === RoomStatus::AVAILABLE) {
                // D10: Minor-repair direct return requires maintenance verification authority and explicit reason
                if (! $actor->can('maintenance.verify_close')) {
                    throw new AuthorizationException(
                        'Only users authorized to verify maintenance completion may return a room directly from maintenance to available; transition to cleaning instead.'
                    );
                }

                if ($reason === null || trim($reason) === '') {
                    throw ValidationException::withMessages([
                        'reason' => ['A reason confirming no post-repair cleaning is required must be provided when returning a room directly from maintenance to available.'],
                    ]);
                }
            }
        }
    }

    public function hasActiveCheckedInStay(Room $room): bool
    {
        return $room->reservationRooms()
            ->where('status', ReservationRoomStatus::CHECKED_IN->value)
            ->exists();
    }

    public function hasActiveReservation(Room $room): bool
    {
        return $room->reservationRooms()
            ->whereIn('status', [
                ReservationRoomStatus::RESERVED->value,
                ReservationRoomStatus::CHECKED_IN->value,
            ])
            ->exists();
    }

    public function hasOpenHousekeepingTask(Room $room): bool
    {
        return $room->housekeepingTasks()
            ->whereIn('status', [
                HousekeepingTaskStatus::PENDING->value,
                HousekeepingTaskStatus::IN_PROGRESS->value,
                HousekeepingTaskStatus::AWAITING_INSPECTION->value,
            ])
            ->exists();
    }

    public function hasOpenOutOfServiceMaintenance(Room $room): bool
    {
        return $room->maintenanceRequests()
            ->where('room_out_of_service', true)
            ->whereIn('status', [
                MaintenanceRequestStatus::PENDING->value,
                MaintenanceRequestStatus::IN_PROGRESS->value,
                MaintenanceRequestStatus::AWAITING_VERIFICATION->value,
            ])
            ->exists();
    }

    public function hasAnyOpenMaintenance(Room $room): bool
    {
        return $room->maintenanceRequests()
            ->whereIn('status', [
                MaintenanceRequestStatus::PENDING->value,
                MaintenanceRequestStatus::IN_PROGRESS->value,
                MaintenanceRequestStatus::AWAITING_VERIFICATION->value,
            ])
            ->exists();
    }
}
