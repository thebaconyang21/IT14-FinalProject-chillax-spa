<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_and_cashier_can_view_transaction_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $cashier = User::factory()->create(['role' => 'cashier']);

        foreach ([$admin, $cashier] as $user) {
            $this->actingAs($user)
                ->get(route('transactions'))
                ->assertOk()
                ->assertViewIs('transactions')
                ->assertSee('Transaction History')
                ->assertSee('Customer or receipt no.');
        }
    }

    public function test_cashier_can_search_and_filter_history_and_open_a_receipt(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = Customer::create(['customer_name' => 'Filterable Customer']);
        $service = Service::create([
            'service_name' => 'History Service',
            'duration' => 60,
            'regular_price' => 500,
        ]);
        $therapist = Therapist::create(['therapist_name' => 'History Therapist']);

        $matchingTransaction = $this->createTransaction(
            $cashier,
            $customer,
            $service,
            $therapist,
            '2026-11-30 04:00:00',
            'cash',
            'paid',
        );
        $wrongMethodTransaction = $this->createTransaction(
            $cashier,
            $customer,
            $service,
            $therapist,
            '2026-11-30 04:00:00',
            'ecash',
            'paid',
        );
        $wrongDateTransaction = $this->createTransaction(
            $cashier,
            $customer,
            $service,
            $therapist,
            '2026-11-29 04:00:00',
            'cash',
            'paid',
        );
        $wrongStatusTransaction = $this->createTransaction(
            $cashier,
            $customer,
            $service,
            $therapist,
            '2026-11-30 04:00:00',
            'cash',
            'unpaid',
        );

        $this->actingAs($cashier)
            ->get(route('transactions', [
                'search' => 'Filterable Customer',
                'from' => '2026-11-30',
                'to' => '2026-11-30',
                'method' => 'cash',
                'status' => 'paid',
            ]))
            ->assertOk()
            ->assertSee($matchingTransaction->receipt_number)
            ->assertDontSee($wrongMethodTransaction->receipt_number)
            ->assertDontSee($wrongDateTransaction->receipt_number)
            ->assertDontSee($wrongStatusTransaction->receipt_number);

        $this->actingAs($cashier)
            ->getJson(route('transactions.show', $matchingTransaction))
            ->assertOk()
            ->assertJsonPath('receipt_number', $matchingTransaction->receipt_number)
            ->assertJsonPath('lines.0.service', 'History Service')
            ->assertJsonPath('total', 500)
            ->assertJsonPath('change', 50);
    }

    private function createTransaction(
        User $cashier,
        Customer $customer,
        Service $service,
        Therapist $therapist,
        string $date,
        string $paymentMethod,
        string $paymentStatus,
    ): Transaction {
        $isPaid = $paymentStatus === 'paid';
        $transaction = Transaction::create([
            'customer_id' => $customer->id,
            'user_id' => $cashier->id,
            'transaction_date' => $date,
            'total_amount' => 500,
            'amount_paid' => $isPaid ? 550 : 0,
            'change_amount' => $isPaid ? 50 : 0,
            'payment_method' => $paymentMethod,
            'payment_status' => $paymentStatus,
        ]);
        $transaction->details()->create([
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'service_price' => 500,
            'quantity' => 1,
            'subtotal' => 500,
        ]);

        return $transaction;
    }
}
