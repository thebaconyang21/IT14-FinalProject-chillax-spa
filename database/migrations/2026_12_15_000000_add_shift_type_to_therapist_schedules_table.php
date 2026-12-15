<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('therapist_schedules', function (Blueprint $table): void {
            $table->string('shift_type', 20)->nullable()->after('schedule_date');
            $table->index(['schedule_date', 'shift_type']);
        });
    }

    public function down(): void
    {
        Schema::table('therapist_schedules', function (Blueprint $table): void {
            $table->dropIndex(['schedule_date', 'shift_type']);
            $table->dropColumn('shift_type');
        });
    }
};
