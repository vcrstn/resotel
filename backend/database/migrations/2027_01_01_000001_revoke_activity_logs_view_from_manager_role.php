<?php

use App\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Remove `activity_logs.view` from the Manager role in existing databases
     * so the persisted RBAC matrix matches Admin-only Audit Logs enforcement.
     */
    public function up(): void
    {
        if (
            ! Schema::hasTable('roles')
            || ! Schema::hasTable('permissions')
            || ! Schema::hasTable('permission_role')
        ) {
            return;
        }

        $managerRoleId = DB::table('roles')
            ->where('slug', UserRole::MANAGER->value)
            ->value('id');

        $permissionId = DB::table('permissions')
            ->where('name', 'activity_logs.view')
            ->value('id');

        if ($managerRoleId !== null && $permissionId !== null) {
            DB::table('permission_role')
                ->where('role_id', $managerRoleId)
                ->where('permission_id', $permissionId)
                ->delete();
        }
    }

    /**
     * Restore `activity_logs.view` on the Manager role if rolled back.
     */
    public function down(): void
    {
        if (
            ! Schema::hasTable('roles')
            || ! Schema::hasTable('permissions')
            || ! Schema::hasTable('permission_role')
        ) {
            return;
        }

        $managerRoleId = DB::table('roles')
            ->where('slug', UserRole::MANAGER->value)
            ->value('id');

        $permissionId = DB::table('permissions')
            ->where('name', 'activity_logs.view')
            ->value('id');

        if ($managerRoleId !== null && $permissionId !== null) {
            DB::table('permission_role')->insertOrIgnore([
                'role_id' => $managerRoleId,
                'permission_id' => $permissionId,
                'created_at' => now(),
            ]);
        }
    }
};
