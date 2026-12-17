<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\Therapist;
use App\Models\TherapistSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TherapistRosterPublicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unpublished_shift_is_hidden_from_cashier_availability_until_admin_publishes_it(): void
    {
        $this->travelTo('2026-11-27 08:00:00');
        $admin = User::factory()->create(['role' => 'admin']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $therapist = Therapist::query()->create(['therapist_name' => 'Draft Therapist']);
        $service = Service::query()->create([
            'service_name' => 'Massage',
            'duration' => 60,
            'happy_hour_price' => 350,
            'regular_price' => 350,
        ]);
        $schedule = TherapistSchedule::query()->create([
            'therapist_id' => $therapist->id,
            'schedule_date' => '2026-11-28',
            'shift_type' => 'afternoon',
            'start_time' => '11:00:00',
            'end_time' => '16:00:00',
            'published_at' => null,
        ]);

        $this->actingAs($cashier)->getJson(route('appointments.available-therapists', [
            'service_id' => $service->id,
            'appointment_date' => '2026-11-28',
            'appointment_time' => '12:00',
        ]))->assertOk()->assertJsonMissing(['id' => $therapist->id]);

        $this->actingAs($admin)->patch(route('therapist-schedules.publish', $schedule))
            ->assertRedirect(route('therapists'))
            ->assertSessionHas('success', 'Schedule published successfully.');

        $this->actingAs($cashier)->getJson(route('appointments.available-therapists', [
            'service_id' => $service->id,
            'appointment_date' => '2026-11-28',
            'appointment_time' => '12:00',
        ]))->assertOk()->assertJsonFragment(['id' => $therapist->id]);
    }

    public function test_only_admins_can_publish_a_shift(): void
    {
        $therapist = Therapist::query()->create(['therapist_name' => 'Draft Therapist']);
        $schedule = TherapistSchedule::query()->create([
            'therapist_id' => $therapist->id,
            'schedule_date' => '2026-12-20',
            'shift_type' => 'afternoon',
            'start_time' => '11:00:00',
            'end_time' => '16:00:00',
            'published_at' => null,
        ]);

        $this->actingAs(User::factory()->create(['role' => 'cashier']))
            ->patch(route('therapist-schedules.publish', $schedule))
            ->assertForbidden();

        $this->assertDatabaseHas('therapist_schedules', ['id' => $schedule->id, 'published_at' => null]);
    }

    public function test_publishing_a_fifth_therapist_in_a_shift_is_rejected(): void
    {
        $this->travelTo('2026-11-27 08:00:00');
        $admin = User::factory()->create(['role' => 'admin']);
        $therapists = collect(range(1, 5))->map(fn (int $number) => Therapist::query()->create([
            'therapist_name' => 'Therapist '.$number,
        ]));
        foreach ($therapists->take(4) as $therapist) {
            TherapistSchedule::query()->create([
                'therapist_id' => $therapist->id,
                'schedule_date' => '2026-11-28',
                'shift_type' => 'afternoon',
                'start_time' => '11:00:00',
                'end_time' => '16:00:00',
            ]);
        }
        $draft = TherapistSchedule::query()->create([
            'therapist_id' => $therapists->last()->id,
            'schedule_date' => '2026-11-28',
            'shift_type' => 'afternoon',
            'start_time' => '11:00:00',
            'end_time' => '16:00:00',
            'published_at' => null,
        ]);

        $this->actingAs($admin)->from(route('therapists'))
            ->patch(route('therapist-schedules.publish', $draft))
            ->assertRedirect(route('therapists'))
            ->assertSessionHas('error', 'This shift already has four therapists assigned for that date.');

        $this->assertDatabaseHas('therapist_schedules', ['id' => $draft->id, 'published_at' => null]);
    }
}
