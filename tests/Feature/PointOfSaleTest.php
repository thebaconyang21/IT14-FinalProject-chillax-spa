<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Appointment;
use App\Models\Commission;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class PointOfSaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_pos_route_renders_service_picker_and_payment_summary(): void
    {
        $this->seed(DemoSeeder::class);
        $customer = Customer::query()->where('customer_name', 'Maria Santos')->firstOrFail();

        $response = $this->actingAs(User::query()->where('username', 'cashier')->firstOrFail())->get('/pos');

        $response->assertOk()
            ->assertViewIs('pos')
            ->assertSee('Point of Sale')
            ->assertSee($customer->customer_name)
            ->assertSee($customer->contact_number)
            ->assertSee('Swedish Massage')
            ->assertSee('Ventosa')
            ->assertSee('Happy Hour: 11:00 AM - 4:00 PM')
            ->assertSee('Order Summary')
            ->assertSee('E-cash')
            ->assertSee('+ Add another service')
            ->assertSee('Process Payment')
            ->assertSee('Print Receipt');
    }

    public function test_combo_checkout_requires_an_addon_before_pricing(): void
    {
        $this->travelTo(Carbon::parse('2026-11-30 12:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Combo Customer']);
        $combo = Service::create([
            'service_name' => 'Combo (Swedish Massage + 1 Add-on)',
            'duration' => 60,
            'happy_hour_price' => 400,
        ]);
        $therapist = Therapist::create(['therapist_name' => 'Combo Therapist']);

        $this->actingAs($cashier)
            ->from(route('pos'))
            ->post(route('pos.store'), [
                'customer_id' => $customer->id,
                'payment_method' => 'cash',
                'amount_paid' => 400,
                'lines' => [[
                    'service_id' => $combo->id,
                    'therapist_id' => $therapist->id,
                ]],
            ])
            ->assertRedirect(route('pos'))
            ->assertSessionHasErrors([
                'lines' => 'Select at least one add-on for the combo service.',
            ]);

        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_pos_exposes_ready_appointment_details_for_customer_selection(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Appointment Customer']);
        $service = Service::create([
            'service_name' => 'Reserved Massage',
            'duration' => 60,
            'regular_price' => 500,
        ]);
        $therapist = Therapist::create(['therapist_name' => 'Reserved Therapist']);
        $addon = Addon::create(['addon_name' => 'Hot Stone', 'price' => 100]);
        $appointment = Appointment::create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'service_id' => $service->id,
            'user_id' => $cashier->id,
            'appointment_date' => '2026-11-30',
            'appointment_time' => '12:00:00',
            'reserved_price' => 450,
            'appointment_status' => 'in_service',
        ]);
        $appointment->addons()->attach($addon);

        $response = $this->actingAs($cashier)->get(route('pos'))->assertOk();

        $this->assertSame([
            'id' => $appointment->id,
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'service_name' => 'Reserved Massage',
            'therapist_id' => $therapist->id,
            'therapist_name' => 'Reserved Therapist',
            'appointment_date' => '2026-11-30',
            'appointment_time' => '12:00',
            'reserved_price' => 450.0,
            'addon_ids' => [$addon->id],
        ], $response->viewData('posAppointments')->first());
    }

    public function test_appointment_checkout_uses_reserved_price_and_completes_the_appointment(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Checkout Customer']);
        $service = Service::create([
            'service_name' => 'Massage',
            'duration' => 60,
            'happy_hour_price' => 750,
            'regular_price' => 900,
        ]);
        $addon = Addon::create(['addon_name' => 'Aromatherapy', 'price' => 100]);
        $therapist = Therapist::create(['therapist_name' => 'Checkout Therapist']);
        $appointment = Appointment::create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'service_id' => $service->id,
            'user_id' => $cashier->id,
            'appointment_date' => '2026-11-30',
            'appointment_time' => '10:00:00',
            'reserved_price' => 500,
            'appointment_status' => 'arrived',
        ]);

        $this->actingAs($cashier)
            ->get(route('pos'))
            ->assertOk()
            ->assertSee('data-pos-appointment="'.$appointment->id.'"', false);

        $response = $this->actingAs($cashier)->post(route('pos.store'), [
            'appointment_id' => $appointment->id,
            'customer_id' => $customer->id,
            'payment_method' => 'cash',
            'amount_paid' => 700,
            'lines' => [[
                'service_id' => $service->id,
                'therapist_id' => $therapist->id,
                'addons' => [$addon->id],
            ]],
        ])->assertRedirect();

        $transaction = Transaction::query()->where('appointment_id', $appointment->id)->firstOrFail();
        $detail = $transaction->details()->firstOrFail();

        $response->assertRedirect(route('pos.receipt', $transaction));
        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'payment_status' => 'paid',
            'payment_method' => 'cash',
            'total_amount' => 600,
            'amount_paid' => 700,
            'change_amount' => 100,
        ]);
        $this->assertDatabaseHas('transaction_details', [
            'id' => $detail->id,
            'transaction_id' => $transaction->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'service_price' => 500,
            'subtotal' => 600,
        ]);
        $this->assertDatabaseHas('detail_addons', [
            'transaction_detail_id' => $detail->id,
            'addon_id' => $addon->id,
            'addon_price' => 100,
        ]);
        $this->assertDatabaseHas('commissions', [
            'transaction_detail_id' => $detail->id,
            'therapist_id' => $therapist->id,
            'commission_amount' => 360,
        ]);
        $this->assertSame('completed', $appointment->fresh()->appointment_status);

        $this->actingAs($cashier)
            ->get(route('pos.receipt', $transaction))
            ->assertOk()
            ->assertViewIs('pos-receipt')
            ->assertSee($transaction->receipt_number)
            ->assertSee('Aromatherapy')
            ->assertSee('Change');

        $this->actingAs($cashier)
            ->get(route('pos'))
            ->assertOk()
            ->assertDontSee('data-pos-appointment="'.$appointment->id.'"', false);
    }

    public function test_cash_checkout_rejects_an_amount_below_the_total(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Underpaid Customer']);
        $service = Service::create([
            'service_name' => 'Massage',
            'duration' => 60,
            'regular_price' => 500,
        ]);
        $therapist = Therapist::create(['therapist_name' => 'Checkout Therapist']);
        $appointment = Appointment::create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'service_id' => $service->id,
            'user_id' => $cashier->id,
            'appointment_date' => '2026-11-30',
            'appointment_time' => '10:00:00',
            'reserved_price' => 500,
            'appointment_status' => 'arrived',
        ]);

        $this->actingAs($cashier)
            ->from(route('pos', ['appointment' => $appointment->id]))
            ->post(route('pos.store'), [
                'appointment_id' => $appointment->id,
                'customer_id' => $customer->id,
                'payment_method' => 'cash',
                'amount_paid' => 499,
                'lines' => [[
                    'service_id' => $service->id,
                    'therapist_id' => $therapist->id,
                ]],
            ])
            ->assertRedirect(route('pos', ['appointment' => $appointment->id]))
            ->assertSessionHasErrors(['amount_paid']);

        $this->assertDatabaseCount('transactions', 0);
        $this->assertSame('arrived', $appointment->fresh()->appointment_status);
    }

    public function test_cash_checkout_accepts_payment_equal_to_total_with_zero_change(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Exact Payment Customer']);
        $service = Service::create([
            'service_name' => 'Massage',
            'duration' => 60,
            'regular_price' => 500,
        ]);
        $therapist = Therapist::create(['therapist_name' => 'Checkout Therapist']);
        $appointment = Appointment::create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'service_id' => $service->id,
            'user_id' => $cashier->id,
            'appointment_date' => '2026-11-30',
            'appointment_time' => '10:00:00',
            'reserved_price' => 500,
            'appointment_status' => 'arrived',
        ]);

        $response = $this->actingAs($cashier)->post(route('pos.store'), [
            'appointment_id' => $appointment->id,
            'customer_id' => $customer->id,
            'payment_method' => 'cash',
            'amount_paid' => 500.00,
            'lines' => [[
                'service_id' => $service->id,
                'therapist_id' => $therapist->id,
            ]],
        ]);
        $transaction = Transaction::query()->where('appointment_id', $appointment->id)->firstOrFail();

        $response->assertRedirect(route('pos.receipt', $transaction));
        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'total_amount' => 500.00,
            'amount_paid' => 500.00,
            'change_amount' => 0.00,
        ]);
    }

    public function test_cash_checkout_rejects_payment_one_cent_below_total_with_validation_message(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'One Cent Short Customer']);
        $service = Service::create([
            'service_name' => 'Massage',
            'duration' => 60,
            'regular_price' => 500,
        ]);
        $therapist = Therapist::create(['therapist_name' => 'Checkout Therapist']);
        $appointment = Appointment::create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'service_id' => $service->id,
            'user_id' => $cashier->id,
            'appointment_date' => '2026-11-30',
            'appointment_time' => '10:00:00',
            'reserved_price' => 500,
            'appointment_status' => 'arrived',
        ]);

        $response = $this->actingAs($cashier)
            ->from(route('pos', ['appointment' => $appointment->id]))
            ->post(route('pos.store'), [
                'appointment_id' => $appointment->id,
                'customer_id' => $customer->id,
                'payment_method' => 'cash',
                'amount_paid' => 499.99,
                'lines' => [[
                    'service_id' => $service->id,
                    'therapist_id' => $therapist->id,
                ]],
            ]);

        $response->assertRedirect(route('pos', ['appointment' => $appointment->id]))
            ->assertSessionHasErrors([
                'amount_paid' => 'Amount paid is less than the total.',
            ]);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_walk_in_checkout_saves_multiple_service_and_addon_price_snapshots(): void
    {
        $this->travelTo(Carbon::parse('2026-11-30 12:00:00', 'Asia/Manila'));

        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Walk-In Customer']);
        $firstService = Service::create([
            'service_name' => 'Massage',
            'duration' => 60,
            'happy_hour_price' => 300,
            'regular_price' => 500,
        ]);
        $secondService = Service::create([
            'service_name' => 'Foot Therapy',
            'duration' => 30,
            'happy_hour_price' => 200,
            'regular_price' => 400,
        ]);
        $firstAddon = Addon::create(['addon_name' => 'Aromatherapy', 'price' => 25]);
        $secondAddon = Addon::create(['addon_name' => 'Hot Stones', 'price' => 15]);
        $thirdAddon = Addon::create(['addon_name' => 'Herbal Compress', 'price' => 40]);
        $firstTherapist = Therapist::create([
            'therapist_name' => 'Therapist One',
            'availability_status' => 'available',
        ]);
        $secondTherapist = Therapist::create([
            'therapist_name' => 'Therapist Two',
            'availability_status' => 'available',
        ]);

        $this->actingAs($cashier)->post(route('pos.store'), [
            'customer_id' => $customer->id,
            'payment_method' => 'ecash',
            'amount_paid' => 580,
            'lines' => [
                [
                    'service_id' => $firstService->id,
                    'therapist_id' => $firstTherapist->id,
                    'addons' => [$firstAddon->id, $secondAddon->id],
                ],
                [
                    'service_id' => $secondService->id,
                    'therapist_id' => $secondTherapist->id,
                    'addons' => [$thirdAddon->id],
                ],
            ],
        ])->assertRedirect();

        $transaction = Transaction::query()->whereNull('appointment_id')->firstOrFail();
        $firstDetail = $transaction->details()->where('service_id', $firstService->id)->firstOrFail();
        $secondDetail = $transaction->details()->where('service_id', $secondService->id)->firstOrFail();

        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'appointment_id' => null,
            'total_amount' => 580,
            'payment_method' => 'ecash',
            'amount_paid' => 580,
            'change_amount' => 0,
        ]);
        $this->assertDatabaseCount('transaction_details', 2);
        $this->assertDatabaseHas('transaction_details', [
            'id' => $firstDetail->id,
            'service_price' => 300,
            'subtotal' => 340,
        ]);
        $this->assertDatabaseHas('transaction_details', [
            'id' => $secondDetail->id,
            'service_price' => 200,
            'subtotal' => 240,
        ]);
        $this->assertDatabaseCount('commissions', 2);
        $this->assertDatabaseHas('commissions', [
            'transaction_detail_id' => $firstDetail->id,
            'therapist_id' => $firstTherapist->id,
            'commission_amount' => 204,
        ]);
        $this->assertDatabaseHas('commissions', [
            'transaction_detail_id' => $secondDetail->id,
            'therapist_id' => $secondTherapist->id,
            'commission_amount' => 144,
        ]);
        $this->assertDatabaseCount('detail_addons', 3);
        $this->assertDatabaseHas('detail_addons', [
            'transaction_detail_id' => $firstDetail->id,
            'addon_id' => $firstAddon->id,
            'addon_price' => 25,
        ]);
        $this->assertDatabaseHas('detail_addons', [
            'transaction_detail_id' => $firstDetail->id,
            'addon_id' => $secondAddon->id,
            'addon_price' => 15,
        ]);
        $this->assertDatabaseHas('detail_addons', [
            'transaction_detail_id' => $secondDetail->id,
            'addon_id' => $thirdAddon->id,
            'addon_price' => 40,
        ]);

        $firstService->update(['happy_hour_price' => 900, 'regular_price' => 1000]);
        $secondService->update(['happy_hour_price' => 800, 'regular_price' => 900]);
        $firstAddon->update(['price' => 80]);
        $secondAddon->update(['price' => 70]);
        $thirdAddon->update(['price' => 60]);

        $this->assertDatabaseHas('transaction_details', [
            'id' => $firstDetail->id,
            'service_price' => 300,
            'subtotal' => 340,
        ]);
        $this->assertDatabaseHas('transaction_details', [
            'id' => $secondDetail->id,
            'service_price' => 200,
            'subtotal' => 240,
        ]);
        $this->assertDatabaseHas('detail_addons', [
            'transaction_detail_id' => $firstDetail->id,
            'addon_id' => $firstAddon->id,
            'addon_price' => 25,
        ]);
        $this->assertDatabaseHas('detail_addons', [
            'transaction_detail_id' => $firstDetail->id,
            'addon_id' => $secondAddon->id,
            'addon_price' => 15,
        ]);
        $this->assertDatabaseHas('detail_addons', [
            'transaction_detail_id' => $secondDetail->id,
            'addon_id' => $thirdAddon->id,
            'addon_price' => 40,
        ]);
    }

    public function test_checkout_rolls_back_every_record_when_commission_creation_fails(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Rollback Customer']);
        $service = Service::create([
            'service_name' => 'Massage',
            'duration' => 60,
            'regular_price' => 500,
        ]);
        $addon = Addon::create(['addon_name' => 'Aromatherapy', 'price' => 100]);
        $therapist = Therapist::create(['therapist_name' => 'Rollback Therapist']);
        $therapist->update(['availability_status' => 'in_service']);
        $appointment = Appointment::create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'service_id' => $service->id,
            'user_id' => $cashier->id,
            'appointment_date' => '2026-11-30',
            'appointment_time' => '10:00:00',
            'reserved_price' => 500,
            'appointment_status' => 'in_service',
        ]);
        Event::listen('eloquent.creating: '.Commission::class, function (Commission $commission): void {
            throw new \RuntimeException('Simulated commission persistence failure.');
        });

        $this->actingAs($cashier)
            ->from(route('pos', ['appointment' => $appointment->id]))
            ->post(route('pos.store'), [
                'appointment_id' => $appointment->id,
                'customer_id' => $customer->id,
                'payment_method' => 'cash',
                'amount_paid' => 600,
                'lines' => [[
                    'service_id' => $service->id,
                    'therapist_id' => $therapist->id,
                    'addons' => [$addon->id],
                ]],
            ])
            ->assertRedirect(route('pos', ['appointment' => $appointment->id]))
            ->assertSessionHasErrors(['pos']);

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('transaction_details', 0);
        $this->assertDatabaseCount('detail_addons', 0);
        $this->assertDatabaseCount('commissions', 0);
        $this->assertSame('in_service', $appointment->fresh()->appointment_status);
        $this->assertSame('in_service', $therapist->fresh()->availability_status);
    }
}
