<?php

namespace Tests\Feature\Services;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\TherapistAvailability;
use App\Models\TherapistSchedule;
use App\Models\User;
use App\Services\TherapistAvailabilityEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TherapistAvailabilityEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_service_must_fit_within_published_availability_including_exact_end_boundary(): void
    {
        [$therapist, $service] = $this->scheduledTherapist('2026-11-27', '11:00:00', '16:00:00', '12:00:00', '14:00:00');
        $engine = app(TherapistAvailabilityEngine::class);

        $this->assertTrue($engine->canBook($therapist, '2026-11-27', '13:00:00', 60));
        $this->assertFalse($engine->canBook($therapist, '2026-11-27', '13:30:00', 60));
        $this->assertFalse($engine->canBook($therapist, '2026-11-27', '11:30:00', 60));
        $this->assertSame(60, $service->duration);
    }

    public function test_back_to_back_appointments_are_allowed_but_overlaps_are_rejected(): void
    {
        $this->travelTo('2026-11-27 08:00:00');
        [$therapist, $service, $customer, $cashier] = $this->scheduledTherapistWithBookingData();
        $this->createAppointment($therapist, $service, $customer, $cashier, '2026-11-27', '12:00:00');
        $engine = app(TherapistAvailabilityEngine::class);

        $this->assertTrue($engine->canBook($therapist, '2026-11-27', '13:00:00', 60));
        $this->assertFalse($engine->canBook($therapist, '2026-11-27', '12:30:00', 60));
    }

    public function test_service_cannot_spill_past_an_assigned_shift_even_when_availability_is_wider(): void
    {
        [$therapist] = $this->scheduledTherapist('2026-11-27', '16:00:00', '23:00:00', '15:00:00', '23:30:00');

        $this->assertFalse(app(TherapistAvailabilityEngine::class)
            ->canBook($therapist, '2026-11-27', '22:30:00', 60));
    }

    public function test_approved_day_off_blocks_new_bookings_and_a_missing_schedule_is_a_day_off(): void
    {
        $therapist = Therapist::query()->create(['therapist_name' => 'Day Off Therapist']);
        $engine = app(TherapistAvailabilityEngine::class);

        $this->assertFalse($engine->canBook($therapist, '2026-11-27', '12:00:00', 30));
        $this->assertSame('day_off', $engine->statusNow($therapist, Carbon::parse('2026-11-27 12:00:00', 'Asia/Manila')));
    }

    public function test_off_duty_and_unavailable_blocks_are_reported(): void
    {
        $this->travelTo('2026-11-27 08:00:00');
        $offDuty = Therapist::query()->create([
            'therapist_name' => 'Off Duty Therapist',
            'availability_status' => 'off_duty',
        ]);
        TherapistSchedule::query()->create([
            'therapist_id' => $offDuty->id,
            'schedule_date' => '2026-11-27',
            'start_time' => '11:00:00',
            'end_time' => '16:00:00',
        ]);
        $unavailable = $this->scheduledTherapist('2026-11-27', '11:00:00', '16:00:00', '13:00:00', '15:00:00')[0];
        $engine = app(TherapistAvailabilityEngine::class);

        $this->assertSame('off_duty', $engine->statusNow($offDuty, Carbon::parse('2026-11-27 12:00:00', 'Asia/Manila')));
        $this->assertSame('unavailable', $engine->statusForWindow($unavailable, '2026-11-27', '12:00:00', 30));
        $this->assertSame('available', $engine->statusForWindow($unavailable, '2026-11-27', '13:00:00', 30));
    }

    public function test_in_service_status_comes_from_the_current_appointment(): void
    {
        $this->travelTo('2026-11-27 12:15:00');
        [$therapist, $service, $customer, $cashier] = $this->scheduledTherapistWithBookingData();
        $this->createAppointment($therapist, $service, $customer, $cashier, '2026-11-27', '12:00:00', 'in_service');

        $this->assertDatabaseHas('appointments', [
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-27',
            'appointment_status' => 'in_service',
        ]);

        $this->assertSame('in_service', app(TherapistAvailabilityEngine::class)
            ->statusNow($therapist, Carbon::parse('2026-11-27 12:15:00', 'Asia/Manila')));
    }

    public function test_free_slots_include_the_last_exact_fit_and_skip_conflicts(): void
    {
        $this->travelTo('2026-11-27 08:00:00');
        [$therapist, $service, $customer, $cashier] = $this->scheduledTherapistWithBookingData();
        $schedule = $therapist->schedules()->firstOrFail();
        TherapistAvailability::query()->create([
            'therapist_schedule_id' => $schedule->id,
            'start_time' => '12:00:00',
            'end_time' => '14:00:00',
        ]);
        $this->createAppointment($therapist, $service, $customer, $cashier, '2026-11-27', '12:00:00');

        $slots = app(TherapistAvailabilityEngine::class)->freeSlots($therapist, '2026-11-27', 60, 30);

        $this->assertSame(['13:00'], $slots);
    }

    /** @return array{Therapist, Service} */
    private function scheduledTherapist(
        string $date,
        string $shiftStart,
        string $shiftEnd,
        ?string $availabilityStart = null,
        ?string $availabilityEnd = null,
    ): array {
        $therapist = Therapist::query()->create(['therapist_name' => 'Scheduled Therapist']);
        $schedule = TherapistSchedule::query()->create([
            'therapist_id' => $therapist->id,
            'schedule_date' => $date,
            'start_time' => $shiftStart,
            'end_time' => $shiftEnd,
        ]);
        if ($availabilityStart !== null && $availabilityEnd !== null) {
            TherapistAvailability::query()->create([
                'therapist_schedule_id' => $schedule->id,
                'start_time' => $availabilityStart,
                'end_time' => $availabilityEnd,
            ]);
        }
        $service = Service::query()->create([
            'service_name' => 'Massage',
            'duration' => 60,
            'regular_price' => 350,
        ]);

        return [$therapist, $service];
    }

    /** @return array{Therapist, Service, Customer, User} */
    private function scheduledTherapistWithBookingData(): array
    {
        [$therapist, $service] = $this->scheduledTherapist('2026-11-27', '11:00:00', '16:00:00');
        $customer = Customer::query()->create(['customer_name' => 'Customer']);
        $cashier = User::factory()->create(['role' => 'cashier']);

        return [$therapist, $service, $customer, $cashier];
    }

    private function createAppointment(
        Therapist $therapist,
        Service $service,
        Customer $customer,
        User $cashier,
        string $date,
        string $time,
        string $status = 'pending',
    ): Appointment {
        return Appointment::query()->create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'service_id' => $service->id,
            'user_id' => $cashier->id,
            'appointment_date' => $date,
            'appointment_time' => $time,
            'reserved_price' => 350,
            'appointment_status' => $status,
        ]);
    }
}
