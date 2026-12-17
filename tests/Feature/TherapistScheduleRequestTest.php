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

class TherapistScheduleRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_therapist_can_submit_availability_request_and_cancel_only_their_pending_request(): void
    {
        [$therapistUser, $therapist] = $this->linkedTherapist();
        $schedule = $this->schedule($therapist);

        $this->actingAs($therapistUser)->post(route('therapist.portal.schedule-requests.store'), [
            'requested_date' => $schedule->schedule_date,
            'request_type' => 'availability_change',
            'requested_start_time' => '11:00',
            'requested_end_time' => '15:00',
            'reason' => 'Medical appointment',
        ])->assertRedirect()->assertSessionHas('success');

        $request = TherapistScheduleRequest::query()->firstOrFail();
        $this->assertSame('11:00', $request->requested_start_time);
        $this->assertSame('15:00', $request->requested_end_time);
        $this->actingAs($therapistUser)->delete(route('therapist.portal.schedule-requests.cancel', $request))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('cancelled', $request->fresh()->status);

        $otherUser = User::factory()->create(['role' => 'therapist']);
        $this->actingAs($otherUser)->delete(route('therapist.portal.schedule-requests.cancel', $request))
            ->assertForbidden();
    }

    public function test_admin_can_approve_availability_change_and_review_metadata_is_recorded(): void
    {
        [, $therapist] = $this->linkedTherapist();
        $schedule = $this->schedule($therapist);
        $request = TherapistScheduleRequest::query()->create([
            'therapist_id' => $therapist->id,
            'user_id' => $therapist->user_id,
            'requested_date' => $schedule->schedule_date,
            'request_type' => 'availability_change',
            'requested_start_time' => '11:00:00',
            'requested_end_time' => '15:00:00',
            'reason' => 'Class schedule',
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->patch(route('therapist-schedule-requests.review', $request), [
            'decision' => 'approve',
            'review_note' => 'Approved',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('therapist_availabilities', [
            'therapist_schedule_id' => $schedule->id,
            'start_time' => '11:00:00',
            'end_time' => '15:00:00',
        ]);
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame($admin->id, $request->fresh()->reviewed_by);
        $this->assertNotNull($request->fresh()->reviewed_at);
        $this->assertSame('Approved', $request->fresh()->review_note);
    }

    public function test_therapist_can_request_and_admin_can_approve_a_shift_change(): void
    {
        [$therapistUser, $therapist] = $this->linkedTherapist();
        $schedule = $this->schedule($therapist);

        $this->actingAs($therapistUser)->post(route('therapist.portal.schedule-requests.store'), [
            'requested_date' => $schedule->schedule_date,
            'request_type' => 'shift_change',
            'requested_shift' => 'evening',
            'reason' => 'Family commitment',
        ])->assertRedirect()->assertSessionHas('success');
        $request = TherapistScheduleRequest::query()->firstOrFail();

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->patch(route('therapist-schedule-requests.review', $request), ['decision' => 'approve'])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertSame('evening', $schedule->fresh()->shift_type);
        $this->assertSame('16:00:00', $schedule->fresh()->start_time);
        $this->assertSame('approved', $request->fresh()->status);
    }

    public function test_approval_that_would_invalidate_an_appointment_keeps_schedule_and_request_pending(): void
    {
        [$therapistUser, $therapist] = $this->linkedTherapist();
        $schedule = $this->schedule($therapist);
        $customer = Customer::query()->create(['customer_name' => 'Booked Customer']);
        $service = Service::query()->create([
            'service_name' => 'Massage', 'duration' => 60, 'regular_price' => 500,
        ]);
        Appointment::query()->create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'service_id' => $service->id,
            'user_id' => User::factory()->create(['role' => 'cashier'])->id,
            'appointment_date' => $schedule->schedule_date,
            'appointment_time' => '10:00:00',
            'reserved_price' => 500,
            'appointment_status' => 'confirmed',
        ]);
        $request = TherapistScheduleRequest::query()->create([
            'therapist_id' => $therapist->id,
            'user_id' => $therapistUser->id,
            'requested_date' => $schedule->schedule_date,
            'request_type' => 'availability_change',
            'requested_start_time' => '11:00:00',
            'requested_end_time' => '16:00:00',
            'reason' => 'Personal matter',
        ]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->patch(route('therapist-schedule-requests.review', $request), ['decision' => 'approve'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertNotNull($schedule->fresh());
        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_admin_can_reject_request_and_only_admin_can_review(): void
    {
        [$therapistUser, $therapist] = $this->linkedTherapist();
        $schedule = $this->schedule($therapist);
        $request = TherapistScheduleRequest::query()->create([
            'therapist_id' => $therapist->id,
            'user_id' => $therapistUser->id,
            'requested_date' => $schedule->schedule_date,
            'request_type' => 'shift_change',
            'requested_shift' => 'evening',
            'reason' => 'Preference',
        ]);
        $this->actingAs(User::factory()->create(['role' => 'cashier']))
            ->patch(route('therapist-schedule-requests.review', $request), ['decision' => 'reject'])
            ->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->patch(route('therapist-schedule-requests.review', $request), [
            'decision' => 'reject', 'review_note' => 'Coverage required',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('rejected', $request->fresh()->status);
        $this->assertSame($admin->id, $request->fresh()->reviewed_by);
        $this->assertNotNull($request->fresh()->reviewed_at);
    }

    /** @return array{User, Therapist} */
    private function linkedTherapist(): array
    {
        $therapist = Therapist::query()->create(['therapist_name' => 'Request Therapist']);
        $user = User::factory()->create(['role' => 'therapist']);
        $therapist->user()->associate($user)->save();

        return [$user, $therapist];
    }

    private function schedule(Therapist $therapist): TherapistSchedule
    {
        return TherapistSchedule::query()->create([
            'therapist_id' => $therapist->id,
            'schedule_date' => now('Asia/Manila')->addDays(2)->toDateString(),
            'shift_type' => 'afternoon',
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
        ]);
    }
}
