<?php

namespace Tests\Feature;

use App\Models\Therapist;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_route_renders_overview_appointments_availability_and_actions(): void
    {
        $cashier = User::factory()->create([
            'name' => 'Jane Dela Cruz',
            'role' => 'cashier',
        ]);
        $therapist = Therapist::create([
            'therapist_name' => 'Therapist A',
            'availability_status' => 'available',
        ]);

        $response = $this->actingAs($cashier)->get('/dashboard');

        $response->assertOk()
            ->assertViewIs('dashboard')
            ->assertSee('Welcome back, Jane Dela Cruz')
            ->assertSee("Today's Sales")
            ->assertSee("Today's Appointments")
            ->assertSee('Available Therapists')
            ->assertSee('1 of 1')
            ->assertSee('Pending Appointments')
            ->assertSee('Upcoming Appointments')
            ->assertSee('Therapist Availability')
            ->assertSee($therapist->therapist_name)
            ->assertSee('Weekly Sales')
            ->assertSee('Client Reception')
            ->assertSee('Open POS')
            ->assertSee('Add Customer');
    }
}
