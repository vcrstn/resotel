<?php

namespace Tests\Feature\Settings;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SettingApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function createUserWithRole(UserRole $roleEnum): User
    {
        return User::factory()->create([
            'role' => $roleEnum->value,
            'is_active' => true,
        ]);
    }

    public function test_unauthenticated_and_front_desk_users_cannot_access_settings(): void
    {
        $this->getJson('/api/settings')->assertUnauthorized();
        $this->patchJson('/api/settings/general', [])->assertUnauthorized();

        Sanctum::actingAs($this->createUserWithRole(UserRole::FRONT_DESK));

        $this->getJson('/api/settings')->assertForbidden();
        $this->patchJson('/api/settings/general', [
            'currency' => 'PHP',
            'date_format' => 'MMM D, YYYY',
            'timezone' => 'Asia/Manila',
            'language' => 'English',
        ])->assertForbidden();
    }

    public function test_returns_canonical_defaults_on_empty_database(): void
    {
        Sanctum::actingAs($this->createUserWithRole(UserRole::ADMIN));

        $this->assertSame(0, Setting::query()->count());

        $this->getJson('/api/settings')
            ->assertOk()
            ->assertJsonPath('data.hotel_profile.hotel_name', 'Resotel')
            ->assertJsonPath('data.hotel_profile.logo_url', null)
            ->assertJsonPath('data.general.currency', 'PHP')
            ->assertJsonPath('data.general.timezone', 'Asia/Manila')
            ->assertJsonPath('data.reservation.default_check_in_time', '14:00')
            ->assertJsonPath('data.reservation.default_check_out_time', '12:00')
            ->assertJsonPath('data.reservation.default_status', 'confirmed')
            ->assertJsonPath('data.reservation.default_payment_method', 'card')
            ->assertJsonPath('data.notifications.new_reservations', true)
            ->assertJsonPath('meta.hotel_profile.updated_at', null)
            ->assertJsonPath('meta.hotel_profile.updated_by', null);
    }

    public function test_manager_has_read_only_settings_access(): void
    {
        Sanctum::actingAs($this->createUserWithRole(UserRole::MANAGER));

        $this->getJson('/api/settings')
            ->assertOk()
            ->assertJsonPath('data.hotel_profile.hotel_name', 'Resotel');

        $this->patchJson('/api/settings/hotel_profile', [
            'hotel_name' => 'Unauthorized Rename',
            'address' => '123 Street',
            'contact_number' => '+63 2 1111 2222',
            'email' => 'info@resotel.hotel',
        ])->assertForbidden();
    }

    public function test_admin_can_update_all_supported_groups_persist_metadata_and_log_activity(): void
    {
        $admin = $this->createUserWithRole(UserRole::ADMIN);
        Sanctum::actingAs($admin);

        // 1. Hotel Profile with validated HTTPS logo URL
        $this->patchJson('/api/settings/hotel_profile', [
            'hotel_name' => 'Resotel Grand Makati',
            'logo_url' => 'https://cdn.resotel.hotel/brand/crest.png',
            'address' => 'Ayala Avenue, Makati City',
            'contact_number' => '+63 2 8899 1000',
            'email' => 'concierge@resotel.hotel',
            'website' => 'https://resotel.hotel',
        ])
            ->assertOk()
            ->assertJsonPath('group', 'hotel_profile')
            ->assertJsonPath('data.hotel_name', 'Resotel Grand Makati')
            ->assertJsonPath('data.logo_url', 'https://cdn.resotel.hotel/brand/crest.png')
            ->assertJsonPath('meta.updated_by.id', $admin->id);

        // 2. Reservation settings
        $this->patchJson('/api/settings/reservation', [
            'default_check_in_time' => '15:00',
            'default_check_out_time' => '11:00',
            'default_status' => 'pending',
            'default_payment_method' => 'online',
        ])
            ->assertOk()
            ->assertJsonPath('data.default_status', 'pending')
            ->assertJsonPath('data.default_payment_method', 'online');

        // 3. Notifications (booleans)
        $this->patchJson('/api/settings/notifications', [
            'new_reservations' => true,
            'reservation_updates' => false,
            'payment_notifications' => true,
            'check_in_notifications' => false,
            'check_out_notifications' => true,
            'housekeeping_updates' => false,
            'maintenance_requests' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.reservation_updates', false)
            ->assertJsonPath('data.check_in_notifications', false);

        // Upsert updates existing rows in place without creating duplicates
        $this->patchJson('/api/settings/reservation', [
            'default_check_in_time' => '14:30',
            'default_check_out_time' => '12:00',
            'default_status' => 'confirmed',
            'default_payment_method' => 'cash',
        ])->assertOk();

        $this->assertSame(
            4,
            Setting::query()->where('group', 'reservation')->count()
        );

        // GET /api/settings merges saved values with untouched defaults (general)
        $this->getJson('/api/settings')
            ->assertOk()
            ->assertJsonPath('data.hotel_profile.hotel_name', 'Resotel Grand Makati')
            ->assertJsonPath('data.general.currency', 'PHP')
            ->assertJsonPath('data.reservation.default_check_in_time', '14:30')
            ->assertJsonPath('data.reservation.default_payment_method', 'cash')
            ->assertJsonPath('data.notifications.reservation_updates', false)
            ->assertJsonPath('meta.hotel_profile.updated_by.id', $admin->id)
            ->assertJsonPath('meta.general.updated_by', null);

        // ActivityLog entries recorded with actor and changed keys
        $logs = ActivityLog::query()
            ->where('subject_type', Setting::class)
            ->whereIn('event', ['updated', 'hotel_profile.updated'])
            ->get();

        $this->assertCount(4, $logs);
        $this->assertSame($admin->id, $logs->first()->causer_id);
    }

    public function test_rejects_invalid_group_base64_logo_and_invalid_reservation_or_notification_values(): void
    {
        Sanctum::actingAs($this->createUserWithRole(UserRole::ADMIN));

        // Invalid group (appearance / account / unknown)
        $this->patchJson('/api/settings/appearance', ['theme' => 'dark'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['group']);

        $this->patchJson('/api/settings/account', ['name' => 'Test'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['group']);

        // Base64 data URL logo rejected
        $this->patchJson('/api/settings/hotel_profile', [
            'hotel_name' => 'Resotel',
            'logo_url' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUg==',
            'address' => 'Makati City',
            'contact_number' => '+63 2 8888 4500',
            'email' => 'frontdesk@resotel.hotel',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['logo_url']);

        // Invalid reservation default_status & default_payment_method
        $this->patchJson('/api/settings/reservation', [
            'default_check_in_time' => '14:00',
            'default_check_out_time' => '12:00',
            'default_status' => 'checked_in',
            'default_payment_method' => 'crypto',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['default_status', 'default_payment_method']);

        // Non-boolean notification value rejected
        $this->patchJson('/api/settings/notifications', [
            'new_reservations' => 'yes',
            'reservation_updates' => true,
            'payment_notifications' => true,
            'check_in_notifications' => true,
            'check_out_notifications' => true,
            'housekeeping_updates' => true,
            'maintenance_requests' => true,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['new_reservations']);
    }
}
