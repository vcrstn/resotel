<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentStatus;
use App\Enums\ReservationRoomStatus;
use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\AvailabilitySearchRequest;
use App\Http\Requests\Reservations\CancelReservationRequest;
use App\Http\Requests\Reservations\StoreReservationRequest;
use App\Http\Requests\Reservations\UpdateReservationRequest;
use App\Http\Resources\ReservationResource;
use App\Models\ActivityLog;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Services\PaymentService;
use App\Services\RoomAvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class ReservationController extends Controller
{
    public function __construct(
        private readonly RoomAvailabilityService $availabilityService,
        private readonly PaymentService $paymentService,
    ) {}

    public function availability(AvailabilitySearchRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $result = $this->availabilityService->searchAvailability(
            checkInDate: $validated['check_in_date'],
            checkOutDate: $validated['check_out_date'],
            roomTypeId: isset($validated['room_type_id']) ? (int) $validated['room_type_id'] : null,
            minOccupancy: isset($validated['min_occupancy']) ? (int) $validated['min_occupancy'] : null,
            floor: isset($validated['floor']) ? (int) $validated['floor'] : null,
            excludeReservationId: isset($validated['exclude_reservation_id']) ? (int) $validated['exclude_reservation_id'] : null,
        );

        return response()->json([
            'data' => $result,
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Reservation::query()->with([
            'primaryGuest',
            'guests',
            'reservationRooms.roomType',
            'reservationRooms.room',
        ]);

        if ($request->filled('status')) {
            $query->where('status', strtolower(trim((string) $request->query('status'))));
        }

        if ($request->filled('payment_status')) {
            $query->where('payment_status', strtolower(trim((string) $request->query('payment_status'))));
        }

        if ($request->filled('primary_guest_id') && is_numeric($request->query('primary_guest_id'))) {
            $query->where('primary_guest_id', (int) $request->query('primary_guest_id'));
        }

        if ($request->filled('room_type_id') && is_numeric($request->query('room_type_id'))) {
            $roomTypeId = (int) $request->query('room_type_id');
            $query->whereHas('reservationRooms', static function ($q) use ($roomTypeId): void {
                $q->where('room_type_id', $roomTypeId);
            });
        }

        if ($request->filled('check_in_from')) {
            $query->whereDate('check_in_date', '>=', (string) $request->query('check_in_from'));
        }

        if ($request->filled('check_in_to')) {
            $query->whereDate('check_in_date', '<=', (string) $request->query('check_in_to'));
        }

        if ($request->filled('search')) {
            $search = '%'.trim((string) $request->query('search')).'%';
            $query->where(static function ($q) use ($search): void {
                $q->where('reservation_code', 'like', $search)
                    ->orWhereHas('primaryGuest', static function ($gq) use ($search): void {
                        $gq->where('first_name', 'like', $search)
                            ->orWhere('last_name', 'like', $search)
                            ->orWhere('email', 'like', $search)
                            ->orWhere('phone', 'like', $search);
                    });
            });
        }

        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        $reservations = $query
            ->orderByDesc('check_in_date')
            ->orderByDesc('id')
            ->paginate($perPage);

        $statusCounts = Reservation::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->toBase()
            ->pluck('aggregate', 'status');

        $pendingCount = (int) ($statusCounts[ReservationStatus::PENDING->value] ?? 0);
        $confirmedCount = (int) ($statusCounts[ReservationStatus::CONFIRMED->value] ?? 0);
        $checkedInCount = (int) ($statusCounts[ReservationStatus::CHECKED_IN->value] ?? 0);
        $checkedOutCount = (int) ($statusCounts[ReservationStatus::CHECKED_OUT->value] ?? 0);
        $cancelledCount = (int) ($statusCounts[ReservationStatus::CANCELLED->value] ?? 0);
        $noShowCount = (int) ($statusCounts[ReservationStatus::NO_SHOW->value] ?? 0);

        return ReservationResource::collection($reservations)->additional([
            'summary' => [
                'total' => $pendingCount + $confirmedCount + $checkedInCount + $checkedOutCount + $cancelledCount + $noShowCount,
                'pending' => $pendingCount,
                'confirmed' => $confirmedCount,
                'checked_in' => $checkedInCount,
                'checked_out' => $checkedOutCount,
                'cancelled' => $cancelledCount,
                'no_show' => $noShowCount,
            ],
        ]);
    }

    public function store(StoreReservationRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $expandedRooms = $this->expandRoomLines($validated['rooms']);

        $reservation = DB::transaction(function () use ($validated, $expandedRooms, $request): Reservation {
            $checkInDate = $validated['check_in_date'];
            $checkOutDate = $validated['check_out_date'];
            $guestsCount = (int) $validated['guests_count'];

            $locked = $this->availabilityService->lockAndValidateBooking(
                checkInDate: $checkInDate,
                checkOutDate: $checkOutDate,
                requestedRooms: $expandedRooms,
                guestsCount: $guestsCount,
            );

            $nights = $locked['nights'];
            $roomTypes = $locked['room_types'];

            $reservationCode = $this->generateNextReservationCode((int) substr($checkInDate, 0, 4));

            $created = Reservation::query()->create([
                'reservation_code' => $reservationCode,
                'primary_guest_id' => (int) $validated['primary_guest_id'],
                'check_in_date' => $checkInDate,
                'check_out_date' => $checkOutDate,
                'guests_count' => $guestsCount,
                'status' => $validated['status'] ?? ReservationStatus::CONFIRMED->value,
                'payment_status' => PaymentStatus::UNPAID->value,
                'preferred_payment_method' => $validated['preferred_payment_method'] ?? null,
                'total_amount' => 0.00,
                'special_requests' => $validated['special_requests'] ?? null,
                'created_by' => $request->user()?->id,
            ]);

            $totalAmount = 0.0;
            foreach ($expandedRooms as $line) {
                $roomType = $roomTypes->get((int) $line['room_type_id']);
                $ratePerNight = round((float) $roomType->base_price, 2);
                $subtotal = round($ratePerNight * $nights, 2);
                $totalAmount = round($totalAmount + $subtotal, 2);

                ReservationRoom::query()->create([
                    'reservation_id' => $created->id,
                    'room_type_id' => (int) $line['room_type_id'],
                    'room_id' => isset($line['room_id']) && $line['room_id'] !== null ? (int) $line['room_id'] : null,
                    'rate_per_night' => $ratePerNight,
                    'subtotal' => $subtotal,
                    'status' => ReservationRoomStatus::RESERVED->value,
                ]);
            }

            $created->forceFill(['total_amount' => $totalAmount])->save();

            $this->syncReservationGuests(
                $created,
                (int) $validated['primary_guest_id'],
                $validated['guest_ids'] ?? []
            );

            ActivityLog::query()->create([
                'subject_type' => Reservation::class,
                'subject_id' => $created->id,
                'event' => 'created',
                'description' => "Reservation {$created->reservation_code} created ({$nights} night(s), ".count($expandedRooms).' room(s)).',
                'properties' => [
                    'reservation_code' => $created->reservation_code,
                    'primary_guest_id' => $created->primary_guest_id,
                    'check_in_date' => $checkInDate,
                    'check_out_date' => $checkOutDate,
                    'rooms_count' => count($expandedRooms),
                    'total_amount' => $totalAmount,
                ],
                'causer_id' => $request->user()?->id,
            ]);

            return $created;
        });

        $reservation->refresh()->load([
            'primaryGuest',
            'guests',
            'reservationRooms.roomType',
            'reservationRooms.room',
        ]);

        return response()->json([
            'message' => 'Reservation created successfully.',
            'data' => new ReservationResource($reservation),
        ], Response::HTTP_CREATED);
    }

    public function show(Reservation $reservation): JsonResponse
    {
        $reservation->load([
            'primaryGuest',
            'guests',
            'reservationRooms.roomType',
            'reservationRooms.room',
        ]);

        return response()->json([
            'data' => new ReservationResource($reservation),
        ]);
    }

    public function update(UpdateReservationRequest $request, Reservation $reservation): JsonResponse
    {
        if (in_array($reservation->status, [
            ReservationStatus::CANCELLED,
            ReservationStatus::CHECKED_OUT,
            ReservationStatus::NO_SHOW,
        ], true)) {
            return response()->json([
                'message' => "Cannot modify a reservation with status '{$reservation->status->value}'.",
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $validated = $request->validated();

        $updatedReservation = DB::transaction(function () use ($reservation, $validated, $request): Reservation {
            /** @var Reservation $lockedReservation */
            $lockedReservation = Reservation::query()
                ->whereKey($reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($lockedReservation->status, [
                ReservationStatus::CANCELLED,
                ReservationStatus::CHECKED_OUT,
                ReservationStatus::NO_SHOW,
            ], true)) {
                throw ValidationException::withMessages([
                    'reservation' => ["Cannot modify a reservation with status '{$lockedReservation->status->value}'."],
                ]);
            }

            if ($lockedReservation->status === ReservationStatus::CHECKED_IN) {
                if (array_key_exists('status', $validated) && $validated['status'] !== ReservationStatus::CHECKED_IN->value) {
                    throw ValidationException::withMessages([
                        'status' => ['Cannot change the status of a checked-in reservation through reservation update. Process check-out instead.'],
                    ]);
                }

                if (
                    array_key_exists('check_in_date', $validated)
                    && $validated['check_in_date'] !== $lockedReservation->check_in_date->toDateString()
                ) {
                    throw ValidationException::withMessages([
                        'check_in_date' => ['Cannot modify check-in date after the reservation has already checked in.'],
                    ]);
                }
            }

            $lockedReservation->load('reservationRooms');

            $checkInDate = $validated['check_in_date'] ?? $lockedReservation->check_in_date->toDateString();
            $checkOutDate = $validated['check_out_date'] ?? $lockedReservation->check_out_date->toDateString();
            $guestsCount = array_key_exists('guests_count', $validated)
                ? (int) $validated['guests_count']
                : (int) $lockedReservation->guests_count;
            $primaryGuestId = array_key_exists('primary_guest_id', $validated)
                ? (int) $validated['primary_guest_id']
                : (int) $lockedReservation->primary_guest_id;

            $existingRoomTypeIds = $lockedReservation->reservationRooms
                ->pluck('room_type_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->all();

            $replacingRooms = array_key_exists('rooms', $validated);

            if ($replacingRooms) {
                $hasNonReservedRoom = $lockedReservation->reservationRooms
                    ->contains(static fn (ReservationRoom $rr): bool => $rr->status !== ReservationRoomStatus::RESERVED);

                if ($hasNonReservedRoom) {
                    throw ValidationException::withMessages([
                        'rooms' => ['Cannot replace rooms once any room in this reservation has checked in or checked out.'],
                    ]);
                }

                $expandedRooms = $this->expandRoomLines($validated['rooms']);
                $locked = $this->availabilityService->lockAndValidateBooking(
                    checkInDate: $checkInDate,
                    checkOutDate: $checkOutDate,
                    requestedRooms: $expandedRooms,
                    guestsCount: $guestsCount,
                    excludeReservationId: $lockedReservation->id,
                    allowedInactiveRoomTypeIds: $existingRoomTypeIds,
                );

                $nights = $locked['nights'];
                $roomTypes = $locked['room_types'];

                // Preserve existing rate_per_night snapshots for lines matched by existing reservation_room id & same room type
                $existingSnapshotsById = $lockedReservation->reservationRooms
                    ->mapWithKeys(static fn (ReservationRoom $rr): array => [
                        $rr->id => [
                            'room_type_id' => (int) $rr->room_type_id,
                            'rate_per_night' => (float) $rr->rate_per_night,
                        ],
                    ])
                    ->all();

                $lockedReservation->reservationRooms()->delete();

                $totalAmount = 0.0;
                foreach ($expandedRooms as $line) {
                    $roomTypeId = (int) $line['room_type_id'];
                    $roomType = $roomTypes->get($roomTypeId);
                    $existingId = isset($line['id']) ? (int) $line['id'] : null;

                    if (
                        $existingId !== null
                        && array_key_exists($existingId, $existingSnapshotsById)
                        && $existingSnapshotsById[$existingId]['room_type_id'] === $roomTypeId
                    ) {
                        $ratePerNight = round($existingSnapshotsById[$existingId]['rate_per_night'], 2);
                    } else {
                        $ratePerNight = round((float) $roomType->base_price, 2);
                    }

                    $subtotal = round($ratePerNight * $nights, 2);
                    $totalAmount = round($totalAmount + $subtotal, 2);

                    ReservationRoom::query()->create([
                        'reservation_id' => $lockedReservation->id,
                        'room_type_id' => (int) $line['room_type_id'],
                        'room_id' => isset($line['room_id']) && $line['room_id'] !== null ? (int) $line['room_id'] : null,
                        'rate_per_night' => $ratePerNight,
                        'subtotal' => $subtotal,
                        'status' => ReservationRoomStatus::RESERVED->value,
                    ]);
                }
            } else {
                // Revalidate existing rooms against any date or guest-count changes while preserving rate snapshots
                $currentRoomLines = $lockedReservation->reservationRooms
                    ->filter(static fn (ReservationRoom $rr): bool => in_array($rr->status, [
                        ReservationRoomStatus::RESERVED,
                        ReservationRoomStatus::CHECKED_IN,
                    ], true))
                    ->map(static fn (ReservationRoom $rr): array => [
                        'room_type_id' => (int) $rr->room_type_id,
                        'room_id' => $rr->room_id !== null ? (int) $rr->room_id : null,
                    ])
                    ->values()
                    ->all();

                $locked = $this->availabilityService->lockAndValidateBooking(
                    checkInDate: $checkInDate,
                    checkOutDate: $checkOutDate,
                    requestedRooms: $currentRoomLines,
                    guestsCount: $guestsCount,
                    excludeReservationId: $lockedReservation->id,
                    allowedInactiveRoomTypeIds: $existingRoomTypeIds,
                );

                $nights = $locked['nights'];
                $totalAmount = 0.0;

                foreach ($lockedReservation->reservationRooms as $rr) {
                    if ($rr->status === ReservationRoomStatus::CANCELLED) {
                        continue;
                    }
                    $subtotal = round((float) $rr->rate_per_night * $nights, 2);
                    if ((float) $rr->subtotal !== $subtotal) {
                        $rr->forceFill(['subtotal' => $subtotal])->save();
                    }
                    $totalAmount = round($totalAmount + $subtotal, 2);
                }
            }

            $lockedReservation->fill([
                'primary_guest_id' => $primaryGuestId,
                'check_in_date' => $checkInDate,
                'check_out_date' => $checkOutDate,
                'guests_count' => $guestsCount,
                'status' => $validated['status'] ?? $lockedReservation->status->value,
                'preferred_payment_method' => array_key_exists('preferred_payment_method', $validated)
                    ? $validated['preferred_payment_method']
                    : $lockedReservation->preferred_payment_method?->value,
                'special_requests' => array_key_exists('special_requests', $validated)
                    ? $validated['special_requests']
                    : $lockedReservation->special_requests,
                'total_amount' => $totalAmount,
            ]);
            $dirtyKeys = array_keys($lockedReservation->getDirty());
            $lockedReservation->save();

            // Lock payment ledger rows in deterministic id order so concurrent payments cannot be clobbered
            $lockedPayments = Payment::query()
                ->where('reservation_id', $lockedReservation->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $this->paymentService->syncReservationPaymentStatus($lockedReservation, $lockedPayments);

            if (array_key_exists('guest_ids', $validated) || array_key_exists('primary_guest_id', $validated)) {
                $existingGuestIds = $lockedReservation->guests()->pluck('guests.id')->all();
                $targetGuestIds = array_key_exists('guest_ids', $validated)
                    ? $validated['guest_ids']
                    : $existingGuestIds;

                $this->syncReservationGuests($lockedReservation, $primaryGuestId, $targetGuestIds);
            }

            ActivityLog::query()->create([
                'subject_type' => Reservation::class,
                'subject_id' => $lockedReservation->id,
                'event' => 'updated',
                'description' => "Reservation {$lockedReservation->reservation_code} updated.",
                'properties' => [
                    'changed_fields' => $dirtyKeys,
                    'rooms_replaced' => $replacingRooms,
                    'total_amount' => $totalAmount,
                ],
                'causer_id' => $request->user()?->id,
            ]);

            return $lockedReservation;
        });

        $updatedReservation->refresh()->load([
            'primaryGuest',
            'guests',
            'reservationRooms.roomType',
            'reservationRooms.room',
        ]);

        return response()->json([
            'message' => 'Reservation updated successfully.',
            'data' => new ReservationResource($updatedReservation),
        ]);
    }

    public function cancel(CancelReservationRequest $request, Reservation $reservation): JsonResponse
    {
        if ($reservation->status === ReservationStatus::CANCELLED) {
            return response()->json([
                'message' => 'Reservation is already cancelled.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (in_array($reservation->status, [ReservationStatus::CHECKED_IN, ReservationStatus::CHECKED_OUT], true)) {
            return response()->json([
                'message' => "Cannot cancel a reservation that is already '{$reservation->status->value}'.",
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $reason = $request->validated()['cancellation_reason'] ?? null;

        $cancelledReservation = DB::transaction(function () use ($reservation, $reason, $request): Reservation {
            /** @var Reservation $lockedReservation */
            $lockedReservation = Reservation::query()
                ->whereKey($reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedReservation->status === ReservationStatus::CANCELLED) {
                throw ValidationException::withMessages([
                    'reservation' => ['Reservation is already cancelled.'],
                ]);
            }

            if (in_array($lockedReservation->status, [ReservationStatus::CHECKED_IN, ReservationStatus::CHECKED_OUT], true)) {
                throw ValidationException::withMessages([
                    'reservation' => ["Cannot cancel a reservation that is already '{$lockedReservation->status->value}'."],
                ]);
            }

            $previousStatus = $lockedReservation->status->value;

            $lockedReservation->forceFill([
                'status' => ReservationStatus::CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => $request->user()?->id,
                'cancellation_reason' => $reason,
            ])->save();

            $lockedReservation->reservationRooms()
                ->where('status', ReservationRoomStatus::RESERVED->value)
                ->update([
                    'status' => ReservationRoomStatus::CANCELLED->value,
                    'updated_at' => now(),
                ]);

            ActivityLog::query()->create([
                'subject_type' => Reservation::class,
                'subject_id' => $lockedReservation->id,
                'event' => 'cancelled',
                'description' => "Reservation {$lockedReservation->reservation_code} cancelled.",
                'properties' => [
                    'from_status' => $previousStatus,
                    'to_status' => ReservationStatus::CANCELLED->value,
                    'cancellation_reason' => $reason,
                ],
                'causer_id' => $request->user()?->id,
            ]);

            return $lockedReservation;
        });

        $cancelledReservation->refresh()->load([
            'primaryGuest',
            'guests',
            'reservationRooms.roomType',
            'reservationRooms.room',
        ]);

        return response()->json([
            'message' => 'Reservation cancelled successfully.',
            'data' => new ReservationResource($cancelledReservation),
        ]);
    }

    /**
     * Expand room lines that use the optional `quantity` shorthand into individual unit rows.
     *
     * @param  array<int, array<string, mixed>>  $roomLines
     * @return list<array{id?: int|null, room_type_id: int, room_id: int|null}>
     */
    private function expandRoomLines(array $roomLines): array
    {
        $expanded = [];

        foreach ($roomLines as $line) {
            $quantity = isset($line['quantity']) ? max(1, (int) $line['quantity']) : 1;
            for ($i = 0; $i < $quantity; $i++) {
                $expanded[] = [
                    'id' => isset($line['id']) ? (int) $line['id'] : null,
                    'room_type_id' => (int) $line['room_type_id'],
                    'room_id' => isset($line['room_id']) && $line['room_id'] !== null ? (int) $line['room_id'] : null,
                ];
            }
        }

        return $expanded;
    }

    /**
     * Sync registered guests on reservation_guests, always including primary_guest_id.
     *
     * @param  array<int, int|string>  $guestIds
     */
    private function syncReservationGuests(Reservation $reservation, int $primaryGuestId, array $guestIds): void
    {
        $allIds = collect($guestIds)
            ->map(static fn ($id): int => (int) $id)
            ->push($primaryGuestId)
            ->unique()
            ->values();

        $now = now();
        $syncPayload = [];
        foreach ($allIds as $guestId) {
            $syncPayload[$guestId] = ['created_at' => $now];
        }

        $reservation->guests()->sync($syncPayload);
    }

    private function generateNextReservationCode(int $year): string
    {
        $prefix = "RSV-{$year}-";
        $existingCodes = Reservation::query()
            ->where('reservation_code', 'like', "{$prefix}%")
            ->pluck('reservation_code');

        $max = 0;
        foreach ($existingCodes as $code) {
            if (preg_match('/^RSV-\d{4}-(\d+)$/', (string) $code, $matches) === 1) {
                $max = max($max, (int) $matches[1]);
            }
        }

        do {
            $max++;
            $candidate = sprintf('%s%04d', $prefix, $max);
        } while (Reservation::query()->where('reservation_code', $candidate)->exists());

        return $candidate;
    }
}
