<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\Therapist;
use App\Models\TherapistSchedule;
use App\Models\User;
use Database\Seeders\SpaMenuSeeder;
use Database\Seeders\TherapistScheduleSeeder;
use Database\Seeders\TherapistSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TherapistScheduleSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_running_therapist_and_schedule_seeders_twice_seeds_eight_therapists_without_duplicates(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 10:00:00', 'Asia/Manila'));

        $this->seed(TherapistSeeder::class);
        $this->seed(TherapistScheduleSeeder::class);
        $this->seed(TherapistSeeder::class);
        $this->seed(TherapistScheduleSeeder::class);

        $expectedNames = [
            'Ella Mendoza',
            'Faith Garcia',
            'Grace Villanueva',
            'Hazel Ramos',
            'Irene Castillo',
            'Jasmine Torres',
            'Karen Dizon',
            'Lea Navarro',
        ];

        $therapists = Therapist::query()->orderBy('id')->get();
        $this->assertCount(8, $therapists);
        $this->assertEqualsCanonicalizing($expectedNames, $therapists->pluck('therapist_name')->all());
        $this->assertCount(8, $therapists->pluck('contact_number')->unique());

        foreach ($therapists as $therapist) {
            $this->assertMatchesRegularExpression('/^09\d{9}$/', (string) $therapist->contact_number);
            $this->assertSame('available', $therapist->availability_status);
            $this->assertTrue($therapist->is_active);
        }

        $this->assertDatabaseCount('therapist_schedules', 96);

        $scheduleToSoftDelete = TherapistSchedule::query()->firstOrFail();
        $scheduleToSoftDelete->delete();
        $this->assertSoftDeleted($scheduleToSoftDelete);

        $this->seed(TherapistScheduleSeeder::class);

        $this->assertDatabaseCount('therapist_schedules', 96);
        $this->assertNull($scheduleToSoftDelete->fresh()->deleted_at);
    }

    public function test_seeded_schedules_cover_fourteen_days_with_one_day_off_per_week_no_overlaps_and_at_least_three_therapists_per_hour(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 01:30:00', 'Asia/Manila'));

        $this->seed(TherapistSeeder::class);
        $this->seed(TherapistScheduleSeeder::class);

        $startDate = Carbon::parse('2026-12-12', 'Asia/Manila')->startOfDay();
        $therapists = Therapist::query()->with('schedules')->orderBy('id')->get();

        $this->assertCount(8, $therapists);

        foreach ($therapists as $therapist) {
            $schedulesByDate = $therapist->schedules->groupBy('schedule_date');

            foreach ($schedulesByDate as $daySchedules) {
                $this->assertCount(1, $daySchedules);
            }

            $weekOneDays = collect(range(0, 6))
                ->filter(fn (int $offset): bool => $schedulesByDate->has($startDate->copy()->addDays($offset)->toDateString()))
                ->count();
            $weekTwoDays = collect(range(7, 13))
                ->filter(fn (int $offset): bool => $schedulesByDate->has($startDate->copy()->addDays($offset)->toDateString()))
                ->count();

            $this->assertSame(6, $weekOneDays);
            $this->assertSame(6, $weekTwoDays);
            $this->assertTrue($therapist->schedules->contains('start_time', '11:00:00'));
            $this->assertTrue($therapist->schedules->contains('start_time', '15:00:00'));
        }

        for ($day = 0; $day < 14; $day++) {
            $date = $startDate->copy()->addDays($day)->toDateString();
            $daySchedules = TherapistSchedule::query()->whereDate('schedule_date', $date)->get();

            $this->assertGreaterThanOrEqual(6, $daySchedules->count(), "Expected at least 6 working therapists on {$date}.");

            for ($hour = 11; $hour <= 22; $hour++) {
                $slotStart = sprintf('%02d:00:00', $hour);
                $slotEnd = sprintf('%02d:00:00', $hour + 1);
                $workingCount = $daySchedules->filter(
                    fn (TherapistSchedule $schedule): bool => $schedule->start_time <= $slotStart && $schedule->end_time >= $slotEnd
                )->count();

                $this->assertGreaterThanOrEqual(
                    3,
                    $workingCount,
                    "Expected at least 3 therapists working at {$slotStart} on {$date}.",
                );
            }
        }
    }

    public function test_spa_seed_schedules_command_refreshes_next_fourteen_days_without_overlapping_existing_days(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 10:00:00', 'Asia/Manila'));
        $this->seed(TherapistSeeder::class);
        $this->seed(TherapistScheduleSeeder::class);

        Carbon::setTestNow(Carbon::parse('2026-12-13 10:00:00', 'Asia/Manila'));
        $this->artisan('spa:seed-schedules')->assertSuccessful();

        $newEndDayCount = TherapistSchedule::query()->whereDate('schedule_date', '2026-12-26')->count();
        $this->assertGreaterThanOrEqual(6, $newEndDayCount);

        $schedulesByTherapistAndDate = TherapistSchedule::query()
            ->get()
            ->groupBy(fn (TherapistSchedule $schedule): string => $schedule->therapist_id.'|'.$schedule->schedule_date);

        foreach ($schedulesByTherapistAndDate as $group) {
            $this->assertCount(1, $group);
        }
    }

    public function test_therapist_and_commission_page_lists_eight_therapists_and_available_now_count(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 12:00:00', 'Asia/Manila'));
        $admin = User::factory()->create(['role' => 'admin']);
        $this->seed(TherapistSeeder::class);

        $response = $this->actingAs($admin)->get(route('therapists'));
        $response->assertOk()
            ->assertViewIs('therapists')
            ->assertSee('Ella Mendoza')
            ->assertSee('Lea Navarro');
        $this->assertCount(8, $response->viewData('therapists'));
        $this->assertSame(8, $response->viewData('totalTherapists'));
        $this->assertSame(8, $response->viewData('availableTherapists'));

        Therapist::query()->where('therapist_name', 'Ella Mendoza')->update(['availability_status' => 'in_service']);

        $updatedResponse = $this->actingAs($admin)->get(route('therapists'));
        $updatedResponse->assertOk();
        $this->assertSame(8, $updatedResponse->viewData('totalTherapists'));
        $this->assertSame(7, $updatedResponse->viewData('availableTherapists'));
    }

    public function test_client_reception_availability_endpoint_returns_therapists_for_seeded_date(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 12:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $this->seed([
            SpaMenuSeeder::class,
            TherapistSeeder::class,
            TherapistScheduleSeeder::class,
        ]);
        $swedish = Service::query()->where('service_name', 'Swedish Massage')->firstOrFail();

        $availableResponse = $this->actingAs($cashier)->getJson(route('appointments.available-therapists', [
            'service_id' => $swedish->id,
            'appointment_date' => '2026-12-13',
            'appointment_time' => '14:00',
        ]));
        $availableResponse->assertOk();
        $this->assertGreaterThanOrEqual(3, count($availableResponse->json()));

        $checkerResponse = $this->actingAs($cashier)->getJson(route('appointments.therapist-availability', [
            'service_id' => $swedish->id,
            'appointment_date' => '2026-12-13',
            'appointment_time' => '14:00',
        ]));
        $checkerResponse->assertOk();
        $this->assertCount(8, $checkerResponse->json());
        $freeCount = collect($checkerResponse->json())->where('status', 'free')->count();
        $this->assertGreaterThanOrEqual(3, $freeCount);
    }
}
