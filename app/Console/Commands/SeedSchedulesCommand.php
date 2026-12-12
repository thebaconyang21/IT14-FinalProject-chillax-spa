<?php

namespace App\Console\Commands;

use Database\Seeders\TherapistScheduleSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('spa:seed-schedules')]
#[Description('Refresh therapist schedules for today and the next 13 days')]
class SeedSchedulesCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(TherapistScheduleSeeder $seeder): int
    {
        $seeder->setContainer($this->laravel);
        $seeder->setCommand($this);
        $seeder->run();

        $this->info('Therapist schedules refreshed for the next 14 days.');

        return self::SUCCESS;
    }
}
