<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\TherapistSchedule;
use App\Models\User;
use Database\Seeders\SpaMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ClientReceptionTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_walk_in_starts_in_service_and_marks_therapist_in_service(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-27 12:15:30', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = $this->customer();
        $service = $this->service();
        $therapist = $this->therapist();
        $this->schedule($therapist, '2026-11-27');

        $this->actingAs($cashier)->post(route('appointments.store'), [
            'appointment_type' => 'walk_in',
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
        ])->assertRedirect(route('appointments', ['date' => '2026-11-27']));

        $this->assertDatabaseHas('appointments', [
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'appointment_type' => 'walk_in',
            'appointment_date' => '2026-11-27',
            'appointment_time' => '12:15:30',
            'appointment_status' => 'in_service',
        ]);
        $this->assertSame('in_service', $therapist->fresh()->availability_status);
    }

    public function test_walk_in_is_rejected_when_therapist_is_busy(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-27 12:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = $this->customer();
        $service = $this->service();
        $therapist = $this->therapist(['availability_status' => 'in_service']);
        $this->schedule($therapist, '2026-11-27');

        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), $this->walkInInput($customer, $service, $therapist))
            ->assertRedirect(route('appointments'))
            ->assertSessionHasErrors('therapist_id');

        $this->assertDatabaseCount('appointments', 0);
        $this->assertSame('in_service', $therapist->fresh()->availability_status);
    }

    public function test_walk_in_is_rejected_when_service_has_no_price_at_the_current_time(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-27 12:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = $this->customer();
        $service = $this->service(['happy_hour_price' => null]);
        $therapist = $this->therapist();
        $this->schedule($therapist, '2026-11-27');

        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), $this->walkInInput($customer, $service, $therapist))
            ->assertRedirect(route('appointments'))
            ->assertSessionHasErrors('service_id');

        $this->assertDatabaseCount('appointments', 0);
        $this->assertSame('available', $therapist->fresh()->availability_status);
    }

    public function test_seeded_foot_massage_is_unavailable_during_happy_hour(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 13:00:00', 'Asia/Manila'));
        $this->seed(SpaMenuSeeder::class);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = $this->customer();
        $service = Service::query()->where('service_name', 'Foot Massage')->firstOrFail();
        $therapist = $this->therapist();
        $this->schedule($therapist, '2026-12-12');

        $response = $this->actingAs($cashier)->get(route('appointments'));
        $response->assertOk()->assertSee('Foot Massage (60 mins) - Not offered now');
        $this->assertMatchesRegularExpression(
            '/<option value="'.$service->id.'"[^>]*disabled[^>]*>Foot Massage \(60 mins\) - Not offered now<\/option>/',
            $response->getContent(),
        );

        $this->actingAs($cashier)->from(route('appointments'))->post(
            route('appointments.store'),
            $this->walkInInput($customer, $service, $therapist),
        )->assertRedirect(route('appointments'))
            ->assertSessionHasErrors('service_id');

        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_walk_in_that_would_end_after_eleven_pm_is_rejected(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-27 22:30:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = $this->customer();
        $service = $this->service(['duration' => 60]);
        $therapist = $this->therapist();
        $this->schedule($therapist, '2026-11-27');

        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), $this->walkInInput($customer, $service, $therapist))
            ->assertRedirect(route('appointments'))
            ->assertSessionHasErrors('appointment_time');

        $this->assertDatabaseCount('appointments', 0);
        $this->assertSame('available', $therapist->fresh()->availability_status);
    }

    public function test_combo_walk_in_requires_an_addon(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 14:00:00', 'Asia/Manila'));
        $this->seed(SpaMenuSeeder::class);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = $this->customer();
        $combo = Service::query()->where('service_name', 'Combo (Swedish Massage + 1 Add-on)')->firstOrFail();
        $therapist = $this->therapist();
        $this->schedule($therapist, '2026-12-12');

        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), $this->walkInInput($customer, $combo, $therapist))
            ->assertRedirect(route('appointments'))
            ->assertSessionHasErrors('addon_ids');

        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_advance_booking_is_saved_as_pending(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-27 09:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = $this->customer();
        $service = $this->service();
        $therapist = $this->therapist();
        $this->schedule($therapist, '2026-11-28');

        $this->actingAs($cashier)->post(route('appointments.store'), [
            'appointment_type' => 'advance',
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-28',
            'appointment_time' => '12:00',
        ])->assertRedirect(route('appointments', ['date' => '2026-11-28']));

        $this->assertDatabaseHas('appointments', [
            'appointment_type' => 'advance',
            'appointment_status' => 'pending',
            'appointment_date' => '2026-11-28',
        ]);
        $this->assertSame('available', $therapist->fresh()->availability_status);
    }

    public function test_pos_preselects_addons_saved_on_the_appointment(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-27 12:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = $this->customer();
        $service = $this->service(['service_name' => 'Weekend Package', 'is_combo' => true]);
        $therapist = $this->therapist(['availability_status' => 'in_service']);
        $this->schedule($therapist, '2026-11-27');
        $addon = Addon::create(['addon_name' => 'Hot Stone', 'price' => 150]);
        $appointment = Appointment::create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'service_id' => $service->id,
            'user_id' => $cashier->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '12:00:00',
            'appointment_type' => 'walk_in',
            'reserved_price' => 500,
            'appointment_status' => 'in_service',
        ]);
        $appointment->addons()->attach($addon);

        $response = $this->actingAs($cashier)->get(route('pos', ['appointment' => $appointment->id]));

        $response->assertOk()->assertViewIs('pos');
        $pattern = '/<input(?=[^>]*name="lines\\[0\\]\\[addons\\]\\[\\]")(?=[^>]*value="'.$addon->id.'")(?=[^>]*checked)[^>]*>/';
        $this->assertSame(1, preg_match($pattern, $response->getContent()), 'The saved appointment add-on should render as a checked POS add-on.');
    }

    public function test_cashier_can_open_client_reception(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-27 12:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $this->customer();
        $this->service();
        $therapist = $this->therapist();
        $this->schedule($therapist, '2026-11-27');

        $this->actingAs($cashier)->get('/appointments')
            ->assertOk()
            ->assertSee('Client Reception')
            ->assertSee('Walk-In')
            ->assertSee('Appointment')
            ->assertSee('Therapist Availability Checker')
            ->assertSee('id="availability-checker-form"', false);
    }

    public function test_customer_search_returns_at_most_five_saved_matches(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        foreach (range(1, 7) as $number) {
            $this->customer(['customer_name' => "Search Match {$number}", 'contact_number' => '0917'.str_pad((string) $number, 7, '0', STR_PAD_LEFT)]);
        }

        $response = $this->actingAs($cashier)->getJson(route('customers.search', ['q' => 'Search Match']));

        $response->assertOk();
        $this->assertCount(5, $response->json());
        $this->assertLessThanOrEqual(5, count($response->json()));
    }

    /** @param array<string, mixed> $attributes */
    private function customer(array $attributes = []): Customer
    {
        static $nextContact = 1000000;

        return Customer::create(array_merge([
            'customer_name' => 'Reception Customer',
            'contact_number' => '0917'.str_pad((string) $nextContact++, 7, '0', STR_PAD_LEFT),
        ], $attributes));
    }

    /** @param array<string, mixed> $attributes */
    private function service(array $attributes = []): Service
    {
        return Service::create(array_merge([
            'service_name' => 'Swedish Massage',
            'duration' => 60,
            'happy_hour_price' => 300,
            'regular_price' => 400,
        ], $attributes));
    }

    /** @param array<string, mixed> $attributes */
    private function therapist(array $attributes = []): Therapist
    {
        return Therapist::create(array_merge([
            'therapist_name' => 'Reception Therapist',
            'contact_number' => '09181234567',
            'availability_status' => 'available',
        ], $attributes));
    }

    private function schedule(Therapist $therapist, string $date): TherapistSchedule
    {
        return TherapistSchedule::create([
            'therapist_id' => $therapist->id,
            'schedule_date' => $date,
            'start_time' => '11:00:00',
            'end_time' => '23:00:00',
        ]);
    }

    /** @return array<string, int|string> */
    private function walkInInput(Customer $customer, Service $service, Therapist $therapist): array
    {
        return [
            'appointment_type' => 'walk_in',
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
        ];
    }
}
