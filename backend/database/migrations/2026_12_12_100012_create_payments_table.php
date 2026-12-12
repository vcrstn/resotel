<?php

use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentTransactionType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('payment_code', 20)->unique();
            $table->foreignId('reservation_id')
                ->constrained('reservations')
                ->restrictOnDelete();
            $table->foreignId('guest_id')
                ->nullable()
                ->constrained('guests')
                ->restrictOnDelete();
            $table->string('transaction_type', 20)->default(PaymentTransactionType::PAYMENT->value);
            $table->string('method', 20);
            $table->decimal('amount', 12, 2);
            $table->string('status', 20)->default(PaymentRecordStatus::COMPLETED->value);
            $table->string('reference_number', 100)->nullable()->index();
            $table->timestamp('paid_at')->index();
            $table->text('notes')->nullable();
            $table->foreignId('received_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['reservation_id', 'status']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE payments ADD CONSTRAINT chk_payments_transaction_type CHECK (transaction_type IN ('payment', 'refund'))");
            DB::statement("ALTER TABLE payments ADD CONSTRAINT chk_payments_method CHECK (method IN ('cash', 'card', 'online'))");
            DB::statement('ALTER TABLE payments ADD CONSTRAINT chk_payments_amount CHECK (amount > 0)');
            DB::statement("ALTER TABLE payments ADD CONSTRAINT chk_payments_status CHECK (status IN ('pending', 'completed', 'voided'))");
            DB::statement("ALTER TABLE payments ADD CONSTRAINT chk_payments_reference_number CHECK (method = 'cash' OR reference_number IS NOT NULL)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
