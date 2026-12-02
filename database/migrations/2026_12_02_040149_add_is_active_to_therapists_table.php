<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Already added by 2026_11_30_122543_add_active_statuses_and_soft_deletes_to_resource_records.
        // Guarded so this is safe on databases that never had the 11/30 column.
        if (! Schema::hasColumn('therapists', 'is_active')) {
            Schema::table('therapists', function (Blueprint $table): void {
                $table->boolean('is_active')->default(true);
            });
        }
    }

    public function down(): void
    {
        // Intentionally empty: the 11/30 migration owns this column and drops it
        // in its own down(). Dropping it here too would fail on rollback.
    }
};
