<?php

namespace Tests\Feature\Auth;

use App\Enums\InquiryStatus;
use App\Enums\UserRole;
use App\Models\Guest;
use App\Models\HousekeepingTask;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationInquiry;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\StaffProfile;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoUserSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class DemoUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_refuses_to_run_in_production_environment(): void
    {
        $originalEnv = app()->environment();
        app()->detectEnvironment(static fn (): string => 'production');

        try {
            $threwDirect = false;
            try {
                app(DemoUserSeeder::class)->run();
            } catch (RuntimeException $e) {
                $threwDirect = str_contains($e->getMessage(), 'production');
            }
            $this->assertTrue($threwDirect, 'Expected RuntimeException when invoked directly in production.');

            $threwForcedCli = false;
            try {
                $this->artisan('db:seed', [
                    '--class' => DemoUserSeeder::class,
                    '--force' => true,
                ]);
            } catch (RuntimeException $e) {
                $threwForcedCli = str_contains($e->getMessage(), 'production');
            }
            $this->assertTrue($threwForcedCli, 'Expected RuntimeException even with --force in production.');
        } finally {
            app()->detectEnvironment(static fn (): string => (string) $originalEnv);
        }

        $this->assertDatabaseCount('users', 0);
    }

    public function test_demo_seeder_refuses_to_run_in_non_local_staging_and_demo_environments(): void
    {
        $originalEnv = app()->environment();

        try {
            foreach (['staging', 'demo'] as $blockedEnv) {
                app()->detectEnvironment(static fn (): string => $blockedEnv);

                $threw = false;
                try {
                    $this->seed(DemoUserSeeder::class);
                } catch (RuntimeException $e) {
                    $threw = str_contains($e->getMessage(), 'local or testing');
                }

                $this->assertTrue($threw, "Expected RuntimeException in {$blockedEnv} environment.");
            }
        } finally {
            app()->detectEnvironment(static fn (): string => (string) $originalEnv);
        }

        $this->assertDatabaseCount('users', 0);
    }

    public function test_demo_seeder_allows_local_environment(): void
    {
        $originalEnv = app()->environment();
        app()->detectEnvironment(static fn (): string => 'local');

        try {
            $this->seed(DemoUserSeeder::class);
        } finally {
            app()->detectEnvironment(static fn (): string => (string) $originalEnv);
        }

        $this->assertDatabaseCount('users', 3);
        foreach (['admin@resotel.test', 'manager@resotel.test', 'frontdesk@resotel.test'] as $email) {
            $this->assertDatabaseHas('users', ['email' => $email, 'is_active' => true]);
        }
    }

    public function test_database_seeder_does_not_seed_demo_accounts(): void
    {
        Config::set('resotel.admin.email', 'admin@resotel.hotel');
        Config::set('resotel.admin.name', 'Admin User');
        Config::set('resotel.admin.password', 'RealAdminPass!2026');

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('users', [
            'email' => 'admin@resotel.hotel',
            'role' => UserRole::ADMIN->value,
        ]);

        foreach (['admin@resotel.test', 'manager@resotel.test', 'frontdesk@resotel.test'] as $demoEmail) {
            $this->assertDatabaseMissing('users', ['email' => $demoEmail]);
        }
    }

    public function test_demo_seeder_is_idempotent_hashes_passwords_and_preserves_existing_users(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $existingStaff = User::factory()->admin()->create([
            'name' => 'Real Hotel Admin',
            'email' => 'admin@resotel.hotel',
            'password' => 'KeepMyRealPassword!99',
            'is_active' => true,
        ]);
        $existingHash = $existingStaff->password;

        // First run
        $this->seed(DemoUserSeeder::class);
        // Second run (idempotency check)
        $this->seed(DemoUserSeeder::class);

        // Exactly 1 existing + 3 demo accounts (no duplicates, no extra roles)
        $this->assertDatabaseCount('users', 4);
        $this->assertSame(3, User::query()->where('email', 'like', '%@resotel.test')->count());

        // Existing unrelated user is completely untouched
        $existingStaff->refresh();
        $this->assertSame('Real Hotel Admin', $existingStaff->name);
        $this->assertSame($existingHash, $existingStaff->password);
        $this->assertTrue(Hash::check('KeepMyRealPassword!99', $existingStaff->password));

        // Verify all 3 demo accounts
        $expected = [
            'admin@resotel.test' => UserRole::ADMIN,
            'manager@resotel.test' => UserRole::MANAGER,
            'frontdesk@resotel.test' => UserRole::FRONT_DESK,
        ];

        foreach ($expected as $email => $role) {
            $user = User::query()->where('email', $email)->first();
            $this->assertNotNull($user, "Missing demo account {$email}");
            $this->assertSame($role, $user->role);
            $this->assertTrue($user->isActive());
            $this->assertNotNull($user->email_verified_at);
            $this->assertNotSame(DemoUserSeeder::DEMO_PASSWORD, $user->password);
            $this->assertTrue(Hash::check(DemoUserSeeder::DEMO_PASSWORD, $user->password));
        }
    }

    public function test_all_three_demo_accounts_authenticate_logout_and_preserve_inactive_and_existing_auth(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $existingUser = User::factory()->manager()->create([
            'email' => 'real.manager@resotel.hotel',
            'password' => 'ExistingPass!2026',
            'is_active' => true,
        ]);

        $inactiveUser = User::factory()->create([
            'email' => 'inactive.staff@resotel.hotel',
            'password' => 'InactivePass!2026',
            'is_active' => false,
        ]);

        $this->seed(DemoUserSeeder::class);

        $cases = [
            ['email' => 'admin@resotel.test', 'role' => UserRole::ADMIN->value, 'permCount' => 47],
            ['email' => 'manager@resotel.test', 'role' => UserRole::MANAGER->value, 'permCount' => 40],
            ['email' => 'frontdesk@resotel.test', 'role' => UserRole::FRONT_DESK->value, 'permCount' => 25],
        ];

        foreach ($cases as $case) {
            $this->app->make('auth')->forgetGuards();

            $loginResponse = $this->postJson('/api/auth/login', [
                'email' => $case['email'],
                'password' => DemoUserSeeder::DEMO_PASSWORD,
            ]);

            $loginResponse->assertOk()
                ->assertJsonPath('token_type', 'Bearer')
                ->assertJsonPath('user.email', $case['email'])
                ->assertJsonPath('user.role', $case['role'])
                ->assertJsonPath('user.is_active', true);

            $this->assertCount($case['permCount'], $loginResponse->json('user.permissions'));
            $this->assertStringNotContainsString(DemoUserSeeder::DEMO_PASSWORD, (string) $loginResponse->getContent());

            $token = (string) $loginResponse->json('token');

            // /me succeeds with Bearer token
            $this->app->make('auth')->forgetGuards();
            $this->withToken($token)
                ->getJson('/api/auth/me')
                ->assertOk()
                ->assertJsonPath('user.email', $case['email'])
                ->assertJsonPath('user.role', $case['role']);

            // /logout revokes token
            $this->withToken($token)
                ->postJson('/api/auth/logout')
                ->assertOk();

            $this->assertDatabaseMissing('personal_access_tokens', [
                'tokenable_id' => $loginResponse->json('user.id'),
            ]);

            // Subsequent /me with revoked token returns 401
            $this->app->make('auth')->forgetGuards();
            $this->withToken($token)
                ->getJson('/api/auth/me')
                ->assertUnauthorized();
        }

        // Existing user authentication remains unaffected
        $this->postJson('/api/auth/login', [
            'email' => $existingUser->email,
            'password' => 'ExistingPass!2026',
        ])->assertOk()->assertJsonPath('user.email', $existingUser->email);

        // Inactive user remains unable to authenticate (returns generic 401 to prevent account enumeration)
        $this->postJson('/api/auth/login', [
            'email' => $inactiveUser->email,
            'password' => 'InactivePass!2026',
        ])->assertUnauthorized()
            ->assertJsonPath('message', 'Invalid email or password.');
    }

    public function test_demo_accounts_enforce_exact_rbac_boundaries_across_modules(): void
    {
        $this->seed(DemoUserSeeder::class);

        $admin = User::query()->where('email', 'admin@resotel.test')->firstOrFail();
        $manager = User::query()->where('email', 'manager@resotel.test')->firstOrFail();
        $frontDesk = User::query()->where('email', 'frontdesk@resotel.test')->firstOrFail();

        // Seed minimal operational fixture records to test action endpoints
        $roomType = RoomType::query()->create([
            'name' => 'Test Deluxe',
            'base_price' => 3500.00,
            'max_occupancy' => 2,
            'bed_type' => '1 Queen Bed',
            'status' => 'active',
        ]);

        $room = Room::query()->create([
            'room_type_id' => $roomType->id,
            'room_number' => '101',
            'floor' => 1,
            'status' => 'available',
        ]);

        $hkStaff = StaffProfile::query()->create([
            'employee_number' => 'EMP-HK01',
            'first_name' => 'Rosa',
            'last_name' => 'Mendoza',
            'department' => 'housekeeping',
            'employment_status' => 'active',
        ]);

        $maintStaff = StaffProfile::query()->create([
            'employee_number' => 'EMP-MT01',
            'first_name' => 'Mario',
            'last_name' => 'Santos',
            'department' => 'maintenance',
            'employment_status' => 'active',
        ]);

        $guest = Guest::query()->create([
            'first_name' => 'Clara',
            'last_name' => 'Reyes',
            'phone' => '09170001111',
            'email' => 'clara@example.com',
            'created_by' => $frontDesk->id,
        ]);

        $reservation = Reservation::query()->create([
            'reservation_code' => 'RSV-2026-9001',
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-12-23',
            'check_out_date' => '2026-12-25',
            'nights' => 2,
            'guests_count' => 1,
            'status' => 'confirmed',
            'payment_status' => 'partial',
            'preferred_payment_method' => 'cash',
            'total_amount' => 7000.00,
            'created_by' => $frontDesk->id,
        ]);

        $payment = Payment::query()->create([
            'payment_code' => 'PAY-900001',
            'reservation_id' => $reservation->id,
            'guest_id' => $guest->id,
            'transaction_type' => 'payment',
            'method' => 'cash',
            'amount' => 3000.00,
            'status' => 'completed',
            'paid_at' => now(),
            'received_by' => $frontDesk->id,
        ]);

        $inquiry = ReservationInquiry::query()->create([
            'reference' => 'INQ-2026-0001',
            'full_name' => 'Public Guest',
            'email' => 'public.guest@example.com',
            'contact_number' => '09170002222',
            'check_in_date' => '2026-12-28',
            'check_out_date' => '2026-12-30',
            'guests_count' => 2,
            'preferred_room_type' => 'Test Deluxe',
            'status' => InquiryStatus::NEW,
        ]);

        $hkTask = HousekeepingTask::query()->create([
            'task_code' => 'HK-900001',
            'room_id' => $room->id,
            'task_type' => 'cleaning',
            'priority' => 'normal',
            'status' => 'pending',
            'scheduled_for' => '2026-12-23',
            'created_by' => $frontDesk->id,
        ]);

        $maintReq = MaintenanceRequest::query()->create([
            'request_code' => 'MNT-900001',
            'location_type' => 'guest_room',
            'room_id' => $room->id,
            'title' => 'AC filter check',
            'description' => 'Routine filter noise check.',
            'category' => 'air_conditioning',
            'priority' => 'normal',
            'status' => 'pending',
            'reported_by' => $frontDesk->id,
        ]);

        // --- 1. FRONT DESK DEMO ACCOUNT ---
        $fdToken = (string) $this->postJson('/api/auth/login', [
            'email' => 'frontdesk@resotel.test',
            'password' => DemoUserSeeder::DEMO_PASSWORD,
        ])->assertOk()->json('token');

        // Allowed modules for Front Desk
        $this->withToken($fdToken)->getJson('/api/dashboard')->assertOk();
        $this->withToken($fdToken)->getJson('/api/inquiries')->assertOk();
        $this->withToken($fdToken)->patchJson("/api/inquiries/{$inquiry->id}", ['status' => 'contacted'])->assertOk();
        $this->withToken($fdToken)->getJson('/api/reservations')->assertOk();
        $this->withToken($fdToken)->getJson('/api/guests')->assertOk();
        $this->withToken($fdToken)->getJson('/api/rooms')->assertOk();
        $this->withToken($fdToken)->getJson('/api/room-types')->assertOk();
        $this->withToken($fdToken)->getJson('/api/payments')->assertOk();
        $this->withToken($fdToken)->getJson('/api/housekeeping-tasks')->assertOk();
        $this->withToken($fdToken)->getJson('/api/maintenance-requests')->assertOk();
        $this->withToken($fdToken)->getJson('/api/staff-profiles')->assertOk();

        // Restricted endpoints for Front Desk -> 403 Forbidden
        $this->withToken($fdToken)->getJson('/api/reports/reservations')->assertForbidden();
        $this->withToken($fdToken)->getJson('/api/reports/revenue')->assertForbidden();
        $this->withToken($fdToken)->getJson('/api/reports/revenue/export')->assertForbidden();
        $this->withToken($fdToken)->getJson('/api/settings')->assertForbidden();
        $this->withToken($fdToken)->patchJson('/api/settings/general', [
            'currency' => 'PHP',
            'date_format' => 'MMM D, YYYY',
            'timezone' => 'Asia/Manila',
            'language' => 'English',
        ])->assertForbidden();
        $this->withToken($fdToken)->postJson('/api/room-types', [
            'name' => 'Blocked Type',
            'base_price' => 4000,
            'max_occupancy' => 2,
            'bed_type' => '1 King Bed',
        ])->assertForbidden();
        $this->withToken($fdToken)->postJson('/api/rooms', [
            'room_type_id' => $roomType->id,
            'room_number' => '102',
            'floor' => 1,
            'status' => 'available',
        ])->assertForbidden();
        $this->withToken($fdToken)->postJson('/api/staff-profiles', [
            'first_name' => 'Blocked',
            'last_name' => 'Staff',
            'department' => 'housekeeping',
        ])->assertForbidden();
        $this->withToken($fdToken)->postJson("/api/payments/{$payment->id}/refund", [
            'amount' => 500,
            'method' => 'cash',
            'notes' => 'Should be forbidden',
        ])->assertForbidden();
        $this->withToken($fdToken)->postJson("/api/payments/{$payment->id}/void", [
            'reason' => 'Should be forbidden',
        ])->assertForbidden();
        $this->withToken($fdToken)->postJson("/api/housekeeping-tasks/{$hkTask->id}/assign", [
            'assigned_staff_id' => $hkStaff->id,
        ])->assertForbidden();
        $this->withToken($fdToken)->postJson("/api/maintenance-requests/{$maintReq->id}/assign", [
            'assigned_staff_id' => $maintStaff->id,
        ])->assertForbidden();

        // --- 2. MANAGER DEMO ACCOUNT ---
        $this->app->make('auth')->forgetGuards();
        $mgrToken = (string) $this->postJson('/api/auth/login', [
            'email' => 'manager@resotel.test',
            'password' => DemoUserSeeder::DEMO_PASSWORD,
        ])->assertOk()->json('token');
        $this->app->make('auth')->forgetGuards();

        // Allowed modules & elevated operational actions for Manager
        $this->withToken($mgrToken)->getJson('/api/dashboard')->assertOk();
        $this->withToken($mgrToken)->getJson('/api/inquiries')->assertOk();
        $this->withToken($mgrToken)->getJson('/api/reservations')->assertOk();
        $this->withToken($mgrToken)->getJson('/api/guests')->assertOk();
        $this->withToken($mgrToken)->getJson('/api/payments')->assertOk();
        $this->withToken($mgrToken)->getJson('/api/housekeeping-tasks')->assertOk();
        $this->withToken($mgrToken)->getJson('/api/maintenance-requests')->assertOk();
        $this->withToken($mgrToken)->getJson('/api/reports/reservations')->assertOk();
        $this->withToken($mgrToken)->getJson('/api/reports/revenue')->assertOk();
        $this->withToken($mgrToken)->getJson('/api/reports/revenue/export')->assertOk();
        $this->withToken($mgrToken)->getJson('/api/settings')->assertOk();
        $this->withToken($mgrToken)->postJson("/api/housekeeping-tasks/{$hkTask->id}/assign", [
            'assigned_staff_id' => $hkStaff->id,
        ])->assertOk();
        $this->withToken($mgrToken)->postJson("/api/maintenance-requests/{$maintReq->id}/assign", [
            'assigned_staff_id' => $maintStaff->id,
        ])->assertOk();

        // Restricted admin-only settings update for Manager -> 403 Forbidden
        $this->withToken($mgrToken)->patchJson('/api/settings/general', [
            'currency' => 'PHP',
            'date_format' => 'MMM D, YYYY',
            'timezone' => 'Asia/Manila',
            'language' => 'English',
        ])->assertForbidden();
        $this->assertFalse($manager->hasPermission('settings.update'));
        $this->assertFalse($manager->hasPermission('users.create'));
        $this->assertFalse($manager->hasPermission('roles.manage'));

        // --- 3. ADMINISTRATOR DEMO ACCOUNT ---
        $this->app->make('auth')->forgetGuards();
        $adminToken = (string) $this->postJson('/api/auth/login', [
            'email' => 'admin@resotel.test',
            'password' => DemoUserSeeder::DEMO_PASSWORD,
        ])->assertOk()->json('token');
        $this->app->make('auth')->forgetGuards();

        // Full module + admin settings update access for Administrator
        $this->withToken($adminToken)->getJson('/api/dashboard')->assertOk();
        $this->withToken($adminToken)->getJson('/api/inquiries')->assertOk();
        $this->withToken($adminToken)->getJson('/api/reservations')->assertOk();
        $this->withToken($adminToken)->getJson('/api/guests')->assertOk();
        $this->withToken($adminToken)->getJson('/api/payments')->assertOk();
        $this->withToken($adminToken)->getJson('/api/housekeeping-tasks')->assertOk();
        $this->withToken($adminToken)->getJson('/api/maintenance-requests')->assertOk();
        $this->withToken($adminToken)->getJson('/api/reports/reservations')->assertOk();
        $this->withToken($adminToken)->getJson('/api/reports/revenue/export')->assertOk();
        $this->withToken($adminToken)->getJson('/api/settings')->assertOk();
        $this->withToken($adminToken)->patchJson('/api/settings/general', [
            'currency' => 'PHP',
            'date_format' => 'MMM D, YYYY',
            'timezone' => 'Asia/Manila',
            'language' => 'English',
        ])->assertOk();
        $this->assertTrue($admin->hasPermission('settings.update'));
        $this->assertTrue($admin->hasPermission('users.create'));
        $this->assertTrue($admin->hasPermission('roles.manage'));
    }
}
