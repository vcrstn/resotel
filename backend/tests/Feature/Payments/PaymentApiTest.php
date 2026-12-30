<?php

namespace Tests\Feature\Payments;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTransactionType;
use App\Enums\ReservationRoomStatus;
use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Enums\RoomTypeStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Api\ReservationController;
use App\Http\Requests\Reservations\UpdateReservationRequest;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\PaymentService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PaymentApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    /**
     * @return array{reservation: Reservation, guest: Guest, roomType: RoomType}
     */
    private function createBookedReservation(float $ratePerNight = 3500.00, int $nights = 3): array
    {
        $roomType = RoomType::query()->create([
            'name' => 'Deluxe Room '.uniqid(),
            'base_price' => $ratePerNight,
            'max_occupancy' => 2,
            'bed_type' => '1 King Bed',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        Room::query()->create([
            'room_type_id' => $roomType->id,
            'room_number' => (string) random_int(100, 999),
            'floor' => 3,
            'status' => RoomStatus::AVAILABLE,
        ]);

        $guest = Guest::query()->create([
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'email' => 'maria.'.uniqid().'@email.com',
            'phone' => '+63 917 555 1234',
        ]);

        $checkIn = '2026-12-20';
        $checkOut = date('Y-m-d', strtotime("{$checkIn} +{$nights} days"));
        $total = round($ratePerNight * $nights, 2);

        $reservation = Reservation::query()->create([
            'reservation_code' => 'RSV-2026-'.random_int(1000, 9999),
            'primary_guest_id' => $guest->id,
            'check_in_date' => $checkIn,
            'check_out_date' => $checkOut,
            'guests_count' => 2,
            'status' => ReservationStatus::CONFIRMED,
            'payment_status' => PaymentStatus::UNPAID,
            'total_amount' => $total,
        ]);

        ReservationRoom::query()->create([
            'reservation_id' => $reservation->id,
            'room_type_id' => $roomType->id,
            'rate_per_night' => $ratePerNight,
            'subtotal' => $total,
            'status' => ReservationRoomStatus::RESERVED,
        ]);

        return compact('reservation', 'guest', 'roomType');
    }

    public function test_unauthenticated_and_unauthorized_requests_are_rejected_on_payment_endpoints(): void
    {
        $ctx = $this->createBookedReservation();
        $reservation = $ctx['reservation'];

        $this->getJson('/api/payments')->assertUnauthorized();
        $this->getJson("/api/reservations/{$reservation->id}/payments")->assertUnauthorized();
        $this->postJson("/api/reservations/{$reservation->id}/payments", [])->assertUnauthorized();

        $frontDesk = User::factory()->create();
        Sanctum::actingAs($frontDesk);

        // Front desk CAN record a payment
        $recorded = $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 3500,
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        $paymentId = $recorded->json('data.id');

        // Front desk CANNOT refund or void (requires payments.refund / payments.void)
        $this->postJson("/api/payments/{$paymentId}/refund", [
            'amount' => 1000,
            'reason' => 'Guest request',
        ])->assertForbidden();

        $this->postJson("/api/payments/{$paymentId}/void", [
            'void_reason' => 'Entry error',
        ])->assertForbidden();

        // Dynamically revoke payments.record from front_desk -> immediately 403
        $fdRole = Role::query()->where('slug', UserRole::FRONT_DESK->value)->firstOrFail();
        $recordPerm = Permission::query()->where('name', 'payments.record')->firstOrFail();
        $fdRole->permissions()->detach($recordPerm->id);
        $frontDesk->flushPermissionCache();

        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 1000,
            'method' => PaymentMethod::CASH->value,
        ])->assertForbidden();
    }

    public function test_partial_and_multiple_payments_derive_status_and_prevent_overpayment_with_decimal_precision(): void
    {
        $frontDesk = User::factory()->create();
        $ctx = $this->createBookedReservation(ratePerNight: 5000.00, nights: 2); // Total: 10,000.00
        $reservation = $ctx['reservation'];

        Sanctum::actingAs($frontDesk);

        // First partial payment: 3333.33 via Cash (no reference required)
        $p1 = $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 3333.33,
            'method' => PaymentMethod::CASH->value,
            'notes' => 'Deposit installment 1',
        ]);

        $p1->assertCreated()
            ->assertJsonPath('data.payment_code', 'PAY-000001')
            ->assertJsonPath('data.transaction_type', PaymentTransactionType::PAYMENT->value)
            ->assertJsonPath('data.status', PaymentRecordStatus::COMPLETED->value)
            ->assertJsonPath('data.received_by', $frontDesk->id)
            ->assertJsonPath('summary.payment_status', PaymentStatus::PARTIAL->value)
            ->assertJsonPath('summary.net_paid', 3333.33)
            ->assertJsonPath('summary.outstanding_balance', 6666.67);

        // Second partial payment: 3333.33 via Card (reference required)
        $p2 = $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 3333.33,
            'method' => PaymentMethod::CARD->value,
            'reference_number' => 'TXN-880011',
        ]);

        $p2->assertCreated()
            ->assertJsonPath('data.payment_code', 'PAY-000002')
            ->assertJsonPath('summary.payment_status', PaymentStatus::PARTIAL->value)
            ->assertJsonPath('summary.net_paid', 6666.66)
            ->assertJsonPath('summary.outstanding_balance', 3333.34);

        // Attempting overpayment by 1 centavo (3333.35 > 3333.34) MUST be rejected
        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 3333.35,
            'method' => PaymentMethod::ONLINE->value,
            'reference_number' => 'ONL-991100',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount']);

        // Final exact settlement: 3333.34 via Online -> PAID with 0.00 balance
        $p3 = $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 3333.34,
            'method' => PaymentMethod::ONLINE->value,
            'reference_number' => 'ONL-991101',
        ]);

        $p3->assertCreated()
            ->assertJsonPath('summary.payment_status', PaymentStatus::PAID->value)
            ->assertJsonPath('summary.total_paid', 10000)
            ->assertJsonPath('summary.net_paid', 10000)
            ->assertJsonPath('summary.outstanding_balance', 0);

        $this->assertSame(PaymentStatus::PAID, $reservation->fresh()->payment_status);

        // Further payment on already paid reservation MUST be rejected
        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 1.00,
            'method' => PaymentMethod::CASH->value,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount']);

        // Verify reservation payment history endpoint & global payment ledger
        $this->getJson("/api/reservations/{$reservation->id}/payments")
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('summary.payment_status', 'paid');

        $this->getJson('/api/payments?method=online&search=ONL-991101')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.payment_code', 'PAY-000003');
    }

    public function test_payment_validation_and_prohibition_of_manual_payment_status_manipulation(): void
    {
        $frontDesk = User::factory()->create();
        $ctx = $this->createBookedReservation();
        $reservation = $ctx['reservation'];

        Sanctum::actingAs($frontDesk);

        // Missing reference_number for Card/Online, invalid method, >2 decimals, manual payment_status
        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 100.555,
            'method' => PaymentMethod::CARD->value,
            'payment_status' => 'paid',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount', 'reference_number', 'payment_status']);

        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 0,
            'method' => 'crypto',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount', 'method']);

        // Direct payment_status modification via reservation update endpoint is prohibited
        $this->patchJson("/api/reservations/{$reservation->id}", [
            'payment_status' => 'paid',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment_status']);

        // Cancelled reservation cannot accept new payments
        $reservation->update(['status' => ReservationStatus::CANCELLED]);
        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 1000,
            'method' => PaymentMethod::CASH->value,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reservation']);
    }

    public function test_partial_and_full_refunds_enforce_limits_and_update_reservation_payment_status(): void
    {
        $manager = User::factory()->manager()->create();
        $ctx = $this->createBookedReservation(ratePerNight: 4000.00, nights: 2); // Total: 8,000.00
        $reservation = $ctx['reservation'];

        Sanctum::actingAs($manager);

        $payResp = $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 8000,
            'method' => PaymentMethod::CARD->value,
            'reference_number' => 'TXN-5001',
        ])->assertCreated();

        $paymentId = $payResp->json('data.id');

        // Card refund without reference_number rejected
        $this->postJson("/api/payments/{$paymentId}/refund", [
            'amount' => 2000,
            'reason' => 'Service adjustment',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reference_number']);

        // Partial refund of 3,000 -> reservation moves from paid to partial
        $refund1 = $this->postJson("/api/payments/{$paymentId}/refund", [
            'amount' => 3000,
            'reason' => 'Early departure adjustment',
            'reference_number' => 'REF-TXN-5001A',
        ]);

        $refund1->assertCreated()
            ->assertJsonPath('data.payment_code', 'REF-000001')
            ->assertJsonPath('data.transaction_type', PaymentTransactionType::REFUND->value)
            ->assertJsonPath('summary.payment_status', PaymentStatus::PARTIAL->value)
            ->assertJsonPath('summary.total_paid', 8000)
            ->assertJsonPath('summary.total_refunded', 3000)
            ->assertJsonPath('summary.net_paid', 5000)
            ->assertJsonPath('summary.outstanding_balance', 3000);

        // Check remaining_refundable_amount on GET /api/payments/{payment}
        $this->getJson("/api/payments/{$paymentId}")
            ->assertOk()
            ->assertJsonPath('remaining_refundable_amount', 5000);

        // Refund exceeding remaining 5,000 (e.g. 5000.01) MUST be rejected
        $this->postJson("/api/payments/{$paymentId}/refund", [
            'amount' => 5000.01,
            'reason' => 'Over-refund attempt',
            'reference_number' => 'REF-TXN-5001B',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount']);

        // Cannot refund a refund record
        $this->postJson("/api/payments/{$refund1->json('data.id')}/refund", [
            'amount' => 500,
            'reason' => 'Invalid refund of refund',
            'reference_number' => 'REF-TXN-BAD',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);

        // Refund remaining 5,000 -> reservation status becomes 'refunded'
        $refund2 = $this->postJson("/api/payments/{$paymentId}/refund", [
            'amount' => 5000,
            'reason' => 'Full cancellation refund',
            'method' => PaymentMethod::CASH->value,
        ]);

        $refund2->assertCreated()
            ->assertJsonPath('summary.payment_status', PaymentStatus::REFUNDED->value)
            ->assertJsonPath('summary.net_paid', 0)
            ->assertJsonPath('summary.total_refunded', 8000);

        // Original payment record is still preserved in database (no hard deletes)
        $this->assertDatabaseHas('payments', [
            'id' => $paymentId,
            'payment_code' => 'PAY-000001',
            'status' => PaymentRecordStatus::COMPLETED->value,
        ]);
    }

    public function test_void_preserves_record_recalculates_status_and_blocks_invalid_voids_or_refunds(): void
    {
        $admin = User::factory()->admin()->create();
        $ctx = $this->createBookedReservation(ratePerNight: 3000.00, nights: 2); // Total: 6,000.00
        $reservation = $ctx['reservation'];

        Sanctum::actingAs($admin);

        $p1 = $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 4000,
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        $p2 = $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 2000,
            'method' => PaymentMethod::CARD->value,
            'reference_number' => 'TXN-VOID-1',
        ])->assertCreated();

        $this->assertSame(PaymentStatus::PAID, $reservation->fresh()->payment_status);

        // Void p2 -> record preserved with void metadata, status drops paid -> partial
        $voidResp = $this->postJson("/api/payments/{$p2->json('data.id')}/void", [
            'void_reason' => 'Duplicate terminal swipe',
        ]);

        $voidResp->assertOk()
            ->assertJsonPath('data.status', PaymentRecordStatus::VOIDED->value)
            ->assertJsonPath('data.voided_by', $admin->id)
            ->assertJsonPath('data.void_reason', 'Duplicate terminal swipe')
            ->assertJsonPath('summary.payment_status', PaymentStatus::PARTIAL->value)
            ->assertJsonPath('summary.net_paid', 4000)
            ->assertJsonPath('summary.outstanding_balance', 2000);

        // Duplicate void rejected
        $this->postJson("/api/payments/{$p2->json('data.id')}/void", [
            'void_reason' => 'Trying again',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);

        // Refunding a voided payment rejected
        $this->postJson("/api/payments/{$p2->json('data.id')}/refund", [
            'amount' => 1000,
            'reason' => 'Cannot refund voided',
            'reference_number' => 'REF-BAD',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);

        // Issue a partial refund against p1, then verify p1 cannot be voided while active refund exists
        $refundResp = $this->postJson("/api/payments/{$p1->json('data.id')}/refund", [
            'amount' => 1000,
            'reason' => 'Small refund',
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        $this->postJson("/api/payments/{$p1->json('data.id')}/void", [
            'void_reason' => 'Attempt void after refund',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);

        // Voiding the erroneous refund restores net_paid to 4000 and allows voiding p1 cleanly -> unpaid
        $this->postJson("/api/payments/{$refundResp->json('data.id')}/void", [
            'void_reason' => 'Refund posted by mistake',
        ])
            ->assertOk()
            ->assertJsonPath('summary.net_paid', 4000);

        $this->postJson("/api/payments/{$p1->json('data.id')}/void", [
            'void_reason' => 'Cancelled cash receipt',
        ])
            ->assertOk()
            ->assertJsonPath('summary.payment_status', PaymentStatus::UNPAID->value)
            ->assertJsonPath('summary.net_paid', 0);

        $this->assertDatabaseCount('payments', 3); // All financial rows preserved
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => Payment::class,
            'subject_id' => $p2->json('data.id'),
            'event' => 'voided',
            'causer_id' => $admin->id,
        ]);
    }

    public function test_extending_a_paid_reservation_automatically_recalculates_payment_status_to_partial(): void
    {
        $manager = User::factory()->manager()->create();
        $ctx = $this->createBookedReservation(ratePerNight: 3500.00, nights: 2); // Total: 7,000.00
        $reservation = $ctx['reservation'];

        Sanctum::actingAs($manager);

        // Settle 7,000 in full -> status becomes 'paid'
        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 7000,
            'method' => PaymentMethod::CASH->value,
        ])
            ->assertCreated()
            ->assertJsonPath('summary.payment_status', PaymentStatus::PAID->value);

        // Extend stay from 2 nights (Dec 20-22) to 4 nights (Dec 20-24) -> total becomes 14,000 -> status becomes 'partial'
        $this->patchJson("/api/reservations/{$reservation->id}", [
            'check_out_date' => '2026-12-24',
        ])
            ->assertOk()
            ->assertJsonPath('data.total_amount', 14000)
            ->assertJsonPath('data.payment_status', PaymentStatus::PARTIAL->value);
    }

    public function test_duplicate_refund_activity_log_entries_are_deduplicated_and_cumulative_limits_hold(): void
    {
        $manager = User::factory()->manager()->create();
        $ctx = $this->createBookedReservation(ratePerNight: 3000.00, nights: 2); // Total: 6,000.00
        $reservation = $ctx['reservation'];

        Sanctum::actingAs($manager);

        $payResp = $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 6000,
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        $paymentId = (int) $payResp->json('data.id');

        // First partial refund: 2,000 -> remaining refundable must be 4,000
        $refund1 = $this->postJson("/api/payments/{$paymentId}/refund", [
            'amount' => 2000,
            'reason' => 'First partial adjustment',
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        $refund1Id = (int) $refund1->json('data.id');

        // Inject a duplicate refund_recorded ActivityLog referencing the exact same refund_payment_id
        ActivityLog::query()->create([
            'subject_type' => Payment::class,
            'subject_id' => $paymentId,
            'event' => 'refund_recorded',
            'description' => 'Duplicate audit row for same refund',
            'properties' => [
                'refund_payment_id' => $refund1Id,
                'refund_payment_code' => $refund1->json('data.payment_code'),
                'amount' => '2000.00',
                'reason' => 'Duplicate entry',
            ],
            'causer_id' => $manager->id,
        ]);

        // Duplicate log MUST NOT double-count REF-000001; remaining refundable stays 4,000.00
        $this->getJson("/api/payments/{$paymentId}")
            ->assertOk()
            ->assertJsonPath('remaining_refundable_amount', 4000);

        // Refunding the remaining 4,000.00 succeeds and settles net_paid to 0 (refunded)
        $this->postJson("/api/payments/{$paymentId}/refund", [
            'amount' => 4000,
            'reason' => 'Remaining refund balance',
            'method' => PaymentMethod::CASH->value,
        ])
            ->assertCreated()
            ->assertJsonPath('summary.payment_status', PaymentStatus::REFUNDED->value)
            ->assertJsonPath('summary.total_refunded', 6000)
            ->assertJsonPath('summary.net_paid', 0);

        // Any further refund is rejected
        $this->postJson("/api/payments/{$paymentId}/refund", [
            'amount' => 0.01,
            'reason' => 'Exceeds total',
            'method' => PaymentMethod::CASH->value,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount']);
    }

    public function test_reservation_update_uses_locked_fresh_state_and_does_not_overwrite_newer_payment_status(): void
    {
        $manager = User::factory()->manager()->create();
        $ctx = $this->createBookedReservation(ratePerNight: 3500.00, nights: 2); // Total: 7,000.00
        $reservation = $ctx['reservation'];

        // Capture a stale in-memory Reservation snapshot (payment_status = unpaid) as would exist before a concurrent payment commits
        $staleReservationSnapshot = Reservation::query()->findOrFail($reservation->id);
        $this->assertSame(PaymentStatus::UNPAID, $staleReservationSnapshot->payment_status);

        // Concurrent payment commits in the database, moving payment_status -> paid
        app(PaymentService::class)->recordPayment($reservation, [
            'amount' => 7000,
            'method' => PaymentMethod::CASH->value,
        ], $manager);
        $this->assertSame(PaymentStatus::PAID, $reservation->fresh()->payment_status);

        // Now ReservationController::update() runs with the stale snapshot to update special_requests
        $updateRequest = UpdateReservationRequest::create(
            "/api/reservations/{$reservation->id}",
            'PATCH',
            ['special_requests' => 'Late check-in requested']
        );
        $updateRequest->setUserResolver(static fn () => $manager);
        $updateRequest->setContainer(app());
        $updateRequest->setRedirector(app('redirect'));
        $updateRequest->validateResolved();

        $controller = app(ReservationController::class);
        $response = $controller->update($updateRequest, $staleReservationSnapshot);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(PaymentStatus::PAID, $reservation->fresh()->payment_status);
        $this->assertSame('Late check-in requested', $reservation->fresh()->special_requests);

        // Also verify shortening a partially paid stay recalculates status upward from partial -> paid
        $ctx2 = $this->createBookedReservation(ratePerNight: 5000.00, nights: 2); // Total: 10,000.00
        Sanctum::actingAs($manager);

        $this->postJson("/api/reservations/{$ctx2['reservation']->id}/payments", [
            'amount' => 5000,
            'method' => PaymentMethod::CASH->value,
        ])
            ->assertCreated()
            ->assertJsonPath('summary.payment_status', PaymentStatus::PARTIAL->value);

        $this->patchJson("/api/reservations/{$ctx2['reservation']->id}", [
            'check_out_date' => '2026-12-21', // 1 night -> 5,000.00 total
        ])
            ->assertOk()
            ->assertJsonPath('data.total_amount', 5000)
            ->assertJsonPath('data.payment_status', PaymentStatus::PAID->value);
    }

    public function test_payment_and_refund_code_collision_retries_safely_and_rethrows_unrelated_db_errors(): void
    {
        $manager = User::factory()->manager()->create();
        $ctx1 = $this->createBookedReservation(ratePerNight: 2500.00, nights: 2); // 5,000.00
        $ctx2 = $this->createBookedReservation(ratePerNight: 2500.00, nights: 2); // 5,000.00

        // Seed PAY-000001 and REF-000001 on reservation 1
        $baseService = app(PaymentService::class);
        $firstPaymentResult = $baseService->recordPayment($ctx1['reservation'], [
            'amount' => 5000,
            'method' => PaymentMethod::CASH->value,
        ], $manager);
        $this->assertSame('PAY-000001', $firstPaymentResult['payment']->payment_code);

        $firstRefundResult = $baseService->refundPayment($firstPaymentResult['payment'], [
            'amount' => 1000,
            'reason' => 'Initial refund on reservation 1',
            'method' => PaymentMethod::CASH->value,
        ], $manager);
        $this->assertSame('REF-000001', $firstRefundResult['refund']->payment_code);

        // Subclass simulates a concurrent process claiming PAY-000001 / REF-000001 right before INSERT
        $collidingService = new class extends PaymentService
        {
            /** @var array<string, int> */
            public array $callsByPrefix = [];

            protected function generateNextPaymentCode(string $prefix, int $minSequence = 0): string
            {
                $this->callsByPrefix[$prefix] = ($this->callsByPrefix[$prefix] ?? 0) + 1;

                if ($this->callsByPrefix[$prefix] === 1) {
                    return sprintf('%s-%06d', $prefix, 1);
                }

                return parent::generateNextPaymentCode($prefix, $minSequence);
            }
        };

        // Payment collision on PAY-000001 recovers cleanly and persists PAY-000002
        $secondPaymentResult = $collidingService->recordPayment($ctx2['reservation'], [
            'amount' => 5000,
            'method' => PaymentMethod::CASH->value,
        ], $manager);

        $this->assertSame('PAY-000002', $secondPaymentResult['payment']->payment_code);
        $this->assertSame(2, $collidingService->callsByPrefix['PAY']);
        $this->assertSame(PaymentStatus::PAID, $ctx2['reservation']->fresh()->payment_status);

        // Refund collision on REF-000001 recovers cleanly and persists REF-000002
        $secondRefundResult = $collidingService->refundPayment($secondPaymentResult['payment'], [
            'amount' => 1500,
            'reason' => 'Concurrent refund on reservation 2',
            'method' => PaymentMethod::CASH->value,
        ], $manager);

        $this->assertSame('REF-000002', $secondRefundResult['refund']->payment_code);
        $this->assertSame(2, $collidingService->callsByPrefix['REF']);
        $this->assertSame(PaymentStatus::PARTIAL, $ctx2['reservation']->fresh()->payment_status);

        // Unrelated QueryException (foreign key failure on invalid guest_id at DB insert time) MUST NOT retry
        $countingService = new class extends PaymentService
        {
            public int $attempts = 0;

            protected function generateNextPaymentCode(string $prefix, int $minSequence = 0): string
            {
                $this->attempts++;

                return parent::generateNextPaymentCode($prefix, $minSequence);
            }
        };

        $ctx3 = $this->createBookedReservation(ratePerNight: 2000.00, nights: 1);

        Payment::creating(static function (Payment $payment): void {
            $payment->guest_id = 999999;
        });

        try {
            $countingService->recordPayment($ctx3['reservation'], [
                'amount' => 2000,
                'method' => PaymentMethod::CASH->value,
            ], $manager);

            $this->fail('Expected QueryException for invalid guest_id foreign key was not thrown.');
        } catch (QueryException) {
            $this->assertSame(1, $countingService->attempts);
        } finally {
            Payment::flushEventListeners();
        }
    }

    public function test_zero_total_and_positive_total_reservation_payment_status_derivation(): void
    {
        $service = app(PaymentService::class);

        // Zero-total reservation rules (L2)
        $this->assertSame(PaymentStatus::UNPAID, $service->derivePaymentStatus(0, 0, 0));
        $this->assertSame(PaymentStatus::PAID, $service->derivePaymentStatus(0, 10000, 0));
        $this->assertSame(PaymentStatus::REFUNDED, $service->derivePaymentStatus(0, 0, 10000));

        // Positive-total reservation rules preserved
        $this->assertSame(PaymentStatus::UNPAID, $service->derivePaymentStatus(50000, 0, 0));
        $this->assertSame(PaymentStatus::PARTIAL, $service->derivePaymentStatus(50000, 25000, 0));
        $this->assertSame(PaymentStatus::PAID, $service->derivePaymentStatus(50000, 50000, 0));
        $this->assertSame(PaymentStatus::PAID, $service->derivePaymentStatus(50000, 75000, 0));
        $this->assertSame(PaymentStatus::REFUNDED, $service->derivePaymentStatus(50000, 0, 50000));

        // End-to-end API verification: paid reservation switched to a complimentary (0.00) room type stays 'paid'
        $manager = User::factory()->manager()->create();
        $ctx = $this->createBookedReservation(ratePerNight: 3000.00, nights: 1); // Total: 3,000.00
        $reservation = $ctx['reservation'];

        $compRoomType = RoomType::query()->create([
            'name' => 'Complimentary Suite '.uniqid(),
            'base_price' => 0.00,
            'max_occupancy' => 2,
            'bed_type' => '1 King Bed',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        Room::query()->create([
            'room_type_id' => $compRoomType->id,
            'room_number' => (string) random_int(700, 799),
            'floor' => 7,
            'status' => RoomStatus::AVAILABLE,
        ]);

        Sanctum::actingAs($manager);

        // Zero-total reservation with zero payments reports 'unpaid'
        $zeroCtx = $this->createBookedReservation(ratePerNight: 0.00, nights: 1);
        $this->getJson("/api/reservations/{$zeroCtx['reservation']->id}/payments")
            ->assertOk()
            ->assertJsonPath('summary.total_amount', 0)
            ->assertJsonPath('summary.payment_status', PaymentStatus::UNPAID->value);

        // Paid reservation switched to complimentary 0.00 room type keeps 'paid' (not 'partial')
        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 3000,
            'method' => PaymentMethod::CASH->value,
        ])
            ->assertCreated()
            ->assertJsonPath('summary.payment_status', PaymentStatus::PAID->value);

        $this->patchJson("/api/reservations/{$reservation->id}", [
            'rooms' => [
                ['room_type_id' => $compRoomType->id],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.total_amount', 0)
            ->assertJsonPath('data.payment_status', PaymentStatus::PAID->value);
    }

    public function test_payment_index_summary_covers_all_pages_filters_refunds_voids_and_outstanding_balance(): void
    {
        $manager = User::factory()->manager()->create();

        // Res A: 1234.57 * 2 = 2469.14 -> paid 1000.55 (cash) + 1468.59 (card), refunded 200.14 (card) => net_paid 2269.00, outstanding 200.14
        $ctxA = $this->createBookedReservation(ratePerNight: 1234.57, nights: 2);
        $resA = $ctxA['reservation'];

        // Res B: 3000.00 * 1 = 3000.00 -> paid 1500.25 (online) + 500.00 (cash, voided) => net_paid 1500.25, outstanding 1499.75
        $ctxB = $this->createBookedReservation(ratePerNight: 3000.00, nights: 1);
        $resB = $ctxB['reservation'];

        // Res C: 2500.10 * 1 = 2500.10 -> 0 payments (unpaid) => outstanding 2500.10
        $ctxC = $this->createBookedReservation(ratePerNight: 2500.10, nights: 1);
        $resC = $ctxC['reservation'];

        // Res D: 4000.00 * 1 = 4000.00 -> cancelled (excluded from collectible outstanding balance)
        $ctxD = $this->createBookedReservation(ratePerNight: 4000.00, nights: 1);
        $ctxD['reservation']->forceFill(['status' => ReservationStatus::CANCELLED])->save();

        Sanctum::actingAs($manager);

        $this->postJson("/api/reservations/{$resA->id}/payments", [
            'amount' => 1000.55,
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        $resACard = $this->postJson("/api/reservations/{$resA->id}/payments", [
            'amount' => 1468.59,
            'method' => PaymentMethod::CARD->value,
            'reference_number' => 'CARD-SUM-1001',
        ])->assertCreated();

        $this->postJson("/api/payments/{$resACard->json('data.id')}/refund", [
            'amount' => 200.14,
            'reason' => 'Rate adjustment',
            'method' => PaymentMethod::CARD->value,
            'reference_number' => 'REF-SUM-1001',
        ])->assertCreated();

        $this->postJson("/api/reservations/{$resB->id}/payments", [
            'amount' => 1500.25,
            'method' => PaymentMethod::ONLINE->value,
            'reference_number' => 'ONL-SUM-2001',
        ])->assertCreated();

        $voidTarget = $this->postJson("/api/reservations/{$resB->id}/payments", [
            'amount' => 500.00,
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        $this->postJson("/api/payments/{$voidTarget->json('data.id')}/void", [
            'void_reason' => 'Duplicate entry',
        ])->assertOk();

        // 1) Unfiltered paginated request (per_page=2) must return full-dataset summary identically on page 1 and page 2
        $expectedUnfilteredSummary = [
            'total_transactions' => 5,
            'total_collected' => 3969.39,
            'total_refunded' => 200.14,
            'net_collected' => 3769.25,
            'total_outstanding_balance' => 4199.99,
            'by_method' => [
                'cash' => 2,
                'card' => 2,
                'online' => 1,
            ],
            'by_transaction_type' => [
                'payment' => 4,
                'refund' => 1,
            ],
            'by_status' => [
                'completed' => 4,
                'voided' => 1,
            ],
        ];

        $page1 = $this->getJson('/api/payments?per_page=2&page=1')->assertOk();
        $page1->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('summary', $expectedUnfilteredSummary);

        $page2 = $this->getJson('/api/payments?per_page=2&page=2')->assertOk();
        $page2->assertJsonCount(2, 'data')
            ->assertJsonPath('summary', $expectedUnfilteredSummary);

        // 2) Method filter ('cash') aggregates only cash transactions, while outstanding balance uses matched reservations' full completed ledgers (Res A: 200.14 + Res B: 1499.75 = 1699.89)
        $cashFiltered = $this->getJson('/api/payments?method=cash')->assertOk();
        $cashFiltered->assertJsonCount(2, 'data')
            ->assertJsonPath('summary', [
                'total_transactions' => 2,
                'total_collected' => 1000.55,
                'total_refunded' => 0,
                'net_collected' => 1000.55,
                'total_outstanding_balance' => 1699.89,
                'by_method' => [
                    'cash' => 2,
                    'card' => 0,
                    'online' => 0,
                ],
                'by_transaction_type' => [
                    'payment' => 2,
                    'refund' => 0,
                ],
                'by_status' => [
                    'completed' => 1,
                    'voided' => 1,
                ],
            ]);

        // 3) Reservation filter on unpaid reservation with 0 payments still reports its exact outstanding balance
        $unpaidFiltered = $this->getJson("/api/payments?reservation_id={$resC->id}")->assertOk();
        $unpaidFiltered->assertJsonCount(0, 'data')
            ->assertJsonPath('summary.total_transactions', 0)
            ->assertJsonPath('summary.total_collected', 0)
            ->assertJsonPath('summary.total_refunded', 0)
            ->assertJsonPath('summary.net_collected', 0)
            ->assertJsonPath('summary.total_outstanding_balance', 2500.1);

        // 4) Search filter by reservation code aligns ledger summary and outstanding balance
        $searchFiltered = $this->getJson("/api/payments?search={$resA->reservation_code}")->assertOk();
        $searchFiltered->assertJsonCount(3, 'data')
            ->assertJsonPath('summary.total_transactions', 3)
            ->assertJsonPath('summary.total_collected', 2469.14)
            ->assertJsonPath('summary.total_refunded', 200.14)
            ->assertJsonPath('summary.net_collected', 2269)
            ->assertJsonPath('summary.total_outstanding_balance', 200.14);
    }

    public function test_payment_index_summary_handles_empty_dataset_and_status_type_guest_and_date_filters(): void
    {
        $manager = User::factory()->manager()->create();
        Sanctum::actingAs($manager);

        // 1) Empty database returns zero summary cleanly
        $this->getJson('/api/payments')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('summary', [
                'total_transactions' => 0,
                'total_collected' => 0,
                'total_refunded' => 0,
                'net_collected' => 0,
                'total_outstanding_balance' => 0,
                'by_method' => [
                    'cash' => 0,
                    'card' => 0,
                    'online' => 0,
                ],
                'by_transaction_type' => [
                    'payment' => 0,
                    'refund' => 0,
                ],
                'by_status' => [
                    'completed' => 0,
                    'voided' => 0,
                ],
            ]);

        // Seed two distinct guests with transactions on different dates
        $ctx1 = $this->createBookedReservation(ratePerNight: 2000.00, nights: 1); // Total 2000.00
        $res1 = $ctx1['reservation'];
        $guest1 = $ctx1['guest'];

        $ctx2 = $this->createBookedReservation(ratePerNight: 3000.50, nights: 1); // Total 3000.50
        $res2 = $ctx2['reservation'];
        $guest2 = $ctx2['guest'];

        // Guest 1: 1200.00 cash on 2026-12-10, 250.50 refund on 2026-12-12, 400.00 cash voided on 2026-12-14
        // Net paid: 949.50, outstanding: 1050.50
        $g1Pay = $this->postJson("/api/reservations/{$res1->id}/payments", [
            'amount' => 1200.00,
            'method' => PaymentMethod::CASH->value,
            'paid_at' => '2026-12-10 10:00:00',
        ])->assertCreated();

        $this->postJson("/api/payments/{$g1Pay->json('data.id')}/refund", [
            'amount' => 250.50,
            'reason' => 'Service credit',
            'method' => PaymentMethod::CASH->value,
            'paid_at' => '2026-12-12 11:00:00',
        ])->assertCreated();

        $g1Void = $this->postJson("/api/reservations/{$res1->id}/payments", [
            'amount' => 400.00,
            'method' => PaymentMethod::CASH->value,
            'paid_at' => '2026-12-14 09:00:00',
        ])->assertCreated();

        $this->postJson("/api/payments/{$g1Void->json('data.id')}/void", [
            'void_reason' => 'Mistyped amount',
        ])->assertOk();

        // Guest 2: 1000.25 online on 2026-12-20 => outstanding 2000.25
        $this->postJson("/api/reservations/{$res2->id}/payments", [
            'amount' => 1000.25,
            'method' => PaymentMethod::ONLINE->value,
            'reference_number' => 'ONL-DATE-9001',
            'paid_at' => '2026-12-20 15:00:00',
        ])->assertCreated();

        // 2) status=voided filter excludes voided amount from totals while preserving reservation's authoritative balance
        $this->getJson('/api/payments?status=voided')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('summary.total_transactions', 1)
            ->assertJsonPath('summary.total_collected', 0)
            ->assertJsonPath('summary.total_refunded', 0)
            ->assertJsonPath('summary.net_collected', 0)
            ->assertJsonPath('summary.total_outstanding_balance', 1050.5)
            ->assertJsonPath('summary.by_status', ['completed' => 0, 'voided' => 1]);

        // 3) transaction_type=refund filter
        $this->getJson('/api/payments?transaction_type=refund')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('summary.total_transactions', 1)
            ->assertJsonPath('summary.total_collected', 0)
            ->assertJsonPath('summary.total_refunded', 250.5)
            ->assertJsonPath('summary.net_collected', -250.5)
            ->assertJsonPath('summary.total_outstanding_balance', 1050.5)
            ->assertJsonPath('summary.by_transaction_type', ['payment' => 0, 'refund' => 1]);

        // 4) guest_id filter isolates Guest 2
        $this->getJson("/api/payments?guest_id={$guest2->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('summary.total_transactions', 1)
            ->assertJsonPath('summary.total_collected', 1000.25)
            ->assertJsonPath('summary.total_refunded', 0)
            ->assertJsonPath('summary.net_collected', 1000.25)
            ->assertJsonPath('summary.total_outstanding_balance', 2000.25);

        // 5) paid_from and paid_to date range filters (2026-12-11..2026-12-15 matches Guest 1's refund + voided payment)
        $this->getJson('/api/payments?paid_from=2026-12-11&paid_to=2026-12-15')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('summary.total_transactions', 2)
            ->assertJsonPath('summary.total_collected', 0)
            ->assertJsonPath('summary.total_refunded', 250.5)
            ->assertJsonPath('summary.net_collected', -250.5)
            ->assertJsonPath('summary.total_outstanding_balance', 1050.5)
            ->assertJsonPath('summary.by_status', ['completed' => 1, 'voided' => 1]);

        // Sanity check Guest 1 direct filter
        $this->getJson("/api/payments?guest_id={$guest1->id}")
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('summary.net_collected', 949.5)
            ->assertJsonPath('summary.total_outstanding_balance', 1050.5);
    }

    public function test_duplicate_payment_and_refund_reference_numbers_are_rejected_across_reservations_and_normalized_consistently(): void
    {
        $manager = User::factory()->manager()->create();
        $ctxA = $this->createBookedReservation(ratePerNight: 5000.00, nights: 2); // 10,000.00
        $ctxB = $this->createBookedReservation(ratePerNight: 4000.00, nights: 2); // 8,000.00
        $resA = $ctxA['reservation'];
        $resB = $ctxB['reservation'];

        Sanctum::actingAs($manager);

        // Record first payment on Res A with extra leading/trailing and internal whitespace
        $payA1 = $this->postJson("/api/reservations/{$resA->id}/payments", [
            'amount' => 4000,
            'method' => PaymentMethod::CARD->value,
            'reference_number' => '  TXN   DUP-1001  ',
        ]);

        $payA1->assertCreated()
            ->assertJsonPath('data.reference_number', 'TXN DUP-1001');

        $paymentsBefore = Payment::query()->count();
        $logsBefore = ActivityLog::query()->count();

        // 1) Duplicate within the same reservation (different casing & spacing) MUST fail with 422 and zero mutations
        $this->postJson("/api/reservations/{$resA->id}/payments", [
            'amount' => 2000,
            'method' => PaymentMethod::ONLINE->value,
            'reference_number' => 'txn dup-1001',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reference_number']);

        $this->assertSame($paymentsBefore, Payment::query()->count());
        $this->assertSame($logsBefore, ActivityLog::query()->count());
        $this->assertSame(PaymentStatus::PARTIAL, $resA->fresh()->payment_status);

        // 2) Duplicate across a different reservation MUST fail with 422 and zero mutations
        $this->postJson("/api/reservations/{$resB->id}/payments", [
            'amount' => 3000,
            'method' => PaymentMethod::CARD->value,
            'reference_number' => '  txn   DUP-1001 ',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reference_number']);

        $this->assertSame($paymentsBefore, Payment::query()->count());
        $this->assertSame($logsBefore, ActivityLog::query()->count());
        $this->assertSame(PaymentStatus::UNPAID, $resB->fresh()->payment_status);

        // 3) Refund reusing an active payment reference MUST fail with 422 and zero mutations
        $this->postJson("/api/payments/{$payA1->json('data.id')}/refund", [
            'amount' => 1000,
            'reason' => 'Attempted reuse of payment ref',
            'method' => PaymentMethod::CARD->value,
            'reference_number' => 'txn dup-1001',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reference_number']);

        $this->assertSame($paymentsBefore, Payment::query()->count());
        $this->assertSame($logsBefore, ActivityLog::query()->count());

        // Record a legitimate refund on Res A with a unique reference
        $refundA1 = $this->postJson("/api/payments/{$payA1->json('data.id')}/refund", [
            'amount' => 1000,
            'reason' => 'Legitimate partial refund',
            'method' => PaymentMethod::CARD->value,
            'reference_number' => '  REF  DUP-2001 ',
        ]);

        $refundA1->assertCreated()
            ->assertJsonPath('data.reference_number', 'REF DUP-2001');

        $paymentsBeforeRefundDup = Payment::query()->count();
        $logsBeforeRefundDup = ActivityLog::query()->count();

        // 4) Duplicate refund reference on the same payment MUST fail with 422 and zero mutations
        $this->postJson("/api/payments/{$payA1->json('data.id')}/refund", [
            'amount' => 500,
            'reason' => 'Duplicate refund ref',
            'method' => PaymentMethod::CARD->value,
            'reference_number' => 'ref dup-2001',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reference_number']);

        // 5) Payment on another reservation reusing an active refund reference MUST fail with 422 and zero mutations
        $this->postJson("/api/reservations/{$resB->id}/payments", [
            'amount' => 2000,
            'method' => PaymentMethod::ONLINE->value,
            'reference_number' => 'REF DUP-2001',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reference_number']);

        // 6) Service-layer authoritative check (bypassing FormRequest) MUST also reject duplicates with zero mutations
        try {
            app(PaymentService::class)->recordPayment($resB, [
                'amount' => 2000,
                'method' => PaymentMethod::CARD->value,
                'reference_number' => '  TXN DUP-1001 ',
            ], $manager);
            $this->fail('Expected PaymentService::recordPayment() to reject duplicate reference number.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reference_number', $e->errors());
        }

        try {
            app(PaymentService::class)->refundPayment(Payment::query()->findOrFail($payA1->json('data.id')), [
                'amount' => 500,
                'reason' => 'Direct service duplicate refund ref',
                'method' => PaymentMethod::CARD->value,
                'reference_number' => 'ref   dup-2001',
            ], $manager);
            $this->fail('Expected PaymentService::refundPayment() to reject duplicate reference number.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reference_number', $e->errors());
        }

        $this->assertSame($paymentsBeforeRefundDup, Payment::query()->count());
        $this->assertSame($logsBeforeRefundDup, ActivityLog::query()->count());
        $this->assertSame(PaymentStatus::UNPAID, $resB->fresh()->payment_status);
    }

    public function test_voided_payment_reference_number_can_be_reused_safely_while_voided_history_is_preserved(): void
    {
        $manager = User::factory()->manager()->create();
        $ctx = $this->createBookedReservation(ratePerNight: 4000.00, nights: 2); // 8,000.00
        $reservation = $ctx['reservation'];

        Sanctum::actingAs($manager);

        $mistypedPayment = $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 3000,
            'method' => PaymentMethod::CARD->value,
            'reference_number' => 'POS-TERM-7788',
        ])->assertCreated();

        // Active reference cannot be reused before voiding
        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 4000,
            'method' => PaymentMethod::CARD->value,
            'reference_number' => 'pos-term-7788',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reference_number']);

        // Manager voids the mistyped payment (financial record & audit trail preserved)
        $this->postJson("/api/payments/{$mistypedPayment->json('data.id')}/void", [
            'void_reason' => 'Mistyped amount on POS slip',
        ])->assertOk();

        // Re-recording the corrected payment using the same real POS reference succeeds
        $correctedPayment = $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 4000,
            'method' => PaymentMethod::CARD->value,
            'reference_number' => 'POS-TERM-7788',
        ]);

        $correctedPayment->assertCreated()
            ->assertJsonPath('data.reference_number', 'POS-TERM-7788')
            ->assertJsonPath('summary.net_paid', 4000)
            ->assertJsonPath('summary.payment_status', PaymentStatus::PARTIAL->value);

        // Once active again, another attempt with the same reference is rejected
        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 1000,
            'method' => PaymentMethod::CARD->value,
            'reference_number' => 'POS-TERM-7788',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reference_number']);

        // Both the original voided record and the replacement completed record are preserved
        $this->assertDatabaseHas('payments', [
            'id' => $mistypedPayment->json('data.id'),
            'status' => PaymentRecordStatus::VOIDED->value,
            'reference_number' => 'POS-TERM-7788',
        ]);
        $this->assertDatabaseHas('payments', [
            'id' => $correctedPayment->json('data.id'),
            'status' => PaymentRecordStatus::COMPLETED->value,
            'reference_number' => 'POS-TERM-7788',
        ]);
    }

    public function test_reference_advisory_lock_lifecycle_releases_on_success_failure_and_blocks_on_lock_timeout(): void
    {
        $manager = User::factory()->manager()->create();
        $ctx1 = $this->createBookedReservation(ratePerNight: 3000.00, nights: 1);
        $ctx2 = $this->createBookedReservation(ratePerNight: 3000.00, nights: 1);

        $instrumentedService = new class extends PaymentService
        {
            public bool $shouldAcquireLock = true;

            /** @var list<string> */
            public array $acquiredLocks = [];

            /** @var list<string> */
            public array $releasedLocks = [];

            protected function acquireReferenceAdvisoryLock(string $lockName, int $timeoutSeconds = 10): bool
            {
                if (! $this->shouldAcquireLock) {
                    return false;
                }

                $this->acquiredLocks[] = $lockName;

                return true;
            }

            protected function releaseReferenceAdvisoryLock(string $lockName): void
            {
                $this->releasedLocks[] = $lockName;
            }
        };

        // 1) Success path acquires and releases lock cleanly
        $result = $instrumentedService->recordPayment($ctx1['reservation'], [
            'amount' => 3000,
            'method' => PaymentMethod::CARD->value,
            'reference_number' => '  LOCK-REF-01 ',
        ], $manager);

        $this->assertCount(1, $instrumentedService->acquiredLocks);
        $this->assertSame($instrumentedService->acquiredLocks, $instrumentedService->releasedLocks);
        $this->assertLessThanOrEqual(64, strlen($instrumentedService->acquiredLocks[0]));

        // 2) Duplicate validation failure inside transaction still releases lock cleanly
        try {
            $instrumentedService->recordPayment($ctx2['reservation'], [
                'amount' => 3000,
                'method' => PaymentMethod::CARD->value,
                'reference_number' => 'lock-ref-01',
            ], $manager);
            $this->fail('Expected ValidationException for duplicate reference.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reference_number', $e->errors());
        }

        $this->assertCount(2, $instrumentedService->acquiredLocks);
        $this->assertSame($instrumentedService->acquiredLocks[0], $instrumentedService->acquiredLocks[1]);
        $this->assertSame($instrumentedService->acquiredLocks, $instrumentedService->releasedLocks);

        // 3) Unexpected DB exception still releases lock cleanly
        Payment::creating(static function (Payment $payment): void {
            $payment->guest_id = 999999;
        });

        try {
            $instrumentedService->recordPayment($ctx2['reservation'], [
                'amount' => 3000,
                'method' => PaymentMethod::CARD->value,
                'reference_number' => 'LOCK-REF-ERR',
            ], $manager);
            $this->fail('Expected QueryException for invalid guest_id.');
        } catch (QueryException) {
            // Expected
        } finally {
            Payment::flushEventListeners();
        }

        $this->assertCount(3, $instrumentedService->acquiredLocks);
        $this->assertSame($instrumentedService->acquiredLocks, $instrumentedService->releasedLocks);

        // 4) Lock contention timeout fails closed with ValidationException, zero mutations, and does not release unacquired lock
        $paymentsBefore = Payment::query()->count();
        $logsBefore = ActivityLog::query()->count();
        $instrumentedService->shouldAcquireLock = false;

        try {
            $instrumentedService->recordPayment($ctx2['reservation'], [
                'amount' => 3000,
                'method' => PaymentMethod::CARD->value,
                'reference_number' => 'LOCK-REF-CONTENDED',
            ], $manager);
            $this->fail('Expected ValidationException when advisory lock cannot be acquired.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reference_number', $e->errors());
        }

        $this->assertCount(3, $instrumentedService->acquiredLocks);
        $this->assertCount(3, $instrumentedService->releasedLocks);
        $this->assertSame($paymentsBefore, Payment::query()->count());
        $this->assertSame($logsBefore, ActivityLog::query()->count());
        $this->assertSame(PaymentStatus::UNPAID, $ctx2['reservation']->fresh()->payment_status);

        // 5) Refund path also acquires and releases lock cleanly on success
        $instrumentedService->shouldAcquireLock = true;
        $instrumentedService->refundPayment($result['payment'], [
            'amount' => 500,
            'reason' => 'Refund lock test',
            'method' => PaymentMethod::CARD->value,
            'reference_number' => 'LOCK-REF-REFUND-01',
        ], $manager);

        $this->assertCount(4, $instrumentedService->acquiredLocks);
        $this->assertSame($instrumentedService->acquiredLocks, $instrumentedService->releasedLocks);
    }

    public function test_multiple_payments_on_one_reservation_track_partial_refunds_independently_and_prevent_over_refunding(): void
    {
        $manager = User::factory()->manager()->create();
        $ctx = $this->createBookedReservation(ratePerNight: 5000.00, nights: 2); // Total: 10,000.00
        $reservation = $ctx['reservation'];

        Sanctum::actingAs($manager);

        $pay1 = $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 4000,
            'method' => PaymentMethod::CARD->value,
            'reference_number' => 'MULTI-PAY-01',
        ])->assertCreated();

        $pay2 = $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 6000,
            'method' => PaymentMethod::ONLINE->value,
            'reference_number' => 'MULTI-PAY-02',
        ])->assertCreated();

        $pay1Id = (int) $pay1->json('data.id');
        $pay2Id = (int) $pay2->json('data.id');

        // Partial refund of 2,500 against pay1 -> pay1 has 1,500 remaining; pay2 still has 6,000 remaining
        $this->postJson("/api/payments/{$pay1Id}/refund", [
            'amount' => 2500,
            'reason' => 'First partial refund on pay1',
            'method' => PaymentMethod::CARD->value,
            'reference_number' => 'MULTI-REF-01',
        ])->assertCreated();

        $this->getJson("/api/payments/{$pay1Id}")
            ->assertOk()
            ->assertJsonPath('remaining_refundable_amount', 1500);

        $this->getJson("/api/payments/{$pay2Id}")
            ->assertOk()
            ->assertJsonPath('remaining_refundable_amount', 6000);

        // Attempting to refund 2,000 against pay1 MUST fail even though reservation net_paid is 7,500
        $paymentsBefore = Payment::query()->count();
        $logsBefore = ActivityLog::query()->count();

        $this->postJson("/api/payments/{$pay1Id}/refund", [
            'amount' => 2000,
            'reason' => 'Over-refund on pay1 using pay2 balance',
            'method' => PaymentMethod::CARD->value,
            'reference_number' => 'MULTI-REF-OVER',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount']);

        $this->assertSame($paymentsBefore, Payment::query()->count());
        $this->assertSame($logsBefore, ActivityLog::query()->count());

        // Refund remaining 1,500 on pay1 and partial 1,000 on pay2 -> both succeed with exact totals
        $this->postJson("/api/payments/{$pay1Id}/refund", [
            'amount' => 1500,
            'reason' => 'Final refund on pay1',
            'method' => PaymentMethod::CARD->value,
            'reference_number' => 'MULTI-REF-02',
        ])->assertCreated();

        $this->postJson("/api/payments/{$pay2Id}/refund", [
            'amount' => 1000,
            'reason' => 'Partial refund on pay2',
            'method' => PaymentMethod::ONLINE->value,
            'reference_number' => 'MULTI-REF-03',
        ])
            ->assertCreated()
            ->assertJsonPath('summary.total_paid', 10000)
            ->assertJsonPath('summary.total_refunded', 5000)
            ->assertJsonPath('summary.net_paid', 5000)
            ->assertJsonPath('summary.payment_status', PaymentStatus::PARTIAL->value);

        $this->getJson("/api/payments/{$pay1Id}")->assertOk()->assertJsonPath('remaining_refundable_amount', 0);
        $this->getJson("/api/payments/{$pay2Id}")->assertOk()->assertJsonPath('remaining_refundable_amount', 5000);
    }

    public function test_missing_or_inconsistent_refund_activity_logs_fail_closed_for_refunds_and_voids(): void
    {
        $manager = User::factory()->manager()->create();
        $ctx = $this->createBookedReservation(ratePerNight: 5000.00, nights: 2); // 10,000.00
        $reservation = $ctx['reservation'];

        Sanctum::actingAs($manager);

        $pay1 = $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 5000,
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        $pay2 = $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 5000,
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        $pay1Id = (int) $pay1->json('data.id');
        $pay2Id = (int) $pay2->json('data.id');

        $refund1 = $this->postJson("/api/payments/{$pay1Id}/refund", [
            'amount' => 5000,
            'reason' => 'Full refund of payment 1',
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        $refund1Id = (int) $refund1->json('data.id');

        // Scenario A: Missing refund-side (`refunded`) ActivityLog while `refund_recorded` still exists
        $refundedLog = ActivityLog::query()
            ->where('subject_type', Payment::class)
            ->where('subject_id', $refund1Id)
            ->where('event', 'refunded')
            ->firstOrFail();

        $refundedLogData = $refundedLog->only(['subject_type', 'subject_id', 'event', 'description', 'properties', 'causer_id']);
        $refundedLog->delete();

        $paymentsBefore = Payment::query()->count();
        $logsBefore = ActivityLog::query()->count();

        // Read endpoint fails closed (0 refundable)
        $this->getJson("/api/payments/{$pay1Id}")
            ->assertOk()
            ->assertJsonPath('remaining_refundable_amount', 0);

        // Additional refunds on pay1 or pay2 MUST be blocked with zero mutations
        $this->postJson("/api/payments/{$pay1Id}/refund", [
            'amount' => 1000,
            'reason' => 'Should fail closed',
            'method' => PaymentMethod::CASH->value,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);

        $this->postJson("/api/payments/{$pay2Id}/refund", [
            'amount' => 1000,
            'reason' => 'Should fail closed on same reservation',
            'method' => PaymentMethod::CASH->value,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);

        // Voiding pay1 or pay2 MUST also be blocked with zero mutations
        $this->postJson("/api/payments/{$pay1Id}/void", [
            'void_reason' => 'Should fail closed on void',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);

        $this->postJson("/api/payments/{$pay2Id}/void", [
            'void_reason' => 'Should fail closed on pay2 void',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);

        $this->assertSame($paymentsBefore, Payment::query()->count());
        $this->assertSame($logsBefore, ActivityLog::query()->count());

        // Scenario B: Inconsistent `refunded` log pointing to pay2 while `refund_recorded` points to pay1
        $conflictingProperties = $refundedLogData['properties'];
        $conflictingProperties['original_payment_id'] = $pay2Id;
        $conflictingProperties['original_payment_code'] = $pay2->json('data.payment_code');

        $conflictingLog = ActivityLog::query()->create([
            ...$refundedLogData,
            'properties' => $conflictingProperties,
        ]);

        $paymentsBeforeConflict = Payment::query()->count();
        $logsBeforeConflict = ActivityLog::query()->count();

        $this->postJson("/api/payments/{$pay1Id}/refund", [
            'amount' => 500,
            'reason' => 'Conflicting audit linkage',
            'method' => PaymentMethod::CASH->value,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);

        $this->postJson("/api/payments/{$pay1Id}/void", [
            'void_reason' => 'Conflicting audit linkage void',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);

        $this->assertSame($paymentsBeforeConflict, Payment::query()->count());
        $this->assertSame($logsBeforeConflict, ActivityLog::query()->count());

        // Scenario C: Missing `refund_recorded` side while `refunded` side is restored
        $conflictingLog->delete();
        ActivityLog::query()->create($refundedLogData);
        ActivityLog::query()
            ->where('subject_type', Payment::class)
            ->where('subject_id', $pay1Id)
            ->where('event', 'refund_recorded')
            ->delete();

        $paymentsBeforeMissingRecorded = Payment::query()->count();
        $logsBeforeMissingRecorded = ActivityLog::query()->count();

        $this->getJson("/api/payments/{$pay1Id}")
            ->assertOk()
            ->assertJsonPath('remaining_refundable_amount', 0);

        $this->postJson("/api/payments/{$pay1Id}/refund", [
            'amount' => 500,
            'reason' => 'Missing refund_recorded side',
            'method' => PaymentMethod::CASH->value,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);

        $this->postJson("/api/payments/{$pay1Id}/void", [
            'void_reason' => 'Missing refund_recorded side void',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);

        $this->assertSame($paymentsBeforeMissingRecorded, Payment::query()->count());
        $this->assertSame($logsBeforeMissingRecorded, ActivityLog::query()->count());
    }

    public function test_orphan_completed_refund_blocks_further_refunds_and_voids_even_when_notes_mention_original_code(): void
    {
        $manager = User::factory()->manager()->create();
        $ctx = $this->createBookedReservation(ratePerNight: 5000.00, nights: 2); // 10,000.00
        $reservation = $ctx['reservation'];

        Sanctum::actingAs($manager);

        $pay1 = $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 5000,
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        $pay2 = $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 5000,
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        $pay1Id = (int) $pay1->json('data.id');
        $pay2Id = (int) $pay2->json('data.id');

        // Insert an orphan completed refund with NO ActivityLog records (even though notes contain "Refund for PAY-000001: ...")
        $orphanRefund = Payment::query()->create([
            'payment_code' => 'REF-999001',
            'reservation_id' => $reservation->id,
            'guest_id' => $ctx['guest']->id,
            'transaction_type' => PaymentTransactionType::REFUND,
            'method' => PaymentMethod::CASH,
            'amount' => '5000.00',
            'status' => PaymentRecordStatus::COMPLETED,
            'paid_at' => now(),
            'notes' => "Refund for {$pay1->json('data.payment_code')}: Orphaned historical refund without audit log",
            'received_by' => $manager->id,
        ]);

        $paymentsBefore = Payment::query()->count();
        $logsBefore = ActivityLog::query()->count();
        $statusBefore = $reservation->fresh()->payment_status;

        // Remaining refundable fails closed to 0 on both payments
        $this->getJson("/api/payments/{$pay1Id}")
            ->assertOk()
            ->assertJsonPath('remaining_refundable_amount', 0);

        $this->getJson("/api/payments/{$pay2Id}")
            ->assertOk()
            ->assertJsonPath('remaining_refundable_amount', 0);

        // Attempting additional refund against pay1 or pay2 MUST fail closed with zero mutations
        $this->postJson("/api/payments/{$pay1Id}/refund", [
            'amount' => 1000,
            'reason' => 'Must not over-refund pay1 when refund log is missing',
            'method' => PaymentMethod::CASH->value,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);

        $this->postJson("/api/payments/{$pay2Id}/refund", [
            'amount' => 1000,
            'reason' => 'Must fail closed across reservation',
            'method' => PaymentMethod::CASH->value,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);

        // Attempting to void pay1, pay2, or the orphan refund itself MUST fail closed with zero mutations
        $this->postJson("/api/payments/{$pay1Id}/void", [
            'void_reason' => 'Must not void pay1 with orphan refund',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);

        $this->postJson("/api/payments/{$orphanRefund->id}/void", [
            'void_reason' => 'Must not void while reservation refund history is unreconciled',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);

        $this->assertSame($paymentsBefore, Payment::query()->count());
        $this->assertSame($logsBefore, ActivityLog::query()->count());
        $this->assertSame($statusBefore, $reservation->fresh()->payment_status);
        $this->assertSame(PaymentRecordStatus::COMPLETED, $orphanRefund->fresh()->status);
    }

    public function test_payment_guest_ownership_enforces_reservation_association_and_allows_primary_additional_or_omitted_guest(): void
    {
        $frontDesk = User::factory()->create();
        $ctx = $this->createBookedReservation(ratePerNight: 3000.00, nights: 3); // 9,000.00
        $reservation = $ctx['reservation'];
        $primaryGuest = $ctx['guest'];

        $companionGuest = Guest::query()->create([
            'first_name' => 'Companion',
            'last_name' => 'Guest',
            'email' => 'companion.'.uniqid().'@example.com',
            'phone' => '+63 917 555 2222',
        ]);
        $reservation->guests()->attach($companionGuest->id, ['created_at' => now()]);

        $unrelatedGuest = Guest::query()->create([
            'first_name' => 'Unrelated',
            'last_name' => 'Stranger',
            'email' => 'stranger.'.uniqid().'@example.com',
            'phone' => '+63 917 555 9999',
        ]);

        Sanctum::actingAs($frontDesk);

        // 1) Missing optional guest_id defaults to primary_guest_id
        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 2000,
            'method' => PaymentMethod::CASH->value,
        ])
            ->assertCreated()
            ->assertJsonPath('data.guest_id', $primaryGuest->id);

        // 2) Explicit primary_guest_id succeeds
        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 2000,
            'method' => PaymentMethod::CASH->value,
            'guest_id' => $primaryGuest->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.guest_id', $primaryGuest->id);

        // 3) Explicit additional reservation_guests member succeeds
        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 2000,
            'method' => PaymentMethod::CASH->value,
            'guest_id' => $companionGuest->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.guest_id', $companionGuest->id);

        $paymentsBefore = Payment::query()->count();
        $logsBefore = ActivityLog::query()->count();

        // 4) Unrelated guest rejected with 422 and zero mutations
        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 1000,
            'method' => PaymentMethod::CASH->value,
            'guest_id' => $unrelatedGuest->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['guest_id']);

        // 5) Nonexistent guest rejected with 422 and zero mutations
        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 1000,
            'method' => PaymentMethod::CASH->value,
            'guest_id' => 999999,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['guest_id']);

        // 6) Service-layer authoritative check (bypassing FormRequest) also rejects unrelated guest
        try {
            app(PaymentService::class)->recordPayment($reservation, [
                'amount' => 1000,
                'method' => PaymentMethod::CASH->value,
                'guest_id' => $unrelatedGuest->id,
            ], $frontDesk);
            $this->fail('Expected PaymentService::recordPayment() to reject unrelated guest_id.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('guest_id', $e->errors());
        }

        $this->assertSame($paymentsBefore, Payment::query()->count());
        $this->assertSame($logsBefore, ActivityLog::query()->count());
    }

    public function test_payment_and_refund_timestamp_bounds_and_malformed_filter_inputs_are_validated(): void
    {
        $manager = User::factory()->manager()->create();
        $ctx = $this->createBookedReservation(ratePerNight: 4000.00, nights: 2); // 8,000.00
        $reservation = $ctx['reservation'];

        Sanctum::actingAs($manager);

        // 1) Future payment timestamp rejected
        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 2000,
            'method' => PaymentMethod::CASH->value,
            'paid_at' => now()->addHour()->toIso8601String(),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['paid_at']);

        // 2) Invalid date format rejected
        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 2000,
            'method' => PaymentMethod::CASH->value,
            'paid_at' => 'not-a-valid-date',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['paid_at']);

        // 3) Beyond 366-day historical boundary rejected
        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 2000,
            'method' => PaymentMethod::CASH->value,
            'paid_at' => now()->subDays(PaymentService::MAX_HISTORICAL_DAYS + 2)->toIso8601String(),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['paid_at']);

        // 4) Legitimate historical date within boundary succeeds
        $originalPaidAt = now()->subDays(10)->startOfMinute();
        $paymentResp = $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 4000,
            'method' => PaymentMethod::CASH->value,
            'paid_at' => $originalPaidAt->toIso8601String(),
        ])->assertCreated();

        $paymentId = (int) $paymentResp->json('data.id');

        // 5) Refund dated BEFORE original payment rejected
        $this->postJson("/api/payments/{$paymentId}/refund", [
            'amount' => 1000,
            'reason' => 'Backdated refund before original payment',
            'method' => PaymentMethod::CASH->value,
            'paid_at' => $originalPaidAt->copy()->subMinute()->toIso8601String(),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['paid_at']);

        // 6) Future refund timestamp rejected
        $this->postJson("/api/payments/{$paymentId}/refund", [
            'amount' => 1000,
            'reason' => 'Future refund timestamp',
            'method' => PaymentMethod::CASH->value,
            'paid_at' => now()->addHour()->toIso8601String(),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['paid_at']);

        // 7) Refund on or after original payment timestamp succeeds
        $this->postJson("/api/payments/{$paymentId}/refund", [
            'amount' => 1000,
            'reason' => 'Valid refund timestamp',
            'method' => PaymentMethod::CASH->value,
            'paid_at' => $originalPaidAt->copy()->addHour()->toIso8601String(),
        ])->assertCreated();

        // 8) Malformed non-scalar query params and invalid date filters return 422 (not 500)
        $this->getJson('/api/payments?search[]=invalid&paid_from=not-a-date&paid_to=2026-99-99')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['search', 'paid_from', 'paid_to']);
    }

    public function test_demo_simulator_card_and_online_payments_preserve_partial_payments_overpayment_guard_and_block_raw_card_credentials(): void
    {
        $ctx = $this->createBookedReservation(ratePerNight: 3500.00, nights: 2); // total = 7000
        $reservation = $ctx['reservation'];
        $frontDesk = User::factory()->create();

        Sanctum::actingAs($frontDesk);

        // 1) Raw card & bank account credentials are strictly prohibited and never persisted
        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 3500,
            'method' => PaymentMethod::CARD->value,
            'reference_number' => 'DEMO-CARD-VISA-20261230-0001ABCD',
            'card_number' => '4242424242424242',
            'cvv' => '123',
            'expiry_date' => '12/28',
            'sender_account_number' => '001234561234',
            'account_number' => '009876545678',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['card_number', 'cvv', 'expiry_date', 'sender_account_number', 'account_number']);

        $this->assertDatabaseMissing('payments', ['reservation_id' => $reservation->id]);
        $this->assertSame(PaymentStatus::UNPAID, $reservation->fresh()->payment_status);

        // 2) Successful simulated Card partial payment records cleanly with masked demo note and updates status to Partial
        $cardResp = $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 3500,
            'method' => PaymentMethod::CARD->value,
            'reference_number' => 'DEMO-CARD-VISA-20261230-0002EFGH',
            'notes' => '[DEMO] Card (Visa • BDO • •••• 4242)',
        ]);

        $cardResp->assertCreated()
            ->assertJsonPath('data.method', PaymentMethod::CARD->value)
            ->assertJsonPath('data.reference_number', 'DEMO-CARD-VISA-20261230-0002EFGH')
            ->assertJsonPath('summary.payment_status', PaymentStatus::PARTIAL->value)
            ->assertJsonPath('summary.net_paid', 3500)
            ->assertJsonPath('summary.outstanding_balance', 3500);

        // 3) Overpayment on remaining balance is still blocked by server validation
        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 4000,
            'method' => PaymentMethod::ONLINE->value,
            'reference_number' => 'DEMO-ONLINE-GCASH-20261230-0003IJKL',
            'notes' => '[DEMO] Online (GCash • •••••••5678)',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount']);

        // 4) Successful simulated Online payment settles the remaining balance -> Paid
        $onlineResp = $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 3500,
            'method' => PaymentMethod::ONLINE->value,
            'reference_number' => 'DEMO-ONLINE-GCASH-20261230-0004MNOP',
            'notes' => '[DEMO] Online (GCash • •••••••5678)',
        ]);

        $onlineResp->assertCreated()
            ->assertJsonPath('data.method', PaymentMethod::ONLINE->value)
            ->assertJsonPath('data.reference_number', 'DEMO-ONLINE-GCASH-20261230-0004MNOP')
            ->assertJsonPath('summary.payment_status', PaymentStatus::PAID->value)
            ->assertJsonPath('summary.net_paid', 7000)
            ->assertJsonPath('summary.outstanding_balance', 0);

        $this->assertSame(PaymentStatus::PAID, $reservation->fresh()->payment_status);
    }
}
