<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PointOfSaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_pos_route_renders_service_picker_and_payment_summary(): void
    {
        $this->seed(DatabaseSeeder::class);

        $response = $this->actingAs(User::query()->where('username', 'cashier')->firstOrFail())->get('/pos');

        $response->assertOk()
            ->assertViewIs('pos')
            ->assertSee('Point of Sale')
            ->assertSee('Maria Santos')
            ->assertSee('Swedish Massage')
            ->assertSee('Ventosa')
            ->assertSee('Happy Hour (weekdays): 10:00 AM - 3:00 PM')
            ->assertSee('Order Summary')
            ->assertSee('E-cash')
            ->assertSee('Process Payment')
            ->assertSee('Print Receipt');
    }
}
