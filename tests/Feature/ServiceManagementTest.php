<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\User;
use Database\Seeders\SpaMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ServiceManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_services_route_renders_database_services_and_addons_with_formatted_values(): void
    {
        Service::create([
            'service_name' => 'Database Massage',
            'duration' => 90,
            'happy_hour_price' => 300,
            'regular_price' => 450.5,
        ]);
        Service::create([
            'service_name' => 'Short Massage',
            'duration' => 45,
            'happy_hour_price' => null,
            'regular_price' => 250,
        ]);
        Addon::create(['addon_name' => 'Database Add-on', 'price' => 150]);

        $response = $this->actingAs($this->admin())->get('/services');

        $response->assertOk()
            ->assertViewIs('services')
            ->assertSee('Service Management')
            ->assertSee('Database Massage')
            ->assertSee('1.5 hrs')
            ->assertSee('45 mins')
            ->assertSee('₱300.00')
            ->assertSee('₱450.50')
            ->assertSee('Database Add-on')
            ->assertSee('₱150.00')
            ->assertSee('-', false)
            ->assertSee('Happy Hour:')
            ->assertSee('11:00 AM-4:00 PM.')
            ->assertSee('Regular:')
            ->assertSee('4:00 PM-11:00 PM.')
            ->assertDontSee('Swedish Massage')
            ->assertSee('Add Service');
    }

    public function test_existing_service_and_addon_edit_forms_require_save_confirmation(): void
    {
        Service::create([
            'service_name' => 'Combo (Swedish Massage + 1 Add-on)',
            'is_combo' => true,
            'duration' => 60,
            'happy_hour_price' => 400,
        ]);
        Addon::create(['addon_name' => 'Ventosa', 'price' => 150]);

        $this->actingAs($this->admin())->get(route('services'))
            ->assertOk()
            ->assertSee('id="service-form"', false)
            ->assertSee('id="service-form" method="POST" action="'.route('services.store').'" data-confirm-edit-save', false)
            ->assertSee('id="addon-form" method="POST" action="'.route('addons.store').'" data-confirm-edit-save', false);
    }

    public function test_seeded_services_show_availability_and_price_now_at_manila_times(): void
    {
        $this->seed(SpaMenuSeeder::class);
        $admin = $this->admin();

        try {
            foreach ([
                ['2026-12-12 13:00:00', 300.0, 400.0, null, null],
                ['2026-12-12 14:00:00', 300.0, 400.0, null, null],
                ['2026-12-12 15:59:00', 300.0, 400.0, null, null],
                ['2026-12-12 16:00:00', 350.0, null, 500.0, 400.0],
                ['2026-12-12 17:00:00', 350.0, null, 500.0, 400.0],
            ] as [$time, $swedishPrice, $comboPrice, $therapeuticPrice, $footPrice]) {
                Carbon::setTestNow(Carbon::parse($time, 'Asia/Manila'));

                $response = $this->actingAs($admin)->get(route('services'));
                $response->assertOk()
                    ->assertSee('Swedish Massage')
                    ->assertSee('Combo (Swedish Massage + 1 Add-on)')
                    ->assertSee('Therapeutic Massage')
                    ->assertSee('Foot Massage')
                    ->assertSee('All day')
                    ->assertSee('Happy Hour only, 11:00 AM-4:00 PM')
                    ->assertSee('Regular hours only, 4:00 PM-11:00 PM');

                $services = $response->viewData('services')->keyBy('service_name');
                $this->assertCount(4, $services);
                $this->assertSame($swedishPrice, $services->get('Swedish Massage')->current_price);
                $this->assertSame($comboPrice, $services->get('Combo (Swedish Massage + 1 Add-on)')->current_price);
                $this->assertSame($therapeuticPrice, $services->get('Therapeutic Massage')->current_price);
                $this->assertSame($footPrice, $services->get('Foot Massage')->current_price);
            }
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_admin_can_create_update_and_deactivate_a_service(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('services.store'), [
            'service_name' => 'New Massage',
            'is_combo' => true,
            'duration' => 60,
            'happy_hour_price' => 300,
            'regular_price' => 350,
        ])->assertRedirect(route('services'))
            ->assertSessionHas('success', 'Service added successfully.');

        $service = Service::query()->where('service_name', 'New Massage')->firstOrFail();
        $this->assertModelExists($service);
        $this->assertTrue($service->is_combo);

        $this->actingAs($admin)->put(route('services.update', $service), [
            'service_name' => 'Updated Massage',
            'duration' => 90,
            'happy_hour_price' => null,
            'regular_price' => 425,
        ])->assertRedirect(route('services'))
            ->assertSessionHas('success', 'Service updated successfully.');

        $this->assertDatabaseHas('services', [
            'id' => $service->id,
            'service_name' => 'Updated Massage',
            'is_combo' => false,
            'duration' => 90,
            'happy_hour_price' => null,
            'regular_price' => 425,
        ]);

        $this->actingAs($admin)->delete(route('services.destroy', $service))
            ->assertRedirect(route('services'))
            ->assertSessionHas('success', 'Service deactivated successfully.');

        $this->assertDatabaseHas('services', ['id' => $service->id, 'is_active' => false]);
        $this->assertModelExists($service);

        $this->actingAs($admin)->patch(route('services.toggle', $service))
            ->assertRedirect(route('services'))
            ->assertSessionHas('success', 'Service activated successfully.');

        $this->assertDatabaseHas('services', ['id' => $service->id, 'is_active' => true]);
    }

    public function test_service_requires_at_least_one_price(): void
    {
        $response = $this->actingAs($this->admin())->from(route('services'))->post(route('services.store'), [
            'service_name' => 'Unpriced Massage',
            'duration' => 60,
            'happy_hour_price' => null,
            'regular_price' => null,
        ]);

        $response->assertRedirect(route('services'))
            ->assertSessionHasErrors(['happy_hour_price', 'regular_price']);

        $this->assertDatabaseMissing('services', ['service_name' => 'Unpriced Massage']);
    }

    public function test_service_rejects_negative_prices(): void
    {
        $this->actingAs($this->admin())->from(route('services'))->post(route('services.store'), [
            'service_name' => 'Negative Price Massage',
            'duration' => 60,
            'happy_hour_price' => -1,
            'regular_price' => 350,
        ])->assertRedirect(route('services'))
            ->assertSessionHasErrors('happy_hour_price');

        $this->assertDatabaseMissing('services', ['service_name' => 'Negative Price Massage']);
    }

    #[DataProvider('unrepresentableServicePrices')]
    public function test_service_writes_reject_prices_the_database_cannot_represent(string $operation, string $price): void
    {
        $admin = $this->admin();
        $service = Service::create([
            'service_name' => 'Existing Massage',
            'duration' => 60,
            'happy_hour_price' => 300,
            'regular_price' => 350,
        ]);
        $payload = [
            'service_name' => 'Submitted Massage',
            'duration' => 60,
            'happy_hour_price' => $price,
            'regular_price' => 350,
        ];

        if ($operation === 'store') {
            $response = $this->actingAs($admin)->from(route('services'))->post(route('services.store'), $payload);
        } else {
            $response = $this->actingAs($admin)->from(route('services'))->put(route('services.update', $service), $payload);
        }

        $response->assertRedirect(route('services'))
            ->assertSessionHasErrors('happy_hour_price');

        $this->assertDatabaseHas('services', [
            'id' => $service->id,
            'service_name' => 'Existing Massage',
            'happy_hour_price' => 300,
            'regular_price' => 350,
        ]);
        $this->assertDatabaseMissing('services', ['service_name' => 'Submitted Massage']);
    }

    public static function unrepresentableServicePrices(): array
    {
        return [
            'store rejects fractional cents' => ['store', '300.001'],
            'store rejects values beyond decimal precision' => ['store', '100000000'],
            'update rejects fractional cents' => ['update', '300.001'],
            'update rejects values beyond decimal precision' => ['update', '100000000'],
        ];
    }

    public function test_service_with_appointment_history_can_be_deactivated_without_deleting_history(): void
    {
        $admin = $this->admin();
        $service = Service::create([
            'service_name' => 'Booked Massage',
            'duration' => 60,
            'regular_price' => 350,
        ]);
        $customer = Customer::create(['customer_name' => 'Test Customer']);
        $therapist = Therapist::create(['therapist_name' => 'Test Therapist']);

        Appointment::create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'service_id' => $service->id,
            'user_id' => $admin->id,
            'appointment_date' => '2026-12-01',
            'appointment_time' => '10:00:00',
            'reserved_price' => 350,
        ]);

        $this->actingAs($admin)->delete(route('services.destroy', $service))
            ->assertRedirect(route('services'))
            ->assertSessionHas('success', 'Service deactivated successfully.');

        $this->assertDatabaseHas('services', ['id' => $service->id, 'is_active' => false]);
        $this->assertSame($service->id, Appointment::query()->firstOrFail()->service->id);
    }

    public function test_service_with_transaction_history_can_be_deactivated_without_deleting_history(): void
    {
        $admin = $this->admin();
        $service = Service::create([
            'service_name' => 'Sold Massage',
            'duration' => 60,
            'regular_price' => 350,
        ]);
        $customer = Customer::create(['customer_name' => 'Test Customer']);
        $therapist = Therapist::create(['therapist_name' => 'Test Therapist']);
        $transaction = Transaction::create([
            'customer_id' => $customer->id,
            'user_id' => $admin->id,
            'transaction_date' => '2026-11-27 10:00:00',
            'total_amount' => 350,
            'amount_paid' => 350,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'service_price' => 350,
            'quantity' => 1,
            'subtotal' => 350,
        ]);

        $this->actingAs($admin)->delete(route('services.destroy', $service))
            ->assertRedirect(route('services'))
            ->assertSessionHas('success', 'Service deactivated successfully.');

        $this->assertDatabaseHas('services', ['id' => $service->id, 'is_active' => false]);
        $this->assertSame($service->id, TransactionDetail::query()->firstOrFail()->service->id);
    }

    public function test_inactive_services_are_visible_to_admin_but_hidden_from_booking_and_pos_choices(): void
    {
        $admin = $this->admin();
        $cashier = User::factory()->create(['role' => 'cashier']);
        $activeService = Service::create([
            'service_name' => 'Active Massage',
            'duration' => 60,
            'regular_price' => 350,
        ]);
        $inactiveService = Service::create([
            'service_name' => 'Inactive Massage',
            'duration' => 60,
            'regular_price' => 350,
            'is_active' => false,
        ]);

        $this->actingAs($admin)->get(route('services'))
            ->assertOk()
            ->assertSee('Active Massage')
            ->assertSee('Inactive Massage')
            ->assertSee('Inactive');

        $appointments = $this->actingAs($cashier)->get(route('appointments'));
        $appointments->assertOk();
        $this->assertSame([$activeService->id], $appointments->viewData('services')->modelKeys());

        $pos = $this->actingAs($cashier)->get(route('pos'));
        $pos->assertOk();
        $this->assertSame([$activeService->id], $pos->viewData('services')->modelKeys());
        $this->assertModelExists($inactiveService);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }
}
