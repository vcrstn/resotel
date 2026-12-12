<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\RefundPaymentRequest;
use App\Http\Requests\Payments\StorePaymentRequest;
use App\Http\Requests\Payments\VoidPaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Payment::query()->with(['reservation', 'guest', 'receivedBy', 'voidedBy']);

        if ($request->filled('reservation_id') && is_numeric($request->query('reservation_id'))) {
            $query->where('reservation_id', (int) $request->query('reservation_id'));
        }

        if ($request->filled('guest_id') && is_numeric($request->query('guest_id'))) {
            $query->where('guest_id', (int) $request->query('guest_id'));
        }

        if ($request->filled('transaction_type')) {
            $query->where('transaction_type', strtolower(trim((string) $request->query('transaction_type'))));
        }

        if ($request->filled('method')) {
            $query->where('method', strtolower(trim((string) $request->query('method'))));
        }

        if ($request->filled('status')) {
            $query->where('status', strtolower(trim((string) $request->query('status'))));
        }

        if ($request->filled('paid_from')) {
            $query->whereDate('paid_at', '>=', (string) $request->query('paid_from'));
        }

        if ($request->filled('paid_to')) {
            $query->whereDate('paid_at', '<=', (string) $request->query('paid_to'));
        }

        if ($request->filled('search')) {
            $search = '%'.trim((string) $request->query('search')).'%';
            $query->where(static function ($q) use ($search): void {
                $q->where('payment_code', 'like', $search)
                    ->orWhere('reference_number', 'like', $search)
                    ->orWhereHas('reservation', static function ($rq) use ($search): void {
                        $rq->where('reservation_code', 'like', $search);
                    })
                    ->orWhereHas('guest', static function ($gq) use ($search): void {
                        $gq->where('first_name', 'like', $search)
                            ->orWhere('last_name', 'like', $search);
                    });
            });
        }

        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        $payments = $query
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return PaymentResource::collection($payments);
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
