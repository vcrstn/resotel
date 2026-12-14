<?php

namespace App\Http\Controllers\Api;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\FrontDesk\AssignRoomsRequest;
use App\Http\Requests\FrontDesk\CheckInRequest;
use App\Http\Requests\FrontDesk\CheckOutRequest;
use App\Http\Resources\HousekeepingTaskResource;
use App\Http\Resources\ReservationResource;
use App\Models\Reservation;
use App\Services\FrontDeskService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class FrontDeskController extends Controller
{
    public function __construct(
        private readonly FrontDeskService $frontDeskService,
    ) {}

    public function arrivals(Request $request): AnonymousResourceCollection
    {
        $date = $request->filled('date')
            ? trim((string) $request->query('date'))
            : now('Asia/Manila')->toDateString();

        $query = $this->baseQueueQuery($request)
            ->whereDate('check_in_date', $date);

        if ($request->filled('status')) {
            $query->where('status', strtolower(trim((string) $request->query('status'))));
        } else {
            $query->whereIn('status', [
                ReservationStatus::CONFIRMED->value,
                ReservationStatus::PENDING->value,
            ]);
        }

        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        $arrivals = $query
            ->orderBy('check_in_date')
            ->orderBy('id')
            ->paginate($perPage);

        return ReservationResource::collection($arrivals);
    }

    public function inHouse(Request $request): AnonymousResourceCollection
    {
        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        $inHouse = $this->baseQueueQuery($request)
            ->where('status', ReservationStatus::CHECKED_IN->value)
            ->orderBy('check_out_date')
            ->orderBy('id')
            ->paginate($perPage);

        return ReservationResource::collection($inHouse);
    }

    public function departures(Request $request): AnonymousResourceCollection
    {
        $date = $request->filled('date')
            ? trim((string) $request->query('date'))
            : now('Asia/Manila')->toDateString();

        $query = $this->baseQueueQuery($request)
            ->whereDate('check_out_date', $date);

        if ($request->filled('status')) {
            $query->where('status', strtolower(trim((string) $request->query('status'))));
        } else {
            $query->whereIn('status', [
                ReservationStatus::CHECKED_IN->value,
                ReservationStatus::CHECKED_OUT->value,
            ]);
        }

        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        $departures = $query
            ->orderBy('check_out_date')
            ->orderBy('id')
            ->paginate($perPage);

        return ReservationResource::collection($departures);
    }

    public function assignRooms(AssignRoomsRequest $request, Reservation $reservation): JsonResponse
    {
        $updated = $this->frontDeskService->assignRooms(
            reservation: $reservation,
            assignments: $request->validated()['assignments'],
            actor: $request->user(),
        );

        $this->loadReservationRelations($updated);

        return response()->json([
            'message' => 'Room(s) assigned successfully.',
            'data' => new ReservationResource($updated),
        ]);
    }

    public function checkIn(CheckInRequest $request, Reservation $reservation): JsonResponse
    {
        $checkedIn = $this->frontDeskService->checkIn(
            reservation: $reservation,
            roomAssignments: $request->validated()['room_assignments'] ?? [],
            actor: $request->user(),
        );

        $this->loadReservationRelations($checkedIn);

        return response()->json([
            'message' => 'Guest checked in successfully.',
            'data' => new ReservationResource($checkedIn),
        ]);
    }

    public function checkOut(CheckOutRequest $request, Reservation $reservation): JsonResponse
    {
        $result = $this->frontDeskService->checkOut(
            reservation: $reservation,
            data: $request->validated(),
            actor: $request->user(),
        );

        $checkedOut = $result['reservation'];
        $this->loadReservationRelations($checkedOut);

        $tasks = $result['housekeeping_tasks'];
        $tasks->load('room');

        $summary = $result['summary'];

        return response()->json([
            'message' => $result['unpaid_override']
                ? 'Guest checked out with authorized unpaid balance override.'
                : 'Guest checked out successfully.',
            'data' => new ReservationResource($checkedOut),
            'housekeeping_tasks' => HousekeepingTaskResource::collection($tasks),
            'unpaid_override' => $result['unpaid_override'],
            'summary' => [
                'reservation_id' => $checkedOut->id,
                'reservation_code' => $checkedOut->reservation_code,
                'payment_status' => $checkedOut->payment_status?->value,
                'payment_status_label' => $checkedOut->payment_status?->label(),
                'total_amount' => $summary['total_amount'],
                'total_paid' => $summary['total_paid'],
                'total_refunded' => $summary['total_refunded'],
                'net_paid' => $summary['net_paid'],
                'outstanding_balance' => $summary['outstanding_balance'],
            ],
        ]);
    }

    /**
     * @return Builder<Reservation>
     */
    private function baseQueueQuery(Request $request): Builder
    {
        $query = Reservation::query()->with([
            'primaryGuest',
            'guests',
            'reservationRooms.roomType',
            'reservationRooms.room',
            'reservationRooms.checkedInBy',
            'reservationRooms.checkedOutBy',
        ]);

        if ($request->filled('search')) {
            $search = '%'.trim((string) $request->query('search')).'%';
            $query->where(static function ($q) use ($search): void {
                $q->where('reservation_code', 'like', $search)
                    ->orWhereHas('primaryGuest', static function ($gq) use ($search): void {
                        $gq->where('first_name', 'like', $search)
                            ->orWhere('last_name', 'like', $search)
                            ->orWhere('email', 'like', $search)
                            ->orWhere('phone', 'like', $search);
                    })
                    ->orWhereHas('reservationRooms.room', static function ($rq) use ($search): void {
                        $rq->where('room_number', 'like', $search);
                    });
            });
        }

        return $query;
    }

    private function loadReservationRelations(Reservation $reservation): void
    {
        $reservation->refresh()->load([
            'primaryGuest',
            'guests',
            'reservationRooms.roomType',
            'reservationRooms.room',
            'reservationRooms.checkedInBy',
            'reservationRooms.checkedOutBy',
        ]);
    }
}
