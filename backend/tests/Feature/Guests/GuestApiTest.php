<?php

namespace Tests\Feature\Guests;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTransactionType;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Api\GuestController;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GuestApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_unauthenticated_and_unauthorized_requests_are_rejected_on_guest_endpoints(): void
    {
        $guest = Guest::query()->create([
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'phone' => '+63 912 345 6789',
        ]);

        $this->getJson('/api/guests')->assertUnauthorized();
        $this->postJson('/api/guests', [])->assertUnauthorized();
        $this->getJson("/api/guests/{$guest->id}")->assertUnauthorized();
        $this->patchJson("/api/guests/{$guest->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/guests/{$guest->id}")->assertUnauthorized();

        // Dynamically revoke guests.create from front_desk to confirm DB-driven RBAC
        $frontDesk = User::factory()->create();
        $frontDeskRole = Role::query()->where('slug', UserRole::FRONT_DESK->value)->firstOrFail();
        $createPerm = Permission::query()->where('name', 'guests.create')->firstOrFail();
        $frontDeskRole->permissions()->detach($createPerm->id);

        Sanctum::actingAs($frontDesk);

        $this->getJson('/api/guests')->assertOk();
        $this->postJson('/api/guests', [
            'first_name' => 'Blocked',
            'last_name' => 'Guest',
            'phone' => '+63 917 000 0000',
        ])->assertForbidden();
    }

    public function test_front_desk_can_perform_guest_crud_and_supports_nullable_unique_email(): void
    {
        $frontDesk = User::factory()->create();
        Sanctum::actingAs($frontDesk);

        // Two walk-in guests with null email are both allowed (D3)
        $walkIn1 = $this->postJson('/api/guests', [
            'first_name' => 'Juan',
            'middle_name' => 'Reyes',
            'last_name' => 'Dela Cruz',
            'email' => null,
            'phone' => '+63 912 987 6543',
            'nationality' => 'Filipino',
        ]);

        $walkIn1->assertCreated()
            ->assertJsonPath('data.full_name', 'Juan Reyes Dela Cruz')
            ->assertJsonPath('data.email', null)
            ->assertJsonPath('data.created_by', $frontDesk->id);

        $walkIn2 = $this->postJson('/api/guests', [
            'first_name' => 'Pedro',
            'last_name' => 'Ramos',
            'email' => '',
            'phone' => '+63 918 222 3333',
        ]);

        $walkIn2->assertCreated()
            ->assertJsonPath('data.email', null);

        // Guest with email
        $withEmail = $this->postJson('/api/guests', [
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'email' => '  MARIA@EMAIL.COM ',
            'phone' => '+63 917 111 2222',
            'address' => 'Makati City',
            'id_type' => 'Passport',
            'id_number' => 'P1234567A',
        ]);

        $withEmail->assertCreated()
            ->assertJsonPath('data.email', 'maria@email.com');

        // Duplicate email rejected
        $this->postJson('/api/guests', [
            'first_name' => 'Duplicate',
            'last_name' => 'Guest',
            'email' => 'maria@email.com',
            'phone' => '+63 917 999 8888',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $guestId = $withEmail->json('data.id');

        // Filtering & pagination
        $this->getJson('/api/guests?has_email=true&search=maria&per_page=10')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $guestId);

        $this->getJson('/api/guests?nationality=Filipino')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $walkIn1->json('data.id'));

        // Show & Update (allowing keeping own email)
        $this->getJson("/api/guests/{$guestId}")
            ->assertOk()
            ->assertJsonPath('data.id_number', 'P1234567A');

        $this->patchJson("/api/guests/{$guestId}", [
            'email' => 'maria@email.com',
            'address' => 'Taguig City',
        ])
            ->assertOk()
            ->assertJsonPath('data.address', 'Taguig City');

        // Front Desk cannot delete guests (guests.delete is Admin-only)
        $this->deleteJson("/api/guests/{$walkIn2->json('data.id')}")
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');

        $this->assertNotSoftDeleted('guests', ['id' => $walkIn2->json('data.id')]);

        // Admin soft-deletes unlinked guest
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $this->deleteJson("/api/guests/{$walkIn2->json('data.id')}")
            ->assertOk();

        $this->assertSoftDeleted('guests', ['id' => $walkIn2->json('data.id')]);
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => Guest::class,
            'subject_id' => $walkIn2->json('data.id'),
            'event' => 'deleted',
            'causer_id' => $admin->id,
        ]);
    }

    public function test_only_admin_can_delete_guests_while_manager_and_front_desk_retain_update_access(): void
    {
        $admin = User::factory()->admin()->create();
        $manager = User::factory()->manager()->create();
        $frontDesk = User::factory()->create();

        $guest = Guest::query()->create([
            'first_name' => 'Elena',
            'last_name' => 'Villanueva',
            'email' => 'elena.v@email.com',
            'phone' => '+63 917 555 0101',
        ]);

        // Front Desk can update, but cannot delete
        Sanctum::actingAs($frontDesk);
        $this->patchJson("/api/guests/{$guest->id}", [
            'address' => 'Cebu City',
        ])->assertOk()->assertJsonPath('data.address', 'Cebu City');

        $this->deleteJson("/api/guests/{$guest->id}")
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');
        $this->assertNotSoftDeleted('guests', ['id' => $guest->id]);

        // Manager can update, but cannot delete
        Sanctum::actingAs($manager);
        $this->patchJson("/api/guests/{$guest->id}", [
            'address' => 'Davao City',
        ])->assertOk()->assertJsonPath('data.address', 'Davao City');

        $this->deleteJson("/api/guests/{$guest->id}")
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');
        $this->assertNotSoftDeleted('guests', ['id' => $guest->id]);

        // Admin can update and delete eligible guest
        Sanctum::actingAs($admin);
        $this->patchJson("/api/guests/{$guest->id}", [
            'address' => 'Manila',
        ])->assertOk()->assertJsonPath('data.address', 'Manila');

        $this->deleteJson("/api/guests/{$guest->id}")
            ->assertOk();

        $this->assertSoftDeleted('guests', ['id' => $guest->id]);
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => Guest::class,
            'subject_id' => $guest->id,
            'event' => 'deleted',
            'causer_id' => $admin->id,
        ]);
    }

    public function test_guest_deletion_is_blocked_when_linked_to_reservations_or_payments(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $primaryGuest = Guest::query()->create([
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'email' => 'ana@email.com',
            'phone' => '+63 917 111 2222',
        ]);

        $companionGuest = Guest::query()->create([
            'first_name' => 'Luis',
            'last_name' => 'Reyes',
            'phone' => '+63 917 111 2223',
        ]);

        $payerGuest = Guest::query()->create([
            'first_name' => 'Corporate',
            'last_name' => 'Payer',
            'phone' => '+63 917 111 2224',
        ]);

        $reservation = Reservation::query()->create([
            'reservation_code' => 'RSV-2026-9001',
            'primary_guest_id' => $primaryGuest->id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-22',
            'guests_count' => 2,
            'status' => ReservationStatus::CONFIRMED,
            'payment_status' => PaymentStatus::UNPAID,
            'total_amount' => 7000,
        ]);

        $reservation->guests()->attach([
            $primaryGuest->id => ['created_at' => now()],
            $companionGuest->id => ['created_at' => now()],
        ]);

        Payment::query()->create([
            'payment_code' => 'PAY-900001',
            'reservation_id' => $reservation->id,
            'guest_id' => $payerGuest->id,
            'transaction_type' => PaymentTransactionType::PAYMENT,
            'method' => PaymentMethod::CASH,
            'amount' => 1000,
            'status' => PaymentRecordStatus::COMPLETED,
            'paid_at' => now(),
        ]);

        // Primary guest blocked
        $this->deleteJson("/api/guests/{$primaryGuest->id}")->assertUnprocessable();
        // Companion occupant blocked
        $this->deleteJson("/api/guests/{$companionGuest->id}")->assertUnprocessable();
        // Payment-linked guest blocked
        $this->deleteJson("/api/guests/{$payerGuest->id}")->assertUnprocessable();

        $this->assertNotSoftDeleted('guests', ['id' => $primaryGuest->id]);
        $this->assertNotSoftDeleted('guests', ['id' => $companionGuest->id]);
        $this->assertNotSoftDeleted('guests', ['id' => $payerGuest->id]);
    }

    public function test_index_returns_global_summary_stay_indicators_and_category_filters(): void
    {
        $frontDesk = User::factory()->create();
        Sanctum::actingAs($frontDesk);

        // Empty database returns zeroed summary counts
        $this->getJson('/api/guests')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('summary', [
                'total' => 0,
                'new_this_month' => 0,
                'currently_staying' => 0,
                'returning' => 0,
                'with_email' => 0,
                'without_email' => 0,
            ]);

        $previousMonth = now()->subMonthNoOverflow();

        // Guest 1: Staying + Returning (1 checked_out + 1 checked_in), created last month, with email
        $guestStayingReturning = Guest::query()->create([
            'first_name' => 'Elena',
            'last_name' => 'Alvarez',
            'email' => 'elena@email.com',
            'phone' => '+63 917 100 0001',
        ]);
        $guestStayingReturning->forceFill(['created_at' => $previousMonth, 'updated_at' => $previousMonth])->save();

        // Guest 2: Companion on Guest 1's checked_in stay + 1 cancelled primary booking -> Staying + New, NOT Returning, no email
        $guestCompanion = Guest::query()->create([
            'first_name' => 'Marco',
            'last_name' => 'Bautista',
            'email' => null,
            'phone' => '+63 917 100 0002',
        ]);

        // Guest 3: Returning only (2 checked_out stays), created last month, with email
        $guestReturning = Guest::query()->create([
            'first_name' => 'Clara',
            'last_name' => 'Castro',
            'email' => 'clara@email.com',
            'phone' => '+63 917 100 0003',
        ]);
        $guestReturning->forceFill(['created_at' => $previousMonth, 'updated_at' => $previousMonth])->save();

        // Guest 4: Single confirmed stay (attached both as primary & pivot to ensure no double-counting) -> New only, NOT Returning
        $guestSingleBooking = Guest::query()->create([
            'first_name' => 'Diego',
            'last_name' => 'Diaz',
            'email' => 'diego@email.com',
            'phone' => '+63 917 100 0004',
        ]);

        // Guest 5: Soft-deleted guest (must be excluded from all counts and filters)
        $deletedGuest = Guest::query()->create([
            'first_name' => 'Ghost',
            'last_name' => 'Deleted',
            'email' => 'deleted@email.com',
            'phone' => '+63 917 100 0005',
        ]);
        $deletedGuest->delete();

        $res1Completed = Reservation::query()->create([
            'reservation_code' => 'RSV-2026-8101',
            'primary_guest_id' => $guestStayingReturning->id,
            'check_in_date' => '2026-10-10',
            'check_out_date' => '2026-10-12',
            'guests_count' => 1,
            'status' => ReservationStatus::CHECKED_OUT,
            'payment_status' => PaymentStatus::PAID,
            'total_amount' => 7000,
        ]);
        $res1Completed->guests()->attach([$guestStayingReturning->id => ['created_at' => now()]]);

        $res1Current = Reservation::query()->create([
            'reservation_code' => 'RSV-2026-8102',
            'primary_guest_id' => $guestStayingReturning->id,
            'check_in_date' => '2026-12-14',
            'check_out_date' => '2026-12-16',
            'guests_count' => 2,
            'status' => ReservationStatus::CHECKED_IN,
            'payment_status' => PaymentStatus::PAID,
            'total_amount' => 7000,
        ]);
        $res1Current->guests()->attach([
            $guestStayingReturning->id => ['created_at' => now()],
            $guestCompanion->id => ['created_at' => now()],
        ]);

        // Cancelled reservation for Guest 2 must NOT make them returning
        Reservation::query()->create([
            'reservation_code' => 'RSV-2026-8103',
            'primary_guest_id' => $guestCompanion->id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-22',
            'guests_count' => 1,
            'status' => ReservationStatus::CANCELLED,
            'payment_status' => PaymentStatus::UNPAID,
            'total_amount' => 5000,
        ]);

        // Two completed stays for Guest 3 (newest is 2026-11-05)
        $res3Older = Reservation::query()->create([
            'reservation_code' => 'RSV-2026-8104',
            'primary_guest_id' => $guestReturning->id,
            'check_in_date' => '2026-09-01',
            'check_out_date' => '2026-09-03',
            'guests_count' => 1,
            'status' => ReservationStatus::CHECKED_OUT,
            'payment_status' => PaymentStatus::PAID,
            'total_amount' => 6000,
        ]);
        $res3Older->guests()->attach([$guestReturning->id => ['created_at' => now()]]);

        $res3Newer = Reservation::query()->create([
            'reservation_code' => 'RSV-2026-8105',
            'primary_guest_id' => $guestReturning->id,
            'check_in_date' => '2026-11-05',
            'check_out_date' => '2026-11-08',
            'guests_count' => 1,
            'status' => ReservationStatus::CHECKED_OUT,
            'payment_status' => PaymentStatus::PAID,
            'total_amount' => 9000,
        ]);
        $res3Newer->guests()->attach([$guestReturning->id => ['created_at' => now()]]);

        // Single confirmed stay for Guest 4 (attached to pivot as well to verify deduplication)
        $res4Single = Reservation::query()->create([
            'reservation_code' => 'RSV-2026-8106',
            'primary_guest_id' => $guestSingleBooking->id,
            'check_in_date' => '2026-12-25',
            'check_out_date' => '2026-12-27',
            'guests_count' => 1,
            'status' => ReservationStatus::CONFIRMED,
            'payment_status' => PaymentStatus::UNPAID,
            'total_amount' => 5000,
        ]);
        $res4Single->guests()->attach([$guestSingleBooking->id => ['created_at' => now()]]);

        $expectedSummary = [
            'total' => 4,
            'new_this_month' => 2,
            'currently_staying' => 2,
            'returning' => 2,
            'with_email' => 3,
            'without_email' => 1,
        ];

        // Paginated & filtered request still returns global summary
        $filtered = $this->getJson('/api/guests?has_email=true&per_page=1&page=2');
        $filtered->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('summary', $expectedSummary);

        // Category: staying -> Guests 1 & 2
        $stayingRes = $this->getJson('/api/guests?category=staying');
        $stayingRes->assertOk()
            ->assertJsonPath('meta.total', $expectedSummary['currently_staying'])
            ->assertJsonPath('summary', $expectedSummary);
        $this->assertEqualsCanonicalizing(
            [$guestStayingReturning->id, $guestCompanion->id],
            collect($stayingRes->json('data'))->pluck('id')->all()
        );

        // Category: returning -> Guests 1 & 3 (Guest 2 cancelled & Guest 4 single stay excluded)
        $returningRes = $this->getJson('/api/guests?category=returning');
        $returningRes->assertOk()
            ->assertJsonPath('meta.total', $expectedSummary['returning'])
            ->assertJsonPath('summary', $expectedSummary);
        $this->assertEqualsCanonicalizing(
            [$guestStayingReturning->id, $guestReturning->id],
            collect($returningRes->json('data'))->pluck('id')->all()
        );

        // Category: new -> Guests 2 & 4
        $newRes = $this->getJson('/api/guests?category=new');
        $newRes->assertOk()
            ->assertJsonPath('meta.total', $expectedSummary['new_this_month'])
            ->assertJsonPath('summary', $expectedSummary);
        $this->assertEqualsCanonicalizing(
            [$guestCompanion->id, $guestSingleBooking->id],
            collect($newRes->json('data'))->pluck('id')->all()
        );

        // Verify stay indicators on index and show
        $allGuests = collect($this->getJson('/api/guests?per_page=10')->assertOk()->json('data'))->keyBy('id');
        $this->assertTrue($allGuests[$guestStayingReturning->id]['is_currently_staying']);
        $this->assertSame('2026-10-10', $allGuests[$guestStayingReturning->id]['last_stay_date']);
        $this->assertTrue($allGuests[$guestCompanion->id]['is_currently_staying']);
        $this->assertNull($allGuests[$guestCompanion->id]['last_stay_date']);
        $this->assertFalse($allGuests[$guestReturning->id]['is_currently_staying']);
        $this->assertSame('2026-11-05', $allGuests[$guestReturning->id]['last_stay_date']);

        $this->getJson("/api/guests/{$guestStayingReturning->id}")
            ->assertOk()
            ->assertJsonPath('data.is_currently_staying', true)
            ->assertJsonPath('data.last_stay_date', '2026-10-10');
    }

    public function test_new_this_month_uses_explicit_asia_manila_month_boundary_even_when_app_timezone_is_utc(): void
    {
        $frontDesk = User::factory()->create();
        Sanctum::actingAs($frontDesk);

        $originalTimezone = config('app.timezone');

        try {
            // Simulate a server/test environment running in UTC while hotel business dates remain Asia/Manila
            config(['app.timezone' => 'UTC']);

            // 2026-12-01 01:00:00 Asia/Manila === 2026-11-30 17:00:00 UTC (UTC is still November; Manila is December)
            Carbon::setTestNow(Carbon::create(2026, 12, 1, 1, 0, 0, 'Asia/Manila')->setTimezone('UTC'));

            // Created 2026-11-30 23:30:00 Manila (15:30:00 UTC) -> previous Manila month (excluded)
            $beforeManilaMonth = Guest::query()->create([
                'first_name' => 'November',
                'last_name' => 'Guest',
                'phone' => '+63 917 800 0001',
            ]);
            $beforeTs = Carbon::create(2026, 11, 30, 23, 30, 0, 'Asia/Manila')->setTimezone('UTC');
            $beforeManilaMonth->forceFill(['created_at' => $beforeTs, 'updated_at' => $beforeTs])->save();

            // Created 2026-12-01 00:30:00 Manila (2026-11-30 16:30:00 UTC) -> current Manila month (included)
            $startOfManilaMonth = Guest::query()->create([
                'first_name' => 'Midnight',
                'last_name' => 'Manila',
                'phone' => '+63 917 800 0002',
            ]);
            $startTs = Carbon::create(2026, 12, 1, 0, 30, 0, 'Asia/Manila')->setTimezone('UTC');
            $startOfManilaMonth->forceFill(['created_at' => $startTs, 'updated_at' => $startTs])->save();

            // Created 2026-12-31 23:59:59 Manila (2026-12-31 15:59:59 UTC) -> end of December Manila (included)
            $endOfManilaMonth = Guest::query()->create([
                'first_name' => 'YearEnd',
                'last_name' => 'Manila',
                'phone' => '+63 917 800 0003',
            ]);
            $endTs = Carbon::create(2026, 12, 31, 23, 59, 59, 'Asia/Manila')->setTimezone('UTC');
            $endOfManilaMonth->forceFill(['created_at' => $endTs, 'updated_at' => $endTs])->save();

            // Created 2027-01-01 00:00:00 Manila (2026-12-31 16:00:00 UTC) -> next Manila month (excluded)
            $nextManilaMonth = Guest::query()->create([
                'first_name' => 'January',
                'last_name' => 'NextYear',
                'phone' => '+63 917 800 0004',
            ]);
            $nextTs = Carbon::create(2027, 1, 1, 0, 0, 0, 'Asia/Manila')->setTimezone('UTC');
            $nextManilaMonth->forceFill(['created_at' => $nextTs, 'updated_at' => $nextTs])->save();

            $res = $this->getJson('/api/guests?category=new')
                ->assertOk()
                ->assertJsonPath('summary.total', 4)
                ->assertJsonPath('summary.new_this_month', 2)
                ->assertJsonPath('meta.total', 2);

            $this->assertEqualsCanonicalizing(
                [$startOfManilaMonth->id, $endOfManilaMonth->id],
                collect($res->json('data'))->pluck('id')->all()
            );
        } finally {
            Carbon::setTestNow();
            config(['app.timezone' => $originalTimezone]);
        }
    }

    public function test_guest_deletion_rechecks_associations_atomically_inside_locked_transaction(): void
    {
        $manager = User::factory()->manager()->create();
        Sanctum::actingAs($manager);

        $guest = Guest::query()->create([
            'first_name' => 'Race',
            'last_name' => 'Target',
            'email' => 'race.target@example.com',
            'phone' => '+63 917 555 8899',
        ]);

        // Capture a stale Guest instance before a concurrent reservation commits
        $staleGuestSnapshot = Guest::query()->findOrFail($guest->id);

        Reservation::query()->create([
            'reservation_code' => 'RSV-2026-RACE',
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-22',
            'guests_count' => 1,
            'status' => ReservationStatus::CONFIRMED,
            'payment_status' => PaymentStatus::UNPAID,
            'total_amount' => 4000,
        ]);

        $logsBefore = ActivityLog::query()->count();

        $req = Request::create("/api/guests/{$guest->id}", 'DELETE');
        $req->setUserResolver(static fn () => $manager);

        $response = app(GuestController::class)->destroy($req, $staleGuestSnapshot);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertNotSoftDeleted('guests', ['id' => $guest->id]);
        $this->assertSame($logsBefore, ActivityLog::query()->count());
    }

    public function test_philippine_mobile_number_normalization_and_validation_on_create_and_update(): void
    {
        $frontDesk = User::factory()->create();
        Sanctum::actingAs($frontDesk);

        // Accepts 09XXXXXXXXX, +639XXXXXXXXX, +63 9XX XXX XXXX, and 9XXXXXXXXX and normalizes to +639XXXXXXXXX
        $formats = [
            ['09171234567', '+639171234567'],
            ['+639181234567', '+639181234567'],
            ['+63 919 123 4567', '+639191234567'],
            ['9201234567', '+639201234567'],
        ];

        $lastGuestId = null;
        foreach ($formats as [$raw, $expectedNormalized]) {
            $res = $this->postJson('/api/guests', [
                'first_name' => 'Mobile',
                'last_name' => 'Guest',
                'phone' => $raw,
            ]);

            $res->assertCreated()
                ->assertJsonPath('data.phone', $expectedNormalized);

            $lastGuestId = $res->json('data.id');
        }

        // Update also normalizes valid Philippine mobile numbers
        $this->patchJson("/api/guests/{$lastGuestId}", [
            'phone' => '09219876543',
        ])
            ->assertOk()
            ->assertJsonPath('data.phone', '+639219876543');

        // Reject invalid, incomplete, non-numeric, and excessively long numbers on create & update
        $invalidNumbers = [
            '091712345',          // incomplete (9 digits)
            '0917123456789',      // excessively long
            '+638171234567',      // does not start with 9 after +63
            '+1 555 123 4567',    // non-Philippine country code
            '0917-ABC-4567',      // letters
            '12345',              // too short
        ];

        foreach ($invalidNumbers as $invalid) {
            $this->postJson('/api/guests', [
                'first_name' => 'Invalid',
                'last_name' => 'Phone',
                'phone' => $invalid,
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['phone']);

            $this->patchJson("/api/guests/{$lastGuestId}", [
                'phone' => $invalid,
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['phone']);
        }
    }

    public function test_nationality_dropdown_and_custom_nationality_validation(): void
    {
        $frontDesk = User::factory()->create();
        Sanctum::actingAs($frontDesk);

        // 1. Predefined nationality (Filipino) accepted
        $predefined = $this->postJson('/api/guests', [
            'first_name' => 'Juan',
            'last_name' => 'Reyes',
            'phone' => '09171112222',
            'nationality' => 'Filipino',
        ]);
        $predefined->assertCreated()
            ->assertJsonPath('data.nationality', 'Filipino');

        // Optional / omitted nationality accepted
        $optional = $this->postJson('/api/guests', [
            'first_name' => 'No',
            'last_name' => 'Nationality',
            'phone' => '09171112223',
            'nationality' => null,
        ]);
        $optional->assertCreated()
            ->assertJsonPath('data.nationality', null);

        // 2. Others + custom nationality "Taiwanese" (trimmed, never stored as "Others")
        $taiwanese = $this->postJson('/api/guests', [
            'first_name' => 'Mei',
            'last_name' => 'Lin',
            'phone' => '09171112224',
            'nationality' => 'Others',
            'custom_nationality' => '  Taiwanese  ',
        ]);
        $taiwanese->assertCreated()
            ->assertJsonPath('data.nationality', 'Taiwanese');

        $this->assertDatabaseHas('guests', [
            'id' => $taiwanese->json('data.id'),
            'nationality' => 'Taiwanese',
        ]);

        // 3. Others + custom nationality "Thai"
        $thai = $this->postJson('/api/guests', [
            'first_name' => 'Niran',
            'last_name' => 'Chai',
            'phone' => '09171112228',
            'nationality' => 'Others',
            'custom_nationality' => 'Thai',
        ]);
        $thai->assertCreated()
            ->assertJsonPath('data.nationality', 'Thai');

        // 4. Empty / missing custom_nationality when Others is selected -> 422
        $this->postJson('/api/guests', [
            'first_name' => 'Missing',
            'last_name' => 'Custom',
            'phone' => '09171112225',
            'nationality' => 'Others',
            'custom_nationality' => '',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['custom_nationality']);

        // 5. Whitespace-only custom_nationality when Others is selected -> 422
        $this->postJson('/api/guests', [
            'first_name' => 'Spaces',
            'last_name' => 'Only',
            'phone' => '09171112229',
            'nationality' => 'Others',
            'custom_nationality' => '     ',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['custom_nationality']);

        // 6. Custom nationality exceeding 60 characters -> 422
        $this->postJson('/api/guests', [
            'first_name' => 'Too',
            'last_name' => 'Long',
            'phone' => '09171112230',
            'nationality' => 'Others',
            'custom_nationality' => str_repeat('A', 61),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['custom_nationality']);

        // Literal "Others" as custom_nationality -> 422
        $this->postJson('/api/guests', [
            'first_name' => 'Literal',
            'last_name' => 'Other',
            'phone' => '09171112226',
            'nationality' => 'Others',
            'custom_nationality' => 'Others',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['custom_nationality']);

        // Unsupported nationality directly without Others -> 422
        $this->postJson('/api/guests', [
            'first_name' => 'Unsupported',
            'last_name' => 'Nation',
            'phone' => '09171112227',
            'nationality' => 'Martian',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nationality']);

        // 7. Editing a guest with a previously stored custom nationality ("Taiwanese" -> "Singaporean")
        $taiwaneseId = $taiwanese->json('data.id');
        $this->patchJson("/api/guests/{$taiwaneseId}", [
            'nationality' => 'Others',
            'custom_nationality' => 'Singaporean',
            'address' => 'Davao City',
        ])
            ->assertOk()
            ->assertJsonPath('data.nationality', 'Singaporean')
            ->assertJsonPath('data.address', 'Davao City');

        // 8. Switching from Others (custom nationality) to a predefined nationality ("Filipino")
        $this->patchJson("/api/guests/{$taiwaneseId}", [
            'nationality' => 'Filipino',
        ])
            ->assertOk()
            ->assertJsonPath('data.nationality', 'Filipino');

        $this->assertDatabaseHas('guests', [
            'id' => $taiwaneseId,
            'nationality' => 'Filipino',
        ]);
    }

    public function test_id_type_and_dynamic_id_number_character_limits_on_create_and_update(): void
    {
        $frontDesk = User::factory()->create();
        Sanctum::actingAs($frontDesk);

        // Valid ID type + ID number with supported separators (-, /, ., space)
        $created = $this->postJson('/api/guests', [
            'first_name' => 'Elena',
            'last_name' => 'Cruz',
            'phone' => '09175551111',
            'id_type' => 'PRC ID',
            'id_number' => 'PRC-2026/001.99', // 15 chars (exact PRC ID max)
        ]);
        $created->assertCreated()
            ->assertJsonPath('data.id_type', 'PRC ID')
            ->assertJsonPath('data.id_number', 'PRC-2026/001.99');

        $guestId = $created->json('data.id');

        // Exceeds PRC ID max length (15) on create -> 422
        $this->postJson('/api/guests', [
            'first_name' => 'Too',
            'last_name' => 'Long',
            'phone' => '09175551112',
            'id_type' => 'PRC ID',
            'id_number' => '1234567890123456', // 16 chars
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_number']);

        // Exceeds existing guest's PRC ID max length on update even when id_type is omitted -> 422
        $this->patchJson("/api/guests/{$guestId}", [
            'id_number' => '1234567890123456',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_number']);

        // Invalid characters in id_number -> 422
        $this->postJson('/api/guests', [
            'first_name' => 'Bad',
            'last_name' => 'Chars',
            'phone' => '09175551113',
            'id_type' => 'Passport',
            'id_number' => 'P12345@#!',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_number']);

        // Invalid ID type -> 422
        $this->postJson('/api/guests', [
            'first_name' => 'Unknown',
            'last_name' => 'IdType',
            'phone' => '09175551114',
            'id_type' => 'Library Card',
            'id_number' => 'LIB-001',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_type']);

        // Other ID type allows up to 30 chars and rejects 31
        $this->patchJson("/api/guests/{$guestId}", [
            'id_type' => 'Other',
            'id_number' => str_repeat('A', 30),
        ])
            ->assertOk()
            ->assertJsonPath('data.id_type', 'Other');

        $this->patchJson("/api/guests/{$guestId}", [
            'id_type' => 'Other',
            'id_number' => str_repeat('A', 31),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_number']);
    }
}
