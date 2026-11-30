<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_transaction_detail_can_have_only_one_commission(): void
    {
        $user = User::factory()->create();
        $customer = Customer::create(['customer_name' => 'Test Customer']);
        $therapist = Therapist::create(['therapist_name' => 'Test Therapist']);
        $service = Service::create([
            'service_name' => 'Massage',
            'duration' => 60,
            'regular_price' => 500,
        ]);
        $transaction = Transaction::create([
            'customer_id' => $customer->id,
            'user_id' => $user->id,
            'transaction_date' => '2026-11-30 10:00:00',
            'total_amount' => 500,
            'amount_paid' => 500,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);
        $detail = TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'service_price' => 500,
            'quantity' => 1,
            'subtotal' => 500,
        ]);
        $commission = $detail->commission()->create([
            'therapist_id' => $therapist->id,
            'commission_amount' => 250,
            'commission_date' => '2026-11-30',
        ]);

        $this->assertSame($commission->id, $detail->commission->id);

        $this->expectException(QueryException::class);

        $detail->commission()->create([
            'therapist_id' => $therapist->id,
            'commission_amount' => 250,
            'commission_date' => '2026-11-30',
        ]);
    }
}
