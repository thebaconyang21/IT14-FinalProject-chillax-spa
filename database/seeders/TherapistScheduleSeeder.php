<?php

namespace Database\Seeders;

use App\Models\Therapist;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class TherapistScheduleSeeder extends Seeder
{
    public function run(): void
    {
        $firstScheduleDate = Carbon::today();
        $startTime = Carbon::createFromFormat('H:i', (string) config('spa.operating_hours.start'))->format('H:i:s');
        $endTime = Carbon::createFromFormat('H:i', (string) config('spa.operating_hours.end'))->format('H:i:s');

        Therapist::query()->each(function (Therapist $therapist) use ($firstScheduleDate, $startTime, $endTime): void {
            for ($day = 0; $day < 14; $day++) {
                $therapist->schedules()->firstOrCreate(
                    ['schedule_date' => $firstScheduleDate->copy()->addDays($day)->toDateString()],
                    ['start_time' => $startTime, 'end_time' => $endTime],
                );
            }
        });
    }
}
