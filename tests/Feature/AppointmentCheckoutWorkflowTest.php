<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Appointment;
use App\Models\Commission;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\TherapistSchedule;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppointmentCheckoutWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_can_book_check_in_checkout_and_retrieve_the_receipt_and_commission(): void
    {
        $this->travelTo('2026-11-27 09:00:00');

        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create([
            'customer_name' => 'End-to-End Customer',
            'contact_number' => '09171234567',
        ]);
        $service = Service::create([
            'service_name' => 'Swedish Massage',
            'duration' => 60,
            'happy_hour_price' => 300,
            'regular_price' => 350,
        ]);
        $addon = Addon::create(['addon_name' => 'Aromatherapy', 'price' => 40]);
        $therapist = Therapist::create([
            'therapist_name' => 'End-to-End Therapist',
            'availability_status' => 'available',
        ]);
        TherapistSchedule::create([
            'therapist_id' => $therapist->id,
            'schedule_date' => '2026-11-27',
            'start_time' => '10:00:00',
            'end_time' => '23:00:00',
        ]);

        $this->actingAs($cashier)
            ->post(route('appointments.store'), [
                'customer_id' => $customer->id,
                'service_id' => $service->id,
                'therapist_id' => $therapist->id,
                'appointment_date' => '2026-11-27',
                'appointment_time' => '11:00',
            ])
            ->assertRedirect(route('appointments', ['date' => '2026-11-27']))
            ->assertSessionHas('success', 'Appointment created successfully.');

        $appointment = Appointment::query()->where('customer_id', $customer->id)->firstOrFail();
        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'reserved_price' => 300,
            'appointment_status' => 'pending',
        ]);

        foreach (['confirmed', 'arrived', 'in_service'] as $status) {
            $this->patch(route('appointments.status', $appointment), ['status' => $status])
                ->assertRedirect(route('appointments', ['date' => '2026-11-27']));

            $this->assertSame($status, $appointment->fresh()->appointment_status);
        }

        $this->get(route('pos', ['appointment' => $appointment->id]))
            ->assertOk()
            ->assertViewIs('pos')
            ->assertSee('End-to-End Customer')
            ->assertSee('Swedish Massage');

        $response = $this->post(route('pos.store'), [
            'appointment_id' => $appointment->id,
            'customer_id' => $customer->id,
            'payment_method' => 'cash',
            'amount_paid' => 400,
            'lines' => [[
                'service_id' => $service->id,
                'therapist_id' => $therapist->id,
                'addons' => [$addon->id],
            ]],
        ]);

        $transaction = Transaction::query()->where('appointment_id', $appointment->id)->firstOrFail();
        $detail = $transaction->details()->firstOrFail();

        $response->assertRedirect(route('pos.receipt', $transaction));
        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'total_amount' => 340,
            'amount_paid' => 400,
            'change_amount' => 60,
            'payment_method' => 'cash',
        ]);
        $this->assertDatabaseHas('transaction_details', [
            'id' => $detail->id,
            'service_price' => 300,
            'subtotal' => 340,
        ]);
        $this->assertDatabaseHas('detail_addons', [
            'transaction_detail_id' => $detail->id,
            'addon_id' => $addon->id,
            'addon_price' => 40,
        ]);

        $commission = Commission::query()->where('transaction_detail_id', $detail->id)->firstOrFail();
        $this->assertDatabaseCount('commissions', 1);
        $this->assertDatabaseHas('commissions', [
            'id' => $commission->id,
            'transaction_detail_id' => $detail->id,
            'therapist_id' => $therapist->id,
            'commission_amount' => 204,
        ]);
        $this->assertSame('completed', $appointment->fresh()->appointment_status);
        $this->assertSame('available', $therapist->fresh()->availability_status);

        $this->get(route('pos.receipt', $transaction))
            ->assertOk()
            ->assertViewIs('pos-receipt')
            ->assertSee($transaction->receipt_number)
            ->assertSee('End-to-End Customer')
            ->assertSee('Aromatherapy')
            ->assertSee('Change');
    }
}
