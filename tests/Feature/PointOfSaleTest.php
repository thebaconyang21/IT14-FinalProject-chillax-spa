<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PointOfSaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_pos_route_renders_service_picker_and_payment_summary(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create([
            'customer_name' => 'Maria Santos',
            'contact_number' => '09171234567',
        ]);
        Service::create([
            'service_name' => 'Swedish Massage',
            'duration' => 60,
            'happy_hour_price' => 300,
            'regular_price' => 350,
        ]);
        Addon::create([
            'addon_name' => 'Ventosa',
            'price' => 100,
        ]);
        Therapist::create(['therapist_name' => 'Therapist A']);

        $response = $this->actingAs($cashier)->get('/pos');

        $response->assertOk()
            ->assertViewIs('pos')
            ->assertSee('Point of Sale')
            ->assertSee($customer->customer_name)
            ->assertSee($customer->contact_number)
            ->assertSee('Swedish Massage')
            ->assertSee('Ventosa')
            ->assertSee('Happy Hour: 11:00 AM–4:00 PM')
            ->assertSee('Order Summary')
            ->assertSee('E-cash')
            ->assertSee('Process Payment')
            ->assertSee('Print Receipt');
    }
}
