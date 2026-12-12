<?php

use App\Enums\EmploymentStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->nullable()
                ->unique()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('employee_number', 30)->unique();
            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100);
            $table->string('department', 30)->index();
            $table->string('position', 100)->nullable();
            $table->string('contact_number', 30)->nullable();
            $table->string('employment_status', 20)
                ->default(EmploymentStatus::ACTIVE->value)
                ->index();
            $table->date('hire_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['last_name', 'first_name']);
            $table->index(['department', 'employment_status']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE staff_profiles ADD CONSTRAINT chk_staff_profiles_department CHECK (department IN ('administration', 'management', 'front_office', 'housekeeping', 'maintenance'))");
            DB::statement("ALTER TABLE staff_profiles ADD CONSTRAINT chk_staff_profiles_status CHECK (employment_status IN ('active', 'on_leave', 'inactive', 'terminated'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_profiles');
    }
};
