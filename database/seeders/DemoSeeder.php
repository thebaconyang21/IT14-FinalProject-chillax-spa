<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed local demo accounts and sample operational records.
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'admin@chillaxspa.test'],
            [
                'name' => 'Spa Administrator',
                'username' => 'admin',
                'password' => 'admin123',
                'role' => 'admin',
                'is_active' => true,
            ],
        );

        User::updateOrCreate(
            ['email' => 'cashier@chillaxspa.test'],
            [
                'name' => 'Jane Dela Cruz',
                'username' => 'cashier',
                'password' => 'cashier123',
                'role' => 'cashier',
                'is_active' => true,
            ],
        );

        $this->call([
            SpaMenuSeeder::class,
            TherapistSeeder::class,
            TherapistAccountSeeder::class,
            TherapistScheduleSeeder::class,
            CustomerSeeder::class,
        ]);
    }
}
