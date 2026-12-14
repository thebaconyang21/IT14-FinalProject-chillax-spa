<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->timestamp('actual_ended_at')->nullable();
            $table->string('early_end_reason')->nullable();
            $table->enum('appointment_status', [
                'pending',
                'confirmed',
                'arrived',
                'in_service',
                'service_finished',
                'completed',
                'cancelled',
            ])->default('pending')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('appointments')
            ->where('appointment_status', 'service_finished')
            ->update(['appointment_status' => 'in_service']);

        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropColumn(['actual_ended_at', 'early_end_reason']);
            $table->enum('appointment_status', [
                'pending',
                'confirmed',
                'arrived',
                'in_service',
                'completed',
                'cancelled',
            ])->default('pending')->change();
        });
    }
};
