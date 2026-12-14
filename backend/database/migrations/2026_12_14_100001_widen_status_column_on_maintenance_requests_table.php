<?php

use App\Enums\MaintenanceRequestStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('maintenance_requests', function (Blueprint $table) {
                $table->string('status', 30)
                    ->default(MaintenanceRequestStatus::PENDING->value)
                    ->change();
            });
        }
    }

    /**
     * Intentionally forward-only: narrowing maintenance_requests.status back to VARCHAR(20)
     * would truncate valid 'awaiting_verification' (21-character) status values.
     */
    public function down(): void
    {
        // No-op by design to prevent data truncation.
    }
};
