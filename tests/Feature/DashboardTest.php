<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\TherapistSchedule;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_route_renders_overview_appointments_availability_and_actions(): void
    {
        $this->travelTo('2026-11-30 12:00:00');
        $therapist = Therapist::create([
            'therapist_name' => 'Dashboard Therapist',
            'availability_status' => 'available',
        ]);
        TherapistSchedule::create([
            'therapist_id' => $therapist->id,
            'schedule_date' => '2026-11-30',
            'start_time' => '10:00:00',
            'end_time' => '23:00:00',
        ]);
        $response = $this->actingAs(User::factory()->create(['name' => 'Cashier', 'role' => 'cashier']))->get('/dashboard');

        $response->assertOk()
            ->assertViewIs('dashboard')
            ->assertSee('Welcome back, Cashier')
            ->assertSee("Today's Sales")
            ->assertSee("Today's Appointments")
            ->assertSee('Appointments by Status')
            ->assertSee('Available Therapists')
            ->assertSee('1 of 1')
            ->assertSee('Pending Appointments')
            ->assertSee('Upcoming Appointments')
            ->assertSee('Weekly Sales')
            ->assertSee('Client Reception')
            ->assertSee('Open POS')
            ->assertSee('Add Customer');
    }

    public function test_dashboard_availability_count_excludes_inactive_therapists(): void
    {
        $this->travelTo('2026-11-30 12:00:00');

        $activeTherapist = Therapist::create([
            'therapist_name' => 'Active Therapist',
            'availability_status' => 'available',
        ]);
        $inactiveTherapist = Therapist::create([
            'therapist_name' => 'Inactive Therapist',
            'availability_status' => 'available',
            'is_active' => false,
        ]);
        $unscheduledTherapist = Therapist::create([
            'therapist_name' => 'Unscheduled Therapist',
            'availability_status' => 'available',
        ]);
        foreach ([$activeTherapist, $inactiveTherapist] as $therapist) {
            TherapistSchedule::create([
                'therapist_id' => $therapist->id,
                'schedule_date' => '2026-11-30',
                'start_time' => '10:00:00',
                'end_time' => '23:00:00',
            ]);
        }

        $response = $this->actingAs(User::factory()->create(['role' => 'cashier']))->get('/dashboard');

        $response->assertOk();
        $this->assertSame(1, $response->viewData('availableTherapists'));
        $this->assertSame(2, $response->viewData('therapistCount'));
        $unscheduledDashboardTherapist = $response->viewData('therapists')->firstWhere('id', $unscheduledTherapist->id);
        $this->assertSame('off_duty', $unscheduledDashboardTherapist->dashboard_availability_status);
    }

    public function test_dashboard_summarizes_paid_sales_and_each_appointment_status_for_today(): void
    {
        $this->travelTo('2026-11-30 12:00:00');

        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Dashboard Customer']);
        $service = Service::create([
            'service_name' => 'Dashboard Massage',
            'duration' => 60,
            'regular_price' => 500,
        ]);
        $therapist = Therapist::create([
            'therapist_name' => 'Dashboard Therapist',
            'availability_status' => 'available',
        ]);
        foreach (['pending', 'confirmed', 'arrived', 'in_service', 'service_finished', 'completed', 'cancelled'] as $status) {
            Appointment::create([
                'customer_id' => $customer->id,
                'therapist_id' => $therapist->id,
                'service_id' => $service->id,
                'user_id' => $cashier->id,
                'appointment_date' => '2026-11-30',
                'appointment_time' => '13:00:00',
                'reserved_price' => 500,
                'appointment_status' => $status,
            ]);
        }
        Transaction::create([
            'customer_id' => $customer->id,
            'user_id' => $cashier->id,
            'transaction_date' => '2026-11-30 04:00:00',
            'total_amount' => 120,
            'amount_paid' => 120,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);
        Transaction::create([
            'customer_id' => $customer->id,
            'user_id' => $cashier->id,
            'transaction_date' => '2026-11-30 05:00:00',
            'total_amount' => 900,
            'amount_paid' => 900,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'unpaid',
        ]);
        Transaction::create([
            'customer_id' => $customer->id,
            'user_id' => $cashier->id,
            'transaction_date' => '2026-11-29 04:00:00',
            'total_amount' => 80,
            'amount_paid' => 80,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        $response = $this->actingAs($cashier)->get('/dashboard');

        $response->assertOk();
        $this->assertSame(120.0, $response->viewData('todaySales'));
        $this->assertSame(1, $response->viewData('paidTransactionsToday'));
        $this->assertSame(6, $response->viewData('todayAppointments'));
        $this->assertSame(1, $response->viewData('completedAppointments'));
        $this->assertSame(2, $response->viewData('pendingAppointments'));
        $this->assertSame([
            'pending' => 1,
            'confirmed' => 1,
            'arrived' => 1,
            'in_service' => 1,
            'service_finished' => 1,
            'completed' => 1,
            'cancelled' => 1,
        ], $response->viewData('appointmentStatusCounts'));
    }
}
