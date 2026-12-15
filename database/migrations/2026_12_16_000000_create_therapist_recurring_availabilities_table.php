<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('therapist_recurring_availabilities')) {
            Schema::create('therapist_recurring_availabilities', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
                $table->unsignedTinyInteger('day_of_week');
                $table->time('start_time');
                $table->time('end_time');
                $table->timestamps();
            });
        }

        if (! Schema::hasIndex('therapist_recurring_availabilities', 'therapist_rec_day_unique')) {
            Schema::table('therapist_recurring_availabilities', function (Blueprint $table): void {
                $table->unique(['therapist_id', 'day_of_week'], 'therapist_rec_day_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('therapist_recurring_availabilities');
    }
};
