<?php

use App\Enums\RoomTypeStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->text('description')->nullable();
            $table->decimal('base_price', 10, 2);
            $table->unsignedTinyInteger('max_occupancy')->default(2);
            $table->string('bed_type', 50);
            $table->string('status', 20)
                ->default(RoomTypeStatus::ACTIVE->value)
                ->index();
            $table->timestamps();
            $table->softDeletes();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE room_types ADD CONSTRAINT chk_room_types_base_price CHECK (base_price >= 0)');
            DB::statement('ALTER TABLE room_types ADD CONSTRAINT chk_room_types_max_occupancy CHECK (max_occupancy >= 1)');
            DB::statement("ALTER TABLE room_types ADD CONSTRAINT chk_room_types_status CHECK (status IN ('active', 'inactive'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('room_types');
    }
};
