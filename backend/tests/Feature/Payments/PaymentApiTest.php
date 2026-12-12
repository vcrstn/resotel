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

        // Unrelated QueryException (foreign key failure on invalid guest_id) MUST NOT retry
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

        try {
            $countingService->recordPayment($ctx3['reservation'], [
                'amount' => 2000,
                'method' => PaymentMethod::CASH->value,
                'guest_id' => 999999,
            ], $manager);

            $this->fail('Expected QueryException for invalid guest_id foreign key was not thrown.');
        } catch (QueryException) {
            $this->assertSame(1, $countingService->attempts);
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
}
