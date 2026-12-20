<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\TherapistSchedule;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AppointmentManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_appointment_page_filters_real_records_and_displays_the_upcoming_reminder(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 10:30:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $maria = Customer::create(['customer_name' => 'Maria Santos', 'contact_number' => '09171234567']);
        $otherCustomer = Customer::create(['customer_name' => 'John Rivera', 'contact_number' => '09175550142']);
        $service = $this->createService();
        $therapist = $this->createTherapist();

        $pending = $this->createAppointment($maria, $therapist, $service, $cashier, '2026-11-27', '11:00:00', 'pending');
        $confirmed = $this->createAppointment($maria, $therapist, $service, $cashier, '2026-11-27', '11:30:00', 'confirmed');
        $arrived = $this->createAppointment($maria, $therapist, $service, $cashier, '2026-11-27', '12:00:00', 'arrived');
        $this->createAppointment($otherCustomer, $therapist, $service, $cashier, '2026-11-27', '12:30:00', 'pending');
        $this->createAppointment($maria, $therapist, $service, $cashier, '2026-11-26', '13:00:00', 'pending');

        $response = $this->actingAs($cashier)->get(route('appointments', [
            'date' => '2026-11-27',
            'status' => 'upcoming',
            'search' => 'Maria',
        ]));

        $response->assertOk()
            ->assertViewIs('appointments')
            ->assertSee('Client Reception')
            ->assertSee('Maria Santos')
            ->assertSee('id="customer-search"', false)
            ->assertSee('placeholder="Search customer..."', false)
            ->assertSee('id="open-customer-modal"', false)
            ->assertSee('Nov 27, 2026')
            ->assertSee('In 30 mins')
            ->assertDontSee('Ana Reyes')
            ->assertSee('name="date" value="2026-11-27"', false)
            ->assertSee('value="Maria"', false);

        $this->assertSame(
            [$pending->id, $confirmed->id],
            $response->viewData('appointments')->modelKeys(),
        );
        $this->assertSame($pending->id, $response->viewData('upcomingReminder')->id);
        $this->assertSame(30, $response->viewData('minutesUntilReminder'));
        $this->assertTrue($response->viewData('customers')->contains('id', $maria->id));
        $this->assertTrue($response->viewData('services')->contains('id', $service->id));
        $this->assertTrue($response->viewData('therapists')->contains('id', $therapist->id));
        $this->assertModelExists($arrived);
    }

    public function test_appointment_page_uses_today_by_default_and_labels_other_dates(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 08:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);

        $this->actingAs($cashier)->get(route('appointments'))
            ->assertOk()
            ->assertSee('Client Reception');

        $this->actingAs($cashier)->get(route('appointments', ['date' => '2026-11-25']))
            ->assertOk()
            ->assertSee('Appointments')
            ->assertSee('No appointments found.');
    }

    public function test_booking_and_availability_dates_cannot_be_before_manila_today(): void
    {
        $this->travelTo(Carbon::parse('2026-12-14 16:30:00', 'UTC'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Date Boundary Customer']);
        $service = $this->createService();
        $therapist = $this->createTherapist();
        $this->createSchedule($therapist, '2026-12-15');

        $this->actingAs($cashier)->get(route('appointments'))
            ->assertOk()
            ->assertSee('min="2026-12-15"', false)
            ->assertSee('value="2026-12-15"', false);

        $this->actingAs($cashier)->getJson(route('appointments.therapist-availability', [
            'service_id' => $service->id,
            'appointment_date' => '2026-12-14',
            'appointment_time' => '11:00',
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors('appointment_date');

        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-12-14',
            'appointment_time' => '11:00',
        ])->assertRedirect(route('appointments'))
            ->assertSessionHasErrors('appointment_date');

        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-12-15',
            'appointment_time' => '11:00',
        ])->assertRedirect(route('appointments', ['date' => '2026-12-15']))
            ->assertSessionHas('success', 'Appointment created successfully.');

        $this->assertDatabaseHas('appointments', [
            'customer_id' => $customer->id,
            'appointment_date' => '2026-12-15',
        ]);

        $appointment = Appointment::query()->where('customer_id', $customer->id)->firstOrFail();
        $this->actingAs($cashier)->from(route('appointments'))->put(route('appointments.update', $appointment), [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-12-14',
            'appointment_time' => '11:00',
        ])->assertRedirect(route('appointments'))
            ->assertSessionHasErrors('appointment_date');

        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'appointment_date' => '2026-12-15',
        ]);
    }

    public function test_appointment_details_report_customer_history_and_calculated_end_time(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $returningCustomer = Customer::create([
            'customer_name' => 'Returning Customer',
            'contact_number' => '09171234567',
        ]);
        $newCustomer = Customer::create([
            'customer_name' => 'New Customer',
            'contact_number' => null,
        ]);
        Transaction::create([
            'customer_id' => $returningCustomer->id,
            'user_id' => $cashier->id,
            'transaction_date' => '2026-11-26 12:00:00',
            'total_amount' => 350,
            'amount_paid' => 350,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);
        Transaction::create([
            'customer_id' => $newCustomer->id,
            'user_id' => $cashier->id,
            'transaction_date' => '2026-11-26 13:00:00',
            'total_amount' => 350,
            'amount_paid' => 350,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'unpaid',
        ]);
        $service = $this->createService(duration: 90);
        $therapist = $this->createTherapist();
        $returningAppointment = $this->createAppointment(
            $returningCustomer,
            $therapist,
            $service,
            $cashier,
            '2026-11-27',
            '11:30:00',
            'confirmed',
        );
        $newAppointment = $this->createAppointment(
            $newCustomer,
            $therapist,
            $service,
            $cashier,
            '2026-11-27',
            '13:00:00',
            'pending',
        );

        $this->actingAs($cashier)->get(route('appointments.show', $returningAppointment))
            ->assertOk()
            ->assertJsonPath('customer_name', 'Returning Customer')
            ->assertJsonPath('contact_number', '09171234567')
            ->assertJsonPath('is_returning_customer', true)
            ->assertJsonPath('customer_type', 'Returning Customer')
            ->assertJsonPath('date_label', 'Nov 27, 2026 (Fri)')
            ->assertJsonPath('time_label', '11:30 AM')
            ->assertJsonPath('end_time', '1:00 PM')
            ->assertJsonPath('service_name', $service->service_name)
            ->assertJsonPath('service_duration', 90)
            ->assertJsonPath('therapist_name', $therapist->therapist_name)
            ->assertJsonPath('status', 'confirmed')
            ->assertJsonPath('reserved_price', 350);

        $this->actingAs($cashier)->get(route('appointments.show', $newAppointment))
            ->assertOk()
            ->assertJsonPath('is_returning_customer', false)
            ->assertJsonPath('customer_type', 'New Customer');
    }

    public function test_cashier_can_create_and_update_an_appointment_with_recalculated_price(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 09:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $service = $this->createService();
        $therapist = $this->createTherapist();
        $this->createSchedule($therapist, '2026-11-27');

        $this->actingAs($cashier)->post(route('appointments.store'), [
            'new_customer_name' => 'New Booking Customer',
            'new_customer_contact' => '09171234567',
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '11:00',
        ])->assertRedirect(route('appointments', ['date' => '2026-11-27']))
            ->assertSessionHas('success', 'Appointment created successfully.');

        $customer = Customer::query()->where('customer_name', 'New Booking Customer')->firstOrFail();
        $appointment = Appointment::query()->where('customer_id', $customer->id)->firstOrFail();
        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'user_id' => $cashier->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '11:00',
            'reserved_price' => 300,
            'appointment_status' => 'pending',
        ]);

        $this->actingAs($cashier)->put(route('appointments.update', $appointment), [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '11:00',
        ])->assertRedirect(route('appointments', ['date' => '2026-11-27']))
            ->assertSessionHas('success', 'Appointment updated successfully.');

        $this->actingAs($cashier)->put(route('appointments.update', $appointment), [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '16:00',
        ])->assertRedirect(route('appointments', ['date' => '2026-11-27']))
            ->assertSessionHas('success', 'Appointment updated successfully.');

        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'appointment_time' => '16:00',
            'reserved_price' => 350,
            'appointment_status' => 'pending',
        ]);
    }

    public function test_updating_appointment_addons_replaces_the_pivot_selection_including_empty_selection(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 09:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Appointment Add-ons Customer']);
        $service = $this->createService();
        $therapist = $this->createTherapist();
        $firstAddon = Addon::create(['addon_name' => 'First Add-on', 'price' => 50]);
        $secondAddon = Addon::create(['addon_name' => 'Second Add-on', 'price' => 75]);
        $this->createSchedule($therapist, '2026-11-28');

        $this->actingAs($cashier)->post(route('appointments.store'), [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-28',
            'appointment_time' => '11:00',
            'addon_ids' => [$firstAddon->id, $secondAddon->id],
        ])->assertRedirect(route('appointments', ['date' => '2026-11-28']))
            ->assertSessionHas('success', 'Appointment created successfully.');

        $appointment = Appointment::query()->where('customer_id', $customer->id)->firstOrFail();
        $this->assertDatabaseCount('appointment_addons', 2);
        $this->assertDatabaseHas('appointment_addons', [
            'appointment_id' => $appointment->id,
            'addon_id' => $firstAddon->id,
            'addon_price' => 50,
            'is_included' => false,
        ]);
        $this->assertDatabaseHas('appointment_addons', [
            'appointment_id' => $appointment->id,
            'addon_id' => $secondAddon->id,
            'addon_price' => 75,
            'is_included' => false,
        ]);

        $this->actingAs($cashier)->put(route('appointments.update', $appointment), [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-28',
            'appointment_time' => '11:00',
            'addon_ids' => [$secondAddon->id],
        ])->assertRedirect(route('appointments', ['date' => '2026-11-28']))
            ->assertSessionHas('success', 'Appointment updated successfully.');

        $this->assertDatabaseHas('appointment_addons', [
            'appointment_id' => $appointment->id,
            'addon_id' => $secondAddon->id,
            'addon_price' => 75,
        ]);
        $this->assertDatabaseMissing('appointment_addons', [
            'appointment_id' => $appointment->id,
            'addon_id' => $firstAddon->id,
        ]);
        $this->assertDatabaseCount('appointment_addons', 1);

        $this->actingAs($cashier)->put(route('appointments.update', $appointment), [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-28',
            'appointment_time' => '11:00',
        ])->assertRedirect(route('appointments', ['date' => '2026-11-28']))
            ->assertSessionHas('success', 'Appointment updated successfully.');

        $this->assertDatabaseCount('appointment_addons', 0);
    }

    public function test_booking_keeps_the_happy_hour_price_locked_after_service_prices_change(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 09:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Price Lock Customer']);
        $service = $this->createService(happyHourPrice: 300, regularPrice: 350);
        $therapist = $this->createTherapist();
        $this->createSchedule($therapist, '2026-11-27');

        $this->actingAs($cashier)->post(route('appointments.store'), [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '11:00',
        ])->assertRedirect(route('appointments', ['date' => '2026-11-27']))
            ->assertSessionHas('success', 'Appointment created successfully.');

        $appointment = Appointment::query()->where('customer_id', $customer->id)->firstOrFail();
        $this->assertSame(300.0, (float) $appointment->reserved_price);

        $service->update([
            'happy_hour_price' => 325,
            'regular_price' => 450,
        ]);

        $this->assertSame(300.0, (float) $appointment->fresh()->reserved_price);
        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'reserved_price' => 300,
        ]);
    }

    public function test_booking_rejects_past_times_and_times_outside_spa_hours(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 10:30:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Booking Customer']);
        $service = $this->createService(duration: 90);
        $therapist = $this->createTherapist();
        $this->createSchedule($therapist, '2026-11-27');
        $this->createSchedule($therapist, '2026-11-28');
        $baseInput = [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
        ];

        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), [
            ...$baseInput,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '09:00',
        ])->assertRedirect(route('appointments'))
            ->assertSessionHasErrors([
                'appointment_time' => 'The appointment date and time cannot be in the past.',
            ]);

        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), [
            ...$baseInput,
            'appointment_date' => '2026-11-28',
            'appointment_time' => '09:00',
        ])->assertRedirect(route('appointments'))
            ->assertSessionHasErrors([
                'appointment_time' => 'Appointments must start at or after 10:00 AM.',
            ]);

        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), [
            ...$baseInput,
            'appointment_date' => '2026-11-28',
            'appointment_time' => '22:00',
        ])->assertRedirect(route('appointments'))
            ->assertSessionHasErrors([
                'appointment_time' => 'Appointments must end by 11:00 PM.',
            ]);

        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_advance_booking_rejects_a_past_manila_time_when_server_timezone_is_utc(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 03:00:00', 'UTC'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Past Manila Time Customer']);
        $service = $this->createService();
        $therapist = $this->createTherapist();
        $this->createSchedule($therapist, '2026-11-27');

        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '10:30',
        ])->assertRedirect(route('appointments'))
            ->assertSessionHasErrors([
                'appointment_time' => 'The appointment date and time cannot be in the past.',
            ]);

        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_new_customer_contact_validation_uses_the_friendly_ph_mobile_message(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 09:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $service = $this->createService();
        $therapist = $this->createTherapist();

        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), [
            'new_customer_name' => 'Invalid Contact Customer',
            'new_customer_contact' => '12345',
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-28',
            'appointment_time' => '11:00',
        ])->assertRedirect(route('appointments'))
            ->assertSessionHasErrors([
                'new_customer_contact' => 'Enter a valid PH mobile number, e.g. 09171234567.',
            ]);

        $this->assertDatabaseMissing('customers', ['customer_name' => 'Invalid Contact Customer']);
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_appointment_update_is_rejected_after_the_status_is_arrived(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 09:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Arrived Customer']);
        $service = $this->createService();
        $therapist = $this->createTherapist();
        $appointment = $this->createAppointment(
            $customer,
            $therapist,
            $service,
            $cashier,
            '2026-11-27',
            '11:00:00',
            'arrived',
        );

        $this->actingAs($cashier)->from(route('appointments'))->put(route('appointments.update', $appointment), [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-28',
            'appointment_time' => '11:00',
        ])->assertRedirect(route('appointments'))
            ->assertSessionHas('error', 'This appointment can no longer be edited.');

        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '11:00:00',
            'appointment_status' => 'arrived',
        ]);
    }

    public function test_booking_rolls_back_a_new_customer_when_service_is_not_offered(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 09:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $service = $this->createService(happyHourPrice: null);
        $therapist = $this->createTherapist();
        $this->createSchedule($therapist, '2026-11-27');

        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), [
            'new_customer_name' => 'Must Roll Back',
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '11:00',
        ])->assertRedirect(route('appointments'))
            ->assertSessionHasErrors([
                'service_id' => 'Swedish Massage is not offered at this time.',
            ]);

        $this->assertDatabaseMissing('customers', ['customer_name' => 'Must Roll Back']);
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_cancelled_appointment_slot_is_available_for_a_walk_in_customer(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 09:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Existing Customer']);
        $service = $this->createService();
        $therapist = $this->createTherapist();
        $this->createSchedule($therapist, '2026-11-27');
        $existingAppointment = $this->createAppointment($customer, $therapist, $service, $cashier, '2026-11-27', '11:30:00', 'pending');

        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '11:00',
        ])->assertRedirect(route('appointments'))
            ->assertSessionHasErrors([
                'therapist_id' => 'This therapist is not available at the selected date and time.',
            ]);

        $this->assertDatabaseCount('appointments', 1);

        $this->actingAs($cashier)->patch(route('appointments.status', $existingAppointment), ['status' => 'cancelled'])
            ->assertRedirect(route('appointments', ['date' => '2026-11-27']))
            ->assertSessionHas('success', 'Appointment status updated successfully.');

        $this->actingAs($cashier)->post(route('appointments.store'), [
            'new_customer_name' => 'Walk-in Customer',
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '11:00',
        ])->assertRedirect(route('appointments', ['date' => '2026-11-27']))
            ->assertSessionHas('success', 'Appointment created successfully.');

        $this->assertDatabaseCount('appointments', 2);
        $this->assertDatabaseHas('customers', ['customer_name' => 'Walk-in Customer']);
    }

    public function test_back_to_back_appointments_for_the_same_therapist_are_allowed(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 09:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Back-to-Back Customer']);
        $service = $this->createService(duration: 60);
        $therapist = $this->createTherapist();
        $this->createSchedule($therapist, '2026-11-27');

        foreach (['10:00', '11:00'] as $time) {
            $this->actingAs($cashier)->post(route('appointments.store'), [
                'customer_id' => $customer->id,
                'service_id' => $service->id,
                'therapist_id' => $therapist->id,
                'appointment_date' => '2026-11-27',
                'appointment_time' => $time,
            ])->assertRedirect(route('appointments', ['date' => '2026-11-27']))
                ->assertSessionHas('success', 'Appointment created successfully.');
        }

        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '10:01',
        ])->assertRedirect(route('appointments'))
            ->assertSessionHasErrors([
                'therapist_id' => 'This therapist is not available at the selected date and time.',
            ]);

        $this->assertDatabaseCount('appointments', 2);
        $this->assertDatabaseHas('appointments', [
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '10:00',
        ]);
        $this->assertDatabaseHas('appointments', [
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '11:00',
        ]);
    }

    public function test_booking_rechecks_the_slot_after_a_cashier_loaded_availability(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 09:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Concurrent Booking Customer']);
        $service = $this->createService();
        $therapist = $this->createTherapist();
        $this->createSchedule($therapist, '2026-11-27');

        $this->actingAs($cashier)->getJson(route('appointments.available-therapists', [
            'service_id' => $service->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '11:00',
        ]))->assertOk()
            ->assertJsonFragment(['id' => $therapist->id]);

        $this->createAppointment($customer, $therapist, $service, $cashier, '2026-11-27', '11:00:00', 'pending');

        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), [
            'new_customer_name' => 'Stale Availability Customer',
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '11:00',
        ])->assertRedirect(route('appointments'))
            ->assertSessionHasErrors('therapist_id');

        $this->assertDatabaseCount('appointments', 1);
        $this->assertDatabaseMissing('customers', ['customer_name' => 'Stale Availability Customer']);
    }

    public function test_booking_is_rejected_when_the_service_duration_exceeds_the_therapist_schedule(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 09:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Outside Shift Customer']);
        $service = $this->createService(duration: 60);
        $therapist = $this->createTherapist();
        TherapistSchedule::create([
            'therapist_id' => $therapist->id,
            'schedule_date' => '2026-11-27',
            'start_time' => '10:00:00',
            'end_time' => '11:30:00',
        ]);

        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '11:00',
        ])->assertRedirect(route('appointments'))
            ->assertSessionHasErrors([
                'therapist_id' => 'This therapist is not available at the selected date and time.',
            ]);

        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_appointment_edit_is_rejected_when_it_overlaps_another_appointment(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 09:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Edit Conflict Customer']);
        $service = $this->createService();
        $therapist = $this->createTherapist();
        $this->createSchedule($therapist, '2026-11-27');
        $appointmentToEdit = $this->createAppointment(
            $customer,
            $therapist,
            $service,
            $cashier,
            '2026-11-27',
            '14:00:00',
            'pending',
        );
        $this->createAppointment($customer, $therapist, $service, $cashier, '2026-11-27', '11:30:00', 'confirmed');

        $this->actingAs($cashier)->from(route('appointments'))->put(route('appointments.update', $appointmentToEdit), [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '11:00',
        ])->assertRedirect(route('appointments'))
            ->assertSessionHasErrors([
                'therapist_id' => 'This therapist is not available at the selected date and time.',
            ]);

        $this->assertDatabaseHas('appointments', [
            'id' => $appointmentToEdit->id,
            'appointment_time' => '14:00:00',
        ]);
    }

    public function test_status_changes_follow_transitions_and_update_therapist_availability(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Status Customer']);
        $service = $this->createService();
        $therapist = $this->createTherapist();
        $appointment = $this->createAppointment($customer, $therapist, $service, $cashier, '2026-11-27', '11:00:00', 'pending');
        $statusRoute = route('appointments.status', $appointment);

        $this->actingAs($cashier)->from(route('appointments'))->patch($statusRoute, ['status' => 'arrived'])
            ->assertRedirect(route('appointments'))
            ->assertSessionHas('error', 'Invalid status change.');

        $this->actingAs($cashier)->patch($statusRoute, ['status' => 'confirmed'])
            ->assertRedirect(route('appointments', ['date' => '2026-11-27']))
            ->assertSessionHas('success', 'Appointment status updated successfully.');
        $this->patch($statusRoute, ['status' => 'arrived'])
            ->assertRedirect(route('appointments', ['date' => '2026-11-27']));
        $this->patch($statusRoute, ['status' => 'in_service'])
            ->assertRedirect(route('appointments', ['date' => '2026-11-27']));

        $therapist->refresh();
        $this->assertSame('in_service', $therapist->availability_status);

        $this->patch($statusRoute, ['status' => 'completed'])
            ->assertRedirect(route('appointments'))
            ->assertSessionHas('error', 'Invalid status change.');

        $appointment->refresh();
        $therapist->refresh();
        $this->assertSame('in_service', $appointment->appointment_status);
        $this->assertSame('in_service', $therapist->availability_status);

        $this->from(route('appointments'))->patch($statusRoute, ['status' => 'service_finished'])
            ->assertRedirect(route('appointments'))
            ->assertSessionHas('error', 'Invalid status change.');
        $this->from(route('appointments'))->patch($statusRoute, ['status' => 'unexpected'])
            ->assertRedirect(route('appointments'))
            ->assertSessionHas('error', 'Invalid status change.');
    }

    public function test_cancelling_an_in_service_appointment_releases_the_therapist(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Cancellation Customer']);
        $service = $this->createService();
        $therapist = $this->createTherapist(['availability_status' => 'in_service']);
        $appointment = $this->createAppointment($customer, $therapist, $service, $cashier, '2026-11-27', '11:00:00', 'in_service');

        $this->actingAs($cashier)->patch(route('appointments.status', $appointment), ['status' => 'cancelled'])
            ->assertRedirect(route('appointments', ['date' => '2026-11-27']))
            ->assertSessionHas('success', 'Appointment status updated successfully.');

        $therapist->refresh();
        $appointment->refresh();
        $this->assertSame('cancelled', $appointment->appointment_status);
        $this->assertSame('available', $therapist->availability_status);
    }

    public function test_completed_and_terminal_appointments_do_not_show_a_cancel_action(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Finished Appointment Customer']);
        $service = $this->createService();
        $therapist = $this->createTherapist();

        foreach (['completed', 'service_finished', 'cancelled'] as $status) {
            $appointment = $this->createAppointment(
                $customer,
                $therapist,
                $service,
                $cashier,
                '2026-11-27',
                '11:00:00',
                $status,
            );

            $this->actingAs($cashier)->get(route('appointments', [
                'date' => '2026-11-27',
                'status' => $status,
            ]))->assertOk()
                ->assertSee(ucwords(str_replace('_', ' ', $status)))
                ->assertDontSee('data-cancel=""', false);

            $appointment->delete();
        }
    }

    public function test_cancelling_a_pending_appointment_does_not_release_another_in_service_appointment(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Concurrent Appointment Customer']);
        $service = $this->createService();
        $therapist = $this->createTherapist(['availability_status' => 'in_service']);
        $this->createAppointment($customer, $therapist, $service, $cashier, '2026-11-27', '11:00:00', 'in_service');
        $pendingAppointment = $this->createAppointment(
            $customer,
            $therapist,
            $service,
            $cashier,
            '2026-11-27',
            '14:00:00',
            'pending',
        );

        $this->actingAs($cashier)->patch(route('appointments.status', $pendingAppointment), ['status' => 'cancelled'])
            ->assertRedirect(route('appointments', ['date' => '2026-11-27']))
            ->assertSessionHas('success', 'Appointment status updated successfully.');

        $therapist->refresh();
        $this->assertSame('cancelled', $pendingAppointment->fresh()->appointment_status);
        $this->assertSame('in_service', $therapist->availability_status);
    }

    public function test_available_therapists_endpoint_returns_scheduler_results(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 09:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $service = $this->createService();
        $therapist = $this->createTherapist();
        $this->createSchedule($therapist, '2026-11-28');

        $this->actingAs($cashier)->get(route('appointments.available-therapists', [
            'service_id' => $service->id,
            'appointment_date' => '2026-11-28',
            'appointment_time' => '11:00',
        ]))->assertOk()
            ->assertExactJson([['id' => $therapist->id, 'name' => $therapist->therapist_name]]);
    }

    public function test_same_day_advance_booking_availability_excludes_off_duty_and_in_service_therapists(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 12:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $service = $this->createService();
        $available = $this->createTherapist(['therapist_name' => 'Available Therapist']);
        $offDuty = $this->createTherapist([
            'therapist_name' => 'Off Duty Therapist',
            'availability_status' => 'off_duty',
        ]);
        $inService = $this->createTherapist([
            'therapist_name' => 'In Service Therapist',
            'availability_status' => 'in_service',
        ]);
        foreach ([$available, $offDuty, $inService] as $therapist) {
            $this->createSchedule($therapist, '2026-11-27');
        }

        $this->actingAs($cashier)->getJson(route('appointments.available-therapists', [
            'service_id' => $service->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '13:00',
        ]))->assertOk()
            ->assertExactJson([['id' => $available->id, 'name' => $available->therapist_name]]);

        foreach ([$offDuty, $inService] as $therapist) {
            $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), [
                'new_customer_name' => 'Unavailable Customer',
                'service_id' => $service->id,
                'therapist_id' => $therapist->id,
                'appointment_date' => '2026-11-27',
                'appointment_time' => '13:00',
            ])->assertRedirect(route('appointments'))
                ->assertSessionHasErrors('therapist_id');
        }

        $this->assertDatabaseCount('appointments', 0);
        $this->assertDatabaseMissing('customers', ['customer_name' => 'Unavailable Customer']);
    }

    public function test_available_therapists_endpoint_rejects_slots_before_opening(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 09:20:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $service = $this->createService();
        $therapist = $this->createTherapist();
        TherapistSchedule::create([
            'therapist_id' => $therapist->id,
            'schedule_date' => '2026-11-27',
            'start_time' => '09:00:00',
            'end_time' => '23:00:00',
        ]);

        $this->actingAs($cashier)->getJson(route('appointments.available-therapists', [
            'service_id' => $service->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '09:20',
        ]))->assertOk()
            ->assertExactJson([]);

        $this->actingAs($cashier)->getJson(route('appointments.available-therapists', [
            'service_id' => $service->id,
            'appointment_type' => 'walk_in',
        ]))->assertOk()
            ->assertExactJson([]);

        $this->actingAs($cashier)->getJson(route('appointments.available-therapists', [
            'service_id' => $service->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '10:00',
        ]))->assertOk()
            ->assertExactJson([['id' => $therapist->id, 'name' => $therapist->therapist_name]]);
    }

    public function test_therapist_availability_checker_returns_booked_free_and_unavailable_statuses(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 09:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Availability Customer']);
        $service = $this->createService();
        $booked = $this->createTherapist(['therapist_name' => 'A Booked Therapist']);
        $free = $this->createTherapist(['therapist_name' => 'B Free Therapist']);
        $unavailable = $this->createTherapist(['therapist_name' => 'C Unavailable Therapist']);
        $this->createSchedule($booked, '2026-11-28');
        $this->createSchedule($free, '2026-11-28');
        $this->createAppointment($customer, $booked, $service, $cashier, '2026-11-28', '11:00:00', 'pending');

        $this->actingAs($cashier)->getJson(route('appointments.therapist-availability', [
            'service_id' => $service->id,
            'appointment_date' => '2026-11-28',
            'appointment_time' => '11:30',
        ]))->assertOk()
            ->assertExactJson([
                [
                    'id' => $booked->id,
                    'name' => 'A Booked Therapist',
                    'status' => 'booked',
                    'status_label' => 'Booked',
                ],
                [
                    'id' => $free->id,
                    'name' => 'B Free Therapist',
                    'status' => 'free',
                    'status_label' => 'Free',
                ],
                [
                    'id' => $unavailable->id,
                    'name' => 'C Unavailable Therapist',
                    'status' => 'unavailable',
                    'status_label' => 'Unavailable',
                ],
            ]);
    }

    public function test_advance_appointments_default_to_advance_and_store_unique_addons(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 09:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Advance Customer']);
        $service = $this->createService();
        $therapist = $this->createTherapist();
        $this->createSchedule($therapist, '2026-11-28');
        $addon = Addon::create(['addon_name' => 'Ventosa', 'price' => 100]);

        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-28',
            'appointment_time' => '11:00',
            'addon_ids' => [999],
        ])->assertRedirect(route('appointments'))
            ->assertSessionHasErrors('addon_ids.0');

        $this->actingAs($cashier)->post(route('appointments.store'), [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-28',
            'appointment_time' => '11:00',
            'addon_ids' => [$addon->id, $addon->id],
        ])->assertRedirect(route('appointments', ['date' => '2026-11-28']));

        $appointment = Appointment::query()->firstOrFail();
        $this->assertSame('advance', $appointment->appointment_type);
        $this->assertSame('pending', $appointment->appointment_status);
        $this->assertSame([$addon->id], $appointment->addons()->pluck('addons.id')->all());
        $this->assertDatabaseCount('appointment_addons', 1);
    }

    public function test_appointment_form_restores_the_therapist_selected_before_validation_failed(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $service = $this->createService();
        $therapist = $this->createTherapist();
        $this->createSchedule($therapist, '2026-11-28');

        $response = $this->actingAs($cashier)
            ->withSession(['_old_input' => [
                'service_id' => $service->id,
                'therapist_id' => $therapist->id,
                'appointment_type' => 'advance',
                'appointment_date' => '2026-11-28',
                'appointment_time' => '11:00',
            ]])
            ->get(route('appointments', ['tab' => 'appointment']));

        $response->assertOk()
            ->assertSee('const previousTherapistId="'.$therapist->id.'"', false)
            ->assertSee('updateAvailability(true)', false)
            ->assertSee('el.value=previousTherapistId', false);
    }

    public function test_walk_in_uses_manila_now_saves_addons_and_starts_the_appointment(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 12:15:30', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Walk-in Customer']);
        $service = $this->createService();
        $therapist = $this->createTherapist();
        $this->createSchedule($therapist, '2026-11-27');
        $addon = Addon::create(['addon_name' => 'Ventosa', 'price' => 100]);

        $this->actingAs($cashier)->post(route('appointments.store'), [
            'appointment_type' => 'walk_in',
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => 'not-a-date',
            'appointment_time' => 'not-a-time',
            'addon_ids' => [$addon->id, $addon->id],
        ])->assertRedirect(route('appointments', ['date' => '2026-11-27']));

        $this->assertDatabaseHas('appointments', [
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'appointment_date' => '2026-11-27',
            'appointment_time' => '12:15:30',
            'appointment_type' => 'walk_in',
            'reserved_price' => 300,
            'appointment_status' => 'in_service',
        ]);
        $appointment = Appointment::query()->firstOrFail();
        $this->assertDatabaseHas('appointment_addons', [
            'appointment_id' => $appointment->id,
            'addon_id' => $addon->id,
        ]);
        $this->assertSame('in_service', $therapist->fresh()->availability_status);
        $this->assertDatabaseCount('appointment_addons', 1);
    }

    public function test_walk_in_requires_a_combo_addon_and_an_available_therapist(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 12:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Walk-in Customer']);
        $service = Service::create([
            'service_name' => 'Combo (Swedish Massage + 1 Add-on)',
            'is_combo' => true,
            'duration' => 60,
            'happy_hour_price' => 500,
            'regular_price' => 600,
        ]);
        $therapist = $this->createTherapist(['availability_status' => 'in_service']);
        $this->createSchedule($therapist, '2026-11-27');
        $addon = Addon::create(['addon_name' => 'Ventosa', 'price' => 100]);
        $input = [
            'appointment_type' => 'walk_in',
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
        ];

        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), $input)
            ->assertRedirect(route('appointments'))
            ->assertSessionHasErrors('addon_ids');

        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), [
            ...$input,
            'addon_ids' => [$addon->id],
        ])->assertRedirect(route('appointments'))
            ->assertSessionHasErrors('therapist_id');

        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_walk_in_availability_ignores_date_and_time_and_excludes_busy_therapists(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 12:00:00', 'Asia/Manila'));
        $cashier = User::factory()->create(['role' => 'cashier']);
        $service = $this->createService();
        $available = $this->createTherapist(['therapist_name' => 'Available Therapist']);
        $offDuty = $this->createTherapist([
            'therapist_name' => 'Off Duty Therapist',
            'availability_status' => 'off_duty',
        ]);
        $inService = $this->createTherapist([
            'therapist_name' => 'In Service Therapist',
            'availability_status' => 'in_service',
        ]);
        $this->createSchedule($available, '2026-11-27');
        $this->createSchedule($offDuty, '2026-11-27');
        $this->createSchedule($inService, '2026-11-27');

        $this->actingAs($cashier)->get(route('appointments.available-therapists', [
            'service_id' => $service->id,
            'appointment_type' => 'walk_in',
            'appointment_date' => 'not-a-date',
            'appointment_time' => 'not-a-time',
        ]))->assertOk()
            ->assertExactJson([['id' => $available->id, 'name' => 'Available Therapist']]);
    }

    public function test_walk_in_rejects_closed_times_and_services_that_end_after_closing(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Walk-in Customer']);
        $service = $this->createService(duration: 60);
        $therapist = $this->createTherapist();
        $this->createSchedule($therapist, '2026-11-27');
        $input = [
            'appointment_type' => 'walk_in',
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
        ];

        $this->travelTo(Carbon::parse('2026-11-27 09:00:00', 'Asia/Manila'));
        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), $input)
            ->assertRedirect(route('appointments'))
            ->assertSessionHasErrors('appointment_time');

        $this->travelTo(Carbon::parse('2026-11-27 22:30:00', 'Asia/Manila'));
        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), $input)
            ->assertRedirect(route('appointments'))
            ->assertSessionHasErrors('appointment_time');

        $service->update(['regular_price' => null]);
        $this->travelTo(Carbon::parse('2026-11-27 17:00:00', 'Asia/Manila'));
        $this->actingAs($cashier)->from(route('appointments'))->post(route('appointments.store'), $input)
            ->assertRedirect(route('appointments'))
            ->assertSessionHasErrors('service_id');

        $this->assertDatabaseCount('appointments', 0);
    }

    private function createService(
        int $duration = 60,
        ?float $happyHourPrice = 300,
        ?float $regularPrice = 350,
    ): Service {
        return Service::create([
            'service_name' => 'Swedish Massage',
            'duration' => $duration,
            'happy_hour_price' => $happyHourPrice,
            'regular_price' => $regularPrice,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createTherapist(array $attributes = []): Therapist
    {
        return Therapist::create(array_merge([
            'therapist_name' => 'Therapist A',
            'availability_status' => 'available',
        ], $attributes));
    }

    private function createSchedule(Therapist $therapist, string $date): TherapistSchedule
    {
        return TherapistSchedule::create([
            'therapist_id' => $therapist->id,
            'schedule_date' => $date,
            'start_time' => Carbon::createFromFormat('H:i', config('spa.operating_hours.start'))->format('H:i:s'),
            'end_time' => Carbon::createFromFormat('H:i', config('spa.operating_hours.end'))->format('H:i:s'),
        ]);
    }

    private function createAppointment(
        Customer $customer,
        Therapist $therapist,
        Service $service,
        User $user,
        string $date,
        string $time,
        string $status,
    ): Appointment {
        return Appointment::create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'service_id' => $service->id,
            'user_id' => $user->id,
            'appointment_date' => $date,
            'appointment_time' => $time,
            'reserved_price' => $service->regular_price ?? $service->happy_hour_price,
            'appointment_status' => $status,
        ]);
    }
}
