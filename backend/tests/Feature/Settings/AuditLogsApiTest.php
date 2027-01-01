<?php

namespace Tests\Feature\Settings;

use App\Models\ActivityLog;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuditLogsApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake('public');
    }

    private function fakePng(string $name): UploadedFile
    {
        $bytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+X2dIAAAAASUVORK5CYII=',
            true
        ) ?: '';

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    private function fakeJpeg(string $name): UploadedFile
    {
        $bytes = base64_decode(
            '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=',
            true
        ) ?: '';

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    public function test_hotel_profile_and_logo_events_are_logged_safely(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        // 1) Update hotel profile
        $this->patchJson('/api/hotel-profile', [
            'hotel_name' => 'Resotel Audit Test',
            'address' => '123 Ayala Avenue',
            'contact_number' => '+63 2 8888 1111',
            'email' => 'audit@resotel.hotel',
            'website' => 'https://resotel.hotel',
        ])->assertOk();

        $profileLog = ActivityLog::query()
            ->where('event', 'hotel_profile.updated')
            ->latest('id')
            ->first();

        $this->assertNotNull($profileLog);
        $this->assertSame($admin->id, $profileLog->causer_id);
        $this->assertContains('hotel_name', $profileLog->properties['changed_fields'] ?? []);
        $this->assertArrayHasKey('ip_address', $profileLog->properties ?? []);

        // 2) Upload logo (first upload -> hotel_logo.uploaded)
        $this->post('/api/hotel-profile/logo', [
            'logo' => $this->fakePng('logo1.png'),
        ], ['Accept' => 'application/json'])->assertOk();

        $uploadLog = ActivityLog::query()
            ->where('event', 'hotel_logo.uploaded')
            ->latest('id')
            ->first();

        $this->assertNotNull($uploadLog);
        $this->assertFalse($uploadLog->properties['replaced_existing'] ?? true);
        $this->assertArrayHasKey('mime_type', $uploadLog->properties ?? []);
        $this->assertArrayNotHasKey('storage_path', $uploadLog->properties ?? []);

        // 3) Replace logo (-> hotel_logo.replaced)
        $this->post('/api/hotel-profile/logo', [
            'logo' => $this->fakeJpeg('logo2.jpg'),
        ], ['Accept' => 'application/json'])->assertOk();

        $replaceLog = ActivityLog::query()
            ->where('event', 'hotel_logo.replaced')
            ->latest('id')
            ->first();

        $this->assertNotNull($replaceLog);
        $this->assertTrue($replaceLog->properties['replaced_existing'] ?? false);

        // 4) Remove logo (-> hotel_logo.removed)
        $this->deleteJson('/api/hotel-profile/logo')->assertOk();

        $removeLog = ActivityLog::query()
            ->where('event', 'hotel_logo.removed')
            ->latest('id')
            ->first();

        $this->assertNotNull($removeLog);
        $this->assertTrue($removeLog->properties['had_uploaded_file'] ?? false);

        // Verify no duplicate logo upload/replace events
        $this->assertSame(1, ActivityLog::query()->where('event', 'hotel_logo.uploaded')->count());
        $this->assertSame(1, ActivityLog::query()->where('event', 'hotel_logo.replaced')->count());
        $this->assertSame(1, ActivityLog::query()->where('event', 'hotel_logo.removed')->count());
    }

    public function test_account_profile_email_avatar_and_password_events_are_logged_without_secrets(): void
    {
        $user = User::factory()->create([
            'name' => 'Initial Staff',
            'email' => 'initial.audit@resotel.hotel',
            'password' => Hash::make('OldPass!2026'),
        ]);
        Sanctum::actingAs($user);

        // 1) Update name only -> account.profile_updated (no account.email_changed)
        $this->patchJson('/api/account/profile', [
            'name' => 'Renamed Staff',
            'email' => 'initial.audit@resotel.hotel',
            'contact_number' => '+63 917 000 0001',
        ])->assertOk();

        $this->assertDatabaseHas('activity_logs', [
            'event' => 'account.profile_updated',
            'causer_id' => $user->id,
        ]);
        $this->assertSame(0, ActivityLog::query()->where('event', 'account.email_changed')->count());

        // 2) Update email only -> account.email_changed (no duplicate profile_updated)
        $this->patchJson('/api/account/profile', [
            'name' => 'Renamed Staff',
            'email' => 'changed.audit@resotel.hotel',
            'contact_number' => '+63 917 000 0001',
        ])->assertOk();

        $this->assertSame(1, ActivityLog::query()->where('event', 'account.email_changed')->count());
        $this->assertSame(1, ActivityLog::query()->where('event', 'account.profile_updated')->count());

        // 3) Upload, replace, and remove avatar
        $this->post('/api/account/avatar', [
            'avatar' => $this->fakePng('avatar1.png'),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->post('/api/account/avatar', [
            'avatar' => $this->fakePng('avatar2.png'),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->deleteJson('/api/account/avatar')->assertOk();

        $this->assertSame(1, ActivityLog::query()->where('event', 'account.avatar_uploaded')->count());
        $this->assertSame(1, ActivityLog::query()->where('event', 'account.avatar_replaced')->count());
        $this->assertSame(1, ActivityLog::query()->where('event', 'account.avatar_removed')->count());

        // 4) Failed password change & successful password change
        $this->postJson('/api/auth/password', [
            'current_password' => 'WrongPass!2026',
            'password' => 'NewSecretPass!2026',
            'password_confirmation' => 'NewSecretPass!2026',
        ])->assertUnprocessable();

        $this->postJson('/api/auth/password', [
            'current_password' => 'OldPass!2026',
            'password' => 'NewSecretPass!2026',
            'password_confirmation' => 'NewSecretPass!2026',
        ])->assertOk();

        $this->assertSame(1, ActivityLog::query()->where('event', 'auth.password_change_failed')->count());
        $this->assertSame(1, ActivityLog::query()->where('event', 'auth.password_changed')->count());

        // Confirm no password plaintext/hashes ever appear in activity_logs
        $allSerialized = ActivityLog::query()->get()->toJson();
        $this->assertStringNotContainsString('OldPass!2026', $allSerialized);
        $this->assertStringNotContainsString('WrongPass!2026', $allSerialized);
        $this->assertStringNotContainsString('NewSecretPass!2026', $allSerialized);
        $this->assertStringNotContainsString('$2y$', $allSerialized);
    }

    public function test_login_failed_login_and_logout_events_are_logged_and_sanitized_in_api_response(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'security.admin@resotel.hotel',
            'password' => Hash::make('StrongAdmin!2026'),
        ]);

        // Failed login
        $this->postJson('/api/auth/login', [
            'email' => 'security.admin@resotel.hotel',
            'password' => 'BadPassword!999',
        ])->assertUnauthorized();

        // Successful login
        $loginRes = $this->postJson('/api/auth/login', [
            'email' => 'security.admin@resotel.hotel',
            'password' => 'StrongAdmin!2026',
        ])->assertOk();

        $token = (string) $loginRes->json('token');

        // Logout with real Bearer token
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/auth/logout')
            ->assertOk();

        $this->assertSame(1, ActivityLog::query()->where('event', 'auth.login_failed')->count());
        $this->assertSame(1, ActivityLog::query()->where('event', 'auth.login_succeeded')->count());
        $this->assertSame(1, ActivityLog::query()->where('event', 'auth.logout')->count());

        // Admin inspects via /api/audit-logs -> no token_id, email_hash, or password leaks
        Sanctum::actingAs($admin);
        $apiResponse = $this->getJson('/api/audit-logs?category=security')->assertOk();
        $payloadJson = $apiResponse->getContent();

        $this->assertStringNotContainsString('BadPassword!999', $payloadJson);
        $this->assertStringNotContainsString('StrongAdmin!2026', $payloadJson);
        $this->assertStringNotContainsString($token, $payloadJson);
        $this->assertStringNotContainsString('email_hash', $payloadJson);
        $this->assertStringNotContainsString('token_id', $payloadJson);
    }

    public function test_global_audit_logs_endpoint_is_admin_only_and_immutable(): void
    {
        $admin = User::factory()->admin()->create();
        $manager = User::factory()->manager()->create();
        $frontDesk = User::factory()->create();

        $log = ActivityLog::query()->create([
            'subject_type' => User::class,
            'subject_id' => $admin->id,
            'event' => 'auth.login_succeeded',
            'description' => 'Admin signed in.',
            'properties' => ['ip_address' => '127.0.0.1'],
            'causer_id' => $admin->id,
        ]);

        // Verify seeded permission alignment: only Admin holds activity_logs.view
        $this->assertTrue($admin->hasPermission('activity_logs.view'));
        $this->assertFalse($manager->hasPermission('activity_logs.view'));
        $this->assertFalse($frontDesk->hasPermission('activity_logs.view'));

        // Unauthenticated
        $this->getJson('/api/audit-logs')->assertUnauthorized();

        // Front Desk denied
        Sanctum::actingAs($frontDesk);
        $this->getJson('/api/audit-logs')->assertForbidden();
        $this->getJson("/api/audit-logs/{$log->id}")->assertForbidden();

        // Manager denied (lacks activity_logs.view and global viewer is Admin-only)
        Sanctum::actingAs($manager);
        $this->getJson('/api/audit-logs')->assertForbidden();
        $this->getJson("/api/audit-logs/{$log->id}")->assertForbidden();

        // Admin allowed
        Sanctum::actingAs($admin);
        $this->getJson('/api/audit-logs')
            ->assertOk()
            ->assertJsonPath('data.0.id', $log->id)
            ->assertJsonPath('data.0.category', 'security');

        $this->getJson("/api/audit-logs/{$log->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $log->id);

        // Read-only immutability: no POST / PUT / PATCH / DELETE allowed
        $this->postJson('/api/audit-logs', [])->assertMethodNotAllowed();
        $this->putJson("/api/audit-logs/{$log->id}", [])->assertMethodNotAllowed();
        $this->patchJson("/api/audit-logs/{$log->id}", [])->assertMethodNotAllowed();
        $this->deleteJson("/api/audit-logs/{$log->id}")->assertMethodNotAllowed();
    }

    public function test_audit_logs_supports_search_category_date_filters_validation_and_pagination(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Victoria Admin']);
        Sanctum::actingAs($admin);

        ActivityLog::query()->create([
            'subject_type' => User::class,
            'subject_id' => $admin->id,
            'event' => 'hotel_profile.updated',
            'description' => 'Hotel profile details updated.',
            'properties' => ['changed_fields' => ['hotel_name']],
            'causer_id' => $admin->id,
            'created_at' => '2026-12-20 10:00:00',
        ]);

        ActivityLog::query()->create([
            'subject_type' => User::class,
            'subject_id' => $admin->id,
            'event' => 'account.email_changed',
            'description' => 'User changed their account email address.',
            'properties' => ['changed_fields' => ['email']],
            'causer_id' => $admin->id,
            'created_at' => '2026-12-22 10:00:00',
        ]);

        ActivityLog::query()->create([
            'subject_type' => User::class,
            'subject_id' => $admin->id,
            'event' => 'auth.logout',
            'description' => 'User signed out and revoked access token.',
            'properties' => ['outcome' => 'succeeded'],
            'causer_id' => $admin->id,
            'created_at' => '2026-12-25 10:00:00',
        ]);

        // Category filter
        $this->getJson('/api/audit-logs?category=hotel_profile')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.event', 'hotel_profile.updated');

        $this->getJson('/api/audit-logs?category=account')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.event', 'account.email_changed');

        // Search by actor name
        $this->getJson('/api/audit-logs?search=Victoria&per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);

        // Date range filter
        $this->getJson('/api/audit-logs?date_from=2026-12-21&date_to=2026-12-23')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.event', 'account.email_changed');

        // Invalid filter rejected
        $this->getJson('/api/audit-logs?category=invalid_cat')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category']);

        $this->getJson('/api/audit-logs?date_from=2026-12-25&date_to=2026-12-20')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_to']);
    }
}
