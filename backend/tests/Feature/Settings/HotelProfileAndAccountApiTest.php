<?php

namespace Tests\Feature\Settings;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HotelProfileAndAccountApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Config::set('filesystems.media_disk', 'public');
        Storage::fake('public');
    }

    /**
     * Genuine 1x1 PNG binary payload (passes both finfo MIME and getimagesize without GD).
     */
    private function validPngBytes(): string
    {
        return base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+X2dIAAAAASUVORK5CYII=',
            true
        ) ?: '';
    }

    /**
     * Genuine 1x1 JPEG binary payload (passes finfo, getimagesize, and DomPDF native JPEG decoding).
     */
    private function validJpegBytes(): string
    {
        return base64_decode(
            '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=',
            true
        ) ?: '';
    }

    /**
     * Genuine 1x1 lossless WebP (VP8L) binary payload.
     */
    private function validWebpBytes(): string
    {
        return base64_decode(
            'UklGRh4AAABXRUJQVlA4TBEAAAAvAAAAAAfQ//73v/+BiOh/AAA=',
            true
        ) ?: '';
    }

    public function test_public_branding_exposes_only_safe_non_sensitive_fields(): void
    {
        $response = $this->getJson('/api/public/branding');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'hotel_name',
                    'logo_url',
                    'has_custom_logo',
                    'updated_at',
                ],
            ])
            ->assertJsonPath('data.hotel_name', 'Resotel')
            ->assertJsonPath('data.has_custom_logo', false)
            ->assertJsonMissingPath('data.email')
            ->assertJsonMissingPath('data.address')
            ->assertJsonMissingPath('data.contact_number')
            ->assertJsonMissingPath('data.logo_path');
    }

    public function test_all_authenticated_roles_can_view_hotel_profile_but_only_admin_can_edit(): void
    {
        $this->getJson('/api/hotel-profile')->assertUnauthorized();
        $this->patchJson('/api/hotel-profile', [])->assertUnauthorized();
        $this->postJson('/api/hotel-profile/logo', [])->assertUnauthorized();
        $this->deleteJson('/api/hotel-profile/logo')->assertUnauthorized();

        $admin = User::factory()->admin()->create();
        $manager = User::factory()->manager()->create();
        $frontDesk = User::factory()->create();

        // Front Desk can view Hotel Profile (read-only) but cannot edit or touch logo
        Sanctum::actingAs($frontDesk);
        $this->getJson('/api/hotel-profile')
            ->assertOk()
            ->assertJsonPath('data.hotel_name', 'Resotel')
            ->assertJsonPath('can_edit', false);

        $this->patchJson('/api/hotel-profile', [
            'hotel_name' => 'Unauthorized Edit',
            'address' => '123 Test St',
            'contact_number' => '+63 917 000 0000',
            'email' => 'test@resotel.hotel',
        ])->assertForbidden();

        $this->post('/api/hotel-profile/logo', [
            'logo' => UploadedFile::fake()->createWithContent('logo.png', $this->validPngBytes()),
        ], ['Accept' => 'application/json'])->assertForbidden();

        $this->deleteJson('/api/hotel-profile/logo')->assertForbidden();

        // Manager can view Hotel Profile (read-only) but cannot edit or touch logo
        Sanctum::actingAs($manager);
        $this->getJson('/api/hotel-profile')
            ->assertOk()
            ->assertJsonPath('can_edit', false);

        $this->patchJson('/api/hotel-profile', [
            'hotel_name' => 'Manager Edit',
            'address' => '123 Test St',
            'contact_number' => '+63 917 000 0000',
            'email' => 'test@resotel.hotel',
        ])->assertForbidden();

        $this->post('/api/hotel-profile/logo', [
            'logo' => UploadedFile::fake()->createWithContent('logo.png', $this->validPngBytes()),
        ], ['Accept' => 'application/json'])->assertForbidden();

        $this->deleteJson('/api/hotel-profile/logo')->assertForbidden();

        // Admin can view with can_edit=true and update Hotel Profile cleanly
        Sanctum::actingAs($admin);
        $this->getJson('/api/hotel-profile')
            ->assertOk()
            ->assertJsonPath('can_edit', true);

        $updateResponse = $this->patchJson('/api/hotel-profile', [
            'hotel_name' => 'Resotel Grand Bay',
            'address' => '100 Ayala Avenue, Makati City',
            'contact_number' => '+63 2 8999 1234',
            'email' => 'CONCIERGE@RESOTEL.HOTEL',
            'website' => 'https://grandbay.resotel.hotel',
        ]);

        $updateResponse->assertOk()
            ->assertJsonPath('data.hotel_name', 'Resotel Grand Bay')
            ->assertJsonPath('data.email', 'concierge@resotel.hotel')
            ->assertJsonPath('data.website', 'https://grandbay.resotel.hotel')
            ->assertJsonPath('can_edit', true);

        // Public branding immediately reflects updated hotel name
        $this->getJson('/api/public/branding')
            ->assertOk()
            ->assertJsonPath('data.hotel_name', 'Resotel Grand Bay');

        // Metadata privacy: Front Desk and Manager see updater id & name, NEVER Admin email
        Sanctum::actingAs($frontDesk);
        $fdProfileRes = $this->getJson('/api/hotel-profile')
            ->assertOk()
            ->assertJsonPath('meta.updated_by.id', $admin->id)
            ->assertJsonPath('meta.updated_by.name', $admin->name)
            ->assertJsonMissingPath('meta.updated_by.email');
        $this->assertStringNotContainsString($admin->email, (string) $fdProfileRes->getContent());

        // Both PATCH /api/hotel-profile AND PATCH /api/settings/hotel_profile enforce Admin-only
        // even if a non-admin role were dynamically granted settings.update in the database.
        $this->patchJson('/api/settings/hotel_profile', [
            'hotel_name' => 'Front Desk Settings Bypass',
            'address' => '123 Test St',
            'contact_number' => '+63 917 000 0000',
            'email' => 'test@resotel.hotel',
        ])->assertForbidden();

        $managerRole = Role::query()->where('slug', UserRole::MANAGER->value)->firstOrFail();
        $settingsUpdatePerm = Permission::query()->where('name', 'settings.update')->firstOrFail();
        $managerRole->permissions()->syncWithoutDetaching([$settingsUpdatePerm->id]);
        $manager->flushPermissionCache();

        Sanctum::actingAs($manager);
        $this->patchJson('/api/hotel-profile', [
            'hotel_name' => 'Manager Direct Bypass',
            'address' => '123 Test St',
            'contact_number' => '+63 917 000 0000',
            'email' => 'test@resotel.hotel',
        ])->assertForbidden();

        $this->patchJson('/api/settings/hotel_profile', [
            'hotel_name' => 'Manager Settings Bypass',
            'address' => '123 Test St',
            'contact_number' => '+63 917 000 0000',
            'email' => 'test@resotel.hotel',
        ])->assertForbidden();

        // Unrelated settings group still respects settings.update permission cleanly
        $this->patchJson('/api/settings/general', [
            'currency' => 'USD',
            'date_format' => 'YYYY-MM-DD',
            'timezone' => 'Asia/Manila',
            'language' => 'English',
        ])->assertOk();

        // Admin retains update access through both endpoints
        Sanctum::actingAs($admin);
        $this->patchJson('/api/settings/hotel_profile', [
            'hotel_name' => 'Resotel Grand Makati',
            'address' => '100 Ayala Avenue, Makati City',
            'contact_number' => '+63 2 8999 1234',
            'email' => 'concierge@resotel.hotel',
            'website' => 'https://grandbay.resotel.hotel',
        ])
            ->assertOk()
            ->assertJsonPath('data.hotel_name', 'Resotel Grand Makati')
            ->assertJsonPath('meta.updated_by.id', $admin->id)
            ->assertJsonPath('meta.updated_by.name', $admin->name)
            ->assertJsonMissingPath('meta.updated_by.email');
    }

    public function test_admin_can_upload_replace_stream_and_remove_hotel_logo_and_export_branded_pdf(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        // 1) Upload PNG logo
        $pngFile = UploadedFile::fake()->createWithContent('brand-crest.png', $this->validPngBytes());
        $uploadResponse = $this->post('/api/hotel-profile/logo', [
            'logo' => $pngFile,
        ], ['Accept' => 'application/json']);

        $uploadResponse->assertOk()
            ->assertJsonPath('data.has_custom_logo', true);

        $firstUrl = (string) $uploadResponse->json('data.logo_url');
        $this->assertStringContainsString('/api/public/media/branding/hotel-logo-', $firstUrl);
        $this->assertStringEndsWith('.png', $firstUrl);

        $logoPathSetting = Setting::query()
            ->where('group', 'hotel_profile')
            ->where('key', 'logo_path')
            ->first();
        $this->assertNotNull($logoPathSetting);
        $firstStoragePath = (string) ($logoPathSetting->value['value'] ?? '');
        $this->assertStringStartsWith('branding/hotel-logo-', $firstStoragePath);
        Storage::disk('public')->assertExists($firstStoragePath);

        // Streamed media endpoint returns exact MIME & cross-origin headers
        $firstMediaPath = (string) parse_url($firstUrl, PHP_URL_PATH);
        $mediaResponse = $this->get($firstMediaPath);
        $mediaResponse->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cross-Origin-Resource-Policy', 'cross-origin');

        // 2) Replace with JPEG logo -> previous PNG is deleted (no orphans)
        $jpgFile = UploadedFile::fake()->createWithContent('brand-crest.jpg', $this->validJpegBytes());
        $replaceResponse = $this->post('/api/hotel-profile/logo', [
            'logo' => $jpgFile,
        ], ['Accept' => 'application/json']);

        $replaceResponse->assertOk()
            ->assertJsonPath('data.has_custom_logo', true);

        $secondStoragePath = (string) (Setting::query()
            ->where('group', 'hotel_profile')
            ->where('key', 'logo_path')
            ->firstOrFail()
            ->value['value'] ?? '');

        $this->assertNotSame($firstStoragePath, $secondStoragePath);
        $this->assertStringEndsWith('.jpg', $secondStoragePath);
        Storage::disk('public')->assertMissing($firstStoragePath);
        Storage::disk('public')->assertExists($secondStoragePath);

        // 3) PDF export succeeds cleanly with custom hotel branding active
        $pdfResponse = $this->get('/api/reports/reservations/export?format=pdf&date_from=2026-12-01&date_to=2026-12-31');
        $pdfResponse->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $pdfResponse->getContent());

        // 4) Remove logo -> stored file deleted and default Resotel branding restored
        $removeResponse = $this->deleteJson('/api/hotel-profile/logo');
        $removeResponse->assertOk()
            ->assertJsonPath('data.has_custom_logo', false)
            ->assertJsonPath('data.logo_url', null);

        Storage::disk('public')->assertMissing($secondStoragePath);

        $this->assertDatabaseHas('activity_logs', [
            'event' => 'hotel_logo.uploaded',
            'causer_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'event' => 'hotel_logo.replaced',
            'causer_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'event' => 'hotel_logo.removed',
            'causer_id' => $admin->id,
        ]);
    }

    public function test_hotel_logo_upload_rejects_invalid_file_types_spoofed_images_and_oversized_files(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        // Plain text disguised as .png fails real image inspection
        $spoofed = UploadedFile::fake()->createWithContent('evil.png', '<?php echo "hacked"; ?>');
        $this->post('/api/hotel-profile/logo', [
            'logo' => $spoofed,
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['logo']);

        // SVG upload is rejected
        $svg = UploadedFile::fake()->createWithContent('vector.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        $this->post('/api/hotel-profile/logo', [
            'logo' => $svg,
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['logo']);

        // Oversized (> 2 MB) file is rejected
        $oversizedBytes = $this->validPngBytes().str_repeat('A', 2150 * 1024);
        $oversized = UploadedFile::fake()->createWithContent('huge.png', $oversizedBytes);
        $this->post('/api/hotel-profile/logo', [
            'logo' => $oversized,
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['logo']);

        // Path traversal on media endpoint is rejected with 404
        $this->get('/api/public/media/branding/..%2F.env')->assertNotFound();
        $this->get('/api/public/media/secrets/anything.png')->assertNotFound();
    }

    public function test_every_authenticated_role_can_manage_own_account_profile_and_cannot_escalate_privileges(): void
    {
        $this->getJson('/api/account/profile')->assertUnauthorized();
        $this->patchJson('/api/account/profile', [])->assertUnauthorized();

        $existingOther = User::factory()->manager()->create([
            'email' => 'taken@resotel.hotel',
        ]);

        $frontDesk = User::factory()->create([
            'name' => 'Front Desk Original',
            'email' => 'frontdesk.self@resotel.hotel',
            'email_verified_at' => now(),
            'role' => UserRole::FRONT_DESK,
            'is_active' => true,
        ]);

        Sanctum::actingAs($frontDesk);

        // 1) View own profile
        $this->getJson('/api/account/profile')
            ->assertOk()
            ->assertJsonPath('user.id', $frontDesk->id)
            ->assertJsonPath('user.role', UserRole::FRONT_DESK->value)
            ->assertJsonPath('user.has_avatar', false);

        // 2) Reject duplicate email owned by another user
        $this->patchJson('/api/account/profile', [
            'name' => 'Front Desk Updated',
            'email' => $existingOther->email,
            'contact_number' => '+63 917 555 0101',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        // 3) Reject role/status/permissions escalation attempts
        $this->patchJson('/api/account/profile', [
            'name' => 'Escalation Attempt',
            'email' => 'frontdesk.self@resotel.hotel',
            'role' => UserRole::ADMIN->value,
            'is_active' => false,
            'permissions' => ['settings.update'],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role', 'is_active', 'permissions']);

        $frontDesk->refresh();
        $this->assertSame(UserRole::FRONT_DESK, $frontDesk->role);
        $this->assertTrue($frontDesk->isActive());

        // 4) Valid self-update persists and clears email_verified_at when email changes
        $this->patchJson('/api/account/profile', [
            'name' => '  Maria Santos  ',
            'email' => '  MARIA.SANTOS@RESOTEL.HOTEL ',
            'contact_number' => '+63 917 888 9900',
        ])
            ->assertOk()
            ->assertJsonPath('user.name', 'Maria Santos')
            ->assertJsonPath('user.email', 'maria.santos@resotel.hotel')
            ->assertJsonPath('user.contact_number', '+63 917 888 9900')
            ->assertJsonPath('user.role', UserRole::FRONT_DESK->value);

        $frontDesk->refresh();
        $this->assertSame('Maria Santos', $frontDesk->name);
        $this->assertSame('maria.santos@resotel.hotel', $frontDesk->email);
        $this->assertSame('+63 917 888 9900', $frontDesk->contact_number);
        $this->assertNull($frontDesk->email_verified_at);

        // /api/auth/me stays synchronized
        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.name', 'Maria Santos')
            ->assertJsonPath('user.contact_number', '+63 917 888 9900');

        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => User::class,
            'subject_id' => $frontDesk->id,
            'event' => 'account.profile_updated',
            'causer_id' => $frontDesk->id,
        ]);
    }

    public function test_authenticated_user_can_upload_replace_and_remove_own_avatar(): void
    {
        $manager = User::factory()->manager()->create();
        Sanctum::actingAs($manager);

        // 1) Upload WebP avatar
        $webpFile = UploadedFile::fake()->createWithContent('me.webp', $this->validWebpBytes());
        $uploadResponse = $this->post('/api/account/avatar', [
            'avatar' => $webpFile,
        ], ['Accept' => 'application/json']);

        $uploadResponse->assertOk()
            ->assertJsonPath('user.has_avatar', true);

        $manager->refresh();
        $firstPath = (string) $manager->avatar_path;
        $this->assertStringStartsWith("avatars/user-{$manager->id}-", $firstPath);
        $this->assertStringEndsWith('.webp', $firstPath);
        Storage::disk('public')->assertExists($firstPath);

        $avatarUrl = (string) $uploadResponse->json('user.avatar_url');
        $this->get((string) parse_url($avatarUrl, PHP_URL_PATH))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp');

        // 2) Replace avatar with PNG -> old WebP deleted
        $pngFile = UploadedFile::fake()->createWithContent('me-v2.png', $this->validPngBytes());
        $this->post('/api/account/avatar', [
            'avatar' => $pngFile,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('user.has_avatar', true);

        $manager->refresh();
        $secondPath = (string) $manager->avatar_path;
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);

        // 3) Invalid file rejected without disturbing active avatar
        $badFile = UploadedFile::fake()->createWithContent('doc.pdf', '%PDF-1.4 fake');
        $this->post('/api/account/avatar', [
            'avatar' => $badFile,
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['avatar']);
        Storage::disk('public')->assertExists($secondPath);

        // 4) Remove avatar -> file deleted and user restored to initials
        $this->deleteJson('/api/account/avatar')
            ->assertOk()
            ->assertJsonPath('user.has_avatar', false)
            ->assertJsonPath('user.avatar_url', null);

        $manager->refresh();
        $this->assertNull($manager->avatar_path);
        Storage::disk('public')->assertMissing($secondPath);
    }

    public function test_change_password_enforces_current_password_policy_and_updates_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'pw.staff@resotel.hotel',
            'password' => 'InitialStrongPass!2026',
        ]);

        $otherToken = $user->createToken('other-device')->plainTextToken;
        $currentToken = $user->createToken('current-device')->plainTextToken;

        // 1) Wrong current password rejected
        $this->withHeader('Authorization', 'Bearer '.$currentToken)
            ->postJson('/api/auth/password', [
                'current_password' => 'WrongCurrentPass!2026',
                'password' => 'BrandNewPassphrase!2026',
                'password_confirmation' => 'BrandNewPassphrase!2026',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password']);

        // 2) Weak password (< 12 chars) and mismatched confirmation rejected
        $this->withHeader('Authorization', 'Bearer '.$currentToken)
            ->postJson('/api/auth/password', [
                'current_password' => 'InitialStrongPass!2026',
                'password' => 'short123',
                'password_confirmation' => 'mismatch123',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);

        // 3) Valid change succeeds, revokes other session, keeps current session active
        $this->withHeader('Authorization', 'Bearer '.$currentToken)
            ->postJson('/api/auth/password', [
                'current_password' => 'InitialStrongPass!2026',
                'password' => 'BrandNewPassphrase!2026',
                'password_confirmation' => 'BrandNewPassphrase!2026',
            ])
            ->assertOk()
            ->assertJsonPath('revoked_sessions_count', 1);

        $user->refresh();
        $this->assertTrue(Hash::check('BrandNewPassphrase!2026', $user->password));

        // Current token still works; other device token was revoked
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$currentToken)
            ->getJson('/api/auth/me')
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$otherToken)
            ->getJson('/api/auth/me')
            ->assertUnauthorized();

        // Password plaintext never appears in activity logs
        $logsJson = ActivityLog::query()->get()->toJson();
        $this->assertStringNotContainsString('BrandNewPassphrase!2026', $logsJson);
        $this->assertStringNotContainsString('InitialStrongPass!2026', $logsJson);
    }
}
