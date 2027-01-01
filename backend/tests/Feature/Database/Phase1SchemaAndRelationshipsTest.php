<?php

namespace Tests\Feature\Database;

use App\Enums\EmploymentStatus;
use App\Enums\HousekeepingPriority;
use App\Enums\HousekeepingTaskStatus;
use App\Enums\HousekeepingTaskType;
use App\Enums\MaintenanceCategory;
use App\Enums\MaintenanceLocationType;
use App\Enums\MaintenancePriority;
use App\Enums\MaintenanceRequestStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTransactionType;
use App\Enums\ReservationRoomStatus;
use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Enums\RoomTypeStatus;
use App\Enums\StaffDepartment;
use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\HousekeepingTask;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomStatusLog;
use App\Models\RoomType;
use App\Models\Setting;
use App\Models\StaffProfile;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase1SchemaAndRelationshipsTest extends TestCase
{
    use RefreshDatabase;

    public function test_phase_1_tables_exist_and_phase_2_tables_are_deferred(): void
    {
        $expectedTables = [
            'users',
            'roles',
            'permissions',
            'permission_role',
            'staff_profiles',
            'room_types',
            'rooms',
            'room_status_logs',
            'guests',
            'reservations',
            'reservation_rooms',
            'reservation_guests',
            'payments',
            'maintenance_requests',
            'housekeeping_tasks',
            'activity_logs',
            'settings',
            'notifications',
        ];

        foreach ($expectedTables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected Phase 1 table [{$table}] to exist.");
        }

        $deferredTables = [
            'amenities',
            'amenity_room_type',
            'folio_charges',
        ];

        foreach ($deferredTables as $table) {
            $this->assertFalse(Schema::hasTable($table), "Phase 2 table [{$table}] should be deferred.");
        }
    }

    public function test_roles_migration_inserts_only_three_base_system_roles_and_enforces_user_fk(): void
    {
        $slugs = Role::query()->orderBy('slug')->pluck('slug')->all();

        $this->assertSame(['admin', 'front_desk', 'manager'], $slugs);
        $this->assertTrue(Role::query()->where('is_system', true)->count() === 3);

        $manager = User::factory()->manager()->create();
        $this->assertSame('manager', $manager->roleDefinition?->slug);

        $this->expectException(QueryException::class);

        DB::table('users')->insert([
            'name' => 'Invalid Role User',
            'email' => 'invalid-role@resotel.hotel',
            'password' => 'hashed',
            'role' => 'housekeeping',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_staff_profiles_support_both_login_linked_and_non_login_employees(): void
    {
        $manager = User::factory()->manager()->create();

        $managerProfile = StaffProfile::query()->create([
            'user_id' => $manager->id,
            'employee_number' => 'EMP-0001',
            'first_name' => 'Elena',
            'last_name' => 'Reyes',
            'department' => StaffDepartment::MANAGEMENT,
            'position' => 'Hotel Manager',
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        $hk1 = StaffProfile::query()->create([
            'user_id' => null,
            'employee_number' => 'EMP-0002',
            'first_name' => 'Maria',
            'last_name' => 'Mendoza',
            'department' => StaffDepartment::HOUSEKEEPING,
            'position' => 'Room Attendant',
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        $hk2 = StaffProfile::query()->create([
            'user_id' => null,
            'employee_number' => 'EMP-0003',
            'first_name' => 'Marco',
            'last_name' => 'Santos',
            'department' => StaffDepartment::HOUSEKEEPING,
            'position' => 'Room Attendant',
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        $this->assertSame($manager->id, $managerProfile->user?->id);
        $this->assertSame($managerProfile->id, $manager->staffProfile?->id);
        $this->assertNull($hk1->user_id);
        $this->assertNull($hk2->user_id);
        $this->assertSame('Maria Mendoza', $hk1->full_name);
    }

    public function test_reservation_rooms_payments_housekeeping_maintenance_and_audit_relationships(): void
    {
        $manager = User::factory()->manager()->create();
        $frontDesk = User::factory()->create();

        $housekeeper = StaffProfile::query()->create([
            'user_id' => null,
            'employee_number' => 'EMP-0101',
            'first_name' => 'Liza',
            'last_name' => 'Villanueva',
            'department' => StaffDepartment::HOUSEKEEPING,
            'position' => 'Room Attendant',
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        $technician = StaffProfile::query()->create([
            'user_id' => null,
            'employee_number' => 'EMP-0102',
            'first_name' => 'Ramon',
            'last_name' => 'Dela Torre',
            'department' => StaffDepartment::MAINTENANCE,
            'position' => 'HVAC Technician',
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        $roomType = RoomType::query()->create([
            'name' => 'Deluxe Room',
            'description' => 'Spacious room with city view.',
            'base_price' => 3500.00,
            'max_occupancy' => 2,
            'bed_type' => '1 King Bed',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        $room = Room::query()->create([
            'room_type_id' => $roomType->id,
            'room_number' => '304',
            'floor' => 3,
            'status' => RoomStatus::OCCUPIED,
        ]);

        $primaryGuest = Guest::query()->create([
            'first_name' => 'Maria',
            'middle_name' => 'Lopez',
            'last_name' => 'Santos',
            'email' => 'maria@email.com',
            'phone' => '+63 912 345 6789',
            'created_by' => $frontDesk->id,
        ]);

        $companionGuest = Guest::query()->create([
            'first_name' => 'Jose',
            'last_name' => 'Santos',
            'email' => null,
            'phone' => '+63 912 345 6790',
            'created_by' => $frontDesk->id,
        ]);

        $reservation = Reservation::query()->create([
            'reservation_code' => 'RSV-2026-1124',
            'primary_guest_id' => $primaryGuest->id,
            'check_in_date' => '2026-12-15',
            'check_out_date' => '2026-12-18',
            'guests_count' => 2,
            'status' => ReservationStatus::CHECKED_IN,
            'payment_status' => PaymentStatus::PAID,
            'preferred_payment_method' => PaymentMethod::CARD,
            'total_amount' => 10500.00,
            'created_by' => $frontDesk->id,
        ]);

        $reservation->refresh();
        $this->assertSame(3, $reservation->nights);

        $reservationRoom = ReservationRoom::query()->create([
            'reservation_id' => $reservation->id,
            'room_type_id' => $roomType->id,
            'room_id' => $room->id,
            'rate_per_night' => 3500.00,
            'subtotal' => 10500.00,
            'status' => ReservationRoomStatus::CHECKED_IN,
            'checked_in_at' => now(),
            'checked_in_by' => $frontDesk->id,
        ]);

        $reservationRoom->refresh();
        $this->assertSame($room->id, $reservationRoom->occupied_room_id);

        $reservation->guests()->attach([
            $primaryGuest->id => ['reservation_room_id' => $reservationRoom->id, 'created_at' => now()],
            $companionGuest->id => ['reservation_room_id' => $reservationRoom->id, 'created_at' => now()],
        ]);

        $payment = Payment::query()->create([
            'payment_code' => 'PAY-000001',
            'reservation_id' => $reservation->id,
            'guest_id' => $primaryGuest->id,
            'transaction_type' => PaymentTransactionType::PAYMENT,
            'method' => PaymentMethod::CARD,
            'amount' => 10500.00,
            'status' => PaymentRecordStatus::COMPLETED,
            'reference_number' => 'TXN-849201',
            'paid_at' => now(),
            'received_by' => $frontDesk->id,
        ]);

        $maintenance = MaintenanceRequest::query()->create([
            'request_code' => 'MNT-000001',
            'location_type' => MaintenanceLocationType::GUEST_ROOM,
            'room_id' => $room->id,
            'category' => MaintenanceCategory::AIR_CONDITIONING,
            'description' => 'Thermostat calibration',
            'priority' => MaintenancePriority::HIGH,
            'status' => MaintenanceRequestStatus::COMPLETED,
            'room_out_of_service' => true,
            'assigned_staff_id' => $technician->id,
            'assigned_by' => $manager->id,
            'assigned_at' => now(),
            'reported_by' => $frontDesk->id,
            'reported_at' => now(),
            'completed_at' => now(),
            'completed_by' => $frontDesk->id,
            'resolution_notes' => 'Recalibrated thermostat sensor.',
            'verified_at' => now(),
            'verified_by' => $manager->id,
        ]);

        $housekeeping = HousekeepingTask::query()->create([
            'task_code' => 'HK-000001',
            'room_id' => $room->id,
            'task_type' => HousekeepingTaskType::CLEANING,
            'priority' => HousekeepingPriority::HIGH,
            'status' => HousekeepingTaskStatus::COMPLETED,
            'assigned_staff_id' => $housekeeper->id,
            'assigned_by' => $manager->id,
            'assigned_at' => now(),
            'created_by' => $frontDesk->id,
            'reservation_room_id' => $reservationRoom->id,
            'maintenance_request_id' => $maintenance->id,
            'completed_at' => now(),
            'completed_by' => $frontDesk->id,
            'verified_at' => now(),
            'verified_by' => $frontDesk->id,
        ]);

        $statusLog = RoomStatusLog::query()->create([
            'room_id' => $room->id,
            'from_status' => RoomStatus::CLEANING,
            'to_status' => RoomStatus::AVAILABLE,
            'reason' => 'Housekeeping readiness confirmed',
            'source_type' => HousekeepingTask::class,
            'source_id' => $housekeeping->id,
            'changed_by' => $frontDesk->id,
        ]);

        $activity = ActivityLog::query()->create([
            'subject_type' => Reservation::class,
            'subject_id' => $reservation->id,
            'event' => 'checked_in',
            'description' => 'Guest checked in to Room 304',
            'properties' => ['room_number' => '304'],
            'causer_id' => $frontDesk->id,
        ]);

        $setting = Setting::query()->create([
            'group' => 'general',
            'key' => 'currency',
            'value' => ['code' => 'PHP'],
            'updated_by' => $manager->id,
        ]);

        $this->assertSame($primaryGuest->id, $reservation->primaryGuest->id);
        $this->assertCount(2, $reservation->guests);
        $this->assertCount(1, $reservation->reservationRooms);
        $this->assertSame($payment->id, $reservation->payments->first()->id);
        $this->assertSame($housekeeper->id, $housekeeping->assignedStaff->id);
        $this->assertSame($technician->id, $maintenance->assignedStaff->id);
        $this->assertSame($housekeeping->id, $maintenance->housekeepingTasks->first()->id);
        $this->assertSame($housekeeping->id, $statusLog->source->id);
        $this->assertSame($reservation->id, $activity->subject->id);
        $this->assertSame(['code' => 'PHP'], $setting->fresh()->value);

        // Verify occupied_room_id uniqueness prevents double active check-in on the same physical room
        $this->expectException(QueryException::class);

        ReservationRoom::query()->create([
            'reservation_id' => $reservation->id,
            'room_type_id' => $roomType->id,
            'room_id' => $room->id,
            'rate_per_night' => 3500.00,
            'subtotal' => 10500.00,
            'status' => ReservationRoomStatus::CHECKED_IN,
            'checked_in_at' => now(),
            'checked_in_by' => $frontDesk->id,
        ]);
    }

    public function test_role_permission_seeder_is_idempotent_and_matches_finalized_matrix(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->assertDatabaseCount('roles', 3);
        $this->assertDatabaseCount('permissions', 48);

        $admin = Role::query()->where('slug', UserRole::ADMIN->value)->firstOrFail();
        $manager = Role::query()->where('slug', UserRole::MANAGER->value)->firstOrFail();
        $frontDesk = Role::query()->where('slug', UserRole::FRONT_DESK->value)->firstOrFail();

        $this->assertCount(48, $admin->permissions);
        $this->assertCount(39, $manager->permissions);
        $this->assertCount(25, $frontDesk->permissions);

        // Confirm Inquiries permissions are present across all three operational roles
        $this->assertTrue($frontDesk->permissions->contains('name', 'inquiries.view'));
        $this->assertTrue($frontDesk->permissions->contains('name', 'inquiries.update'));

        // Confirm finalized D9: Front Desk has housekeeping.confirm_readiness by default
        $this->assertTrue($frontDesk->permissions->contains('name', 'housekeeping.confirm_readiness'));
        // Confirm separation of duties: Front Desk cannot assign staff, verify/close maintenance, or void payments
        $this->assertFalse($frontDesk->permissions->contains('name', 'housekeeping.assign'));
        // Confirm restricted guests.delete, housekeeping.delete, and activity_logs.view are Admin-only
        $this->assertTrue($admin->permissions->contains('name', 'guests.delete'));
        $this->assertFalse($manager->permissions->contains('name', 'guests.delete'));
        $this->assertFalse($frontDesk->permissions->contains('name', 'guests.delete'));
        $this->assertTrue($admin->permissions->contains('name', 'housekeeping.delete'));
        $this->assertFalse($manager->permissions->contains('name', 'housekeeping.delete'));
        $this->assertFalse($frontDesk->permissions->contains('name', 'housekeeping.delete'));
        $this->assertTrue($admin->permissions->contains('name', 'activity_logs.view'));
        $this->assertFalse($manager->permissions->contains('name', 'activity_logs.view'));
        $this->assertFalse($frontDesk->permissions->contains('name', 'activity_logs.view'));
        $this->assertFalse($frontDesk->permissions->contains('name', 'maintenance.assign'));
        $this->assertFalse($frontDesk->permissions->contains('name', 'maintenance.verify_close'));
        $this->assertFalse($frontDesk->permissions->contains('name', 'payments.void'));
        // Confirm Admin-only settings & user account creation
        $this->assertFalse($manager->permissions->contains('name', 'settings.update'));
        $this->assertFalse($manager->permissions->contains('name', 'users.create'));
        $this->assertTrue($admin->permissions->contains('name', 'settings.update'));
        $this->assertTrue($admin->permissions->contains('name', 'users.create'));

        // Confirm reversible migration revokes legacy Manager activity_logs.view assignment safely
        $migration = require database_path('migrations/2027_01_01_000001_revoke_activity_logs_view_from_manager_role.php');
        $migration->down();
        $this->assertTrue($manager->fresh('permissions')->permissions->contains('name', 'activity_logs.view'));
        $migration->up();
        $this->assertFalse($manager->fresh('permissions')->permissions->contains('name', 'activity_logs.view'));

        // Confirm reversible migration adds guests.delete exclusively to Admin in existing databases
        $guestsDeleteMigration = require database_path('migrations/2027_01_01_000002_add_guests_delete_permission_to_admin_role.php');
        $guestsDeleteMigration->down();
        $this->assertFalse($admin->fresh('permissions')->permissions->contains('name', 'guests.delete'));
        $this->assertDatabaseMissing('permissions', ['name' => 'guests.delete']);
        $guestsDeleteMigration->up();
        $this->assertTrue($admin->fresh('permissions')->permissions->contains('name', 'guests.delete'));
        $this->assertFalse($manager->fresh('permissions')->permissions->contains('name', 'guests.delete'));
        $this->assertFalse($frontDesk->fresh('permissions')->permissions->contains('name', 'guests.delete'));
    }
}
