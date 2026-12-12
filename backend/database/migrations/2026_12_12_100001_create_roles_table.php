<?php

use App\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('name', 100);
            $table->string('description', 255)->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        $now = now();

        DB::table('roles')->insert([
            [
                'slug' => UserRole::ADMIN->value,
                'name' => 'System Admin',
                'description' => 'System configuration, user account management, access control, and administrative functions.',
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'slug' => UserRole::MANAGER->value,
                'name' => 'Hotel Manager',
                'description' => 'Hotel-wide operations, staff assignments, approvals, monitoring, and reports.',
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'slug' => UserRole::FRONT_DESK->value,
                'name' => 'Front Desk Staff',
                'description' => 'Reservations, guest management, check-in/check-out, payments, and day-to-day room operations.',
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
