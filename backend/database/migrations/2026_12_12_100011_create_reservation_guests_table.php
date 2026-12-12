<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservation_guests', function (Blueprint $table) {
            $table->foreignId('reservation_id')
                ->constrained('reservations')
                ->cascadeOnDelete();
            $table->foreignId('guest_id')
                ->constrained('guests')
                ->restrictOnDelete();
            $table->foreignId('reservation_room_id')
                ->nullable()
                ->constrained('reservation_rooms')
                ->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->primary(['reservation_id', 'guest_id']);
            $table->index('guest_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_guests');
    }
};
