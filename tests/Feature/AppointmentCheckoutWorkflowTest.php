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
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AppointmentCheckoutWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_ending_session_early_frees_remaining_time_for_a_new_booking_at_minute_35(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 11:30:00', 'Asia/Manila'));
        $fixture = $this->createEarlyEndAppointment();

        $this->actingAs($fixture['cashier'])
            ->get(route('appointments', ['date' => '2026-11-27']))
            ->assertOk()
            ->assertSee('End Session Early')
            ->assertSee('Full session pricing still applies.');

        $this->patch(route('appointments.end-early', $fixture['appointment']), [
            'early_end_reason' => 'Customer requested a shorter session.',
        ])->assertRedirect(route('appointments', ['date' => '2026-11-27']))
            ->assertSessionHas('success');

        $endedAppointment = $fixture['appointment']->fresh();
        $this->assertSame('service_finished', $endedAppointment->appointment_status);
        $this->assertSame('2026-11-27 03:30:00', $endedAppointment->actual_ended_at->format('Y-m-d H:i:s'));
        $this->assertSame('Customer requested a shorter session.', $endedAppointment->early_end_reason);
        $this->assertSame(420.0, (float) $endedAppointment->reserved_price);
        $this->assertSame('available', $fixture['therapist']->fresh()->availability_status);
        $this->get(route('appointments', ['date' => '2026-11-27']))
            ->assertOk()
            ->assertSee('Ended Early')
            ->assertSee('Customer requested a shorter session.');
        $this->assertDatabaseHas('appointment_addons', [
            'appointment_id' => $endedAppointment->id,
            'addon_id' => $fixture['addon']->id,
            'addon_price' => 35,
        ]);

        $newCustomer = Customer::create(['customer_name' => 'Minute 35 Customer']);
        $this->post(route('appointments.store'), [
            'customer_id' => $newCustomer->id,
            'service_id' => $fixture['service']->id,
            'therapist_id' => $fixture['therapist']->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '11:35',
        ])->assertRedirect(route('appointments', ['date' => '2026-11-27']));

        $this->assertDatabaseHas('appointments', [
            'customer_id' => $newCustomer->id,
            'therapist_id' => $fixture['therapist']->id,
            'appointment_time' => '11:35',
            'appointment_status' => 'pending',
        ]);
    }

    public function test_early_finished_appointment_keeps_original_price_snapshots_for_pos_checkout(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 11:30:00', 'Asia/Manila'));
        $fixture = $this->createEarlyEndAppointment();
        $this->actingAs($fixture['cashier'])
            ->patch(route('appointments.end-early', $fixture['appointment']), [
                'early_end_reason' => 'Customer felt unwell.',
            ])
            ->assertRedirect(route('appointments', ['date' => '2026-11-27']));

        $this->get(route('pos', ['appointment' => $fixture['appointment']->id]))
            ->assertOk()
            ->assertViewIs('pos');

        $this->post(route('pos.store'), [
            'appointment_id' => $fixture['appointment']->id,
            'customer_id' => $fixture['customer']->id,
            'payment_method' => 'cash',
            'amount_paid' => 500,
            'lines' => [[
                'service_id' => $fixture['service']->id,
                'therapist_id' => $fixture['therapist']->id,
                'addons' => [$fixture['addon']->id],
            ]],
        ])->assertRedirect();

        $transaction = Transaction::query()
            ->where('appointment_id', $fixture['appointment']->id)
            ->firstOrFail();
        $detail = $transaction->details()->firstOrFail();

        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'total_amount' => 455,
        ]);
        $this->assertDatabaseHas('transaction_details', [
            'id' => $detail->id,
            'service_price' => 420,
            'subtotal' => 455,
        ]);
        $this->assertDatabaseHas('detail_addons', [
            'transaction_detail_id' => $detail->id,
            'addon_id' => $fixture['addon']->id,
            'addon_price' => 35,
        ]);
        $this->assertDatabaseHas('appointment_addons', [
            'appointment_id' => $fixture['appointment']->id,
            'addon_id' => $fixture['addon']->id,
            'addon_price' => 35,
        ]);
        $this->assertSame('completed', $fixture['appointment']->fresh()->appointment_status);
        $this->assertSame('2026-11-27 03:30:00', $fixture['appointment']->fresh()->actual_ended_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('commissions', 1);
    }

    public function test_waiving_charge_early_cancels_the_session_and_excludes_it_from_pos(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 11:30:00', 'Asia/Manila'));
        $fixture = $this->createEarlyEndAppointment();

        $this->actingAs($fixture['cashier'])
            ->patch(route('appointments.end-early', $fixture['appointment']), [
                'waive_charge' => '1',
            ])
            ->assertRedirect(route('appointments', ['date' => '2026-11-27']))
            ->assertSessionHas('success');

        $this->assertSame('cancelled', $fixture['appointment']->fresh()->appointment_status);
        $this->assertNotNull($fixture['appointment']->fresh()->actual_ended_at);
        $this->assertNull($fixture['appointment']->fresh()->early_end_reason);
        $this->assertSame(420.0, (float) $fixture['appointment']->fresh()->reserved_price);
        $this->assertSame('available', $fixture['therapist']->fresh()->availability_status);
        $this->get(route('pos', ['appointment' => $fixture['appointment']->id]))
            ->assertRedirect(route('appointments'))
            ->assertSessionHas('error', 'This appointment was cancelled.');
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('commissions', 0);
    }

    public function test_ending_early_rejects_an_appointment_that_is_not_arrived_or_in_service(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 11:30:00', 'Asia/Manila'));
        $fixture = $this->createEarlyEndAppointment();
        $fixture['appointment']->update(['appointment_status' => 'pending']);
        $fixture['therapist']->update(['availability_status' => 'available']);

        $this->actingAs($fixture['cashier'])
            ->from(route('appointments'))
            ->patch(route('appointments.end-early', $fixture['appointment']), [
                'early_end_reason' => 'Should not be accepted.',
            ])
            ->assertRedirect(route('appointments'))
            ->assertSessionHas('error', 'Only unpaid arrived or in-service appointments can be ended early.');

        $this->assertSame('pending', $fixture['appointment']->fresh()->appointment_status);
        $this->assertNull($fixture['appointment']->fresh()->actual_ended_at);
        $this->assertSame('available', $fixture['therapist']->fresh()->availability_status);
    }

    public function test_cashier_can_book_check_in_checkout_and_retrieve_the_receipt_and_commission(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 09:00:00', 'Asia/Manila'));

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

    /**
     * @return array{cashier: User, customer: Customer, service: Service, addon: Addon, therapist: Therapist, appointment: Appointment}
     */
    private function createEarlyEndAppointment(): array
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Early End Customer']);
        $service = Service::create([
            'service_name' => 'Ninety Minute Massage',
            'duration' => 90,
            'happy_hour_price' => 400,
            'regular_price' => 420,
        ]);
        $addon = Addon::create(['addon_name' => 'Early End Add-on', 'price' => 55]);
        $therapist = Therapist::create([
            'therapist_name' => 'Early End Therapist',
            'availability_status' => 'in_service',
        ]);
        TherapistSchedule::create([
            'therapist_id' => $therapist->id,
            'schedule_date' => '2026-11-27',
            'start_time' => '10:00:00',
            'end_time' => '23:00:00',
        ]);
        $appointment = Appointment::create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'service_id' => $service->id,
            'user_id' => $cashier->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '11:00:00',
            'reserved_price' => 420,
            'appointment_status' => 'in_service',
        ]);
        $appointment->addons()->sync([
            $addon->id => ['addon_price' => 35, 'is_included' => false],
        ]);

        return compact('cashier', 'customer', 'service', 'addon', 'therapist', 'appointment');
    }
}
