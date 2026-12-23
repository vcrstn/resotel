<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTransactionType;
use App\Enums\ReservationStatus;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class PaymentService
{
    /**
     * Allowed clock-skew buffer (in minutes) when validating client-supplied `paid_at` timestamps.
     */
    public const MAX_FUTURE_CLOCK_SKEW_MINUTES = 5;

    /**
     * Maximum historical backdating window (in days) for client-supplied `paid_at` timestamps.
     * Supports legitimate late-posted hotel settlements within 1 year while blocking arbitrary backdating.
     */
    public const MAX_HISTORICAL_DAYS = 366;

    /**
     * Verify whether a guest ID is associated with the given reservation
     * (either as primary_guest_id or in reservation_guests).
     */
    public function isGuestAssociatedWithReservation(Reservation $reservation, int $guestId): bool
    {
        if ((int) $reservation->primary_guest_id === $guestId) {
            return true;
        }

        return $reservation->guests()
            ->where('guests.id', $guestId)
            ->exists();
    }

    /**
     * Parse and validate a client-supplied `paid_at` timestamp against future clock-skew,
     * historical bounds, and an optional lower bound (e.g., original payment timestamp for refunds).
     *
     * @throws ValidationException
     */
    public function resolveValidatedPaidAt(mixed $rawPaidAt, ?CarbonInterface $notBefore = null): CarbonInterface
    {
        if ($rawPaidAt === null || $rawPaidAt === '') {
            $resolved = CarbonImmutable::now();
        } elseif ($rawPaidAt instanceof CarbonInterface) {
            $resolved = CarbonImmutable::instance($rawPaidAt);
        } elseif (is_scalar($rawPaidAt)) {
            $trimmed = trim((string) $rawPaidAt);
            if ($trimmed === '') {
                $resolved = CarbonImmutable::now();
            } else {
                try {
                    $resolved = CarbonImmutable::parse($trimmed, (string) config('app.timezone', 'UTC'));
                } catch (Throwable) {
                    throw ValidationException::withMessages([
                        'paid_at' => ['The paid_at field must be a valid date.'],
                    ]);
                }
            }
        } else {
            throw ValidationException::withMessages([
                'paid_at' => ['The paid_at field must be a valid date.'],
            ]);
        }

        $now = CarbonImmutable::now();
        $maxAllowed = $now->addMinutes(self::MAX_FUTURE_CLOCK_SKEW_MINUTES);
        $minAllowed = $now->subDays(self::MAX_HISTORICAL_DAYS);

        if ($resolved->greaterThan($maxAllowed)) {
            throw ValidationException::withMessages([
                'paid_at' => ['Payment timestamp cannot be in the future.'],
            ]);
        }

        if ($resolved->lessThan($minAllowed)) {
            throw ValidationException::withMessages([
                'paid_at' => ['Payment timestamp cannot be more than '.self::MAX_HISTORICAL_DAYS.' days in the past.'],
            ]);
        }

        if ($notBefore !== null && $resolved->lessThan($notBefore)) {
            throw ValidationException::withMessages([
                'paid_at' => ['Refund timestamp cannot precede the original payment timestamp.'],
            ]);
        }

        return $resolved;
    }

    /**
     * Normalize a payment/refund reference number by trimming leading/trailing whitespace
     * and collapsing consecutive internal whitespace to a single space.
     * Preserves original character casing for display while ensuring canonical spacing.
     */
    public static function normalizeReferenceNumber(mixed $reference): ?string
    {
        if ($reference === null || ! is_scalar($reference)) {
            return null;
        }

        $trimmed = trim((string) $reference);
        if ($trimmed === '') {
            return null;
        }

        $collapsed = preg_replace('/\s+/u', ' ', $trimmed);
        $normalized = $collapsed !== null ? trim($collapsed) : $trimmed;

        return $normalized === '' ? null : $normalized;
    }

    /**
     * Build the case-insensitive, whitespace-normalized comparison key for reference uniqueness checks.
     */
    public static function referenceComparisonKey(mixed $reference): ?string
    {
        $normalized = self::normalizeReferenceNumber($reference);

        return $normalized === null ? null : mb_strtolower($normalized, 'UTF-8');
    }

    /**
     * Determine whether any non-voided payment or refund already uses the given reference number
     * (case-insensitive, whitespace-normalized comparison across all reservations).
     */
    public function hasActiveReferenceNumber(mixed $reference, bool $lockForUpdate = false): bool
    {
        $comparisonKey = self::referenceComparisonKey($reference);

        if ($comparisonKey === null) {
            return false;
        }

        $query = Payment::query()
            ->whereNotNull('reference_number')
            ->where('status', '!=', PaymentRecordStatus::VOIDED->value)
            ->whereRaw('LOWER(TRIM(reference_number)) = ?', [$comparisonKey]);

        if ($lockForUpdate || DB::transactionLevel() > 0) {
            $query->lockForUpdate();
        }

        return $query->exists();
    }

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
        $referenceNumber = self::normalizeReferenceNumber($data['reference_number'] ?? null);

        return $this->withReferenceLock($referenceNumber, function () use ($reservation, $data, $actor, $referenceNumber): array {
            return DB::transaction(function () use ($reservation, $data, $actor, $referenceNumber): array {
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

                if ($method !== PaymentMethod::CASH && $referenceNumber === null) {
                    throw ValidationException::withMessages([
                        'reference_number' => ["Reference number is required for {$method->label()} payments."],
                    ]);
                }

                $this->assertReferenceNumberUnique($referenceNumber);

                $guestId = isset($data['guest_id']) && $data['guest_id'] !== null
                    ? (int) $data['guest_id']
                    : null;

                $effectiveGuestId = $guestId ?? $lockedReservation->primary_guest_id;

                if ($guestId !== null) {
                    $guestExists = Guest::query()->whereKey($guestId)->sharedLock()->exists();
                    if (! $guestExists || ! $this->isGuestAssociatedWithReservation($lockedReservation, $guestId)) {
                        throw ValidationException::withMessages([
                            'guest_id' => ['The selected guest is not associated with this reservation.'],
                        ]);
                    }
                } elseif ($effectiveGuestId !== null) {
                    Guest::query()->whereKey($effectiveGuestId)->sharedLock()->exists();
                }

                $paidAt = $this->resolveValidatedPaidAt($data['paid_at'] ?? null);

                $payment = $this->createPaymentWithUniqueCode('PAY', [
                    'reservation_id' => $lockedReservation->id,
                    'guest_id' => $effectiveGuestId,
                    'transaction_type' => PaymentTransactionType::PAYMENT,
                    'method' => $method,
                    'amount' => $this->formatDecimal($amountCents),
                    'status' => PaymentRecordStatus::COMPLETED,
                    'reference_number' => $referenceNumber,
                    'paid_at' => $paidAt,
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
        $referenceNumber = self::normalizeReferenceNumber($data['reference_number'] ?? null);

        return $this->withReferenceLock($referenceNumber, function () use ($originalPayment, $data, $actor, $referenceNumber): array {
            return DB::transaction(function () use ($originalPayment, $data, $actor, $referenceNumber): array {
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

                $reconciliation = $this->reconcileReservationRefunds($lockedPayments, lockForUpdate: true);
                if (! $reconciliation['reconciled']) {
                    throw ValidationException::withMessages([
                        'payment' => [$reconciliation['error'] ?? 'Unable to reconcile existing refund history for this reservation.'],
                    ]);
                }

                $summaryBefore = $this->getReservationSummary($lockedReservation, $lockedPayments);
                $alreadyRefundedCents = $reconciliation['refunded_cents_by_payment_id'][$lockedOriginal->id] ?? 0;
                $paymentRemainingCents = max(0, $this->toCents((string) $lockedOriginal->amount) - $alreadyRefundedCents);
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

                if ($method !== PaymentMethod::CASH && $referenceNumber === null) {
                    throw ValidationException::withMessages([
                        'reference_number' => ["Reference number is required for {$method->label()} refunds."],
                    ]);
                }

                $this->assertReferenceNumberUnique($referenceNumber);

                $paidAt = $this->resolveValidatedPaidAt(
                    rawPaidAt: $data['paid_at'] ?? null,
                    notBefore: $lockedOriginal->paid_at,
                );

                $reason = trim($data['reason']);

                $refund = $this->createPaymentWithUniqueCode('REF', [
                    'reservation_id' => $lockedReservation->id,
                    'guest_id' => $lockedOriginal->guest_id ?? $lockedReservation->primary_guest_id,
                    'transaction_type' => PaymentTransactionType::REFUND,
                    'method' => $method,
                    'amount' => $this->formatDecimal($refundAmountCents),
                    'status' => PaymentRecordStatus::COMPLETED,
                    'reference_number' => $referenceNumber,
                    'paid_at' => $paidAt,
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

            // Fail closed if any completed refund on this reservation cannot be safely reconciled
            $reconciliation = $this->reconcileReservationRefunds($lockedPayments, lockForUpdate: true);
            if (! $reconciliation['reconciled']) {
                throw ValidationException::withMessages([
                    'payment' => [$reconciliation['error'] ?? 'Unable to reconcile existing refund history for this reservation.'],
                ]);
            }

            // Prevent voiding an original payment if active refunds exist against it or if voiding would create negative net paid
            if ($lockedPayment->transaction_type === PaymentTransactionType::PAYMENT) {
                $refundedAgainstThis = $reconciliation['refunded_cents_by_payment_id'][$lockedPayment->id] ?? 0;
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
     * Fails closed (returns 0) if the reservation's completed refund history cannot be safely reconciled.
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

        $reconciliation = $this->reconcileReservationRefunds($reservationPayments, $lockForUpdate);
        if (! $reconciliation['reconciled']) {
            return 0;
        }

        $paymentCents = $this->toCents((string) $payment->amount);
        $alreadyRefundedCents = $reconciliation['refunded_cents_by_payment_id'][$payment->id] ?? 0;

        return max(0, $paymentCents - $alreadyRefundedCents);
    }

    /**
     * Reconcile every completed refund on a reservation by cross-checking both sides of the
     * ActivityLog relationship (`refund_recorded` on the original payment and `refunded` on the refund).
     *
     * Fails closed whenever any completed refund is missing either side of the audit linkage,
     * references multiple/conflicting original payments, references a non-completed/missing payment,
     * has mismatched payment codes, or causes cumulative refunds to exceed an original payment.
     * Notes text is intentionally never trusted as authoritative linkage proof.
     *
     * @param  Collection<int, Payment>  $reservationPayments
     * @return array{
     *     reconciled: bool,
     *     refunded_cents_by_payment_id: array<int, int>,
     *     error: string|null
     * }
     */
    private function reconcileReservationRefunds(
        Collection $reservationPayments,
        bool $lockForUpdate = false,
    ): array {
        $allPaymentsById = $reservationPayments->keyBy('id');

        $completedRefundsById = $reservationPayments
            ->filter(static fn (Payment $p): bool => $p->transaction_type === PaymentTransactionType::REFUND
                && $p->status === PaymentRecordStatus::COMPLETED)
            ->keyBy('id');

        if ($completedRefundsById->isEmpty()) {
            return [
                'reconciled' => true,
                'refunded_cents_by_payment_id' => [],
                'error' => null,
            ];
        }

        $originalPaymentIds = $reservationPayments
            ->filter(static fn (Payment $p): bool => $p->transaction_type === PaymentTransactionType::PAYMENT)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->sort()
            ->values()
            ->all();

        $completedRefundIds = $completedRefundsById
            ->keys()
            ->map(static fn ($id): int => (int) $id)
            ->sort()
            ->values()
            ->all();

        $query = ActivityLog::query()
            ->where('subject_type', Payment::class)
            ->where(static function ($outer) use ($originalPaymentIds, $completedRefundIds): void {
                if ($originalPaymentIds !== []) {
                    $outer->where(static function ($q) use ($originalPaymentIds): void {
                        $q->whereIn('subject_id', $originalPaymentIds)
                            ->where('event', 'refund_recorded');
                    })->orWhere(static function ($q) use ($completedRefundIds): void {
                        $q->whereIn('subject_id', $completedRefundIds)
                            ->where('event', 'refunded');
                    });
                } else {
                    $outer->whereIn('subject_id', $completedRefundIds)
                        ->where('event', 'refunded');
                }
            })
            ->orderBy('id');

        if ($lockForUpdate || DB::transactionLevel() > 0) {
            $query->lockForUpdate();
        }

        $logs = $query->get(['id', 'subject_id', 'event', 'properties']);

        /** @var array<int, array<int, true>> $recordedOriginalsByRefundId */
        $recordedOriginalsByRefundId = [];
        /** @var array<int, array<int, true>> $refundedOriginalsByRefundId */
        $refundedOriginalsByRefundId = [];
        /** @var array<int, list<string>> $recordedRefundCodesByRefundId */
        $recordedRefundCodesByRefundId = [];
        /** @var array<int, list<string>> $refundedRefundCodesByRefundId */
        $refundedRefundCodesByRefundId = [];
        /** @var array<int, list<string>> $refundedOriginalCodesByRefundId */
        $refundedOriginalCodesByRefundId = [];

        foreach ($logs as $log) {
            $properties = is_array($log->properties) ? $log->properties : [];

            if ($log->event === 'refund_recorded') {
                $refundId = (int) ($properties['refund_payment_id'] ?? 0);
                if ($refundId <= 0 || ! $completedRefundsById->has($refundId)) {
                    continue;
                }

                $recordedOriginalsByRefundId[$refundId][(int) $log->subject_id] = true;

                if (isset($properties['refund_payment_code']) && is_string($properties['refund_payment_code']) && trim($properties['refund_payment_code']) !== '') {
                    $recordedRefundCodesByRefundId[$refundId][] = trim($properties['refund_payment_code']);
                }
            } elseif ($log->event === 'refunded') {
                $refundId = (int) $log->subject_id;
                if (! $completedRefundsById->has($refundId)) {
                    continue;
                }

                $originalId = (int) ($properties['original_payment_id'] ?? 0);
                if ($originalId <= 0) {
                    /** @var Payment $refundRow */
                    $refundRow = $completedRefundsById->get($refundId);

                    return [
                        'reconciled' => false,
                        'refunded_cents_by_payment_id' => [],
                        'error' => "Unable to reconcile refund {$refundRow->payment_code} because its audit record is missing a valid original payment reference. Further refunds and voids on this reservation are blocked until reconciled.",
                    ];
                }

                $refundedOriginalsByRefundId[$refundId][$originalId] = true;

                if (isset($properties['refund_payment_code']) && is_string($properties['refund_payment_code']) && trim($properties['refund_payment_code']) !== '') {
                    $refundedRefundCodesByRefundId[$refundId][] = trim($properties['refund_payment_code']);
                }

                if (isset($properties['original_payment_code']) && is_string($properties['original_payment_code']) && trim($properties['original_payment_code']) !== '') {
                    $refundedOriginalCodesByRefundId[$refundId][] = trim($properties['original_payment_code']);
                }
            }
        }

        /** @var array<int, int> $refundedCentsByPaymentId */
        $refundedCentsByPaymentId = [];

        foreach ($completedRefundsById as $refundId => $refund) {
            $refundId = (int) $refundId;
            $recordedOriginalIds = array_keys($recordedOriginalsByRefundId[$refundId] ?? []);
            $refundedOriginalIds = array_keys($refundedOriginalsByRefundId[$refundId] ?? []);

            if ($recordedOriginalIds === [] || $refundedOriginalIds === []) {
                return [
                    'reconciled' => false,
                    'refunded_cents_by_payment_id' => [],
                    'error' => "Unable to reconcile refund {$refund->payment_code} against its original payment because required audit tracking records are missing. Further refunds and voids on this reservation are blocked until reconciled.",
                ];
            }

            if (count($recordedOriginalIds) > 1 || count($refundedOriginalIds) > 1) {
                return [
                    'reconciled' => false,
                    'refunded_cents_by_payment_id' => [],
                    'error' => "Unable to reconcile refund {$refund->payment_code} because audit tracking records link it to multiple original payments. Further refunds and voids on this reservation are blocked until reconciled.",
                ];
            }

            if ($recordedOriginalIds[0] !== $refundedOriginalIds[0]) {
                return [
                    'reconciled' => false,
                    'refunded_cents_by_payment_id' => [],
                    'error' => "Unable to reconcile refund {$refund->payment_code} because audit tracking records disagree on the original payment. Further refunds and voids on this reservation are blocked until reconciled.",
                ];
            }

            $originalPaymentId = $recordedOriginalIds[0];
            /** @var Payment|null $originalPayment */
            $originalPayment = $allPaymentsById->get($originalPaymentId);

            if (
                ! $originalPayment
                || $originalPayment->transaction_type !== PaymentTransactionType::PAYMENT
                || $originalPayment->status !== PaymentRecordStatus::COMPLETED
            ) {
                return [
                    'reconciled' => false,
                    'refunded_cents_by_payment_id' => [],
                    'error' => "Unable to reconcile refund {$refund->payment_code} because its referenced original payment is missing, invalid, or voided. Further refunds and voids on this reservation are blocked until reconciled.",
                ];
            }

            foreach ($recordedRefundCodesByRefundId[$refundId] ?? [] as $recordedCode) {
                if ($recordedCode !== $refund->payment_code) {
                    return [
                        'reconciled' => false,
                        'refunded_cents_by_payment_id' => [],
                        'error' => "Unable to reconcile refund {$refund->payment_code} because its audit record contains a mismatched refund code. Further refunds and voids on this reservation are blocked until reconciled.",
                    ];
                }
            }

            foreach ($refundedRefundCodesByRefundId[$refundId] ?? [] as $refundedCode) {
                if ($refundedCode !== $refund->payment_code) {
                    return [
                        'reconciled' => false,
                        'refunded_cents_by_payment_id' => [],
                        'error' => "Unable to reconcile refund {$refund->payment_code} because its audit record contains a mismatched refund code. Further refunds and voids on this reservation are blocked until reconciled.",
                    ];
                }
            }

            foreach ($refundedOriginalCodesByRefundId[$refundId] ?? [] as $originalCode) {
                if ($originalCode !== $originalPayment->payment_code) {
                    return [
                        'reconciled' => false,
                        'refunded_cents_by_payment_id' => [],
                        'error' => "Unable to reconcile refund {$refund->payment_code} because its audit record contains a mismatched original payment code. Further refunds and voids on this reservation are blocked until reconciled.",
                    ];
                }
            }

            // Count each verified completed refund exactly once regardless of duplicate identical audit rows
            $refundedCentsByPaymentId[$originalPaymentId] = ($refundedCentsByPaymentId[$originalPaymentId] ?? 0)
                + $this->toCents((string) $refund->amount);
        }

        foreach ($refundedCentsByPaymentId as $originalPaymentId => $totalRefundedCents) {
            /** @var Payment $originalPayment */
            $originalPayment = $allPaymentsById->get($originalPaymentId);
            if ($totalRefundedCents > $this->toCents((string) $originalPayment->amount)) {
                return [
                    'reconciled' => false,
                    'refunded_cents_by_payment_id' => [],
                    'error' => "Existing completed refunds attributed to payment {$originalPayment->payment_code} exceed its original amount. Further refunds and voids on this reservation are blocked until reconciled.",
                ];
            }
        }

        return [
            'reconciled' => true,
            'refunded_cents_by_payment_id' => $refundedCentsByPaymentId,
            'error' => null,
        ];
    }

    /**
     * Assert that a normalized reference number is not currently used by any non-voided payment or refund.
     *
     * @throws ValidationException
     */
    private function assertReferenceNumberUnique(?string $referenceNumber): void
    {
        if ($referenceNumber === null) {
            return;
        }

        if ($this->hasActiveReferenceNumber($referenceNumber, lockForUpdate: true)) {
            throw ValidationException::withMessages([
                'reference_number' => ['This payment reference number has already been used by an active payment or refund.'],
            ]);
        }
    }

    /**
     * Serialize operations using the same normalized reference number across concurrent sessions
     * by acquiring a MySQL/MariaDB named advisory lock BEFORE opening the DB transaction and
     * releasing it in a finally block AFTER commit or rollback (preventing REPEATABLE READ stale
     * snapshots and InnoDB/advisory-lock deadlocks).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     *
     * @throws ValidationException
     */
    private function withReferenceLock(?string $referenceNumber, callable $callback): mixed
    {
        $comparisonKey = self::referenceComparisonKey($referenceNumber);
        if ($comparisonKey === null) {
            return $callback();
        }

        $lockName = $this->referenceAdvisoryLockName($comparisonKey);
        $lockAcquired = false;

        try {
            $lockAcquired = $this->acquireReferenceAdvisoryLock($lockName);

            if (! $lockAcquired) {
                throw ValidationException::withMessages([
                    'reference_number' => ['Another transaction using this payment reference number is currently in progress. Please retry.'],
                ]);
            }

            return $callback();
        } finally {
            if ($lockAcquired) {
                $this->releaseReferenceAdvisoryLock($lockName);
            }
        }
    }

    protected function referenceAdvisoryLockName(string $comparisonKey): string
    {
        // MySQL/MariaDB limits GET_LOCK names to 64 characters (15 + 48 = 63 chars)
        return 'resotel:payref:'.substr(hash('sha256', $comparisonKey), 0, 48);
    }

    protected function acquireReferenceAdvisoryLock(string $lockName, int $timeoutSeconds = 10): bool
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return true;
        }

        $row = DB::selectOne('SELECT GET_LOCK(?, ?) AS lock_acquired', [$lockName, $timeoutSeconds]);

        return (int) ($row->lock_acquired ?? 0) === 1;
    }

    protected function releaseReferenceAdvisoryLock(string $lockName): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::selectOne('SELECT RELEASE_LOCK(?) AS lock_released', [$lockName]);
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
