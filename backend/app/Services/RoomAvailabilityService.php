<?php

namespace App\Services;

use App\Enums\ReservationRoomStatus;
use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Enums\RoomTypeStatus;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\RoomType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class RoomAvailabilityService
{
    /**
     * Reservation statuses that hold inventory for their stay dates.
     *
     * @return list<string>
     */
    public static function blockingReservationStatuses(): array
    {
        return [
            ReservationStatus::PENDING->value,
            ReservationStatus::CONFIRMED->value,
            ReservationStatus::CHECKED_IN->value,
        ];
    }

    /**
     * Reservation-room statuses that hold inventory.
     *
     * @return list<string>
     */
    public static function blockingReservationRoomStatuses(): array
    {
        return [
            ReservationRoomStatus::RESERVED->value,
            ReservationRoomStatus::CHECKED_IN->value,
        ];
    }

    /**
     * Room statuses excluded from date-based reservable inventory.
     *
     * @return list<string>
     */
    public static function unbookableRoomStatuses(): array
    {
        return [
            RoomStatus::INACTIVE->value,
            RoomStatus::MAINTENANCE->value,
        ];
    }

    /**
     * Calculate stay nights and guarantee check-out is strictly after check-in.
     *
     * @throws ValidationException
     */
    public function calculateNights(string $checkInDate, string $checkOutDate): int
    {
        $checkIn = CarbonImmutable::parse($checkInDate)->startOfDay();
        $checkOut = CarbonImmutable::parse($checkOutDate)->startOfDay();

        if (! $checkOut->greaterThan($checkIn)) {
            throw ValidationException::withMessages([
                'check_out_date' => ['Check-out date must be after the check-in date.'],
            ]);
        }

        return (int) $checkIn->diffInDays($checkOut);
    }

    /**
     * Search date-based availability by room type, occupancy, and floor.
     * Does NOT rely solely on rooms.status = available; evaluates overlapping active stays.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function searchAvailability(
        string $checkInDate,
        string $checkOutDate,
        ?int $roomTypeId = null,
        ?int $minOccupancy = null,
        ?int $floor = null,
        ?int $excludeReservationId = null,
    ): array {
        $nights = $this->calculateNights($checkInDate, $checkOutDate);

        $roomTypesQuery = RoomType::query()
            ->where('status', RoomTypeStatus::ACTIVE->value)
            ->orderBy('name');

        if ($roomTypeId !== null) {
            $roomTypesQuery->where('id', $roomTypeId);
        }

        if ($minOccupancy !== null) {
            $roomTypesQuery->where('max_occupancy', '>=', $minOccupancy);
        }

        $roomTypes = $roomTypesQuery->get();
        $typeIds = $roomTypes->pluck('id')->all();

        if ($typeIds === []) {
            return [
                'check_in_date' => $checkInDate,
                'check_out_date' => $checkOutDate,
                'nights' => $nights,
                'room_types' => [],
            ];
        }

        $reservableRoomsByType = Room::query()
            ->whereIn('room_type_id', $typeIds)
            ->whereNotIn('status', self::unbookableRoomStatuses())
            ->orderBy('floor')
            ->orderBy('room_number')
            ->get()
            ->groupBy('room_type_id');

        $overlappingBookings = $this->overlappingActiveBookingsQuery(
            $checkInDate,
            $checkOutDate,
            $excludeReservationId
        )
            ->whereIn('room_type_id', $typeIds)
            ->get(['room_type_id', 'room_id']);

        $bookedByType = $overlappingBookings->groupBy('room_type_id');

        $results = [];
        foreach ($roomTypes as $roomType) {
            /** @var Collection<int, Room> $allReservableForType */
            $allReservableForType = $reservableRoomsByType->get($roomType->id, collect());
            /** @var Collection<int, ReservationRoom> $overlaps */
            $overlaps = $bookedByType->get($roomType->id, collect());

            $bookedCount = $overlaps->count();
            $availableCount = max(0, $allReservableForType->count() - $bookedCount);

            $blockedRoomIds = $overlaps
                ->pluck('room_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->all();

            $candidatePhysicalRooms = $availableCount > 0
                ? $allReservableForType
                    ->reject(static fn (Room $room): bool => in_array($room->id, $blockedRoomIds, true))
                    ->when($floor !== null, static fn (Collection $c): Collection => $c->where('floor', $floor))
                    ->values()
                : collect();

            // If floor filter is active, cap reported available count to rooms matching that floor when applicable
            $reportedAvailableCount = $floor !== null
                ? min($availableCount, $candidatePhysicalRooms->count())
                : $availableCount;

            $results[] = [
                'room_type' => [
                    'id' => $roomType->id,
                    'name' => $roomType->name,
                    'description' => $roomType->description,
                    'base_price' => round((float) $roomType->base_price, 2),
                    'max_occupancy' => $roomType->max_occupancy,
                    'bed_type' => $roomType->bed_type,
                    'status' => $roomType->status?->value,
                ],
                'total_reservable_rooms' => $allReservableForType->count(),
                'booked_rooms_count' => $bookedCount,
                'available_rooms_count' => $reportedAvailableCount,
                'estimated_room_total' => round((float) $roomType->base_price * $nights, 2),
                'available_rooms' => $candidatePhysicalRooms->map(static fn (Room $room): array => [
                    'id' => $room->id,
                    'room_number' => $room->room_number,
                    'floor' => $room->floor,
                    'status' => $room->status?->value,
                    'description' => $room->description,
                ])->all(),
            ];
        }

        return [
            'check_in_date' => $checkInDate,
            'check_out_date' => $checkOutDate,
            'nights' => $nights,
            'room_types' => $results,
        ];
    }

    /**
     * Acquire deterministic row-level locks on involved RoomTypes and Rooms inside
     * an active DB transaction, then revalidate capacity, physical-room conflicts,
     * and occupancy limits to prevent double-booking and race conditions.
     *
     * @param  array<int, array{room_type_id: int, room_id?: int|null, id?: int|null}>  $requestedRooms
     * @return array{nights: int, room_types: Collection<int, RoomType>, rooms: Collection<int, Room>}
     *
     * @throws ValidationException
     */
    public function lockAndValidateBooking(
        string $checkInDate,
        string $checkOutDate,
        array $requestedRooms,
        int $guestsCount,
        ?int $excludeReservationId = null,
        array $allowedInactiveRoomTypeIds = [],
    ): array {
        $nights = $this->calculateNights($checkInDate, $checkOutDate);

        if ($requestedRooms === []) {
            throw ValidationException::withMessages([
                'rooms' => ['At least one room must be included in a reservation.'],
            ]);
        }

        $roomTypeIds = collect($requestedRooms)
            ->pluck('room_type_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $explicitRoomIds = collect($requestedRooms)
            ->pluck('room_id')
            ->filter(static fn ($id): bool => $id !== null && $id !== '')
            ->map(static fn ($id): int => (int) $id)
            ->values();

        if ($explicitRoomIds->count() !== $explicitRoomIds->unique()->count()) {
            throw ValidationException::withMessages([
                'rooms' => ['The same physical room cannot be added twice to the same reservation.'],
            ]);
        }

        $sortedRoomIds = $explicitRoomIds->unique()->sort()->values()->all();

        // Deterministic lock acquisition order prevents deadlocks under concurrent bookings
        /** @var Collection<int, RoomType> $lockedRoomTypes */
        $lockedRoomTypes = RoomType::query()
            ->whereIn('id', $roomTypeIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        /** @var Collection<int, Room> $lockedRooms */
        $lockedRooms = $sortedRoomIds !== []
            ? Room::query()
                ->whereIn('id', $sortedRoomIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id')
            : collect();

        $requestedCountByType = [];
        $totalMaxOccupancy = 0;

        foreach ($requestedRooms as $index => $line) {
            $typeId = (int) $line['room_type_id'];
            $roomType = $lockedRoomTypes->get($typeId);

            if (! $roomType) {
                throw ValidationException::withMessages([
                    "rooms.{$index}.room_type_id" => ['Selected room type does not exist.'],
                ]);
            }

            if (
                $roomType->status !== RoomTypeStatus::ACTIVE
                && ! in_array($typeId, $allowedInactiveRoomTypeIds, true)
            ) {
                throw ValidationException::withMessages([
                    "rooms.{$index}.room_type_id" => ["Room type '{$roomType->name}' is inactive and cannot be booked."],
                ]);
            }

            $requestedCountByType[$typeId] = ($requestedCountByType[$typeId] ?? 0) + 1;
            $totalMaxOccupancy += (int) $roomType->max_occupancy;

            if (isset($line['room_id']) && $line['room_id'] !== null) {
                $roomId = (int) $line['room_id'];
                $room = $lockedRooms->get($roomId);

                if (! $room) {
                    throw ValidationException::withMessages([
                        "rooms.{$index}.room_id" => ['Selected physical room does not exist.'],
                    ]);
                }

                if ((int) $room->room_type_id !== $typeId) {
                    throw ValidationException::withMessages([
                        "rooms.{$index}.room_id" => ["Room {$room->room_number} does not belong to room type '{$roomType->name}'."],
                    ]);
                }

                if (in_array($room->status->value, self::unbookableRoomStatuses(), true)) {
                    throw ValidationException::withMessages([
                        "rooms.{$index}.room_id" => ["Room {$room->room_number} is currently {$room->status->value} and cannot be reserved."],
                    ]);
                }

                $hasPhysicalConflict = $this->overlappingActiveBookingsQuery(
                    $checkInDate,
                    $checkOutDate,
                    $excludeReservationId
                )
                    ->where('room_id', $roomId)
                    ->exists();

                if ($hasPhysicalConflict) {
                    throw ValidationException::withMessages([
                        "rooms.{$index}.room_id" => ["Room {$room->room_number} is already reserved for overlapping dates ({$checkInDate} to {$checkOutDate})."],
                    ]);
                }
            }
        }

        if ($guestsCount > $totalMaxOccupancy) {
            throw ValidationException::withMessages([
                'guests_count' => ["Guest count ({$guestsCount}) exceeds the combined maximum occupancy ({$totalMaxOccupancy}) of the selected rooms."],
            ]);
        }

        // Aggregate room-type inventory check (protects against overbooking across unassigned + assigned units)
        foreach ($requestedCountByType as $typeId => $requestedQty) {
            $roomType = $lockedRoomTypes->get($typeId);

            $totalReservable = Room::query()
                ->where('room_type_id', $typeId)
                ->whereNotIn('status', self::unbookableRoomStatuses())
                ->count();

            $alreadyBooked = $this->overlappingActiveBookingsQuery(
                $checkInDate,
                $checkOutDate,
                $excludeReservationId
            )
                ->where('room_type_id', $typeId)
                ->count();

            $remaining = max(0, $totalReservable - $alreadyBooked);

            if ($requestedQty > $remaining) {
                throw ValidationException::withMessages([
                    'rooms' => ["Insufficient availability for '{$roomType->name}' ({$checkInDate} to {$checkOutDate}): requested {$requestedQty}, available {$remaining}."],
                ]);
            }
        }

        return [
            'nights' => $nights,
            'room_types' => $lockedRoomTypes,
            'rooms' => $lockedRooms,
        ];
    }

    /**
     * Check whether a specific physical room has any overlapping active booking
     * for [checkInDate, checkOutDate), optionally excluding a reservation.
     */
    public function hasPhysicalRoomOverlap(
        int $roomId,
        string $checkInDate,
        string $checkOutDate,
        ?int $excludeReservationId = null,
    ): bool {
        return $this->overlappingActiveBookingsQuery(
            $checkInDate,
            $checkOutDate,
            $excludeReservationId
        )
            ->where('room_id', $roomId)
            ->exists();
    }

    /**
     * Build query for overlapping active reservation_rooms rows for [checkInDate, checkOutDate).
     *
     * @return Builder<ReservationRoom>
     */
    private function overlappingActiveBookingsQuery(
        string $checkInDate,
        string $checkOutDate,
        ?int $excludeReservationId = null,
    ): Builder {
        return ReservationRoom::query()
            ->whereIn('status', self::blockingReservationRoomStatuses())
            ->when(
                $excludeReservationId !== null,
                static fn (Builder $query): Builder => $query->where('reservation_id', '!=', $excludeReservationId)
            )
            ->whereHas('reservation', static function (Builder $query) use ($checkInDate, $checkOutDate): void {
                $query->whereIn('status', self::blockingReservationStatuses())
                    ->whereDate('check_in_date', '<', $checkOutDate)
                    ->whereDate('check_out_date', '>', $checkInDate);
            });
    }
}
