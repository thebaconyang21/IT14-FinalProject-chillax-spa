<?php

namespace Database\Seeders;

use App\Models\Therapist;
use App\Models\TherapistSchedule;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class TherapistScheduleSeeder extends Seeder
{
    private const DAYS_TO_SEED = 14;

    /**
     * @var array<int, array{start_time: string, end_time: string}>
     */
    private const SHIFTS = [
        ['start_time' => '11:00:00', 'end_time' => '19:00:00'],
        ['start_time' => '15:00:00', 'end_time' => '23:00:00'],
    ];

    /**
     * Seed 14 days of staggered schedules (one day off per week, alternating 8-hour shifts).
     */
    public function run(): void
    {
        $configuredTimezone = config('app.timezone');
        $timezone = is_string($configuredTimezone) && $configuredTimezone !== '' && $configuredTimezone !== 'UTC'
            ? $configuredTimezone
            : 'Asia/Manila';
        $firstScheduleDate = Carbon::today($timezone);
        $epochDate = Carbon::create(2026, 1, 1, 0, 0, 0, $timezone);
        $therapists = Therapist::query()->orderBy('id')->get()->values();

        if ($therapists->isEmpty()) {
            return;
        }

        for ($day = 0; $day < self::DAYS_TO_SEED; $day++) {
            $date = $firstScheduleDate->copy()->addDays($day);
            $scheduleDate = $date->toDateString();
            $dayOfWeek = $date->dayOfWeek;
            $daysSinceEpoch = (int) $epochDate->diffInDays($date, true);

            $workingTherapists = $therapists
                ->filter(fn (Therapist $therapist, int $index): bool => ($index % 7) !== $dayOfWeek)
                ->values();

            foreach ($workingTherapists as $workingPosition => $therapist) {
                $shift = self::SHIFTS[($workingPosition + $daysSinceEpoch) % count(self::SHIFTS)];

                $schedule = TherapistSchedule::withTrashed()->updateOrCreate(
                    [
                        'therapist_id' => $therapist->id,
                        'schedule_date' => $scheduleDate,
                        'start_time' => $shift['start_time'],
                    ],
                    [
                        'end_time' => $shift['end_time'],
                    ],
                );

                if ($schedule->trashed()) {
                    $schedule->restore();
                }
            }
        }
    }
}
