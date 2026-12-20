<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Commission;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\TherapistSchedule;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TherapistPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_therapist_portal_only_shows_the_linked_therapists_shifts_and_appointments(): void
    {
        $this->travelTo(Carbon::parse('2026-12-14 09:00:00', 'Asia/Manila'));
        [$user, $therapist] = $this->createLinkedTherapistUser();
        $otherTherapist = Therapist::create(['therapist_name' => 'Other Therapist']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $tomorrow = today('Asia/Manila')->addDay()->toDateString();

        TherapistSchedule::create([
            'therapist_id' => $therapist->id,
            'schedule_date' => $tomorrow,
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
        ]);
        TherapistSchedule::create([
            'therapist_id' => $otherTherapist->id,
            'schedule_date' => $tomorrow,
            'start_time' => '11:00:00',
            'end_time' => '18:00:00',
        ]);
        $this->createAppointment($therapist, $cashier, 'confirmed', 'My Customer');
        $this->createAppointment($otherTherapist, $cashier, 'confirmed', 'Other Customer');

        $response = $this->actingAs($user)->get(route('therapist.portal'));

        $response->assertOk()
            ->assertViewIs('therapist-portal')
            ->assertSee('My Weekly Duty Schedule')
            ->assertSee('My Daily Session Queue')
            ->assertSee('Add Duty Shift')
            ->assertSee('data-skeleton="therapist-portal"', false)
            ->assertSee('My Customer')
            ->assertDontSee('Other Customer')
            ->assertSee('9:00 AM')
            ->assertSee('10:00–11:00 AM')
            ->assertSee('Therapist');
    }

    public function test_day_week_and_month_calendar_views_show_own_appointments_as_occupied_periods(): void
    {
        [$user, $therapist] = $this->createLinkedTherapistUser();
        $otherTherapist = Therapist::create(['therapist_name' => 'Calendar Other Therapist']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $this->createAppointment($therapist, $cashier, 'confirmed', 'Calendar Own Customer');
        $this->createAppointment($otherTherapist, $cashier, 'confirmed', 'Calendar Other Customer');
        $today = Carbon::now('Asia/Manila')->toDateString();

        $this->actingAs($user)->get(route('therapist.portal', ['view' => 'day', 'date' => $today]))
            ->assertOk()
            ->assertSee('My Daily Schedule')
            ->assertSee('10:00 AM–11:00 AM')
            ->assertSee('Calendar Own Customer')
            ->assertDontSee('Calendar Other Customer');

        $this->get(route('therapist.portal', ['view' => 'week', 'date' => $today]))
            ->assertOk()
            ->assertSee('My Weekly Duty Schedule')
            ->assertSee('Calendar Own Customer')
            ->assertDontSee('Calendar Other Customer');

        $this->get(route('therapist.portal', ['view' => 'month', 'date' => $today]))
            ->assertOk()
            ->assertSee('My Monthly Schedule')
            ->assertSee('10:00–11:00 AM')
            ->assertSee('Calendar Own Customer')
            ->assertDontSee('Calendar Other Customer');
    }

    public function test_therapist_dashboard_summarizes_own_shift_status_next_appointment_and_request_counts(): void
    {
        $this->travelTo('2026-11-27 12:00:00');
        [$user, $therapist] = $this->createLinkedTherapistUser();
        $otherTherapist = Therapist::create(['therapist_name' => 'Dashboard Other Therapist']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        TherapistSchedule::create([
            'therapist_id' => $therapist->id,
            'schedule_date' => '2026-11-27',
            'shift_type' => 'afternoon',
            'start_time' => '11:00:00',
            'end_time' => '16:00:00',
        ]);
        $ownUpcoming = $this->createAppointment($therapist, $cashier, 'confirmed', 'Dashboard Own Customer');
        $ownUpcoming->update([
            'appointment_date' => '2026-11-28',
            'appointment_time' => '13:00:00',
        ]);
        $otherUpcoming = $this->createAppointment($otherTherapist, $cashier, 'confirmed', 'Dashboard Private Customer');
        $otherUpcoming->update(['appointment_date' => '2026-11-28']);

        foreach (['pending', 'approved'] as $status) {
            $therapist->scheduleRequests()->create([
                'user_id' => $user->id,
                'requested_date' => '2026-11-28',
                'request_type' => 'day_off',
                'reason' => 'Dashboard test',
                'status' => $status,
            ]);
        }

        $this->actingAs($user)->get(route('therapist.portal'))
            ->assertOk()
            ->assertSee('11:00 AM–4:00 PM')
            ->assertSee('Current status')
            ->assertSee('Available')
            ->assertSee('Next appointment')
            ->assertSee('Dashboard Own Customer')
            ->assertSee('1 pending')
            ->assertSee('1 approved')
            ->assertSee('View weekly overview')
            ->assertDontSee('Dashboard Private Customer');
    }

    public function test_therapist_history_includes_their_past_cancelled_appointments_and_excludes_other_therapists(): void
    {
        $this->travelTo('2026-11-27 12:00:00');
        [$user, $therapist] = $this->createLinkedTherapistUser();
        $otherTherapist = Therapist::create(['therapist_name' => 'History Other Therapist']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $ownHistory = $this->createAppointment($therapist, $cashier, 'cancelled', 'My Cancelled Customer');
        $ownHistory->update(['appointment_date' => '2026-11-26']);
        $otherHistory = $this->createAppointment($otherTherapist, $cashier, 'completed', 'Private History Customer');
        $otherHistory->update(['appointment_date' => '2026-11-26']);

        $this->actingAs($user)->get(route('therapist.portal'))
            ->assertOk()
            ->assertSee('Completed Appointment History')
            ->assertSee('My Cancelled Customer')
            ->assertSee('Cancelled')
            ->assertDontSee('Private History Customer');
    }

    public function test_therapist_can_start_and_finish_only_their_own_session(): void
    {
        [$user, $therapist] = $this->createLinkedTherapistUser();
        $cashier = User::factory()->create(['role' => 'cashier']);
        $appointment = $this->createAppointment($therapist, $cashier, 'arrived', 'Assigned Customer');

        $this->actingAs($user)
            ->from(route('therapist.portal'))
            ->patch(route('therapist.portal.appointments.status', $appointment), [
                'status' => 'in_service',
            ])
            ->assertRedirect(route('therapist.portal'))
            ->assertSessionHas('success', 'Session status updated successfully.');

        $this->assertSame('in_service', $appointment->fresh()->appointment_status);
        $this->assertSame('in_service', $therapist->fresh()->availability_status);

        $this->from(route('therapist.portal'))
            ->patch(route('therapist.portal.appointments.status', $appointment), [
                'status' => 'service_finished',
            ])
            ->assertRedirect(route('therapist.portal'))
            ->assertSessionHas('success', 'Session status updated successfully.');

        $this->assertSame('service_finished', $appointment->fresh()->appointment_status);
        $this->assertSame('available', $therapist->fresh()->availability_status);

        $this->actingAs($cashier)
            ->get(route('pos'))
            ->assertOk()
            ->assertSee('Assigned Customer')
            ->assertViewHas('readyAppointments', fn ($readyAppointments): bool => $readyAppointments->contains('id', $appointment->id));
    }

    public function test_therapist_can_optionally_waive_charge_when_ending_early(): void
    {
        $this->travelTo('2026-11-27 11:30:00');
        [$user, $therapist] = $this->createLinkedTherapistUser();
        $cashier = User::factory()->create(['role' => 'cashier']);
        $appointment = $this->createAppointment($therapist, $cashier, 'in_service', 'Waived Customer');
        $therapist->update(['availability_status' => 'in_service']);

        $this->actingAs($user)
            ->from(route('therapist.portal'))
            ->patch(route('therapist.portal.appointments.end-early', $appointment), [
                'waive_charge' => '1',
            ])
            ->assertRedirect(route('therapist.portal'))
            ->assertSessionHas('success');

        $this->assertSame('cancelled', $appointment->fresh()->appointment_status);
        $this->assertSame('available', $therapist->fresh()->availability_status);

        $this->actingAs($cashier)
            ->get(route('pos', ['appointment' => $appointment->id]))
            ->assertRedirect(route('appointments'))
            ->assertSessionHas('error', 'This appointment was cancelled.');
    }

    public function test_therapist_cannot_change_another_therapists_appointment(): void
    {
        [$user] = $this->createLinkedTherapistUser();
        $otherTherapist = Therapist::create(['therapist_name' => 'Another Therapist']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $appointment = $this->createAppointment($otherTherapist, $cashier, 'arrived', 'Private Customer');

        $this->actingAs($user)
            ->patch(route('therapist.portal.appointments.status', $appointment), [
                'status' => 'in_service',
            ])
            ->assertForbidden();

        $this->assertSame('arrived', $appointment->fresh()->appointment_status);
    }

    public function test_therapist_cannot_cancel_an_assigned_session_from_the_portal(): void
    {
        [$user, $therapist] = $this->createLinkedTherapistUser();
        $cashier = User::factory()->create(['role' => 'cashier']);
        $appointment = $this->createAppointment($therapist, $cashier, 'arrived', 'Assigned Customer');

        $this->actingAs($user)
            ->from(route('therapist.portal'))
            ->patch(route('therapist.portal.appointments.status', $appointment), [
                'status' => 'cancelled',
            ])
            ->assertRedirect(route('therapist.portal'))
            ->assertSessionHasErrors('status');

        $this->assertSame('arrived', $appointment->fresh()->appointment_status);
    }

    public function test_therapist_is_forbidden_from_admin_and_cashier_routes(): void
    {
        [$user] = $this->createLinkedTherapistUser();
        $cashier = User::factory()->create(['role' => 'cashier']);
        $therapist = $user->therapist;
        $appointment = $this->createAppointment($therapist, $cashier, 'arrived', 'Assigned Customer');

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertForbidden();
        $this->get('/appointments')->assertForbidden();
        $this->get('/customers')->assertForbidden();
        $this->get('/pos')->assertForbidden();
        $this->get('/transactions')->assertForbidden();
        $this->get('/users')->assertForbidden();
        $this->get('/services')->assertForbidden();
        $this->get('/reports')->assertForbidden();
        $this->get('/therapists')->assertForbidden();
        $this->post(route('pos.store'))->assertForbidden();
        $this->post(route('users.store'))->assertForbidden();
        $this->post(route('services.store'))->assertForbidden();
        $this->post(route('therapist-schedules.store'))->assertForbidden();
        $this->patch(route('appointments.status', $appointment), ['status' => 'in_service'])->assertForbidden();
        $this->get(route('therapist.portal'))->assertOk();
    }

    public function test_therapist_account_without_a_linked_profile_is_forbidden_from_the_portal(): void
    {
        $user = User::factory()->create(['role' => 'therapist']);

        $this->actingAs($user)
            ->get(route('therapist.portal'))
            ->assertForbidden();
    }

    public function test_therapist_schedule_changes_immediately_change_cashier_booking_availability(): void
    {
        $this->travelTo('2026-11-27 09:00:00');
        [$user, $therapist] = $this->createLinkedTherapistUser();
        $cashier = User::factory()->create(['role' => 'cashier']);
        $service = Service::create([
            'service_name' => 'Availability Sync Service',
            'duration' => 60,
            'happy_hour_price' => 450,
            'regular_price' => 500,
        ]);
        $scheduleDate = today('Asia/Manila')->addDay()->toDateString();
        $schedule = TherapistSchedule::create([
            'therapist_id' => $therapist->id,
            'schedule_date' => $scheduleDate,
            'start_time' => '10:00:00',
            'end_time' => '13:00:00',
        ]);

        $this->actingAs($cashier)
            ->getJson(route('appointments.available-therapists', [
                'service_id' => $service->id,
                'appointment_date' => $scheduleDate,
                'appointment_time' => '10:00',
            ]))
            ->assertExactJson([['id' => $therapist->id, 'name' => $therapist->therapist_name]]);

        $this->actingAs($user)
            ->from(route('therapist.portal'))
            ->put(route('therapist.portal.schedules.update', $schedule), [
                'schedule_date' => $scheduleDate,
                'start_time' => '13:00',
                'end_time' => '16:00',
            ])
            ->assertRedirect(route('therapist.portal'))
            ->assertSessionHas('success', 'Duty shift updated successfully.');

        $this->assertDatabaseHas('therapist_schedules', [
            'id' => $schedule->id,
            'schedule_date' => $scheduleDate,
            'start_time' => '13:00:00',
            'end_time' => '16:00:00',
        ]);

        $this->actingAs($cashier)
            ->getJson(route('appointments.available-therapists', [
                'service_id' => $service->id,
                'appointment_date' => $scheduleDate,
                'appointment_time' => '10:00',
            ]))
            ->assertExactJson([]);

        $this->getJson(route('appointments.available-therapists', [
            'service_id' => $service->id,
            'appointment_date' => $scheduleDate,
            'appointment_time' => '13:00',
        ]))
            ->assertExactJson([['id' => $therapist->id, 'name' => $therapist->therapist_name]]);
    }

    public function test_therapist_cannot_change_another_therapists_schedule(): void
    {
        [$user] = $this->createLinkedTherapistUser();
        $otherTherapist = Therapist::create(['therapist_name' => 'Schedule Owner']);
        $schedule = TherapistSchedule::create([
            'therapist_id' => $otherTherapist->id,
            'schedule_date' => today('Asia/Manila')->addDay()->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
        ]);

        $this->actingAs($user)
            ->put(route('therapist.portal.schedules.update', $schedule), [
                'schedule_date' => $schedule->schedule_date,
                'start_time' => '10:00',
                'end_time' => '18:00',
            ])
            ->assertForbidden();

        $this->assertSame('09:00:00', $schedule->fresh()->start_time);
    }

    public function test_therapist_cannot_go_off_duty_while_a_session_is_in_service(): void
    {
        [$user, $therapist] = $this->createLinkedTherapistUser();
        $cashier = User::factory()->create(['role' => 'cashier']);
        $appointment = $this->createAppointment($therapist, $cashier, 'in_service', 'Active Customer');
        $therapist->update(['availability_status' => 'in_service']);

        $this->actingAs($user)
            ->from(route('therapist.portal'))
            ->patch(route('therapist.portal.availability'), ['availability_status' => 'off_duty'])
            ->assertRedirect(route('therapist.portal'))
            ->assertSessionHas('error', 'Finish your in-service appointment before changing duty status.');

        $this->assertSame('in_service', $therapist->fresh()->availability_status);
        $this->assertSame('in_service', $appointment->fresh()->appointment_status);
    }

    public function test_therapist_duty_status_controls_same_day_booking_availability(): void
    {
        $this->travelTo('2026-11-27 01:00:00');
        [$user, $therapist] = $this->createLinkedTherapistUser();
        $cashier = User::factory()->create(['role' => 'cashier']);
        $service = Service::create([
            'service_name' => 'Duty Status Service',
            'duration' => 60,
            'happy_hour_price' => 450,
            'regular_price' => 500,
        ]);
        TherapistSchedule::create([
            'therapist_id' => $therapist->id,
            'schedule_date' => '2026-11-27',
            'start_time' => '10:00:00',
            'end_time' => '23:00:00',
        ]);

        $this->actingAs($user)
            ->from(route('therapist.portal'))
            ->patch(route('therapist.portal.availability'), ['availability_status' => 'off_duty'])
            ->assertRedirect(route('therapist.portal'))
            ->assertSessionHas('success', 'Duty status updated successfully.');

        $this->actingAs($cashier)
            ->getJson(route('appointments.available-therapists', [
                'service_id' => $service->id,
                'appointment_date' => '2026-11-27',
                'appointment_time' => '11:00',
            ]))
            ->assertExactJson([]);

        $this->actingAs($user)
            ->patch(route('therapist.portal.availability'), ['availability_status' => 'available'])
            ->assertSessionHas('success', 'Duty status updated successfully.');

        $this->actingAs($cashier)
            ->getJson(route('appointments.available-therapists', [
                'service_id' => $service->id,
                'appointment_date' => '2026-11-27',
                'appointment_time' => '11:00',
            ]))
            ->assertExactJson([['id' => $therapist->id, 'name' => $therapist->therapist_name]]);
    }

    public function test_therapist_availability_cannot_extend_beyond_the_assigned_shift(): void
    {
        [$user, $therapist] = $this->createLinkedTherapistUser();
        $schedule = TherapistSchedule::create([
            'therapist_id' => $therapist->id,
            'schedule_date' => today('Asia/Manila')->addDay()->toDateString(),
            'shift_type' => 'afternoon',
            'start_time' => '11:00:00',
            'end_time' => '16:00:00',
        ]);

        $this->actingAs($user)
            ->from(route('therapist.portal'))
            ->patch(route('therapist.portal.schedules.availability', $schedule), [
                'start_time' => '10:00',
                'end_time' => '16:00',
            ])
            ->assertRedirect(route('therapist.portal'))
            ->assertSessionHas('error', 'Available hours must stay inside your assigned shift.');

        $this->assertDatabaseMissing('therapist_availabilities', [
            'therapist_schedule_id' => $schedule->id,
        ]);
    }

    public function test_therapist_cannot_narrow_availability_around_an_existing_appointment(): void
    {
        [$user, $therapist] = $this->createLinkedTherapistUser();
        $cashier = User::factory()->create(['role' => 'cashier']);
        $schedule = TherapistSchedule::create([
            'therapist_id' => $therapist->id,
            'schedule_date' => today('Asia/Manila')->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
        ]);
        $this->createAppointment($therapist, $cashier, 'confirmed', 'Existing Customer');

        $this->actingAs($user)
            ->from(route('therapist.portal'))
            ->patch(route('therapist.portal.schedules.availability', $schedule), [
                'start_time' => '13:00',
                'end_time' => '16:00',
            ])
            ->assertRedirect(route('therapist.portal'))
            ->assertSessionHas('error', 'These hours would leave an existing appointment outside your availability.');

        $this->assertDatabaseMissing('therapist_availabilities', [
            'therapist_schedule_id' => $schedule->id,
        ]);
    }

    public function test_therapist_can_end_early_and_default_pricing_remains_in_the_pos_queue(): void
    {
        $this->travelTo('2026-11-27 11:30:00');
        [$user, $therapist] = $this->createLinkedTherapistUser();
        $cashier = User::factory()->create(['role' => 'cashier']);
        $appointment = $this->createAppointment($therapist, $cashier, 'in_service', 'Early Finish Customer');
        $therapist->update(['availability_status' => 'in_service']);

        $this->actingAs($user)
            ->from(route('therapist.portal'))
            ->patch(route('therapist.portal.appointments.end-early', $appointment), [
                'early_end_reason' => 'Customer requested an earlier finish.',
            ])
            ->assertRedirect(route('therapist.portal'))
            ->assertSessionHas('success');

        $this->assertSame('service_finished', $appointment->fresh()->appointment_status);
        $this->assertSame(500.0, (float) $appointment->fresh()->reserved_price);
        $this->assertSame('Customer requested an earlier finish.', $appointment->fresh()->early_end_reason);
        $this->assertSame('available', $therapist->fresh()->availability_status);

        $this->actingAs($cashier)
            ->get(route('pos'))
            ->assertOk()
            ->assertViewHas('readyAppointments', fn ($readyAppointments): bool => $readyAppointments->contains('id', $appointment->id));
    }

    public function test_therapist_commissions_show_only_their_paid_services_for_the_selected_range(): void
    {
        $this->travelTo('2026-11-27 09:00:00');
        [$user, $therapist] = $this->createLinkedTherapistUser();
        $otherTherapist = Therapist::create(['therapist_name' => 'Other Commission Owner']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Commission Customer']);
        $service = Service::create([
            'service_name' => 'Commission Service',
            'duration' => 60,
            'regular_price' => 500,
        ]);
        $todayPaidTransaction = $this->createTransaction($cashier, $customer);
        $todayPaidDetail = $this->createTransactionDetail($todayPaidTransaction, $service, $therapist);
        Commission::create([
            'therapist_id' => $therapist->id,
            'transaction_detail_id' => $todayPaidDetail->id,
            'commission_amount' => 60,
            'commission_date' => '2026-11-27',
        ]);
        $previousPaidTransaction = $this->createTransaction($cashier, $customer, '2026-11-26 09:00:00');
        $previousPaidDetail = $this->createTransactionDetail($previousPaidTransaction, $service, $therapist);
        Commission::create([
            'therapist_id' => $therapist->id,
            'transaction_detail_id' => $previousPaidDetail->id,
            'commission_amount' => 40,
            'commission_date' => '2026-11-26',
        ]);
        $unpaidTransaction = $this->createTransaction($cashier, $customer, '2026-11-27 08:00:00', 'unpaid');
        $unpaidDetail = $this->createTransactionDetail($unpaidTransaction, $service, $therapist);
        Commission::create([
            'therapist_id' => $therapist->id,
            'transaction_detail_id' => $unpaidDetail->id,
            'commission_amount' => 90,
            'commission_date' => '2026-11-27',
        ]);
        $otherDetail = $this->createTransactionDetail($todayPaidTransaction, $service, $otherTherapist);
        Commission::create([
            'therapist_id' => $otherTherapist->id,
            'transaction_detail_id' => $otherDetail->id,
            'commission_amount' => 100,
            'commission_date' => '2026-11-27',
        ]);

        $response = $this->actingAs($user)->get(route('therapist.commissions', [
            'from_date' => '2026-11-26',
            'to_date' => '2026-11-27',
        ]));

        $response->assertOk()
            ->assertViewIs('therapist-commissions')
            ->assertSee('My Portal / Schedule')
            ->assertSee('data-skeleton="therapist-commissions"', false)
            ->assertSee('Commission Service');
        $this->assertSame(60.0, (float) $response->viewData('todayCommission'));
        $this->assertSame(100.0, (float) $response->viewData('periodCommission'));
    }

    /**
     * @return array{User, Therapist}
     */
    private function createLinkedTherapistUser(): array
    {
        $therapist = Therapist::create([
            'therapist_name' => 'Portal Therapist',
        ]);
        $user = User::factory()->create([
            'role' => 'therapist',
        ]);
        $therapist->user()->associate($user);
        $therapist->save();

        return [$user, $therapist];
    }

    private function createAppointment(
        Therapist $therapist,
        User $createdBy,
        string $status,
        string $customerName,
    ): Appointment {
        $customer = Customer::create([
            'customer_name' => $customerName,
        ]);
        $service = Service::create([
            'service_name' => 'Therapist Portal Service',
            'duration' => 60,
            'regular_price' => 500,
        ]);

        return Appointment::create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'service_id' => $service->id,
            'user_id' => $createdBy->id,
            'appointment_date' => today('Asia/Manila')->toDateString(),
            'appointment_time' => '10:00:00',
            'reserved_price' => 500,
            'appointment_status' => $status,
        ]);
    }

    private function createTransaction(
        User $cashier,
        Customer $customer,
        string $transactionDate = '2026-11-27 09:00:00',
        string $paymentStatus = 'paid',
    ): Transaction {
        return Transaction::create([
            'customer_id' => $customer->id,
            'user_id' => $cashier->id,
            'transaction_date' => $transactionDate,
            'total_amount' => 100,
            'amount_paid' => 100,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => $paymentStatus,
        ]);
    }

    private function createTransactionDetail(
        Transaction $transaction,
        Service $service,
        Therapist $therapist,
    ): TransactionDetail {
        return TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'service_id' => $service->id,
            'service_name_snapshot' => $service->service_name,
            'therapist_id' => $therapist->id,
            'service_price' => 100,
            'quantity' => 1,
            'subtotal' => 100,
        ]);
    }
}
