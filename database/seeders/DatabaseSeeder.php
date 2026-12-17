<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the initial application accounts, spa menu, and local/testing demo data.
     */
    public function run(): void
    {
        $this->call([
            InitialAccountsSeeder::class,
            SpaMenuSeeder::class,
            ShiftTypeSeeder::class,
        ]);

        if (app()->environment(['local', 'testing'])) {
            $this->call([
                TherapistSeeder::class,
                TherapistAccountSeeder::class,
                TherapistScheduleSeeder::class,
                CustomerSeeder::class,
            ]);
        }
    }
}
