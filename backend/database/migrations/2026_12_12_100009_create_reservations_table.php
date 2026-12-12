<?php

use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $nightsExpression = DB::getDriverName() === 'sqlite'
            ? 'CAST(julianday(check_out_date) - julianday(check_in_date) AS INTEGER)'
            : 'DATEDIFF(check_out_date, check_in_date)';

        Schema::create('reservations', function (Blueprint $table) use ($nightsExpression) {
            $table->id();
            $table->string('reservation_code', 20)->unique();
            $table->foreignId('primary_guest_id')
                ->constrained('guests')
                ->restrictOnDelete();
            $table->date('check_in_date');
            $table->date('check_out_date');
            $table->unsignedSmallInteger('nights')->storedAs($nightsExpression);
            $table->unsignedTinyInteger('guests_count')->default(1);
            $table->string('status', 20)->default(ReservationStatus::CONFIRMED->value);
            $table->string('payment_status', 20)
                ->default(PaymentStatus::UNPAID->value)
                ->index();
            $table->string('preferred_payment_method', 20)->nullable();
            $table->decimal('total_amount', 12, 2)->default(0.00);
            $table->text('special_requests')->nullable();
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('cancellation_reason', 255)->nullable();
            $table->timestamps();

            $table->index('primary_guest_id');
            $table->index(['check_in_date', 'check_out_date']);
            $table->index(['status', 'check_in_date']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE reservations ADD CONSTRAINT chk_reservations_dates CHECK (check_out_date > check_in_date)');
            DB::statement('ALTER TABLE reservations ADD CONSTRAINT chk_reservations_guests_count CHECK (guests_count >= 1)');
            DB::statement('ALTER TABLE reservations ADD CONSTRAINT chk_reservations_total_amount CHECK (total_amount >= 0)');
            DB::statement("ALTER TABLE reservations ADD CONSTRAINT chk_reservations_status CHECK (status IN ('pending', 'confirmed', 'checked_in', 'checked_out', 'cancelled', 'no_show'))");
            DB::statement("ALTER TABLE reservations ADD CONSTRAINT chk_reservations_payment_status CHECK (payment_status IN ('unpaid', 'partial', 'paid', 'refunded'))");
            DB::statement("ALTER TABLE reservations ADD CONSTRAINT chk_reservations_pref_pay_method CHECK (preferred_payment_method IS NULL OR preferred_payment_method IN ('cash', 'card', 'online'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
