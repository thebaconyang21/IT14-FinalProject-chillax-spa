<?php

namespace Database\Seeders;

use App\Models\ShiftType;
use Illuminate\Database\Seeder;

class ShiftTypeSeeder extends Seeder
{
    /**
     * Seed the standard afternoon and evening shifts.
     */
    public function run(): void
    {
        foreach ([
            [
                'code' => 'afternoon',
                'label' => 'Afternoon shift',
                'start_time' => '11:00:00',
                'end_time' => '16:00:00',
                'therapist_limit' => 4,
            ],
            [
                'code' => 'evening',
                'label' => 'Evening shift',
                'start_time' => '16:00:00',
                'end_time' => '23:00:00',
                'therapist_limit' => 4,
            ],
        ] as $shift) {
            ShiftType::query()->updateOrCreate(
                ['code' => $shift['code']],
                $shift,
            );
        }
    }
}
