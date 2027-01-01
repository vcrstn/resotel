<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    /**
     * Seed the 3 system roles, Phase 1 permissions, and default role-permission mappings idempotently.
     */
    public function run(): void
    {
        $roles = [
            UserRole::ADMIN->value => [
                'name' => 'System Admin',
                'description' => 'System configuration, user account management, access control, and administrative functions.',
                'is_system' => true,
            ],
            UserRole::MANAGER->value => [
                'name' => 'Hotel Manager',
                'description' => 'Hotel-wide operations, staff assignments, approvals, monitoring, and reports.',
                'is_system' => true,
            ],
            UserRole::FRONT_DESK->value => [
                'name' => 'Front Desk Staff',
                'description' => 'Reservations, guest management, check-in/check-out, payments, and day-to-day room operations.',
                'is_system' => true,
            ],
        ];

        $roleModels = [];
        foreach ($roles as $slug => $attributes) {
            $roleModels[$slug] = Role::query()->updateOrCreate(
                ['slug' => $slug],
                $attributes
            );
        }

        $permissions = [
            ['name' => 'dashboard.view', 'module' => 'dashboard', 'action' => 'view', 'label' => 'View Dashboard', 'description' => 'Access the main dashboard overview.'],

            ['name' => 'users.view', 'module' => 'users', 'action' => 'view', 'label' => 'View System Users', 'description' => 'View system user accounts.'],
            ['name' => 'users.create', 'module' => 'users', 'action' => 'create', 'label' => 'Create System Users', 'description' => 'Create new system login accounts.'],
            ['name' => 'users.update', 'module' => 'users', 'action' => 'update', 'label' => 'Update System Users', 'description' => 'Update system user accounts and roles.'],
            ['name' => 'users.deactivate', 'module' => 'users', 'action' => 'deactivate', 'label' => 'Deactivate System Users', 'description' => 'Deactivate or reactivate system accounts.'],

            ['name' => 'roles.view', 'module' => 'roles', 'action' => 'view', 'label' => 'View Roles', 'description' => 'View roles and permission assignments.'],
            ['name' => 'roles.manage', 'module' => 'roles', 'action' => 'manage', 'label' => 'Manage Roles', 'description' => 'Configure role-permission mappings.'],

            ['name' => 'staff_profiles.view', 'module' => 'staff_profiles', 'action' => 'view', 'label' => 'View Staff Directory', 'description' => 'View hotel employee profiles and assigned staff names.'],
            ['name' => 'staff_profiles.manage', 'module' => 'staff_profiles', 'action' => 'manage', 'label' => 'Manage Staff Directory', 'description' => 'Create and update hotel employee profiles and employment statuses.'],

            ['name' => 'room_types.view', 'module' => 'room_types', 'action' => 'view', 'label' => 'View Room Types', 'description' => 'View bookable room categories and rates.'],
            ['name' => 'room_types.manage', 'module' => 'room_types', 'action' => 'manage', 'label' => 'Manage Room Types', 'description' => 'Create, edit, and deactivate room categories.'],

            ['name' => 'rooms.view', 'module' => 'rooms', 'action' => 'view', 'label' => 'View Rooms', 'description' => 'View physical room inventory and statuses.'],
            ['name' => 'rooms.manage', 'module' => 'rooms', 'action' => 'manage', 'label' => 'Manage Rooms', 'description' => 'Create, edit, and deactivate physical rooms.'],
            ['name' => 'rooms.update_status', 'module' => 'rooms', 'action' => 'update_status', 'label' => 'Update Room Status', 'description' => 'Perform operational room status updates.'],

            ['name' => 'reservations.view', 'module' => 'reservations', 'action' => 'view', 'label' => 'View Reservations', 'description' => 'View guest bookings and reservation records.'],
            ['name' => 'reservations.create', 'module' => 'reservations', 'action' => 'create', 'label' => 'Create Reservations', 'description' => 'Create new guest reservations.'],
            ['name' => 'reservations.update', 'module' => 'reservations', 'action' => 'update', 'label' => 'Update Reservations', 'description' => 'Modify existing reservations.'],
            ['name' => 'reservations.cancel', 'module' => 'reservations', 'action' => 'cancel', 'label' => 'Cancel Reservations', 'description' => 'Cancel reservations with reason tracking.'],

            ['name' => 'inquiries.view', 'module' => 'inquiries', 'action' => 'view', 'label' => 'View Reservation Inquiries', 'description' => 'View public guest reservation inquiries and follow-up statuses.'],
            ['name' => 'inquiries.update', 'module' => 'inquiries', 'action' => 'update', 'label' => 'Update Reservation Inquiries', 'description' => 'Update inquiry follow-up statuses and record internal staff notes.'],

            ['name' => 'guests.view', 'module' => 'guests', 'action' => 'view', 'label' => 'View Guests', 'description' => 'View guest directory and stay history.'],
            ['name' => 'guests.create', 'module' => 'guests', 'action' => 'create', 'label' => 'Create Guests', 'description' => 'Register new guest profiles.'],
            ['name' => 'guests.update', 'module' => 'guests', 'action' => 'update', 'label' => 'Update Guests', 'description' => 'Update guest profile information.'],
            ['name' => 'guests.delete', 'module' => 'guests', 'action' => 'delete', 'label' => 'Delete Guests', 'description' => 'Archive unlinked guest profiles.'],

            ['name' => 'front_desk.check_in', 'module' => 'front_desk', 'action' => 'check_in', 'label' => 'Process Check-In', 'description' => 'Assign physical rooms and check in arriving guests.'],
            ['name' => 'front_desk.check_out', 'module' => 'front_desk', 'action' => 'check_out', 'label' => 'Process Check-Out', 'description' => 'Check out guests, release rooms to cleaning, and trigger housekeeping.'],

            ['name' => 'payments.view', 'module' => 'payments', 'action' => 'view', 'label' => 'View Payments', 'description' => 'View payment transactions and reservation balances.'],
            ['name' => 'payments.record', 'module' => 'payments', 'action' => 'record', 'label' => 'Record Payments', 'description' => 'Record full or partial guest payments.'],
            ['name' => 'payments.void', 'module' => 'payments', 'action' => 'void', 'label' => 'Void Payments', 'description' => 'Void payment entries and authorize balance overrides.'],
            ['name' => 'payments.refund', 'module' => 'payments', 'action' => 'refund', 'label' => 'Issue Refunds', 'description' => 'Record refund transactions.'],

            ['name' => 'housekeeping.view', 'module' => 'housekeeping', 'action' => 'view', 'label' => 'View Housekeeping Tasks', 'description' => 'View housekeeping queue and room readiness status.'],
            ['name' => 'housekeeping.create', 'module' => 'housekeeping', 'action' => 'create', 'label' => 'Create Housekeeping Tasks', 'description' => 'Create housekeeping tasks manually or via check-out.'],
            ['name' => 'housekeeping.assign', 'module' => 'housekeeping', 'action' => 'assign', 'label' => 'Assign Housekeeping Staff', 'description' => 'Assign or reassign housekeeping employees from staff profiles.'],
            ['name' => 'housekeeping.update_status', 'module' => 'housekeeping', 'action' => 'update_status', 'label' => 'Update Housekeeping Status', 'description' => 'Mark tasks in progress or record reported completion.'],
            ['name' => 'housekeeping.confirm_readiness', 'module' => 'housekeeping', 'action' => 'confirm_readiness', 'label' => 'Confirm Room Readiness', 'description' => 'Verify cleaning inspection and transition room status to available.'],
            ['name' => 'housekeeping.cancel', 'module' => 'housekeeping', 'action' => 'cancel', 'label' => 'Cancel Housekeeping Tasks', 'description' => 'Cancel obsolete housekeeping tasks.'],
            ['name' => 'housekeeping.delete', 'module' => 'housekeeping', 'action' => 'delete', 'label' => 'Delete Housekeeping Tasks', 'description' => 'Soft-delete eligible pending housekeeping tasks.'],

            ['name' => 'maintenance.view', 'module' => 'maintenance', 'action' => 'view', 'label' => 'View Maintenance Requests', 'description' => 'View facility and guest room maintenance requests.'],
            ['name' => 'maintenance.create', 'module' => 'maintenance', 'action' => 'create', 'label' => 'Create Maintenance Requests', 'description' => 'Log new guest room or common area maintenance requests.'],
            ['name' => 'maintenance.assign', 'module' => 'maintenance', 'action' => 'assign', 'label' => 'Assign Maintenance Staff', 'description' => 'Review and assign maintenance employees from staff profiles.'],
            ['name' => 'maintenance.update_status', 'module' => 'maintenance', 'action' => 'update_status', 'label' => 'Update Maintenance Status', 'description' => 'Mark repairs in progress or log technician-reported completion.'],
            ['name' => 'maintenance.verify_close', 'module' => 'maintenance', 'action' => 'verify_close', 'label' => 'Verify & Close Maintenance', 'description' => 'Verify completed repairs, close requests, and update room availability.'],
            ['name' => 'maintenance.cancel', 'module' => 'maintenance', 'action' => 'cancel', 'label' => 'Cancel Maintenance Requests', 'description' => 'Cancel invalid or duplicate maintenance requests.'],

            ['name' => 'reports.view', 'module' => 'reports', 'action' => 'view', 'label' => 'View Reports', 'description' => 'Access operational, revenue, occupancy, and guest analytics.'],
            ['name' => 'reports.export', 'module' => 'reports', 'action' => 'export', 'label' => 'Export Reports', 'description' => 'Export or print report datasets.'],

            ['name' => 'settings.view', 'module' => 'settings', 'action' => 'view', 'label' => 'View Settings', 'description' => 'View hotel configuration settings.'],
            ['name' => 'settings.update', 'module' => 'settings', 'action' => 'update', 'label' => 'Update Settings', 'description' => 'Modify hotel profile, general, reservation, and system settings.'],

            ['name' => 'activity_logs.view', 'module' => 'activity_logs', 'action' => 'view', 'label' => 'View Activity Logs', 'description' => 'Inspect operational and security audit logs.'],
        ];

        $permissionIdsByName = [];
        foreach ($permissions as $permission) {
            $model = Permission::query()->updateOrCreate(
                ['name' => $permission['name']],
                [
                    'module' => $permission['module'],
                    'action' => $permission['action'],
                    'label' => $permission['label'],
                    'description' => $permission['description'],
                ]
            );
            $permissionIdsByName[$model->name] = $model->id;
        }

        $now = now();

        $allPermissionNames = array_keys($permissionIdsByName);

        $managerPermissions = [
            'dashboard.view',
            'users.view',
            'staff_profiles.view',
            'staff_profiles.manage',
            'room_types.view',
            'room_types.manage',
            'rooms.view',
            'rooms.manage',
            'rooms.update_status',
            'reservations.view',
            'reservations.create',
            'reservations.update',
            'reservations.cancel',
            'inquiries.view',
            'inquiries.update',
            'guests.view',
            'guests.create',
            'guests.update',
            'front_desk.check_in',
            'front_desk.check_out',
            'payments.view',
            'payments.record',
            'payments.void',
            'payments.refund',
            'housekeeping.view',
            'housekeeping.create',
            'housekeeping.assign',
            'housekeeping.update_status',
            'housekeeping.confirm_readiness',
            'housekeeping.cancel',
            'maintenance.view',
            'maintenance.create',
            'maintenance.assign',
            'maintenance.update_status',
            'maintenance.verify_close',
            'maintenance.cancel',
            'reports.view',
            'reports.export',
            'settings.view',
        ];

        $frontDeskPermissions = [
            'dashboard.view',
            'staff_profiles.view',
            'room_types.view',
            'rooms.view',
            'rooms.update_status',
            'reservations.view',
            'reservations.create',
            'reservations.update',
            'reservations.cancel',
            'inquiries.view',
            'inquiries.update',
            'guests.view',
            'guests.create',
            'guests.update',
            'front_desk.check_in',
            'front_desk.check_out',
            'payments.view',
            'payments.record',
            'housekeeping.view',
            'housekeeping.create',
            'housekeeping.update_status',
            'housekeeping.confirm_readiness',
            'maintenance.view',
            'maintenance.create',
            'maintenance.update_status',
        ];

        $matrix = [
            UserRole::ADMIN->value => $allPermissionNames,
            UserRole::MANAGER->value => $managerPermissions,
            UserRole::FRONT_DESK->value => $frontDeskPermissions,
        ];

        foreach ($matrix as $roleSlug => $permissionNames) {
            $syncPayload = [];
            foreach ($permissionNames as $name) {
                $syncPayload[$permissionIdsByName[$name]] = ['created_at' => $now];
            }
            $roleModels[$roleSlug]->permissions()->sync($syncPayload);
        }
    }
}
