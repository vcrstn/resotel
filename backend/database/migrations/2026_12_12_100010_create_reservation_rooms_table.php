<?php

use App\Enums\ReservationRoomStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservation_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')
                ->constrained('reservations')
                ->cascadeOnDelete();
            $table->foreignId('room_type_id')
                ->constrained('room_types')
                ->restrictOnDelete();
            $table->foreignId('room_id')
                ->nullable()
                ->constrained('rooms')
                ->restrictOnDelete();
            $table->decimal('rate_per_night', 10, 2);
            $table->decimal('subtotal', 12, 2);
            $table->string('status', 20)->default(ReservationRoomStatus::RESERVED->value);
            $table->timestamp('checked_in_at')->nullable();
            $table->foreignId('checked_in_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('checked_out_at')->nullable();
            $table->foreignId('checked_out_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->unsignedBigInteger('occupied_room_id')
                ->nullable()
                ->storedAs("CASE WHEN status = 'checked_in' THEN room_id ELSE NULL END")
                ->unique();
            $table->timestamps();

            $table->index('reservation_id');
            $table->index(['room_type_id', 'status']);
            $table->index('room_id');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE reservation_rooms ADD CONSTRAINT chk_res_rooms_rate CHECK (rate_per_night >= 0)');
            DB::statement('ALTER TABLE reservation_rooms ADD CONSTRAINT chk_res_rooms_subtotal CHECK (subtotal >= 0)');
            DB::statement("ALTER TABLE reservation_rooms ADD CONSTRAINT chk_res_rooms_status CHECK (status IN ('reserved', 'checked_in', 'checked_out', 'cancelled'))");
            DB::statement("ALTER TABLE reservation_rooms ADD CONSTRAINT chk_res_rooms_checked_in_room CHECK (status <> 'checked_in' OR room_id IS NOT NULL)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_rooms');
    }
};
