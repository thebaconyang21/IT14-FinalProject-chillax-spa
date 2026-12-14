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
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AddonManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_update_and_deactivate_an_addon(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('addons.store'), [
            'addon_name' => 'Hot Stone',
            'price' => 150,
        ])->assertRedirect(route('services'))
            ->assertSessionHas('success', 'Add-on added successfully.');

        $addon = Addon::query()->where('addon_name', 'Hot Stone')->firstOrFail();
        $this->assertModelExists($addon);

        $this->actingAs($admin)->put(route('addons.update', $addon), [
            'addon_name' => 'Warm Stone',
            'price' => 275.5,
        ])->assertRedirect(route('services'))
            ->assertSessionHas('success', 'Add-on updated successfully.');

        $this->assertDatabaseHas('addons', [
            'id' => $addon->id,
            'addon_name' => 'Warm Stone',
            'price' => 275.5,
        ]);

        $this->actingAs($admin)->delete(route('addons.destroy', $addon))
            ->assertRedirect(route('services'))
            ->assertSessionHas('success', 'Add-on deactivated successfully.');

        $this->assertDatabaseHas('addons', ['id' => $addon->id, 'is_active' => false]);
        $this->assertModelExists($addon);

        $this->actingAs($admin)->patch(route('addons.toggle', $addon))
            ->assertRedirect(route('services'))
            ->assertSessionHas('success', 'Add-on activated successfully.');

        $this->assertDatabaseHas('addons', ['id' => $addon->id, 'is_active' => true]);
    }

    public function test_addon_requires_a_name_and_nonnegative_price(): void
    {
        $response = $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->from(route('services'))
            ->post(route('addons.store'), [
                'addon_name' => '',
                'price' => -1,
            ]);

        $response->assertRedirect(route('services'))
            ->assertSessionHasErrors(['addon_name', 'price']);

        $this->assertDatabaseCount('addons', 0);
    }

    #[DataProvider('unrepresentableAddonPrices')]
    public function test_addon_writes_reject_prices_the_database_cannot_represent(string $operation, string $price): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $addon = Addon::create(['addon_name' => 'Existing Add-on', 'price' => 150]);
        $payload = ['addon_name' => 'Submitted Add-on', 'price' => $price];

        if ($operation === 'store') {
            $response = $this->actingAs($admin)->from(route('services'))->post(route('addons.store'), $payload);
        } else {
            $response = $this->actingAs($admin)->from(route('services'))->put(route('addons.update', $addon), $payload);
        }

        $response->assertRedirect(route('services'))
            ->assertSessionHasErrors('price');

        $this->assertDatabaseHas('addons', [
            'id' => $addon->id,
            'addon_name' => 'Existing Add-on',
            'price' => 150,
        ]);
        $this->assertDatabaseMissing('addons', ['addon_name' => 'Submitted Add-on']);
    }

    public static function unrepresentableAddonPrices(): array
    {
        return [
            'store rejects fractional cents' => ['store', '150.001'],
            'store rejects values beyond decimal precision' => ['store', '100000000'],
            'update rejects fractional cents' => ['update', '150.001'],
            'update rejects values beyond decimal precision' => ['update', '100000000'],
        ];
    }

    public function test_addon_with_transaction_history_can_be_deactivated_without_deleting_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $addon = Addon::create(['addon_name' => 'Referenced Add-on', 'price' => 150]);
        $service = Service::create([
            'service_name' => 'Massage',
            'duration' => 60,
            'regular_price' => 350,
        ]);
        $customer = Customer::create(['customer_name' => 'Test Customer']);
        $therapist = Therapist::create(['therapist_name' => 'Test Therapist']);
        $transaction = Transaction::create([
            'customer_id' => $customer->id,
            'user_id' => $admin->id,
            'transaction_date' => '2026-11-27 10:00:00',
            'total_amount' => 500,
            'amount_paid' => 500,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);
        $transactionDetail = TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'service_id' => $service->id,
            'therapist_id' => $therapist->id,
            'service_price' => 350,
            'quantity' => 1,
            'subtotal' => 350,
        ]);

        DetailAddon::create([
            'transaction_detail_id' => $transactionDetail->id,
            'addon_id' => $addon->id,
            'addon_price' => 150,
        ]);

        $this->actingAs($admin)->delete(route('addons.destroy', $addon))
            ->assertRedirect(route('services'))
            ->assertSessionHas('success', 'Add-on deactivated successfully.');

        $this->assertDatabaseHas('addons', ['id' => $addon->id, 'is_active' => false]);
        $this->assertSame($addon->id, $transactionDetail->detailAddons()->firstOrFail()->addon->id);
    }

    public function test_inactive_addons_are_not_available_in_point_of_sale(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $activeAddon = Addon::create(['addon_name' => 'Active Add-on', 'price' => 100]);
        $inactiveAddon = Addon::create(['addon_name' => 'Inactive Add-on', 'price' => 150, 'is_active' => false]);

        $managementResponse = $this->actingAs($admin)->get(route('services'));
        $managementResponse->assertOk()
            ->assertSee('Inactive Add-on');

        $response = $this->actingAs($admin)->get(route('pos'));
        $response->assertOk();
        $this->assertSame([$activeAddon->id], $response->viewData('addons')->modelKeys());
        $this->assertModelExists($inactiveAddon);
    }
}
