<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('therapist_schedule_requests', function (Blueprint $table): void {
            $table->time('requested_start_time')->nullable()->after('requested_shift');
            $table->time('requested_end_time')->nullable()->after('requested_start_time');
        });
    }

    public function down(): void
    {
        Schema::table('therapist_schedule_requests', function (Blueprint $table): void {
            $table->dropColumn(['requested_start_time', 'requested_end_time']);
        });
    }
};
