<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\TherapistSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TherapistScheduleCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_day_week_and_month_calendars_with_shift_publication_and_appointment_periods(): void
    {
        $this->travelTo(now('Asia/Manila')->setDate(2026, 12, 17)->setTime(9, 0));
        $admin = User::factory()->create(['role' => 'admin']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $therapist = Therapist::query()->create(['therapist_name' => 'Calendar Therapist']);
        $customer = Customer::query()->create(['customer_name' => 'Calendar Customer']);
        $service = Service::query()->create([
            'service_name' => 'Calendar Massage',
            'duration' => 90,
            'happy_hour_price' => 350,
            'regular_price' => 400,
        ]);
        TherapistSchedule::query()->create([
            'therapist_id' => $therapist->id,
            'schedule_date' => '2026-12-22',
            'shift_type' => 'afternoon',
            'start_time' => '11:00:00',
            'end_time' => '16:00:00',
            'published_at' => now(),
        ]);
        TherapistSchedule::query()->create([
            'therapist_id' => $therapist->id,
            'schedule_date' => '2026-12-23',
            'shift_type' => 'evening',
            'start_time' => '16:00:00',
            'end_time' => '23:00:00',
            'published_at' => null,
        ]);
        Appointment::query()->create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'service_id' => $service->id,
            'user_id' => $cashier->id,
            'appointment_date' => '2026-12-22',
            'appointment_time' => '11:30:00',
            'reserved_price' => 400,
            'appointment_status' => 'confirmed',
        ]);
        Appointment::query()->create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'service_id' => $service->id,
            'user_id' => $cashier->id,
            'appointment_date' => '2026-12-22',
            'appointment_time' => '14:00:00',
            'reserved_price' => 400,
            'appointment_status' => 'cancelled',
        ]);

        $this->actingAs($admin)->get(route('therapist-schedule-calendar', ['view' => 'day', 'date' => '2026-12-22']))
            ->assertOk()
            ->assertSee('Calendar Therapist')
            ->assertSee('Calendar Customer')
            ->assertSee('11:30 AM–1:00 PM')
            ->assertDontSee('2:00 PM');

        $this->get(route('therapist-schedule-calendar', ['view' => 'week', 'date' => '2026-12-22']))
            ->assertOk()
            ->assertSee('Mon 21')
            ->assertSee('Calendar Massage')
            ->assertSee('Draft');

        $this->get(route('therapist-schedule-calendar', ['view' => 'month', 'date' => '2026-12-22']))
            ->assertOk()
            ->assertSee('December 2026')
            ->assertSee('Calendar Massage')
            ->assertSee('Schedule Calendar');
    }

    public function test_only_admins_can_view_the_all_therapist_schedule_calendar(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $this->actingAs($cashier)->get(route('therapist-schedule-calendar'))->assertForbidden();

        $therapist = User::factory()->create(['role' => 'therapist']);
        $this->actingAs($therapist)->get(route('therapist-schedule-calendar'))->assertForbidden();
    }
}
