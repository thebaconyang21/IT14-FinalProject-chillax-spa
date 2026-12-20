<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\TherapistSchedule;
use App\Models\TherapistScheduleRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TherapistRosterRotationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_generate_full_rotating_draft_rosters_without_changing_existing_records(): void
    {
        $this->travelTo('2026-12-17 08:00:00');
        $admin = User::factory()->create(['role' => 'admin']);
        $therapists = collect(range(1, 8))->map(fn (int $number) => Therapist::query()->create([
            'therapist_name' => 'Therapist '.$number,
        ]));
        $existingDraft = TherapistSchedule::query()->create([
            'therapist_id' => $therapists[0]->id,
            'schedule_date' => '2026-12-17',
            'shift_type' => 'afternoon',
            'start_time' => '11:00:00',
            'end_time' => '16:00:00',
            'published_at' => null,
        ]);

        $this->actingAs($admin)->post(route('therapist-schedules.rotation'), [
            'start_date' => '2026-12-17',
            'end_date' => '2026-12-18',
        ])->assertRedirect(route('therapists'))
            ->assertSessionHas('success', 'Generated 15 draft roster assignments. Drafts stay hidden from booking until published.')
            ->assertSessionHas('rotation_conflicts', []);

        $this->assertSame(4, TherapistSchedule::query()->whereDate('schedule_date', '2026-12-17')->where('shift_type', 'afternoon')->count());
        $this->assertSame(4, TherapistSchedule::query()->whereDate('schedule_date', '2026-12-17')->where('shift_type', 'evening')->count());
        $this->assertSame(4, TherapistSchedule::query()->whereDate('schedule_date', '2026-12-18')->where('shift_type', 'afternoon')->count());
        $this->assertSame(4, TherapistSchedule::query()->whereDate('schedule_date', '2026-12-18')->where('shift_type', 'evening')->count());
        $this->assertNull($existingDraft->fresh()->published_at);
        $this->assertSame(4, TherapistSchedule::query()->whereDate('schedule_date', '2026-12-17')->where('shift_type', 'afternoon')->whereNull('published_at')->count());

        $dayOneIds = TherapistSchedule::query()->whereDate('schedule_date', '2026-12-17')->where('shift_type', 'afternoon')->pluck('therapist_id')->sort()->values();
        $dayTwoIds = TherapistSchedule::query()->whereDate('schedule_date', '2026-12-18')->where('shift_type', 'afternoon')->pluck('therapist_id')->sort()->values();
        $this->assertNotEquals($dayOneIds, $dayTwoIds);
    }

    public function test_rotation_leaves_existing_appointments_untouched_and_reports_a_shift_it_cannot_fill(): void
    {
        $this->travelTo('2026-12-17 08:00:00');
        $admin = User::factory()->create(['role' => 'admin']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $therapists = collect(range(1, 7))->map(fn (int $number) => Therapist::query()->create([
            'therapist_name' => 'Therapist '.$number,
        ]));
        $customer = Customer::query()->create(['customer_name' => 'Booked Customer', 'contact_number' => '09123456789']);
        $service = Service::query()->create([
            'service_name' => 'Massage',
            'duration' => 60,
            'happy_hour_price' => 350,
            'regular_price' => 400,
        ]);
        $appointment = Appointment::query()->create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapists[0]->id,
            'service_id' => $service->id,
            'user_id' => $cashier->id,
            'appointment_date' => '2026-12-17',
            'appointment_time' => '10:00:00',
            'reserved_price' => 400,
            'appointment_status' => 'confirmed',
        ]);

        $response = $this->actingAs($admin)->post(route('therapist-schedules.rotation'), [
            'start_date' => '2026-12-17',
            'end_date' => '2026-12-17',
        ])->assertRedirect(route('therapists'));

        $response->assertSessionHas('rotation_conflicts');
        $this->assertSame(4, TherapistSchedule::query()->whereDate('schedule_date', '2026-12-17')->where('shift_type', 'afternoon')->count());
        $this->assertSame(0, TherapistSchedule::query()->whereDate('schedule_date', '2026-12-17')->where('shift_type', 'evening')->count());
        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'therapist_id' => $therapists[0]->id,
            'appointment_status' => 'confirmed',
            'appointment_time' => '10:00:00',
        ]);
    }

    public function test_a_draft_with_an_appointment_outside_its_shift_cannot_be_published(): void
    {
        $this->travelTo('2026-12-17 08:00:00');
        $admin = User::factory()->create(['role' => 'admin']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $therapist = Therapist::query()->create(['therapist_name' => 'Booked Therapist']);
        $customer = Customer::query()->create(['customer_name' => 'Booked Customer', 'contact_number' => '09123456789']);
        $service = Service::query()->create([
            'service_name' => 'Massage',
            'duration' => 60,
            'happy_hour_price' => 350,
            'regular_price' => 400,
        ]);
        $appointment = Appointment::query()->create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'service_id' => $service->id,
            'user_id' => $cashier->id,
            'appointment_date' => '2026-12-17',
            'appointment_time' => '10:00:00',
            'reserved_price' => 400,
            'appointment_status' => 'confirmed',
        ]);
        $draft = TherapistSchedule::query()->create([
            'therapist_id' => $therapist->id,
            'schedule_date' => '2026-12-17',
            'shift_type' => 'afternoon',
            'start_time' => '11:00:00',
            'end_time' => '16:00:00',
            'published_at' => null,
        ]);

        $this->actingAs($admin)->from(route('therapists'))
            ->patch(route('therapist-schedules.publish', $draft))
            ->assertRedirect(route('therapists'))
            ->assertSessionHas('error', 'This change would leave an existing appointment outside the therapist schedule.');

        $this->assertNull($draft->fresh()->published_at);
        $this->assertSame('confirmed', $appointment->fresh()->appointment_status);
    }

    public function test_rotation_respects_approved_day_off_requests(): void
    {
        $this->travelTo('2026-12-17 08:00:00');
        $admin = User::factory()->create(['role' => 'admin']);
        $therapists = collect(range(1, 8))->map(fn (int $number) => Therapist::query()->create([
            'therapist_name' => 'Therapist '.$number,
        ]));
        TherapistScheduleRequest::query()->create([
            'therapist_id' => $therapists[0]->id,
            'user_id' => User::factory()->create(['role' => 'therapist'])->id,
            'requested_date' => '2026-12-17',
            'request_type' => 'day_off',
            'reason' => 'Approved day off',
            'status' => 'approved',
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ]);

        $this->actingAs($admin)->post(route('therapist-schedules.rotation'), [
            'start_date' => '2026-12-17',
            'end_date' => '2026-12-17',
        ])->assertRedirect(route('therapists'));

        $this->assertDatabaseMissing('therapist_schedules', [
            'therapist_id' => $therapists[0]->id,
            'schedule_date' => '2026-12-17',
        ]);
    }

    public function test_only_admins_can_generate_a_roster_and_date_ranges_are_limited(): void
    {
        $this->travelTo('2026-12-17 08:00:00');
        $cashier = User::factory()->create(['role' => 'cashier']);
        $this->actingAs($cashier)->post(route('therapist-schedules.rotation'), [
            'start_date' => '2026-12-18',
            'end_date' => '2026-12-18',
        ])->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->from(route('therapists'))->post(route('therapist-schedules.rotation'), [
            'start_date' => '2026-12-18',
            'end_date' => '2027-01-19',
        ])->assertRedirect(route('therapists'))
            ->assertSessionHasErrors('end_date');
    }
}
