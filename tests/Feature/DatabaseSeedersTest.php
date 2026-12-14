<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use RuntimeException;
use Tests\TestCase;

class DatabaseSeedersTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_seeder_creates_configured_accounts_without_demo_records(): void
    {
        Config::set('seeding.initial_accounts', [
            'admin' => [
                'name' => 'Production Admin',
                'username' => 'production-admin',
                'email' => 'admin@example.test',
                'password' => 'secure-admin-password',
            ],
            'cashier' => [
                'name' => 'Production Cashier',
                'username' => 'production-cashier',
                'email' => 'cashier@example.test',
                'password' => 'secure-cashier-password',
            ],
        ]);

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('users', [
            'email' => 'admin@example.test',
            'username' => 'production-admin',
            'role' => 'admin',
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'cashier@example.test',
            'username' => 'production-cashier',
            'role' => 'cashier',
        ]);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('services', 4);
        $this->assertDatabaseCount('addons', 4);
        $this->assertDatabaseCount('therapists', 8);
        $this->assertDatabaseCount('therapist_schedules', 96);
        $this->assertDatabaseCount('customers', 5);
        $this->assertDatabaseHas('customers', [
            'customer_name' => 'Maria Santos',
            'contact_number' => '09171234567',
        ]);
    }

    public function test_default_seeder_skips_demo_therapists_and_schedules_in_production(): void
    {
        Config::set('seeding.initial_accounts', [
            'admin' => [
                'name' => 'Production Admin',
                'username' => 'production-admin',
                'email' => 'admin@example.test',
                'password' => 'secure-admin-password',
            ],
            'cashier' => [
                'name' => 'Production Cashier',
                'username' => 'production-cashier',
                'email' => 'cashier@example.test',
                'password' => 'secure-cashier-password',
            ],
        ]);

        $originalEnvironment = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->artisan('db:seed', [
                '--class' => DatabaseSeeder::class,
                '--force' => true,
            ])->assertSuccessful();
        } finally {
            $this->app['env'] = $originalEnvironment;
        }

        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('services', 4);
        $this->assertDatabaseCount('addons', 4);
        $this->assertDatabaseCount('therapists', 0);
        $this->assertDatabaseCount('therapist_schedules', 0);
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_default_seeder_rejects_missing_account_credentials(): void
    {
        Config::set('seeding.initial_accounts', [
            'admin' => [
                'name' => 'Production Admin',
                'username' => 'production-admin',
                'email' => 'admin@example.test',
                'password' => '',
            ],
            'cashier' => [
                'name' => 'Production Cashier',
                'username' => 'production-cashier',
                'email' => 'cashier@example.test',
                'password' => 'secure-cashier-password',
            ],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Set the initial admin account password in the environment.');
        $this->seed(DatabaseSeeder::class);
    }

    public function test_default_seeder_rejects_weak_account_passwords(): void
    {
        Config::set('seeding.initial_accounts', [
            'admin' => [
                'name' => 'Production Admin',
                'username' => 'production-admin',
                'email' => 'admin@example.test',
                'password' => 'short',
            ],
            'cashier' => [
                'name' => 'Production Cashier',
                'username' => 'production-cashier',
                'email' => 'cashier@example.test',
                'password' => 'secure-cashier-password',
            ],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The initial admin account password must contain at least 12 characters.');
        $this->seed(DatabaseSeeder::class);
    }

    public function test_demo_seeder_creates_demo_accounts_and_sample_records(): void
    {
        $this->seed(DemoSeeder::class);

        $this->assertDatabaseHas('users', [
            'email' => 'admin@chillaxspa.test',
            'username' => 'admin',
            'role' => 'admin',
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'cashier@chillaxspa.test',
            'username' => 'cashier',
            'role' => 'cashier',
        ]);
        $this->assertDatabaseHas('services', [
            'service_name' => 'Swedish Massage',
            'duration' => 60,
            'happy_hour_price' => 300,
            'regular_price' => 350,
        ]);
        $this->assertDatabaseHas('services', [
            'service_name' => 'Therapeutic Massage',
            'duration' => 90,
            'happy_hour_price' => null,
            'regular_price' => 500,
        ]);
        $this->assertDatabaseHas('services', [
            'service_name' => 'Foot Massage',
            'duration' => 60,
            'happy_hour_price' => null,
            'regular_price' => 400,
        ]);
        $this->assertDatabaseHas('services', [
            'service_name' => 'Combo (Swedish Massage + 1 Add-on)',
            'is_combo' => true,
            'duration' => 60,
            'happy_hour_price' => 400,
            'regular_price' => null,
        ]);
        $this->assertDatabaseHas('addons', ['addon_name' => 'Ventosa', 'price' => 150]);
        $this->assertDatabaseHas('addons', ['addon_name' => 'Hot Stone', 'price' => 150]);
        $this->assertDatabaseHas('addons', ['addon_name' => 'Ear Candle', 'price' => 150]);
        $this->assertDatabaseHas('addons', ['addon_name' => '30 Minutes Massage', 'price' => 200]);
        $this->assertDatabaseHas('customers', ['customer_name' => 'Maria Santos']);
        $this->assertSame(2, User::query()->count());
    }
}
