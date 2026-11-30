<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed only the initial application accounts; use DemoSeeder for sample data.
     */
    public function run(): void
    {
        $this->call(InitialAccountsSeeder::class);
    }
}
