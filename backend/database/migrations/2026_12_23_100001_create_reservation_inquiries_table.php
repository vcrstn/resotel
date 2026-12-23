<?php

use App\Enums\InquiryStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservation_inquiries', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 32)->unique();
            $table->string('full_name', 120);
            $table->string('email', 160)->index();
            $table->string('contact_number', 40)->nullable();
            $table->string('preferred_room_type', 100)->index();
            $table->date('check_in_date');
            $table->date('check_out_date');
            $table->unsignedTinyInteger('guests_count');
            $table->string('guests_label', 30)->nullable();
            $table->text('special_requests')->nullable();
            $table->string('status', 32)->default(InquiryStatus::NEW->value)->index();
            $table->text('internal_notes')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->string('source', 40)->default('landing_page');
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_inquiries');
    }
};
