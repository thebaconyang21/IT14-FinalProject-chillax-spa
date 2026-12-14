<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\DetailAddon;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\User;
use Database\Seeders\SpaMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SpaMenuSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_running_the_menu_seeder_twice_keeps_the_four_services_and_addons_with_shop_prices(): void
    {
        $this->seed(SpaMenuSeeder::class);
        $this->seed(SpaMenuSeeder::class);

        $this->assertDatabaseCount('services', 4);
        $this->assertDatabaseCount('addons', 4);
        $this->assertDatabaseHas('services', [
            'service_name' => 'Swedish Massage',
            'duration' => 60,
            'happy_hour_price' => 300,
            'regular_price' => 350,
        ]);
        $this->assertDatabaseHas('services', [
            'service_name' => 'Combo (Swedish Massage + 1 Add-on)',
            'is_combo' => true,
            'duration' => 60,
            'happy_hour_price' => 400,
            'regular_price' => null,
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
        $this->assertDatabaseHas('addons', ['addon_name' => 'Ventosa', 'price' => 150]);
        $this->assertDatabaseHas('addons', ['addon_name' => 'Hot Stone', 'price' => 150]);
        $this->assertDatabaseHas('addons', ['addon_name' => 'Ear Candle', 'price' => 150]);
        $this->assertDatabaseHas('addons', ['addon_name' => '30 Minutes Massage', 'price' => 200]);
    }

    public function test_running_the_menu_seeder_restores_listed_soft_deleted_services_and_addons(): void
    {
        $this->seed(SpaMenuSeeder::class);
        $service = Service::query()->where('service_name', 'Swedish Massage')->firstOrFail();
        $addon = Addon::query()->where('addon_name', 'Ventosa')->firstOrFail();
        $service->delete();
        $addon->delete();

        $this->seed(SpaMenuSeeder::class);

        $this->assertNull($service->fresh()->deleted_at);
        $this->assertTrue($service->fresh()->is_active);
        $this->assertNull($addon->fresh()->deleted_at);
        $this->assertTrue($addon->fresh()->is_active);
    }

    public function test_extra_records_are_preserved_and_referenced_records_are_deactivated(): void
    {
        $this->seed(SpaMenuSeeder::class);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Menu Seeder Customer']);
        $therapist = Therapist::create(['therapist_name' => 'Menu Seeder Therapist']);
        $appointmentService = Service::create([
            'service_name' => 'Legacy Appointment Service',
            'duration' => 60,
            'regular_price' => 500,
        ]);
        $transactionService = Service::create([
            'service_name' => 'Legacy Transaction Service',
            'duration' => 60,
            'regular_price' => 500,
        ]);
        $unusedService = Service::create([
            'service_name' => 'Unused Legacy Service',
            'duration' => 60,
            'regular_price' => 500,
        ]);
        $appointmentAddon = Addon::create(['addon_name' => 'Legacy Appointment Add-on', 'price' => 100]);
        $transactionAddon = Addon::create(['addon_name' => 'Legacy Transaction Add-on', 'price' => 100]);
        $unusedAddon = Addon::create(['addon_name' => 'Unused Legacy Add-on', 'price' => 100]);

        Appointment::create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'service_id' => $appointmentService->id,
            'user_id' => $cashier->id,
            'appointment_date' => '2026-12-12',
            'appointment_time' => '14:00:00',
            'reserved_price' => 500,
        ])->addons()->attach($appointmentAddon);

        $transaction = Transaction::create([
            'customer_id' => $customer->id,
            'user_id' => $cashier->id,
            'transaction_date' => '2026-12-12 14:00:00',
            'total_amount' => 600,
            'amount_paid' => 600,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);
        $transactionDetail = TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'service_id' => $transactionService->id,
            'therapist_id' => $therapist->id,
            'service_price' => 500,
            'quantity' => 1,
            'subtotal' => 600,
        ]);
        DetailAddon::create([
            'transaction_detail_id' => $transactionDetail->id,
            'addon_id' => $transactionAddon->id,
            'addon_price' => 100,
        ]);

        $this->seed(SpaMenuSeeder::class);

        $this->assertDatabaseHas('services', ['id' => $appointmentService->id, 'is_active' => false]);
        $this->assertDatabaseHas('services', ['id' => $transactionService->id, 'is_active' => false]);
        $this->assertDatabaseHas('services', ['id' => $unusedService->id, 'is_active' => true]);
        $this->assertDatabaseHas('addons', ['id' => $appointmentAddon->id, 'is_active' => false]);
        $this->assertDatabaseHas('addons', ['id' => $transactionAddon->id, 'is_active' => false]);
        $this->assertDatabaseHas('addons', ['id' => $unusedAddon->id, 'is_active' => true]);
        $this->assertModelExists($appointmentService);
        $this->assertModelExists($appointmentAddon);
    }
}
