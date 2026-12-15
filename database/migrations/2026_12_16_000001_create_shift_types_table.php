<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('label');
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedTinyInteger('therapist_limit')->default(4);
            $table->timestamps();
        });

        $now = now();

        DB::table('shift_types')->insert([
            [
                'code' => 'afternoon',
                'label' => 'Afternoon shift',
                'start_time' => '11:00:00',
                'end_time' => '16:00:00',
                'therapist_limit' => 4,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'evening',
                'label' => 'Evening shift',
                'start_time' => '16:00:00',
                'end_time' => '23:00:00',
                'therapist_limit' => 4,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        Schema::table('therapist_schedules', function (Blueprint $table): void {
            $table->foreign('shift_type', 'therapist_schedules_shift_type_foreign')
                ->references('code')
                ->on('shift_types')
                ->nullOnDelete();
        });

        Schema::table('therapist_schedule_requests', function (Blueprint $table): void {
            $table->foreign('requested_shift', 'therapist_schedule_requests_requested_shift_foreign')
                ->references('code')
                ->on('shift_types')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('therapist_schedule_requests', function (Blueprint $table): void {
            $table->dropForeign(['requested_shift']);
        });

        Schema::table('therapist_schedules', function (Blueprint $table): void {
            $table->dropForeign(['shift_type']);
        });

        Schema::dropIfExists('shift_types');
    }
};
