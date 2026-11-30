<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('appointments', 'appointment_type')) {
            Schema::table('appointments', function (Blueprint $table): void {
                $table->enum('appointment_type', ['advance', 'walk_in'])
                    ->default('advance');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('appointments', 'appointment_type')) {
            Schema::table('appointments', function (Blueprint $table): void {
                $table->dropColumn('appointment_type');
            });
        }
    }
};
