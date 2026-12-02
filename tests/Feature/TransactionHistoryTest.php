<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Customer;
use App\Models\DetailAddon;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_transactions_route_renders_history_filters_and_receipt(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create([
            'customer_name' => 'Maria Santos',
            'contact_number' => '09171234567',
        ]);
        $therapist = Therapist::create(['therapist_name' => 'Therapist A']);
        $services = collect([
            'Swedish Massage',
            'Therapeutic Massage',
            '30 Minutes Massage',
        ])->map(fn (string $serviceName): Service => Service::create([
            'service_name' => $serviceName,
            'duration' => 30,
            'regular_price' => 350,
        ]));
        $ventosa = Addon::create([
            'addon_name' => 'Ventosa',
            'price' => 100,
        ]);
        $transaction = Transaction::create([
            'customer_id' => $customer->id,
            'user_id' => $cashier->id,
            'transaction_date' => '2026-11-29 10:00:00',
            'total_amount' => 1150,
            'amount_paid' => 1200,
            'change_amount' => 50,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);
        $transactionDetails = $services->map(fn (Service $service): TransactionDetail => TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'service_price' => 350,
            'quantity' => 1,
            'subtotal' => 350,
        ]));
        DetailAddon::create([
            'transaction_detail_id' => $transactionDetails->first()->id,
            'addon_id' => $ventosa->id,
            'addon_price' => 100,
        ]);

        $response = $this->actingAs($cashier)->get('/transactions');

        $response->assertOk()
            ->assertViewIs('transactions')
            ->assertSee('Transaction History')
            ->assertSee('Customer or receipt no.')
            ->assertSee($customer->customer_name)
            ->assertSee($services[0]->service_name)
            ->assertSee($services[1]->service_name)
            ->assertSee($ventosa->addon_name)
            ->assertSee($services[2]->service_name)
            ->assertSee('View Receipt')
            ->assertSee('Amount Paid')
            ->assertSee('Print');
    }

}

