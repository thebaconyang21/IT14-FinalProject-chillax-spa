<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\TherapistAvailability;
use App\Models\TherapistSchedule;
use App\Models\User;
use App\Services\TherapistScheduleBookingGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TherapistScheduleConflictTest extends TestCase
{
    use RefreshDatabase;

    public function test_draft_or_unavailable_hours_do_not_count_as_appointment_coverage(): void
    {
        [$therapist, $appointment] = $this->therapistWithAppointment();
        $target = $this->schedule($therapist, '11:00:00', '12:00:00');
        $draft = $this->schedule($therapist, '09:00:00', '12:00:00', null);
        $guard = app(TherapistScheduleBookingGuard::class);

        $this->assertTrue($guard->wouldInvalidateAppointments($target, null));

        $draft->update(['published_at' => now()]);
        TherapistAvailability::query()->create([
            'therapist_schedule_id' => $draft->id,
            'start_time' => '11:00:00',
            'end_time' => '12:00:00',
        ]);

        $this->assertSame(
            [$appointment->id],
            $guard->conflictingAppointments($target, null)->pluck('id')->all(),
        );
    }

    public function test_publish_is_blocked_and_admin_sees_the_appointment_to_review(): void
    {
        [$therapist, $appointment] = $this->therapistWithAppointment();
        $draft = $this->schedule($therapist, '11:00:00', '16:00:00', null);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->from(route('therapists'))
            ->patch(route('therapist-schedules.publish', $draft))
            ->assertRedirect(route('therapists'))
            ->assertSessionHas('error');
        $this->assertNull($draft->fresh()->published_at);

        $this->get(route('therapists'))
            ->assertOk()
            ->assertSee('Appointment conflicts')
            ->assertSee('Conflict Customer')
            ->assertSee(route('appointments', [
                'date' => $appointment->appointment_date,
                'highlight' => $appointment->id,
            ]));
    }

    public function test_publishing_can_continue_after_admin_explicitly_reschedules_the_conflicting_appointment(): void
    {
        [$therapist, $appointment] = $this->therapistWithAppointment();
        $draft = $this->schedule($therapist, '11:00:00', '16:00:00', null);
        $replacementTherapist = Therapist::query()->create(['therapist_name' => 'Replacement Therapist']);
        $this->schedule($replacementTherapist, '09:00:00', '12:00:00', now()->toDateTimeString());
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->put(route('appointments.update', $appointment), [
            'customer_id' => $appointment->customer_id,
            'service_id' => $appointment->service_id,
            'therapist_id' => $replacementTherapist->id,
            'appointment_date' => $appointment->appointment_date,
            'appointment_time' => '10:00',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame($replacementTherapist->id, $appointment->fresh()->therapist_id);

        $this->patch(route('therapist-schedules.publish', $draft))
            ->assertRedirect(route('therapists'))
            ->assertSessionHas('success');
        $this->assertNotNull($draft->fresh()->published_at);
    }

    public function test_admin_cannot_unpublish_a_shift_that_is_covering_an_active_appointment(): void
    {
        [$therapist] = $this->therapistWithAppointment();
        $schedule = $this->schedule($therapist, '09:00:00', '12:00:00', now()->toDateTimeString());
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->from(route('therapists'))
            ->put(route('therapist-schedules.update', $schedule), [
                'therapist_id' => $therapist->id,
                'schedule_date' => $schedule->schedule_date,
                'start_time' => '09:00',
                'end_time' => '12:00',
                'publish' => '0',
            ])
            ->assertRedirect(route('therapists'))
            ->assertSessionHas('error', 'This change would leave an existing appointment outside the therapist schedule.');

        $this->assertNotNull($schedule->fresh()->published_at);
    }

    /** @return array{Therapist, Appointment} */
    private function therapistWithAppointment(): array
    {
        $therapist = Therapist::query()->create(['therapist_name' => 'Conflict Therapist']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::query()->create(['customer_name' => 'Conflict Customer']);
        $service = Service::query()->create([
            'service_name' => 'Conflict Massage',
            'duration' => 60,
            'regular_price' => 500,
        ]);
        $date = now('Asia/Manila')->addDays(2)->toDateString();
        $appointment = Appointment::query()->create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'service_id' => $service->id,
            'user_id' => $cashier->id,
            'appointment_date' => $date,
            'appointment_time' => '10:00:00',
            'reserved_price' => 500,
            'appointment_status' => 'confirmed',
        ]);

        return [$therapist, $appointment];
    }

    private function schedule(Therapist $therapist, string $start, string $end, ?string $publishedAt = null): TherapistSchedule
    {
        return TherapistSchedule::query()->create([
            'therapist_id' => $therapist->id,
            'schedule_date' => now('Asia/Manila')->addDays(2)->toDateString(),
            'start_time' => $start,
            'end_time' => $end,
            'published_at' => $publishedAt,
        ]);
    }
}
