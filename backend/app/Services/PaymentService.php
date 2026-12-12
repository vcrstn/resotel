<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTransactionType;
use App\Enums\ReservationStatus;
use App\Models\ActivityLog;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PaymentService
{
    /**
     * Convert a decimal currency amount into exact integer minor units (centavos)
     * to avoid floating-point drift in financial calculations.
     */
    public function toCents(float|int|string $amount): int
    {
        $normalized = trim((string) $amount);

        if (preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $normalized, $matches) === 1) {
            $sign = $matches[1] === '-' ? -1 : 1;
            $whole = (int) $matches[2];
            $frac = substr(str_pad($matches[3] ?? '', 2, '0'), 0, 2);

            return $sign * (($whole * 100) + (int) $frac);
        }

        return (int) round((float) $amount * 100);
    }

    public function fromCents(int $cents): float
    {
        return round($cents / 100, 2);
    }

    /**
     * Format minor units as a fixed 2-decimal string for DECIMAL(12,2) storage.
     */
    public function formatDecimal(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /**
     * Compute a reservation's financial summary strictly from completed ledger rows.
     *
     * @param  Collection<int, Payment>|null  $payments
     * @return array{
     *     total_amount: float,
     *     total_paid: float,
     *     total_refunded: float,
     *     net_paid: float,
     *     outstanding_balance: float,
     *     derived_payment_status: PaymentStatus,
     *     total_amount_cents: int,
     *     total_paid_cents: int,
     *     total_refunded_cents: int,
     *     net_paid_cents: int,
     *     outstanding_balance_cents: int
     * }
     */
    public function getReservationSummary(Reservation $reservation, ?Collection $payments = null): array
    {
        $ledger = $payments ?? $reservation->payments()->get();

        $totalAmountCents = $this->toCents((string) $reservation->total_amount);
        $totalPaidCents = 0;
        $totalRefundedCents = 0;

        foreach ($ledger as $entry) {
            if ($entry->status !== PaymentRecordStatus::COMPLETED) {
                continue;
            }

            $entryCents = $this->toCents((string) $entry->amount);
            if ($entry->transaction_type === PaymentTransactionType::PAYMENT) {
                $totalPaidCents += $entryCents;
            } elseif ($entry->transaction_type === PaymentTransactionType::REFUND) {
                $totalRefundedCents += $entryCents;
            }
        }

        $netPaidCents = $totalPaidCents - $totalRefundedCents;
        $outstandingCents = max(0, $totalAmountCents - max(0, $netPaidCents));

        $derivedStatus = $this->derivePaymentStatus($totalAmountCents, $netPaidCents, $totalRefundedCents);

        return [
            'total_amount' => $this->fromCents($totalAmountCents),
            'total_paid' => $this->fromCents($totalPaidCents),
            'total_refunded' => $this->fromCents($totalRefundedCents),
            'net_paid' => $this->fromCents($netPaidCents),
            'outstanding_balance' => $this->fromCents($outstandingCents),
            'derived_payment_status' => $derivedStatus,
            'total_amount_cents' => $totalAmountCents,
            'total_paid_cents' => $totalPaidCents,
            'total_refunded_cents' => $totalRefundedCents,
            'net_paid_cents' => $netPaidCents,
            'outstanding_balance_cents' => $outstandingCents,
        ];
    }

    /**
     * Derive reservation payment status strictly matching PaymentStatus enum & MySQL CHECK constraint.
     */
    public function derivePaymentStatus(int $totalAmountCents, int $netPaidCents, int $totalRefundedCents): PaymentStatus
    {
        if ($netPaidCents <= 0) {
            return $totalRefundedCents > 0
                ? PaymentStatus::REFUNDED
                : PaymentStatus::UNPAID;
        }

        if ($netPaidCents >= $totalAmountCents) {
            return PaymentStatus::PAID;
        }

        return PaymentStatus::PARTIAL;
    }

    /**
     * Record a full or partial payment against a reservation inside a locked transaction.
     *
     * @param  array{
     *     amount: float|int|string,
     *     method: string,
     *     guest_id?: int|null,
     *     reference_number?: string|null,
     *     paid_at?: string|null,
     *     notes?: string|null
     * }  $data
     * @return array{payment: Payment, reservation: Reservation, summary: array<string, mixed>}
     *
     * @throws ValidationException
     */
    public function recordPayment(Reservation $reservation, array $data, User $actor): array
    {
        return DB::transaction(function () use ($reservation, $data, $actor): array {
            /** @var Reservation $lockedReservation */
            $lockedReservation = Reservation::query()
                ->whereKey($reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedReservation->status === ReservationStatus::CANCELLED) {
                throw ValidationException::withMessages([
                    'reservation' => ['Cannot record a payment for a cancelled reservation.'],
                ]);
            }

            $lockedPayments = Payment::query()
                ->where('reservation_id', $lockedReservation->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $summaryBefore = $this->getReservationSummary($lockedReservation, $lockedPayments);
            $amountCents = $this->toCents($data['amount']);

            if ($amountCents <= 0) {
                throw ValidationException::withMessages([
                    'amount' => ['Payment amount must be greater than zero.'],
                ]);
            }

            if ($summaryBefore['outstanding_balance_cents'] <= 0) {
                throw ValidationException::withMessages([
                    'amount' => ['This reservation is already fully paid.'],
                ]);
            }

            if ($amountCents > $summaryBefore['outstanding_balance_cents']) {
                $formattedBalance = number_format($summaryBefore['outstanding_balance'], 2);
                throw ValidationException::withMessages([
                    'amount' => ["Payment amount cannot exceed the outstanding balance ({$formattedBalance})."],
                ]);
            }

            $method = PaymentMethod::from($data['method']);
            $referenceNumber = isset($data['reference_number']) && trim((string) $data['reference_number']) !== ''
                ? trim((string) $data['reference_number'])
                : null;

            if ($method !== PaymentMethod::CASH && $referenceNumber === null) {
                throw ValidationException::withMessages([
                    'reference_number' => ["Reference number is required for {$method->label()} payments."],
                ]);
            }

            $payment = $this->createPaymentWithUniqueCode('PAY', [
                'reservation_id' => $lockedReservation->id,
                'guest_id' => $data['guest_id'] ?? $lockedReservation->primary_guest_id,
                'transaction_type' => PaymentTransactionType::PAYMENT,
                'method' => $method,
                'amount' => $this->formatDecimal($amountCents),
                'status' => PaymentRecordStatus::COMPLETED,
                'reference_number' => $referenceNumber,
                'paid_at' => $data['paid_at'] ?? now(),
                'notes' => $data['notes'] ?? null,
                'received_by' => $actor->id,
            ]);

            $lockedPayments->push($payment);
            $summaryAfter = $this->syncReservationPaymentStatus($lockedReservation, $lockedPayments);

            ActivityLog::query()->create([
                'subject_type' => Payment::class,
                'subject_id' => $payment->id,
                'event' => 'created',
                'description' => "Payment {$payment->payment_code} recorded ({$payment->amount} via {$method->label()}) for {$lockedReservation->reservation_code}.",
                'properties' => [
                    'payment_code' => $payment->payment_code,
                    'reservation_id' => $lockedReservation->id,
                    'amount' => (string) $payment->amount,
                    'method' => $method->value,
                    'reference_number' => $referenceNumber,
                    'payment_status_after' => $summaryAfter['derived_payment_status']->value,
                    'outstanding_balance_after' => $summaryAfter['outstanding_balance'],
                ],
                'causer_id' => $actor->id,
            ]);

            ActivityLog::query()->create([
                'subject_type' => Reservation::class,
                'subject_id' => $lockedReservation->id,
                'event' => 'payment_recorded',
                'description' => "Payment {$payment->payment_code} ({$payment->amount} via {$method->label()}) recorded; status is {$summaryAfter['derived_payment_status']->value}.",
                'properties' => [
                    'payment_id' => $payment->id,
                    'payment_code' => $payment->payment_code,
                    'amount' => (string) $payment->amount,
                    'payment_status' => $summaryAfter['derived_payment_status']->value,
                ],
                'causer_id' => $actor->id,
            ]);

            return [
                'payment' => $payment,
                'reservation' => $lockedReservation,
                'summary' => $summaryAfter,
            ];
        });
    }

    /**
     * Issue a full or partial refund against an existing completed payment inside a locked transaction.
     *
     * @param  array{
     *     amount: float|int|string,
     *     reason: string,
     *     method?: string|null,
     *     reference_number?: string|null,
     *     paid_at?: string|null
     * }  $data
     * @return array{refund: Payment, original_payment: Payment, reservation: Reservation, summary: array<string, mixed>}
     *
     * @throws ValidationException
     */
    public function refundPayment(Payment $originalPayment, array $data, User $actor): array
    {
        return DB::transaction(function () use ($originalPayment, $data, $actor): array {
            /** @var Reservation $lockedReservation */
            $lockedReservation = Reservation::query()
                ->whereKey($originalPayment->reservation_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedPayments = Payment::query()
                ->where('reservation_id', $lockedReservation->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            /** @var Payment $lockedOriginal */
            $lockedOriginal = $lockedPayments->firstWhere('id', $originalPayment->id)
                ?? Payment::query()->whereKey($originalPayment->id)->lockForUpdate()->firstOrFail();

            if ($lockedOriginal->transaction_type !== PaymentTransactionType::PAYMENT) {
                throw ValidationException::withMessages([
                    'payment' => ['Refunds can only be issued against original payment transactions, not refund records.'],
                ]);
            }

            if ($lockedOriginal->status !== PaymentRecordStatus::COMPLETED) {
                throw ValidationException::withMessages([
                    'payment' => ["Cannot refund a payment with status '{$lockedOriginal->status->value}'."],
                ]);
            }

            $refundAmountCents = $this->toCents($data['amount']);
            if ($refundAmountCents <= 0) {
                throw ValidationException::withMessages([
                    'amount' => ['Refund amount must be greater than zero.'],
                ]);
            }

            $summaryBefore = $this->getReservationSummary($lockedReservation, $lockedPayments);
            $paymentRemainingCents = $this->getRemainingRefundableCentsForPayment($lockedOriginal, $lockedPayments, lockForUpdate: true);
            $maxRefundableCents = max(0, min($paymentRemainingCents, $summaryBefore['net_paid_cents']));

            if ($maxRefundableCents <= 0) {
                throw ValidationException::withMessages([
                    'amount' => ['This payment has no remaining refundable balance.'],
                ]);
            }

            if ($refundAmountCents > $maxRefundableCents) {
                $formattedMax = number_format($this->fromCents($maxRefundableCents), 2);
                throw ValidationException::withMessages([
                    'amount' => ["Refund amount cannot exceed the remaining refundable amount ({$formattedMax})."],
                ]);
            }

            $method = isset($data['method']) && $data['method'] !== null
                ? PaymentMethod::from($data['method'])
                : $lockedOriginal->method;

            $referenceNumber = isset($data['reference_number']) && trim((string) $data['reference_number']) !== ''
                ? trim((string) $data['reference_number'])
                : null;

            if ($method !== PaymentMethod::CASH && $referenceNumber === null) {
                throw ValidationException::withMessages([
                    'reference_number' => ["Reference number is required for {$method->label()} refunds."],
                ]);
            }

            $reason = trim($data['reason']);

            $refund = $this->createPaymentWithUniqueCode('REF', [
                'reservation_id' => $lockedReservation->id,
                'guest_id' => $lockedOriginal->guest_id ?? $lockedReservation->primary_guest_id,
                'transaction_type' => PaymentTransactionType::REFUND,
                'method' => $method,
                'amount' => $this->formatDecimal($refundAmountCents),
                'status' => PaymentRecordStatus::COMPLETED,
                'reference_number' => $referenceNumber,
                'paid_at' => $data['paid_at'] ?? now(),
                'notes' => "Refund for {$lockedOriginal->payment_code}: {$reason}",
                'received_by' => $actor->id,
            ]);

            $lockedPayments->push($refund);
            $summaryAfter = $this->syncReservationPaymentStatus($lockedReservation, $lockedPayments);

            ActivityLog::query()->create([
                'subject_type' => Payment::class,
                'subject_id' => $refund->id,
                'event' => 'refunded',
                'description' => "Refund {$refund->payment_code} ({$refund->amount}) issued against {$lockedOriginal->payment_code}.",
                'properties' => [
                    'refund_payment_code' => $refund->payment_code,
                    'original_payment_id' => $lockedOriginal->id,
                    'original_payment_code' => $lockedOriginal->payment_code,
                    'amount' => (string) $refund->amount,
                    'method' => $method->value,
                    'reference_number' => $referenceNumber,
                    'reason' => $reason,
                ],
                'causer_id' => $actor->id,
            ]);

            ActivityLog::query()->create([
                'subject_type' => Payment::class,
                'subject_id' => $lockedOriginal->id,
                'event' => 'refund_recorded',
                'description' => "Refund {$refund->payment_code} ({$refund->amount}) recorded against this payment.",
                'properties' => [
                    'refund_payment_id' => $refund->id,
                    'refund_payment_code' => $refund->payment_code,
                    'amount' => (string) $refund->amount,
                    'reason' => $reason,
                ],
                'causer_id' => $actor->id,
            ]);

            ActivityLog::query()->create([
                'subject_type' => Reservation::class,
                'subject_id' => $lockedReservation->id,
                'event' => 'payment_refunded',
                'description' => "Refund {$refund->payment_code} ({$refund->amount}) issued; payment status is {$summaryAfter['derived_payment_status']->value}.",
                'properties' => [
                    'refund_payment_id' => $refund->id,
                    'original_payment_id' => $lockedOriginal->id,
                    'amount' => (string) $refund->amount,
                    'payment_status' => $summaryAfter['derived_payment_status']->value,
                ],
                'causer_id' => $actor->id,
            ]);

            return [
                'refund' => $refund,
                'original_payment' => $lockedOriginal,
                'reservation' => $lockedReservation,
                'summary' => $summaryAfter,
            ];
        });
    }

    /**
     * Void a payment (or refund) record without physically deleting it, updating reservation payment status atomically.
     *
     * @return array{payment: Payment, reservation: Reservation, summary: array<string, mixed>}
     *
     * @throws ValidationException
     */
    public function voidPayment(Payment $payment, string $reason, User $actor): array
    {
        return DB::transaction(function () use ($payment, $reason, $actor): array {
            /** @var Reservation $lockedReservation */
            $lockedReservation = Reservation::query()
                ->whereKey($payment->reservation_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedPayments = Payment::query()
                ->where('reservation_id', $lockedReservation->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            /** @var Payment $lockedPayment */
            $lockedPayment = $lockedPayments->firstWhere('id', $payment->id)
                ?? Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->status === PaymentRecordStatus::VOIDED) {
                throw ValidationException::withMessages([
                    'payment' => ['Payment is already voided.'],
                ]);
            }

            // Prevent voiding an original payment if active refunds exist against it or if voiding would create negative net paid
            if ($lockedPayment->transaction_type === PaymentTransactionType::PAYMENT) {
                $refundedAgainstThis = $this->getCompletedRefundedCentsForPayment($lockedPayment, $lockedPayments, lockForUpdate: true);
                if ($refundedAgainstThis > 0) {
                    throw ValidationException::withMessages([
                        'payment' => ['Cannot void a payment that already has active refunds recorded against it.'],
                    ]);
                }

                $summaryBefore = $this->getReservationSummary($lockedReservation, $lockedPayments);
                $paymentCents = $this->toCents((string) $lockedPayment->amount);
                if (($summaryBefore['net_paid_cents'] - $paymentCents) < 0) {
                    throw ValidationException::withMessages([
                        'payment' => ['Cannot void this payment because active refunds on this reservation exceed the remaining collected payments.'],
                    ]);
                }
            }

            $previousStatus = $lockedPayment->status->value;
            $cleanReason = trim($reason);

            $lockedPayment->forceFill([
                'status' => PaymentRecordStatus::VOIDED,
                'voided_at' => now(),
                'voided_by' => $actor->id,
                'void_reason' => $cleanReason,
            ])->save();

            $summaryAfter = $this->syncReservationPaymentStatus($lockedReservation, $lockedPayments);

            ActivityLog::query()->create([
                'subject_type' => Payment::class,
                'subject_id' => $lockedPayment->id,
                'event' => 'voided',
                'description' => "Payment {$lockedPayment->payment_code} ({$lockedPayment->amount}) voided.",
                'properties' => [
                    'payment_code' => $lockedPayment->payment_code,
                    'from_status' => $previousStatus,
                    'to_status' => PaymentRecordStatus::VOIDED->value,
                    'void_reason' => $cleanReason,
                    'payment_status_after' => $summaryAfter['derived_payment_status']->value,
                ],
                'causer_id' => $actor->id,
            ]);

            ActivityLog::query()->create([
                'subject_type' => Reservation::class,
                'subject_id' => $lockedReservation->id,
                'event' => 'payment_voided',
                'description' => "Payment {$lockedPayment->payment_code} voided; payment status is {$summaryAfter['derived_payment_status']->value}.",
                'properties' => [
                    'payment_id' => $lockedPayment->id,
                    'payment_code' => $lockedPayment->payment_code,
                    'void_reason' => $cleanReason,
                    'payment_status' => $summaryAfter['derived_payment_status']->value,
                ],
                'causer_id' => $actor->id,
            ]);

            return [
                'payment' => $lockedPayment,
                'reservation' => $lockedReservation,
                'summary' => $summaryAfter,
            ];
        });
    }

    /**
     * Recompute and persist reservation.payment_status strictly from the payment ledger.
     *
     * @param  Collection<int, Payment>|null  $payments
     * @return array<string, mixed>
     */
    public function syncReservationPaymentStatus(Reservation $reservation, ?Collection $payments = null): array
    {
        if ($payments === null) {
            $query = $reservation->payments()->orderBy('id');

            if (DB::transactionLevel() > 0) {
                $query->lockForUpdate();
            }

            $payments = $query->get();
        }

        $summary = $this->getReservationSummary($reservation, $payments);
        $nextStatus = $summary['derived_payment_status'];

        if ($reservation->payment_status !== $nextStatus) {
            $reservation->forceFill(['payment_status' => $nextStatus])->save();
        }

        return $summary;
    }

    /**
     * Calculate remaining refundable minor units for a specific completed payment.
     *
     * @param  Collection<int, Payment>  $reservationPayments
     */
    public function getRemainingRefundableCentsForPayment(
        Payment $payment,
        Collection $reservationPayments,
        bool $lockForUpdate = false,
    ): int {
        if (
            $payment->transaction_type !== PaymentTransactionType::PAYMENT
            || $payment->status !== PaymentRecordStatus::COMPLETED
        ) {
            return 0;
        }

        $paymentCents = $this->toCents((string) $payment->amount);
        $alreadyRefundedCents = $this->getCompletedRefundedCentsForPayment($payment, $reservationPayments, $lockForUpdate);

        return max(0, $paymentCents - $alreadyRefundedCents);
    }

    /**
     * Sum completed refunds linked to a specific original payment via recorded refund activity logs.
     *
     * @param  Collection<int, Payment>  $reservationPayments
     */
    private function getCompletedRefundedCentsForPayment(
        Payment $payment,
        Collection $reservationPayments,
        bool $lockForUpdate = false,
    ): int {
        $completedRefundsById = $reservationPayments
            ->filter(static fn (Payment $p): bool => $p->transaction_type === PaymentTransactionType::REFUND
                && $p->status === PaymentRecordStatus::COMPLETED)
            ->keyBy('id');

        if ($completedRefundsById->isEmpty()) {
            return 0;
        }

        $query = ActivityLog::query()
            ->where('subject_type', Payment::class)
            ->where('subject_id', $payment->id)
            ->where('event', 'refund_recorded')
            ->orderBy('id');

        if ($lockForUpdate || DB::transactionLevel() > 0) {
            $query->lockForUpdate();
        }

        $refundLogs = $query->get(['id', 'properties']);

        $refundedCents = 0;
        $countedRefundIds = [];

        foreach ($refundLogs as $log) {
            $refundId = (int) ($log->properties['refund_payment_id'] ?? 0);
            if ($refundId <= 0 || isset($countedRefundIds[$refundId])) {
                continue;
            }

            if ($completedRefundsById->has($refundId)) {
                $countedRefundIds[$refundId] = true;
                $refundedCents += $this->toCents((string) $completedRefundsById->get($refundId)->amount);
            }
        }

        return $refundedCents;
    }

    /**
     * Insert a payment or refund row with collision-safe sequential code generation.
     * Retries only on unique-constraint violations for payments.payment_code.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function createPaymentWithUniqueCode(string $prefix, array $attributes, int $maxAttempts = 10): Payment
    {
        $minSequence = 0;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $code = $this->generateNextPaymentCode($prefix, $minSequence);

            try {
                return DB::transaction(static fn (): Payment => Payment::query()->create([
                    ...$attributes,
                    'payment_code' => $code,
                ]));
            } catch (QueryException $exception) {
                if (! $this->isPaymentCodeUniqueViolation($exception) || $attempt === $maxAttempts) {
                    throw $exception;
                }

                $attemptedSequence = $this->extractPaymentCodeSequence($prefix, $code);
                $minSequence = max($minSequence + 1, $attemptedSequence ?? 0);
            }
        }

        throw new RuntimeException("Unable to generate a unique payment code for prefix '{$prefix}'.");
    }

    protected function generateNextPaymentCode(string $prefix, int $minSequence = 0): string
    {
        $patternPrefix = "{$prefix}-";
        $existingCodes = Payment::query()
            ->where('payment_code', 'like', "{$patternPrefix}%")
            ->pluck('payment_code');

        $max = $minSequence;
        foreach ($existingCodes as $code) {
            $sequence = $this->extractPaymentCodeSequence($prefix, (string) $code);
            if ($sequence !== null) {
                $max = max($max, $sequence);
            }
        }

        do {
            $max++;
            $candidate = sprintf('%s-%06d', $prefix, $max);
        } while (Payment::query()->where('payment_code', $candidate)->exists());

        return $candidate;
    }

    private function extractPaymentCodeSequence(string $prefix, string $code): ?int
    {
        if (preg_match('/^'.preg_quote($prefix, '/').'-(\d+)$/', $code, $matches) === 1) {
            return (int) $matches[1];
        }

        return null;
    }

    private function isPaymentCodeUniqueViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        if ($sqlState !== '23000') {
            return false;
        }

        $driverCode = isset($exception->errorInfo[1]) ? (int) $exception->errorInfo[1] : null;
        $message = strtolower($exception->getMessage());

        // MySQL: 1062 Duplicate entry '...' for key 'payments.payments_payment_code_unique'
        if ($driverCode === 1062) {
            return str_contains($message, 'payments_payment_code_unique')
                || str_contains($message, 'payment_code');
        }

        // SQLite: 19 UNIQUE constraint failed: payments.payment_code
        if ($driverCode === 19) {
            return str_contains($message, 'unique constraint failed')
                && str_contains($message, 'payment_code');
        }

        return false;
    }
}
