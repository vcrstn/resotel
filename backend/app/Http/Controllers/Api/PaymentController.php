<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentTransactionType;
use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\RefundPaymentRequest;
use App\Http\Requests\Payments\StorePaymentRequest;
use App\Http\Requests\Payments\VoidPaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\PaymentService;
use App\Support\SqlLike;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'reservation_id' => ['sometimes', 'nullable', 'integer'],
            'guest_id' => ['sometimes', 'nullable', 'integer'],
            'transaction_type' => ['sometimes', 'nullable', 'string', 'max:50'],
            'method' => ['sometimes', 'nullable', 'string', 'max:50'],
            'status' => ['sometimes', 'nullable', 'string', 'max:50'],
            'paid_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'paid_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        $filteredQuery = Payment::query();
        $hasPaymentLevelFilters = false;

        if ($request->filled('reservation_id') && is_numeric($request->query('reservation_id'))) {
            $filteredQuery->where('reservation_id', (int) $request->query('reservation_id'));
        }

        if ($request->filled('guest_id') && is_numeric($request->query('guest_id'))) {
            $filteredQuery->where('guest_id', (int) $request->query('guest_id'));
        }

        if ($request->filled('transaction_type')) {
            $hasPaymentLevelFilters = true;
            $filteredQuery->where('transaction_type', strtolower(trim((string) $request->query('transaction_type'))));
        }

        if ($request->filled('method')) {
            $hasPaymentLevelFilters = true;
            $filteredQuery->where('method', strtolower(trim((string) $request->query('method'))));
        }

        if ($request->filled('status')) {
            $hasPaymentLevelFilters = true;
            $filteredQuery->where('status', strtolower(trim((string) $request->query('status'))));
        }

        if ($request->filled('paid_from')) {
            $hasPaymentLevelFilters = true;
            $filteredQuery->whereDate('paid_at', '>=', (string) $request->query('paid_from'));
        }

        if ($request->filled('paid_to')) {
            $hasPaymentLevelFilters = true;
            $filteredQuery->whereDate('paid_at', '<=', (string) $request->query('paid_to'));
        }

        if ($request->filled('search')) {
            $hasPaymentLevelFilters = true;
            $search = trim((string) $request->query('search'));
            $filteredQuery->where(static function ($q) use ($search): void {
                SqlLike::whereContains($q, 'payment_code', $search);
                SqlLike::orWhereContains($q, 'reference_number', $search);
                $q->orWhereHas('reservation', static function ($rq) use ($search): void {
                    SqlLike::whereContains($rq, 'reservation_code', $search);
                })
                    ->orWhereHas('guest', static function ($gq) use ($search): void {
                        SqlLike::whereContains($gq, 'first_name', $search);
                        SqlLike::orWhereContains($gq, 'last_name', $search);
                    });
            });
        }

        $summary = $this->buildLedgerSummary($request, $filteredQuery, $hasPaymentLevelFilters);

        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        $payments = (clone $filteredQuery)
            ->with(['reservation', 'guest', 'receivedBy', 'voidedBy'])
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return PaymentResource::collection($payments)->additional([
            'summary' => $summary,
        ]);
    }

    public function reservationPayments(Reservation $reservation): JsonResponse
    {
        $payments = $reservation->payments()
            ->with(['guest', 'receivedBy', 'voidedBy'])
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->get();

        $summary = $this->paymentService->getReservationSummary($reservation, $payments);

        return response()->json([
            'data' => PaymentResource::collection($payments),
            'summary' => $this->formatSummary($reservation, $summary),
        ]);
    }

    public function store(StorePaymentRequest $request, Reservation $reservation): JsonResponse
    {
        $result = $this->paymentService->recordPayment(
            reservation: $reservation,
            data: $request->validated(),
            actor: $request->user(),
        );

        $payment = $result['payment']->load(['reservation', 'guest', 'receivedBy']);
        $updatedReservation = $result['reservation'];

        return response()->json([
            'message' => 'Payment recorded successfully.',
            'data' => new PaymentResource($payment),
            'summary' => $this->formatSummary($updatedReservation, $result['summary']),
        ], Response::HTTP_CREATED);
    }

    public function show(Payment $payment): JsonResponse
    {
        $payment->load(['reservation', 'guest', 'receivedBy', 'voidedBy']);
        $reservationPayments = $payment->reservation->payments()->get();
        $remainingRefundableCents = $this->paymentService->getRemainingRefundableCentsForPayment(
            $payment,
            $reservationPayments
        );

        return response()->json([
            'data' => new PaymentResource($payment),
            'remaining_refundable_amount' => $this->paymentService->fromCents($remainingRefundableCents),
        ]);
    }

    public function refund(RefundPaymentRequest $request, Payment $payment): JsonResponse
    {
        $result = $this->paymentService->refundPayment(
            originalPayment: $payment,
            data: $request->validated(),
            actor: $request->user(),
        );

        $refund = $result['refund']->load(['reservation', 'guest', 'receivedBy']);
        $updatedReservation = $result['reservation'];

        return response()->json([
            'message' => 'Refund recorded successfully.',
            'data' => new PaymentResource($refund),
            'summary' => $this->formatSummary($updatedReservation, $result['summary']),
        ], Response::HTTP_CREATED);
    }

    public function void(VoidPaymentRequest $request, Payment $payment): JsonResponse
    {
        $result = $this->paymentService->voidPayment(
            payment: $payment,
            reason: $request->validated()['void_reason'],
            actor: $request->user(),
        );

        $voidedPayment = $result['payment']->load(['reservation', 'guest', 'receivedBy', 'voidedBy']);
        $updatedReservation = $result['reservation'];

        return response()->json([
            'message' => 'Payment voided successfully.',
            'data' => new PaymentResource($voidedPayment),
            'summary' => $this->formatSummary($updatedReservation, $result['summary']),
        ]);
    }

    /**
     * Compute aggregate summary metrics across the entire filtered payment set
     * and authoritative outstanding balance for the matching non-cancelled reservations.
     *
     * @param  Builder<Payment>  $filteredQuery
     * @return array<string, mixed>
     */
    private function buildLedgerSummary(
        Request $request,
        Builder $filteredQuery,
        bool $hasPaymentLevelFilters,
    ): array {
        $ledgerAgg = (clone $filteredQuery)
            ->toBase()
            ->selectRaw(
                'COUNT(*) as total_transactions, '
                .'ROUND(COALESCE(SUM(CASE WHEN status = ? AND transaction_type = ? THEN amount ELSE 0 END), 0), 2) as total_collected, '
                .'ROUND(COALESCE(SUM(CASE WHEN status = ? AND transaction_type = ? THEN amount ELSE 0 END), 0), 2) as total_refunded, '
                .'COALESCE(SUM(CASE WHEN method = ? THEN 1 ELSE 0 END), 0) as method_cash, '
                .'COALESCE(SUM(CASE WHEN method = ? THEN 1 ELSE 0 END), 0) as method_card, '
                .'COALESCE(SUM(CASE WHEN method = ? THEN 1 ELSE 0 END), 0) as method_online, '
                .'COALESCE(SUM(CASE WHEN transaction_type = ? THEN 1 ELSE 0 END), 0) as type_payment, '
                .'COALESCE(SUM(CASE WHEN transaction_type = ? THEN 1 ELSE 0 END), 0) as type_refund, '
                .'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as status_completed, '
                .'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as status_voided',
                [
                    PaymentRecordStatus::COMPLETED->value,
                    PaymentTransactionType::PAYMENT->value,
                    PaymentRecordStatus::COMPLETED->value,
                    PaymentTransactionType::REFUND->value,
                    PaymentMethod::CASH->value,
                    PaymentMethod::CARD->value,
                    PaymentMethod::ONLINE->value,
                    PaymentTransactionType::PAYMENT->value,
                    PaymentTransactionType::REFUND->value,
                    PaymentRecordStatus::COMPLETED->value,
                    PaymentRecordStatus::VOIDED->value,
                ]
            )
            ->first();

        $totalCollectedCents = $this->aggregateValueToCents($ledgerAgg->total_collected ?? null);
        $totalRefundedCents = $this->aggregateValueToCents($ledgerAgg->total_refunded ?? null);
        $netCollectedCents = $totalCollectedCents - $totalRefundedCents;

        $totalOutstandingCents = $this->calculateScopedOutstandingCents(
            $request,
            $filteredQuery,
            $hasPaymentLevelFilters
        );

        return [
            'total_transactions' => (int) ($ledgerAgg->total_transactions ?? 0),
            'total_collected' => $this->paymentService->fromCents($totalCollectedCents),
            'total_refunded' => $this->paymentService->fromCents($totalRefundedCents),
            'net_collected' => $this->paymentService->fromCents($netCollectedCents),
            'total_outstanding_balance' => $this->paymentService->fromCents($totalOutstandingCents),
            'by_method' => [
                PaymentMethod::CASH->value => (int) ($ledgerAgg->method_cash ?? 0),
                PaymentMethod::CARD->value => (int) ($ledgerAgg->method_card ?? 0),
                PaymentMethod::ONLINE->value => (int) ($ledgerAgg->method_online ?? 0),
            ],
            'by_transaction_type' => [
                PaymentTransactionType::PAYMENT->value => (int) ($ledgerAgg->type_payment ?? 0),
                PaymentTransactionType::REFUND->value => (int) ($ledgerAgg->type_refund ?? 0),
            ],
            'by_status' => [
                PaymentRecordStatus::COMPLETED->value => (int) ($ledgerAgg->status_completed ?? 0),
                PaymentRecordStatus::VOIDED->value => (int) ($ledgerAgg->status_voided ?? 0),
            ],
        ];
    }

    /**
     * Sum exact outstanding balances across non-cancelled reservations matching the active filter scope.
     * Uses each reservation's full completed ledger (consistent with PaymentService::getReservationSummary).
     *
     * @param  Builder<Payment>  $filteredQuery
     */
    private function calculateScopedOutstandingCents(
        Request $request,
        Builder $filteredQuery,
        bool $hasPaymentLevelFilters,
    ): int {
        $completedTotalsSubquery = DB::table('payments')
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
            ->groupBy('reservation_id');

        $effectivePaidSql = 'CASE '
            .'WHEN ROUND(COALESCE(pay_agg.total_paid, 0) - COALESCE(pay_agg.total_refunded, 0), 2) > 0 '
            .'THEN ROUND(COALESCE(pay_agg.total_paid, 0) - COALESCE(pay_agg.total_refunded, 0), 2) '
            .'ELSE 0 END';

        $outstandingSql = 'CASE '
            ."WHEN ROUND(reservations.total_amount - ({$effectivePaidSql}), 2) > 0 "
            ."THEN ROUND(reservations.total_amount - ({$effectivePaidSql}), 2) "
            .'ELSE 0 END';

        $reservationQuery = DB::table('reservations')
            ->leftJoinSub($completedTotalsSubquery, 'pay_agg', static function ($join): void {
                $join->on('pay_agg.reservation_id', '=', 'reservations.id');
            })
            ->where('reservations.status', '!=', ReservationStatus::CANCELLED->value);

        if ($request->filled('reservation_id') && is_numeric($request->query('reservation_id'))) {
            $reservationQuery->where('reservations.id', (int) $request->query('reservation_id'));
        }

        if ($request->filled('guest_id') && is_numeric($request->query('guest_id'))) {
            $guestId = (int) $request->query('guest_id');
            $reservationQuery->where(static function ($q) use ($guestId): void {
                $q->where('reservations.primary_guest_id', $guestId)
                    ->orWhereExists(static function ($sub) use ($guestId): void {
                        $sub->selectRaw('1')
                            ->from('payments')
                            ->whereColumn('payments.reservation_id', 'reservations.id')
                            ->where('payments.guest_id', $guestId);
                    });
            });
        }

        if ($hasPaymentLevelFilters) {
            $matchedReservationIdsSubquery = (clone $filteredQuery)
                ->toBase()
                ->select('reservation_id')
                ->distinct();

            $reservationQuery->whereIn('reservations.id', $matchedReservationIdsSubquery);
        }

        $row = $reservationQuery
            ->selectRaw("ROUND(COALESCE(SUM({$outstandingSql}), 0), 2) as total_outstanding")
            ->first();

        return $this->aggregateValueToCents($row->total_outstanding ?? null);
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

    /**
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    private function formatSummary(Reservation $reservation, array $summary): array
    {
        return [
            'reservation_id' => $reservation->id,
            'reservation_code' => $reservation->reservation_code,
            'payment_status' => $reservation->payment_status?->value,
            'payment_status_label' => $reservation->payment_status?->label(),
            'total_amount' => $summary['total_amount'],
            'total_paid' => $summary['total_paid'],
            'total_refunded' => $summary['total_refunded'],
            'net_paid' => $summary['net_paid'],
            'outstanding_balance' => $summary['outstanding_balance'],
        ];
    }
}
