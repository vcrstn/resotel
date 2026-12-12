<?php

use App\Enums\MaintenancePriority;
use App\Enums\MaintenanceRequestStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_code', 20)->unique();
            $table->string('location_type', 20);
            $table->foreignId('room_id')
                ->nullable()
                ->constrained('rooms')
                ->restrictOnDelete();
            $table->string('common_location', 150)->nullable();
            $table->string('category', 30);
            $table->text('description');
            $table->string('priority', 10)->default(MaintenancePriority::NORMAL->value);
            $table->string('status', 20)->default(MaintenanceRequestStatus::PENDING->value);
            $table->boolean('room_out_of_service')->default(false);
            $table->foreignId('assigned_staff_id')
                ->nullable()
                ->constrained('staff_profiles')
                ->restrictOnDelete();
            $table->foreignId('assigned_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->foreignId('reported_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('reported_at')->useCurrent()->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->text('resolution_notes')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->text('verification_notes')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'priority']);
            $table->index(['assigned_staff_id', 'status']);
            $table->index(['room_id', 'status']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE maintenance_requests ADD CONSTRAINT chk_mnt_location_type CHECK (location_type IN ('guest_room', 'common_area'))");
            DB::statement("ALTER TABLE maintenance_requests ADD CONSTRAINT chk_mnt_location_match CHECK ((location_type = 'guest_room' AND room_id IS NOT NULL AND common_location IS NULL) OR (location_type = 'common_area' AND room_id IS NULL AND common_location IS NOT NULL))");
            DB::statement("ALTER TABLE maintenance_requests ADD CONSTRAINT chk_mnt_category CHECK (category IN ('electrical', 'plumbing', 'air_conditioning', 'furniture', 'general', 'other'))");
            DB::statement("ALTER TABLE maintenance_requests ADD CONSTRAINT chk_mnt_priority CHECK (priority IN ('low', 'normal', 'high', 'urgent'))");
            DB::statement("ALTER TABLE maintenance_requests ADD CONSTRAINT chk_mnt_status CHECK (status IN ('pending', 'in_progress', 'awaiting_verification', 'completed', 'cancelled'))");
            DB::statement('ALTER TABLE maintenance_requests ADD CONSTRAINT chk_mnt_completed_order CHECK (completed_at IS NULL OR started_at IS NULL OR completed_at >= started_at)');
            DB::statement('ALTER TABLE maintenance_requests ADD CONSTRAINT chk_mnt_verified_order CHECK (verified_at IS NULL OR completed_at IS NULL OR verified_at >= completed_at)');
            DB::statement("ALTER TABLE maintenance_requests ADD CONSTRAINT chk_mnt_resolution_req CHECK (status NOT IN ('awaiting_verification', 'completed') OR resolution_notes IS NOT NULL)");
            DB::statement("ALTER TABLE maintenance_requests ADD CONSTRAINT chk_mnt_completed_verified CHECK (status <> 'completed' OR (completed_at IS NOT NULL AND verified_at IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_requests');
    }
};
