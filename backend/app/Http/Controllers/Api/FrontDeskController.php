<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentTransactionType;
use App\Enums\ReservationRoomStatus;
use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\FrontDesk\AssignRoomsRequest;
use App\Http\Requests\FrontDesk\CheckInRequest;
use App\Http\Requests\FrontDesk\CheckOutRequest;
use App\Http\Resources\HousekeepingTaskResource;
use App\Http\Resources\ReservationResource;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\FrontDeskService;
use App\Services\PaymentService;
use App\Support\SqlLike;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as BaseQueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FrontDeskController extends Controller
{
    public function __construct(
        private readonly FrontDeskService $frontDeskService,
        private readonly PaymentService $paymentService,
    ) {}

    public function arrivals(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', 'nullable', 'string', 'max:50'],
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        $date = $request->filled('date')
            ? trim((string) $request->query('date'))
            : now('Asia/Manila')->toDateString();

        $filteredQuery = $this->filteredQueueQuery($request)
            ->whereDate('reservations.check_in_date', $date);

        if ($request->filled('status')) {
            $filteredQuery->where('reservations.status', strtolower(trim((string) $request->query('status'))));
        } else {
            $filteredQuery->whereIn('reservations.status', [
                ReservationStatus::CONFIRMED->value,
                ReservationStatus::PENDING->value,
            ]);
        }

        $cancelledRoomStatus = ReservationRoomStatus::CANCELLED->value;
        $agg = (clone $filteredQuery)
            ->toBase()
            ->selectRaw(
                'COUNT(*) as total, '
                .'COALESCE(SUM(CASE WHEN reservations.status = ? THEN 1 ELSE 0 END), 0) as confirmed_count, '
                .'COALESCE(SUM(CASE WHEN reservations.status = ? THEN 1 ELSE 0 END), 0) as pending_count, '
                .'COALESCE(SUM(CASE WHEN reservations.status = ? '
                .'AND EXISTS (SELECT 1 FROM reservation_rooms rr WHERE rr.reservation_id = reservations.id AND rr.status != ?) '
                .'AND NOT EXISTS (SELECT 1 FROM reservation_rooms rr WHERE rr.reservation_id = reservations.id AND rr.status != ? AND rr.room_id IS NULL) '
                .'THEN 1 ELSE 0 END), 0) as ready_with_rooms_count',
                [
                    ReservationStatus::CONFIRMED->value,
                    ReservationStatus::PENDING->value,
                    ReservationStatus::CONFIRMED->value,
                    $cancelledRoomStatus,
                    $cancelledRoomStatus,
                ]
            )
            ->first();

        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        $arrivals = $this->withQueueRelations(clone $filteredQuery)
            ->orderBy('reservations.check_in_date')
            ->orderBy('reservations.id')
            ->paginate($perPage);

        return ReservationResource::collection($arrivals)->additional([
            'summary' => [
                'date' => $date,
                'total' => (int) ($agg->total ?? 0),
                'confirmed' => (int) ($agg->confirmed_count ?? 0),
                'pending' => (int) ($agg->pending_count ?? 0),
                'ready_with_rooms' => (int) ($agg->ready_with_rooms_count ?? 0),
            ],
        ]);
    }

    public function inHouse(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        $todayManila = now('Asia/Manila')->toDateString();

        $filteredQuery = $this->filteredQueueQuery($request)
            ->where('reservations.status', ReservationStatus::CHECKED_IN->value);

        $outstandingSql = $this->outstandingBalanceSqlExpression();

        $agg = (clone $filteredQuery)
            ->toBase()
            ->leftJoinSub($this->completedPaymentTotalsSubquery($filteredQuery), 'pay_agg', static function ($join): void {
                $join->on('pay_agg.reservation_id', '=', 'reservations.id');
            })
            ->selectRaw(
                'COUNT(*) as total, '
                .'COALESCE(SUM(CASE WHEN DATE(reservations.check_out_date) = ? THEN 1 ELSE 0 END), 0) as due_out_today, '
                .'COALESCE(SUM(CASE WHEN DATE(reservations.check_out_date) < ? THEN 1 ELSE 0 END), 0) as overdue, '
                ."COALESCE(SUM(CASE WHEN ({$outstandingSql}) > 0 THEN 1 ELSE 0 END), 0) as with_balance, "
                ."COALESCE(SUM(CASE WHEN ({$outstandingSql}) <= 0 THEN 1 ELSE 0 END), 0) as settled, "
                ."ROUND(COALESCE(SUM({$outstandingSql}), 0), 2) as total_outstanding_balance",
                [
                    $todayManila,
                    $todayManila,
                ]
            )
            ->first();

        $totalOutstandingCents = $this->aggregateValueToCents($agg->total_outstanding_balance ?? null);

        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        $inHouse = $this->withQueueRelations(clone $filteredQuery)
            ->orderBy('reservations.check_out_date')
            ->orderBy('reservations.id')
            ->paginate($perPage);

        $this->attachPaymentBalances($inHouse->getCollection());

        return ReservationResource::collection($inHouse)->additional([
            'summary' => [
                'total' => (int) ($agg->total ?? 0),
                'due_out_today' => (int) ($agg->due_out_today ?? 0),
                'overdue' => (int) ($agg->overdue ?? 0),
                'with_balance' => (int) ($agg->with_balance ?? 0),
                'settled' => (int) ($agg->settled ?? 0),
                'total_outstanding_balance' => $this->paymentService->fromCents($totalOutstandingCents),
            ],
        ]);
    }

    public function departures(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', 'nullable', 'string', 'max:50'],
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        $date = $request->filled('date')
            ? trim((string) $request->query('date'))
            : now('Asia/Manila')->toDateString();

        $filteredQuery = $this->filteredQueueQuery($request)
            ->whereDate('reservations.check_out_date', $date);

        if ($request->filled('status')) {
            $filteredQuery->where('reservations.status', strtolower(trim((string) $request->query('status'))));
        } else {
            $filteredQuery->whereIn('reservations.status', [
                ReservationStatus::CHECKED_IN->value,
                ReservationStatus::CHECKED_OUT->value,
            ]);
        }

        $outstandingSql = $this->outstandingBalanceSqlExpression();

        $agg = (clone $filteredQuery)
            ->toBase()
            ->leftJoinSub($this->completedPaymentTotalsSubquery($filteredQuery), 'pay_agg', static function ($join): void {
                $join->on('pay_agg.reservation_id', '=', 'reservations.id');
            })
            ->selectRaw(
                'COUNT(*) as total, '
                .'COALESCE(SUM(CASE WHEN reservations.status = ? THEN 1 ELSE 0 END), 0) as checked_in_count, '
                .'COALESCE(SUM(CASE WHEN reservations.status = ? THEN 1 ELSE 0 END), 0) as checked_out_count, '
                ."COALESCE(SUM(CASE WHEN ({$outstandingSql}) > 0 THEN 1 ELSE 0 END), 0) as with_balance, "
                ."COALESCE(SUM(CASE WHEN ({$outstandingSql}) <= 0 THEN 1 ELSE 0 END), 0) as settled, "
                ."ROUND(COALESCE(SUM({$outstandingSql}), 0), 2) as total_outstanding_balance",
                [
                    ReservationStatus::CHECKED_IN->value,
                    ReservationStatus::CHECKED_OUT->value,
                ]
            )
            ->first();

        $totalOutstandingCents = $this->aggregateValueToCents($agg->total_outstanding_balance ?? null);

        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        $departures = $this->withQueueRelations(clone $filteredQuery)
            ->orderBy('reservations.check_out_date')
            ->orderBy('reservations.id')
            ->paginate($perPage);

        $this->attachPaymentBalances($departures->getCollection());

        return ReservationResource::collection($departures)->additional([
            'summary' => [
                'date' => $date,
                'total' => (int) ($agg->total ?? 0),
                'checked_in' => (int) ($agg->checked_in_count ?? 0),
                'checked_out' => (int) ($agg->checked_out_count ?? 0),
                'with_balance' => (int) ($agg->with_balance ?? 0),
                'settled' => (int) ($agg->settled ?? 0),
                'total_outstanding_balance' => $this->paymentService->fromCents($totalOutstandingCents),
            ],
        ]);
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
    private function filteredQueueQuery(Request $request): Builder
    {
        $query = Reservation::query();

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(static function ($q) use ($search): void {
                SqlLike::whereContains($q, 'reservations.reservation_code', $search);
                $q->orWhereHas('primaryGuest', static function ($gq) use ($search): void {
                    SqlLike::whereContains($gq, 'first_name', $search);
                    SqlLike::orWhereContains($gq, 'last_name', $search);
                    SqlLike::orWhereContains($gq, 'email', $search);
                    SqlLike::orWhereContains($gq, 'phone', $search);
                })
                    ->orWhereHas('reservationRooms.room', static function ($rq) use ($search): void {
                        SqlLike::whereContains($rq, 'room_number', $search);
                    });
            });
        }

        return $query;
    }

    /**
     * @param  Builder<Reservation>  $query
     * @return Builder<Reservation>
     */
    private function withQueueRelations(Builder $query): Builder
    {
        return $query->with([
            'primaryGuest',
            'guests',
            'reservationRooms.roomType',
            'reservationRooms.room',
            'reservationRooms.checkedInBy',
            'reservationRooms.checkedOutBy',
        ]);
    }

    /**
     * @param  Builder<Reservation>|null  $scopedReservations
     */
    private function completedPaymentTotalsSubquery(?Builder $scopedReservations = null): BaseQueryBuilder
    {
        $query = DB::table('payments')
            ->where('status', PaymentRecordStatus::COMPLETED->value);

        if ($scopedReservations !== null) {
            $query->whereIn(
                'reservation_id',
                (clone $scopedReservations)->toBase()->select('reservations.id')
            );
        }

        return $query
            ->selectRaw(
                'reservation_id, '
                .'ROUND(COALESCE(SUM(CASE WHEN transaction_type = ? THEN amount ELSE 0 END), 0), 2) as total_paid, '
                .'ROUND(COALESCE(SUM(CASE WHEN transaction_type = ? THEN amount ELSE 0 END), 0), 2) as total_refunded',
                [
                    PaymentTransactionType::PAYMENT->value,
                    PaymentTransactionType::REFUND->value,
                ]
            )
            ->groupBy('reservation_id');
    }

    private function outstandingBalanceSqlExpression(): string
    {
        $effectivePaidSql = 'CASE '
            .'WHEN ROUND(COALESCE(pay_agg.total_paid, 0) - COALESCE(pay_agg.total_refunded, 0), 2) > 0 '
            .'THEN ROUND(COALESCE(pay_agg.total_paid, 0) - COALESCE(pay_agg.total_refunded, 0), 2) '
            .'ELSE 0 END';

        return 'CASE '
            ."WHEN ROUND(reservations.total_amount - ({$effectivePaidSql}), 2) > 0 "
            ."THEN ROUND(reservations.total_amount - ({$effectivePaidSql}), 2) "
            .'ELSE 0 END';
    }

    /**
     * Attach authoritative centavo-accurate net_paid and outstanding_balance attributes
     * to a page of reservations using a single grouped aggregate query (zero N+1).
     *
     * @param  Collection<int, Reservation>  $reservations
     */
    private function attachPaymentBalances(Collection $reservations): void
    {
        if ($reservations->isEmpty()) {
            return;
        }

        $reservationIds = $reservations->pluck('id')->all();

        $aggByReservation = Payment::query()
            ->whereIn('reservation_id', $reservationIds)
            ->where('status', PaymentRecordStatus::COMPLETED->value)
            ->selectRaw(
                'reservation_id, '
                .'ROUND(COALESCE(SUM(CASE WHEN transaction_type = ? THEN amount ELSE 0 END), 0), 2) as total_paid, '
                .'ROUND(COALESCE(SUM(CASE WHEN transaction_type = ? THEN amount ELSE 0 END), 0), 2) as total_refunded',
                [
                    PaymentTransactionType::PAYMENT->value,
                    PaymentTransactionType::REFUND->value,
                ]
            )
            ->groupBy('reservation_id')
            ->toBase()
            ->get()
            ->keyBy('reservation_id');

        foreach ($reservations as $reservation) {
            $totalAmountCents = $this->paymentService->toCents((string) $reservation->total_amount);
            $agg = $aggByReservation->get($reservation->id);

            $totalPaidCents = $agg ? $this->aggregateValueToCents($agg->total_paid ?? null) : 0;
            $totalRefundedCents = $agg ? $this->aggregateValueToCents($agg->total_refunded ?? null) : 0;

            $netPaidCents = $totalPaidCents - $totalRefundedCents;
            $outstandingCents = max(0, $totalAmountCents - max(0, $netPaidCents));

            $reservation->setAttribute('net_paid', $this->paymentService->fromCents($netPaidCents));
            $reservation->setAttribute('outstanding_balance', $this->paymentService->fromCents($outstandingCents));
        }
    }

    /**
     * Convert a SQL aggregate monetary value to integer centavos, passing exact
     * decimal strings directly to PaymentService::toCents() to avoid float drift.
     */
    private function aggregateValueToCents(mixed $value): int
    {
        if ($value === null) {
            return 0;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return 0;
            }
            if (preg_match('/^-?\d+(?:\.\d+)?$/', $trimmed) === 1) {
                return $this->paymentService->toCents($trimmed);
            }
        }

        return $this->paymentService->toCents(number_format((float) $value, 2, '.', ''));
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
