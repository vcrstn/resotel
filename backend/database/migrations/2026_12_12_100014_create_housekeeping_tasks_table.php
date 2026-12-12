<?php

use App\Enums\HousekeepingPriority;
use App\Enums\HousekeepingTaskStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('housekeeping_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('task_code', 20)->unique();
            $table->foreignId('room_id')
                ->constrained('rooms')
                ->restrictOnDelete();
            $table->string('task_type', 30);
            $table->string('priority', 10)->default(HousekeepingPriority::NORMAL->value);
            $table->string('status', 20)->default(HousekeepingTaskStatus::PENDING->value);
            $table->foreignId('assigned_staff_id')
                ->nullable()
                ->constrained('staff_profiles')
                ->restrictOnDelete();
            $table->foreignId('assigned_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('reservation_room_id')
                ->nullable()
                ->constrained('reservation_rooms')
                ->nullOnDelete();
            $table->foreignId('maintenance_request_id')
                ->nullable()
                ->constrained('maintenance_requests')
                ->nullOnDelete();
            $table->date('scheduled_for')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->text('completion_notes')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->text('verification_notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'priority']);
            $table->index(['assigned_staff_id', 'status']);
            $table->index(['room_id', 'status']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE housekeeping_tasks ADD CONSTRAINT chk_hk_task_type CHECK (task_type IN ('cleaning', 'room_preparation', 'inspection'))");
            DB::statement("ALTER TABLE housekeeping_tasks ADD CONSTRAINT chk_hk_priority CHECK (priority IN ('low', 'normal', 'high'))");
            DB::statement("ALTER TABLE housekeeping_tasks ADD CONSTRAINT chk_hk_status CHECK (status IN ('pending', 'in_progress', 'awaiting_inspection', 'completed', 'cancelled'))");
            DB::statement('ALTER TABLE housekeeping_tasks ADD CONSTRAINT chk_hk_completed_order CHECK (completed_at IS NULL OR started_at IS NULL OR completed_at >= started_at)');
            DB::statement('ALTER TABLE housekeeping_tasks ADD CONSTRAINT chk_hk_verified_order CHECK (verified_at IS NULL OR completed_at IS NULL OR verified_at >= completed_at)');
            DB::statement("ALTER TABLE housekeeping_tasks ADD CONSTRAINT chk_hk_completed_verified CHECK (status <> 'completed' OR (completed_at IS NOT NULL AND verified_at IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('housekeeping_tasks');
    }
};
