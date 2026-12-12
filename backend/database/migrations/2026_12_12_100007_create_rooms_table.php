<?php

use App\Enums\RoomStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_type_id')
                ->constrained('room_types')
                ->restrictOnDelete();
            $table->string('room_number', 10)->unique();
            $table->smallInteger('floor')->index();
            $table->string('status', 20)
                ->default(RoomStatus::AVAILABLE->value)
                ->index();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['room_type_id', 'status']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE rooms ADD CONSTRAINT chk_rooms_status CHECK (status IN ('available', 'occupied', 'cleaning', 'maintenance', 'inactive'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rooms');
    }
};
