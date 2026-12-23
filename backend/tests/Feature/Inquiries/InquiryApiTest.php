<?php

namespace Tests\Feature\Inquiries;

use App\Enums\InquiryStatus;
use App\Enums\UserRole;
use App\Http\Requests\Inquiries\UpdateInquiryRequest;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\Permission;
use App\Models\Reservation;
use App\Models\ReservationInquiry;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InquiryApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        RateLimiter::clear('public-inquiries|127.0.0.1');
    }

    private function validPublicPayload(array $overrides = []): array
    {
        $checkIn = Carbon::now('Asia/Manila')->addDays(3)->toDateString();
        $checkOut = Carbon::now('Asia/Manila')->addDays(6)->toDateString();

        return array_merge([
            'full_name' => 'Maria Clara',
            'email' => 'maria.clara@example.com',
            'contact_number' => '+63 912 345 6789',
            'preferred_room_type' => 'Executive Suite',
            'check_in_date' => $checkIn,
            'check_out_date' => $checkOut,
            'guests' => '2 Guests',
            'special_requests' => 'Late check-in requested.',
            'website' => '',
        ], $overrides);
    }

    public function test_public_inquiry_submission_persists_sanitized_record_without_creating_guest_or_reservation(): void
    {
        $payload = $this->validPublicPayload([
            'full_name' => '  <b>Juan</b>   Dela Cruz  ',
            'email' => '  JUAN.DELACRUZ@EXAMPLE.COM ',
            'guests' => '3 Guests',
            'special_requests' => '<script>alert(1)</script> High floor if possible.',
            // Attempt to inject internal-only fields via public endpoint
            'status' => 'resolved',
            'internal_notes' => 'Should never be accepted publicly',
            'handled_by' => 1,
        ]);

        $response = $this->postJson('/api/public/inquiries', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.full_name', 'Juan Dela Cruz')
            ->assertJsonPath('data.email', 'juan.delacruz@example.com')
            ->assertJsonPath('data.preferred_room_type', 'Executive Suite')
            ->assertJsonPath('data.guests_count', 3)
            ->assertJsonPath('data.guests_label', '3 Guests')
            ->assertJsonPath('data.status', InquiryStatus::NEW->value)
            ->assertJsonMissingPath('data.id')
            ->assertJsonMissingPath('data.internal_notes')
            ->assertJsonMissingPath('data.handled_by')
            ->assertJsonMissingPath('data.ip_address');

        $reference = (string) $response->json('data.reference');
        $this->assertMatchesRegularExpression('/^INQ-\d{8}-[A-Z0-9]{5}$/', $reference);

        $this->assertDatabaseCount('reservation_inquiries', 1);
        $this->assertDatabaseHas('reservation_inquiries', [
            'reference' => $reference,
            'full_name' => 'Juan Dela Cruz',
            'email' => 'juan.delacruz@example.com',
            'guests_count' => 3,
            'guests_label' => '3 Guests',
            'status' => InquiryStatus::NEW->value,
            'internal_notes' => null,
            'handled_by' => null,
        ]);

        $inquiry = ReservationInquiry::query()->firstOrFail();
        $this->assertStringNotContainsString('<script>', (string) $inquiry->special_requests);

        // Must never automatically create Guest or Reservation records
        $this->assertSame(0, Guest::query()->count());
        $this->assertSame(0, Reservation::query()->count());
    }

    public function test_public_inquiry_validation_rejects_invalid_submissions(): void
    {
        // Empty payload
        $this->postJson('/api/public/inquiries', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'full_name',
                'email',
                'preferred_room_type',
                'check_in_date',
                'check_out_date',
                'guests_count',
            ]);

        // Past check-in, invalid check-out, bad email, bad phone, out-of-range guest count
        $yesterday = Carbon::now('Asia/Manila')->subDay()->toDateString();

        $this->postJson('/api/public/inquiries', [
            'full_name' => 'A',
            'email' => 'not-an-email',
            'contact_number' => 'abc-invalid-phone',
            'preferred_room_type' => 'Deluxe Room',
            'check_in_date' => $yesterday,
            'check_out_date' => $yesterday,
            'guests_count' => 25,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'full_name',
                'email',
                'contact_number',
                'check_in_date',
                'check_out_date',
                'guests_count',
            ]);

        $this->assertDatabaseCount('reservation_inquiries', 0);
    }

    public function test_public_inquiry_honeypot_rejects_bot_submissions(): void
    {
        $payload = $this->validPublicPayload([
            'website' => 'https://spam.example.com',
        ]);

        $this->postJson('/api/public/inquiries', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['website']);

        $this->assertDatabaseCount('reservation_inquiries', 0);
    }

    public function test_public_inquiry_endpoint_is_rate_limited(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/public/inquiries', $this->validPublicPayload([
                'email' => "guest{$i}@example.com",
            ]))->assertCreated();
        }

        $this->postJson('/api/public/inquiries', $this->validPublicPayload([
            'email' => 'guest6@example.com',
        ]))->assertTooManyRequests();

        $this->assertDatabaseCount('reservation_inquiries', 5);
    }

    public function test_unauthenticated_and_unauthorized_staff_requests_are_rejected(): void
    {
        $inquiry = ReservationInquiry::query()->create([
            'reference' => 'INQ-20261223-ABCDE',
            'full_name' => 'Test Guest',
            'email' => 'test@example.com',
            'preferred_room_type' => 'Deluxe Room',
            'check_in_date' => Carbon::now('Asia/Manila')->addDays(2)->toDateString(),
            'check_out_date' => Carbon::now('Asia/Manila')->addDays(4)->toDateString(),
            'guests_count' => 2,
            'guests_label' => '2 Guests',
            'status' => InquiryStatus::NEW,
            'source' => 'landing_page',
        ]);

        $this->getJson('/api/inquiries')->assertUnauthorized();
        $this->getJson("/api/inquiries/{$inquiry->id}")->assertUnauthorized();
        $this->patchJson("/api/inquiries/{$inquiry->id}", ['status' => 'contacted'])->assertUnauthorized();

        // Dynamically revoke inquiries.update from front_desk
        $frontDesk = User::factory()->create();
        $frontDeskRole = Role::query()->where('slug', UserRole::FRONT_DESK->value)->firstOrFail();
        $updatePerm = Permission::query()->where('name', 'inquiries.update')->firstOrFail();
        $frontDeskRole->permissions()->detach($updatePerm->id);

        Sanctum::actingAs($frontDesk);

        $this->getJson('/api/inquiries')->assertOk();
        $this->getJson("/api/inquiries/{$inquiry->id}")->assertOk();
        $this->patchJson("/api/inquiries/{$inquiry->id}", [
            'status' => InquiryStatus::CONTACTED->value,
        ])->assertForbidden();

        // Revoke inquiries.view as well and refresh the authenticated user's cached role relations
        $viewPerm = Permission::query()->where('name', 'inquiries.view')->firstOrFail();
        $frontDeskRole->permissions()->detach($viewPerm->id);
        Sanctum::actingAs($frontDesk->fresh());

        $this->getJson('/api/inquiries')->assertForbidden();
        $this->getJson("/api/inquiries/{$inquiry->id}")->assertForbidden();
    }

    public function test_authorized_staff_can_list_filter_view_and_update_inquiries_with_audit_log(): void
    {
        $staff = User::factory()->create();
        Sanctum::actingAs($staff);

        $checkIn = Carbon::now('Asia/Manila')->addDays(5)->toDateString();
        $checkOut = Carbon::now('Asia/Manila')->addDays(8)->toDateString();

        $inquiryA = ReservationInquiry::query()->create([
            'reference' => 'INQ-20261223-AAA11',
            'full_name' => 'Elena Reyes',
            'email' => 'elena@example.com',
            'preferred_room_type' => 'Presidential Suite',
            'check_in_date' => $checkIn,
            'check_out_date' => $checkOut,
            'guests_count' => 4,
            'guests_label' => '4 Guests',
            'special_requests' => 'Airport transfer inquiry.',
            'status' => InquiryStatus::NEW,
            'source' => 'landing_page',
        ]);

        ReservationInquiry::query()->create([
            'reference' => 'INQ-20261223-BBB22',
            'full_name' => 'Carlos Mendoza',
            'email' => 'carlos@example.com',
            'preferred_room_type' => 'Deluxe Room',
            'check_in_date' => $checkIn,
            'check_out_date' => $checkOut,
            'guests_count' => 2,
            'guests_label' => '2 Guests',
            'status' => InquiryStatus::CONTACTED,
            'source' => 'landing_page',
        ]);

        // List with summary counts
        $this->getJson('/api/inquiries')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.new', 1)
            ->assertJsonPath('summary.contacted', 1)
            ->assertJsonPath('summary.resolved', 0);

        // Filter by status
        $this->getJson('/api/inquiries?status=new')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reference', 'INQ-20261223-AAA11')
            ->assertJsonPath('summary.total', 2);

        // Search by reference / email
        $this->getJson('/api/inquiries?search=carlos@example.com')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reference', 'INQ-20261223-BBB22');

        // Show single inquiry
        $this->getJson("/api/inquiries/{$inquiryA->id}")
            ->assertOk()
            ->assertJsonPath('data.reference', 'INQ-20261223-AAA11')
            ->assertJsonPath('data.nights', 3)
            ->assertJsonPath('data.status', InquiryStatus::NEW->value)
            ->assertJsonPath('data.internal_notes', null);

        // Invalid status rejected
        $this->patchJson("/api/inquiries/{$inquiryA->id}", [
            'status' => 'confirmed',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        // Update status and internal notes
        $this->patchJson("/api/inquiries/{$inquiryA->id}", [
            'status' => InquiryStatus::IN_PROGRESS->value,
            'internal_notes' => 'Sent suite availability quote via email.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', InquiryStatus::IN_PROGRESS->value)
            ->assertJsonPath('data.status_label', 'In Progress')
            ->assertJsonPath('data.internal_notes', 'Sent suite availability quote via email.')
            ->assertJsonPath('data.handled_by', $staff->id)
            ->assertJsonPath('data.handled_by_user.id', $staff->id);

        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => ReservationInquiry::class,
            'subject_id' => $inquiryA->id,
            'event' => 'updated',
            'causer_id' => $staff->id,
        ]);

        // Still no automatic Guest or Reservation creation
        $this->assertSame(0, Guest::query()->count());
        $this->assertSame(0, Reservation::query()->count());
    }

    public function test_malformed_non_scalar_inquiry_inputs_and_filters_return_422_instead_of_500(): void
    {
        // Public endpoint with array/non-scalar fields returns 422 (not 500)
        $this->postJson('/api/public/inquiries', [
            'full_name' => ['Maria', 'Clara'],
            'email' => ['maria@example.com'],
            'contact_number' => ['09171234567'],
            'preferred_room_type' => ['Deluxe'],
            'check_in_date' => ['2026-12-30'],
            'check_out_date' => ['2027-01-02'],
            'guests_count' => ['2'],
            'special_requests' => ['Late arrival'],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'full_name',
                'email',
                'preferred_room_type',
                'check_in_date',
                'check_out_date',
                'guests_count',
            ]);

        $staff = User::factory()->create();
        Sanctum::actingAs($staff);

        // Staff index with array search/status query returns 422
        $this->getJson('/api/inquiries?search[]=bad&status[]=new')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['search', 'status']);

        $inquiry = ReservationInquiry::query()->create([
            'reference' => 'INQ-20261223-MAL01',
            'full_name' => 'Test Guest',
            'email' => 'malformed@example.com',
            'preferred_room_type' => 'Deluxe Room',
            'check_in_date' => Carbon::now('Asia/Manila')->addDays(2)->toDateString(),
            'check_out_date' => Carbon::now('Asia/Manila')->addDays(4)->toDateString(),
            'guests_count' => 2,
            'status' => InquiryStatus::NEW,
            'source' => 'landing_page',
        ]);

        // Staff update with array internal_notes returns 422
        $this->patchJson("/api/inquiries/{$inquiry->id}", [
            'internal_notes' => ['not-a-string'],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['internal_notes']);
    }

    public function test_inquiry_update_authorization_server_owned_field_protection_and_like_wildcard_escaping(): void
    {
        $staff = User::factory()->create();
        $frontDeskRole = Role::query()->where('slug', UserRole::FRONT_DESK->value)->firstOrFail();
        $updatePerm = Permission::query()->where('name', 'inquiries.update')->firstOrFail();

        // 1) UpdateInquiryRequest::authorize() enforces inquiries.update permission directly
        $request = new UpdateInquiryRequest;
        $request->setUserResolver(static fn () => $staff);
        $this->assertTrue($request->authorize());

        $frontDeskRole->permissions()->detach($updatePerm->id);
        $staff->flushPermissionCache();
        $this->assertFalse($request->authorize());

        // Restore permission for remaining checks
        $frontDeskRole->permissions()->attach($updatePerm->id, ['created_at' => now()]);
        $staff->flushPermissionCache();
        Sanctum::actingAs($staff);

        // 2) ReservationInquiry::fill() ignores server-owned non-fillable fields
        $massAssigned = new ReservationInquiry;
        $massAssigned->fill([
            'full_name' => 'Safe Name',
            'internal_notes' => 'Should not fill',
            'handled_by' => $staff->id,
            'handled_at' => now(),
            'source' => 'spoofed',
            'ip_address' => '1.2.3.4',
        ]);
        $this->assertNull($massAssigned->internal_notes);
        $this->assertNull($massAssigned->handled_by);
        $this->assertNull($massAssigned->handled_at);
        $this->assertNull($massAssigned->source);
        $this->assertNull($massAssigned->ip_address);

        $checkIn = Carbon::now('Asia/Manila')->addDays(3)->toDateString();
        $checkOut = Carbon::now('Asia/Manila')->addDays(5)->toDateString();

        $inquiryNormal = ReservationInquiry::query()->create([
            'reference' => 'INQ-20261223-NRM01',
            'full_name' => 'Elena Reyes',
            'email' => 'elena.normal@example.com',
            'preferred_room_type' => 'Deluxe Room',
            'check_in_date' => $checkIn,
            'check_out_date' => $checkOut,
            'guests_count' => 2,
            'status' => InquiryStatus::NEW,
        ]);

        $inquiryWildcard = ReservationInquiry::query()->create([
            'reference' => 'INQ-20261223-WLD02',
            'full_name' => 'Promo 100% Guest_VIP',
            'email' => 'promo@example.com',
            'preferred_room_type' => 'Executive Suite',
            'check_in_date' => $checkIn,
            'check_out_date' => $checkOut,
            'guests_count' => 2,
            'status' => InquiryStatus::NEW,
        ]);

        // 3) Attempting to modify server-owned/immutable fields on PATCH /api/inquiries/{id} is rejected (422)
        $this->patchJson("/api/inquiries/{$inquiryNormal->id}", [
            'status' => InquiryStatus::CONTACTED->value,
            'reference' => 'INQ-SPOOFED',
            'handled_by' => 999,
            'ip_address' => '10.0.0.1',
            'source' => 'tampered',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reference', 'handled_by', 'ip_address', 'source']);

        // 4) SQL LIKE wildcards (%, _) are escaped so they match literally rather than matching every row
        $this->getJson('/api/inquiries?search='.urlencode('%'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $inquiryWildcard->id);

        $this->getJson('/api/inquiries?search='.urlencode('_VIP'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $inquiryWildcard->id);

        // Legitimate partial search still matches normally
        $this->getJson('/api/inquiries?search=Elena')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $inquiryNormal->id);
    }

    public function test_inactive_staff_cannot_access_inquiries_and_token_is_revoked(): void
    {
        $inquiry = ReservationInquiry::query()->create([
            'reference' => 'INQ-20261223-INA01',
            'full_name' => 'Inactive Check Guest',
            'email' => 'inactive.check@example.com',
            'preferred_room_type' => 'Deluxe Room',
            'check_in_date' => Carbon::now('Asia/Manila')->addDays(2)->toDateString(),
            'check_out_date' => Carbon::now('Asia/Manila')->addDays(4)->toDateString(),
            'guests_count' => 2,
            'status' => InquiryStatus::NEW,
        ]);

        $staff = User::factory()->create(['is_active' => true]);
        $readToken = $staff->createToken('inquiry-read-device')->plainTextToken;
        $writeToken = $staff->createToken('inquiry-write-device')->plainTextToken;

        $staff->forceFill(['is_active' => false])->save();
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$readToken)
            ->getJson('/api/inquiries')
            ->assertForbidden()
            ->assertJsonPath('code', 'account_inactive');

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $staff->id,
            'name' => 'inquiry-read-device',
        ]);

        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$writeToken)
            ->patchJson("/api/inquiries/{$inquiry->id}", [
                'status' => InquiryStatus::CONTACTED->value,
            ])
            ->assertForbidden()
            ->assertJsonPath('code', 'account_inactive');

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $staff->id,
            'name' => 'inquiry-write-device',
        ]);
    }

    public function test_noop_inquiry_patch_does_not_overwrite_handler_or_create_redundant_activity_log(): void
    {
        $originalHandler = User::factory()->create(['name' => 'Original Handler']);
        $otherStaff = User::factory()->create(['name' => 'Other Staff']);
        $originalHandledAt = Carbon::now()->subHour()->startOfSecond();

        $inquiry = new ReservationInquiry;
        $inquiry->forceFill([
            'reference' => 'INQ-20261223-NOP01',
            'full_name' => 'No-op Guest',
            'email' => 'noop@example.com',
            'preferred_room_type' => 'Deluxe Room',
            'check_in_date' => Carbon::now('Asia/Manila')->addDays(2)->toDateString(),
            'check_out_date' => Carbon::now('Asia/Manila')->addDays(4)->toDateString(),
            'guests_count' => 2,
            'status' => InquiryStatus::CONTACTED,
            'internal_notes' => 'Already contacted by phone.',
            'handled_by' => $originalHandler->id,
            'handled_at' => $originalHandledAt,
            'source' => 'landing_page',
        ])->save();

        Sanctum::actingAs($otherStaff);

        // Identical values
        $this->patchJson("/api/inquiries/{$inquiry->id}", [
            'status' => InquiryStatus::CONTACTED->value,
            'internal_notes' => 'Already contacted by phone.',
        ])
            ->assertOk()
            ->assertJsonPath('data.handled_by', $originalHandler->id)
            ->assertJsonPath('data.handled_by_user.name', 'Original Handler');

        // Empty payload
        $this->patchJson("/api/inquiries/{$inquiry->id}", [])
            ->assertOk()
            ->assertJsonPath('data.handled_by', $originalHandler->id);

        $inquiry->refresh();
        $this->assertSame($originalHandler->id, $inquiry->handled_by);
        $this->assertTrue($originalHandledAt->equalTo($inquiry->handled_at));
        $this->assertSame(0, ActivityLog::query()
            ->where('subject_type', ReservationInquiry::class)
            ->where('subject_id', $inquiry->id)
            ->count());
    }

    public function test_staff_can_clear_internal_notes_with_empty_or_null_input_and_audit_log_records_change(): void
    {
        $staff = User::factory()->create();
        Sanctum::actingAs($staff);

        $inquiry = new ReservationInquiry;
        $inquiry->forceFill([
            'reference' => 'INQ-20261223-CLR01',
            'full_name' => 'Notes Guest',
            'email' => 'notes@example.com',
            'preferred_room_type' => 'Executive Suite',
            'check_in_date' => Carbon::now('Asia/Manila')->addDays(3)->toDateString(),
            'check_out_date' => Carbon::now('Asia/Manila')->addDays(5)->toDateString(),
            'guests_count' => 2,
            'status' => InquiryStatus::CONTACTED,
            'internal_notes' => 'Initial follow-up note.',
            'source' => 'landing_page',
        ])->save();

        // Clear with whitespace/empty string
        $this->patchJson("/api/inquiries/{$inquiry->id}", [
            'internal_notes' => '   ',
        ])
            ->assertOk()
            ->assertJsonPath('data.internal_notes', null);

        $this->assertDatabaseHas('reservation_inquiries', [
            'id' => $inquiry->id,
            'internal_notes' => null,
        ]);

        $firstLog = ActivityLog::query()
            ->where('subject_type', ReservationInquiry::class)
            ->where('subject_id', $inquiry->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('Initial follow-up note.', $firstLog->properties['before']['internal_notes'] ?? null);
        $this->assertArrayHasKey('internal_notes', $firstLog->properties['after']);
        $this->assertNull($firstLog->properties['after']['internal_notes']);

        // Re-add note, then clear with explicit null
        $this->patchJson("/api/inquiries/{$inquiry->id}", [
            'internal_notes' => 'Second note.',
        ])->assertOk();

        $this->patchJson("/api/inquiries/{$inquiry->id}", [
            'internal_notes' => null,
        ])
            ->assertOk()
            ->assertJsonPath('data.internal_notes', null);

        $secondClearLog = ActivityLog::query()
            ->where('subject_type', ReservationInquiry::class)
            ->where('subject_id', $inquiry->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('Second note.', $secondClearLog->properties['before']['internal_notes'] ?? null);
        $this->assertArrayHasKey('internal_notes', $secondClearLog->properties['after']);
        $this->assertNull($secondClearLog->properties['after']['internal_notes']);
    }

    public function test_seeded_roles_have_expected_inquiry_access_and_handler_email_is_not_exposed(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Handler', 'email' => 'admin.secret@resotel.hotel']);
        $manager = User::factory()->manager()->create(['name' => 'Manager Handler', 'email' => 'manager.secret@resotel.hotel']);
        $frontDesk = User::factory()->create(['name' => 'Front Desk Staff', 'email' => 'desk.secret@resotel.hotel']);

        $inquiry = new ReservationInquiry;
        $inquiry->forceFill([
            'reference' => 'INQ-20261223-ROL01',
            'full_name' => 'Role Matrix Guest',
            'email' => 'matrix@example.com',
            'preferred_room_type' => 'Deluxe Room',
            'check_in_date' => Carbon::now('Asia/Manila')->addDays(2)->toDateString(),
            'check_out_date' => Carbon::now('Asia/Manila')->addDays(4)->toDateString(),
            'guests_count' => 2,
            'status' => InquiryStatus::NEW,
            'handled_by' => $admin->id,
            'handled_at' => now(),
            'source' => 'landing_page',
        ])->save();

        foreach ([$admin, $manager, $frontDesk] as $actor) {
            Sanctum::actingAs($actor);

            $this->getJson('/api/inquiries')
                ->assertOk()
                ->assertJsonPath('data.0.handled_by_user.name', 'Admin Handler')
                ->assertJsonMissingPath('data.0.handled_by_user.email');

            $this->getJson("/api/inquiries/{$inquiry->id}")
                ->assertOk()
                ->assertJsonPath('data.handled_by_user.name', 'Admin Handler')
                ->assertJsonMissingPath('data.handled_by_user.email');
        }

        // Front Desk can update inquiry per seeded permissions and handler email remains omitted
        Sanctum::actingAs($frontDesk);
        $this->patchJson("/api/inquiries/{$inquiry->id}", [
            'status' => InquiryStatus::CONTACTED->value,
        ])
            ->assertOk()
            ->assertJsonPath('data.handled_by_user.name', 'Front Desk Staff')
            ->assertJsonMissingPath('data.handled_by_user.email');
    }

    public function test_public_inquiry_rate_limit_is_isolated_per_ip(): void
    {
        $blockedIp = '203.0.113.40';
        $otherIp = '198.51.100.40';

        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => $blockedIp])
                ->postJson('/api/public/inquiries', $this->validPublicPayload([
                    'email' => "ip1-guest{$i}@example.com",
                ]))
                ->assertCreated();
        }

        $this->withServerVariables(['REMOTE_ADDR' => $blockedIp])
            ->postJson('/api/public/inquiries', $this->validPublicPayload([
                'email' => 'ip1-guest6@example.com',
            ]))
            ->assertTooManyRequests();

        // A different IP remains unaffected
        $this->withServerVariables(['REMOTE_ADDR' => $otherIp])
            ->postJson('/api/public/inquiries', $this->validPublicPayload([
                'email' => 'ip2-guest1@example.com',
            ]))
            ->assertCreated();

        $this->assertDatabaseCount('reservation_inquiries', 6);
    }
}
