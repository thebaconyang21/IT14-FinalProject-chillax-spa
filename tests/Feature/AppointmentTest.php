<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppointmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_appointment_can_have_only_one_transaction(): void
    {
        $user = User::factory()->create();
        $customer = Customer::create(['customer_name' => 'Test Customer']);
        $therapist = Therapist::create(['therapist_name' => 'Test Therapist']);
        $service = Service::create([
            'service_name' => 'Massage',
            'duration' => 60,
            'regular_price' => 500,
        ]);
        $appointment = Appointment::create([
            'customer_id' => $customer->id,
            'therapist_id' => $therapist->id,
            'service_id' => $service->id,
            'user_id' => $user->id,
            'appointment_date' => '2026-11-30',
            'appointment_time' => '10:00:00',
            'reserved_price' => 500,
        ]);
        $transaction = $appointment->transaction()->create([
            'customer_id' => $customer->id,
            'user_id' => $user->id,
            'transaction_date' => '2026-11-30 10:00:00',
            'total_amount' => 500,
            'amount_paid' => 500,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        $this->assertSame($transaction->id, $appointment->transaction->id);

        $this->expectException(QueryException::class);

        $appointment->transaction()->create([
            'customer_id' => $customer->id,
            'user_id' => $user->id,
            'transaction_date' => '2026-11-30 10:05:00',
            'total_amount' => 500,
            'amount_paid' => 500,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);
    }
}
