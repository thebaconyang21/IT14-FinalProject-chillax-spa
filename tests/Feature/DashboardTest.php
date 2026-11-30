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
        $response = $this->actingAs((new User)->forceFill([
            'name' => 'Cashier',
            'username' => 'cashier',
            'role' => 'cashier',
            'is_active' => true,
        ]))->get('/dashboard');

        $response->assertOk()
            ->assertViewIs('dashboard')
            ->assertSee('Welcome back, Cashier')
            ->assertSee("Today's Sales")
            ->assertSee("Today's Appointments")
            ->assertSee('Available Therapists')
            ->assertSee('Pending Appointments')
            ->assertSee('Upcoming Appointments')
            ->assertSee('Weekly Sales')
            ->assertSee('New Appointment')
            ->assertSee('Open POS')
            ->assertSee('Add Customer');
    }

    public function test_dashboard_availability_count_excludes_inactive_therapists(): void
    {
        Therapist::create([
            'therapist_name' => 'Active Therapist',
            'availability_status' => 'available',
        ]);
        Therapist::create([
            'therapist_name' => 'Inactive Therapist',
            'availability_status' => 'available',
            'is_active' => false,
        ]);

        $response = $this->actingAs(User::factory()->create(['role' => 'cashier']))->get('/dashboard');

        $response->assertOk();
        $this->assertSame(1, $response->viewData('availableTherapists'));
    }
}
