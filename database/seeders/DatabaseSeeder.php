<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the initial application accounts and the production spa menu.
     */
    public function run(): void
    {
        $this->call([
            InitialAccountsSeeder::class,
            SpaMenuSeeder::class,
        ]);
    }
}
