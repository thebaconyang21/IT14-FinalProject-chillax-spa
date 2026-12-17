<?php

namespace Tests\Feature;

use App\Models\ShiftType;
use App\Models\Therapist;
use App\Models\TherapistAvailability;
use App\Models\TherapistSchedule;
use App\Models\TherapistScheduleRequest;
use App\Models\User;
use Database\Seeders\ShiftTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ShiftTypeSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_the_two_standard_shifts_idempotently(): void
    {
        $this->seed(ShiftTypeSeeder::class);
        $this->seed(ShiftTypeSeeder::class);

        $this->assertDatabaseCount('shift_types', 2);
        $this->assertDatabaseHas('shift_types', [
            'code' => 'afternoon',
            'label' => 'Afternoon shift',
            'start_time' => '11:00:00',
            'end_time' => '16:00:00',
            'therapist_limit' => 4,
        ]);
        $this->assertDatabaseHas('shift_types', [
            'code' => 'evening',
            'label' => 'Evening shift',
            'start_time' => '16:00:00',
            'end_time' => '23:00:00',
            'therapist_limit' => 4,
        ]);
    }

    public function test_shift_types_are_related_to_existing_schedules_and_requests(): void
    {
        $this->seed(ShiftTypeSeeder::class);

        $therapist = Therapist::query()->create(['therapist_name' => 'Test Therapist']);
        $user = User::factory()->create();
        $schedule = TherapistSchedule::query()->create([
            'therapist_id' => $therapist->id,
            'schedule_date' => '2026-12-20',
            'shift_type' => 'afternoon',
            'start_time' => '11:00:00',
            'end_time' => '16:00:00',
        ]);
        $availability = TherapistAvailability::query()->create([
            'therapist_schedule_id' => $schedule->id,
            'start_time' => '12:00:00',
            'end_time' => '15:00:00',
        ]);
        $scheduleRequest = TherapistScheduleRequest::query()->create([
            'therapist_id' => $therapist->id,
            'user_id' => $user->id,
            'requested_date' => '2026-12-21',
            'request_type' => 'shift_change',
            'requested_shift' => 'evening',
            'reason' => 'Personal schedule conflict',
        ]);

        $this->assertSame('afternoon', $schedule->fresh()->shiftType->code);
        $this->assertSame($availability->id, $schedule->fresh()->availability->id);
        $this->assertTrue(ShiftType::query()->where('code', 'afternoon')->firstOrFail()
            ->schedules->contains('id', $schedule->id));
        $this->assertSame('evening', $scheduleRequest->fresh()->requestedShiftType->code);
        $this->assertTrue(ShiftType::query()->where('code', 'evening')->firstOrFail()
            ->scheduleRequests->contains('id', $scheduleRequest->id));
    }

    public function test_deleting_a_shift_type_preserves_existing_schedules_and_requests(): void
    {
        $this->seed(ShiftTypeSeeder::class);

        $therapist = Therapist::query()->create(['therapist_name' => 'Test Therapist']);
        $user = User::factory()->create();
        $schedule = TherapistSchedule::query()->create([
            'therapist_id' => $therapist->id,
            'schedule_date' => '2026-12-20',
            'shift_type' => 'afternoon',
            'start_time' => '11:00:00',
            'end_time' => '16:00:00',
        ]);
        $scheduleRequest = TherapistScheduleRequest::query()->create([
            'therapist_id' => $therapist->id,
            'user_id' => $user->id,
            'requested_date' => '2026-12-21',
            'request_type' => 'shift_change',
            'requested_shift' => 'afternoon',
            'reason' => 'Personal schedule conflict',
        ]);

        ShiftType::query()->where('code', 'afternoon')->delete();

        $this->assertDatabaseHas('therapist_schedules', ['id' => $schedule->id, 'shift_type' => null]);
        $this->assertDatabaseHas('therapist_schedule_requests', ['id' => $scheduleRequest->id, 'requested_shift' => null]);
    }

    public function test_shift_type_migration_can_be_rolled_back_without_dropping_existing_tables(): void
    {
        $migration = require database_path('migrations/2026_12_16_000001_create_shift_types_table.php');

        $migration->down();

        $this->assertFalse(Schema::hasTable('shift_types'));
        $this->assertTrue(Schema::hasTable('therapist_schedules'));
        $this->assertTrue(Schema::hasTable('therapist_availabilities'));
        $this->assertTrue(Schema::hasTable('therapist_schedule_requests'));
        $this->assertTrue(Schema::hasTable('appointments'));
    }
}
