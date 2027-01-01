<?php

use App\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the dedicated `guests.delete` permission and assign it exclusively
     * to the Admin role in existing databases.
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

        $now = now();

        DB::table('permissions')->insertOrIgnore([
            'name' => 'guests.delete',
            'module' => 'guests',
            'action' => 'delete',
            'label' => 'Delete Guests',
            'description' => 'Archive unlinked guest profiles.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $adminRoleId = DB::table('roles')
            ->where('slug', UserRole::ADMIN->value)
            ->value('id');

        $permissionId = DB::table('permissions')
            ->where('name', 'guests.delete')
            ->value('id');

        if ($adminRoleId !== null && $permissionId !== null) {
            DB::table('permission_role')->insertOrIgnore([
                'role_id' => $adminRoleId,
                'permission_id' => $permissionId,
                'created_at' => $now,
            ]);
        }
    }

    /**
     * Remove the `guests.delete` permission and its role assignments if rolled back.
     */
    public function down(): void
    {
        if (
            ! Schema::hasTable('permissions')
            || ! Schema::hasTable('permission_role')
        ) {
            return;
        }

        $permissionId = DB::table('permissions')
            ->where('name', 'guests.delete')
            ->value('id');

        if ($permissionId !== null) {
            DB::table('permission_role')
                ->where('permission_id', $permissionId)
                ->delete();

            DB::table('permissions')
                ->where('id', $permissionId)
                ->delete();
        }
    }
};
