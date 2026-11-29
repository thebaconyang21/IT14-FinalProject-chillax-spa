<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Appointment;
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

    public function test_pos_preselects_appointment_addons(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Appointment Customer']);
        $service = Service::create([
            'service_name' => 'Swedish Massage',
            'duration' => 60,
            'regular_price' => 350,
        ]);
        $therapist = Therapist::create(['therapist_name' => 'Therapist A']);
        $addon = Addon::create(['addon_name' => 'Ventosa', 'price' => 100]);
        $appointment = Appointment::create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'service_id' => $service->id,
            'user_id' => $cashier->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '12:00:00',
            'appointment_type' => 'walk_in',
            'reserved_price' => 350,
            'appointment_status' => 'in_service',
        ]);
        $appointment->addons()->attach($addon);

        $this->actingAs($cashier)->get(route('pos', ['appointment' => $appointment->id]))
            ->assertOk()
            ->assertSee('name="lines[0][addons][]" value="'.$addon->id.'"', false)
            ->assertSee('checked', false);
    }
}
