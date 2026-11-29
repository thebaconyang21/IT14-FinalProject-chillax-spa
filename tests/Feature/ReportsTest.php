<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_route_renders_report_tabs_and_tables(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->get('/reports');

        $response->assertOk()
            ->assertViewIs('reports')
            ->assertSee('Reports')
            ->assertSee('Export')
            ->assertSee('Daily')
            ->assertSee('Weekly')
            ->assertSee('Monthly')
            ->assertSee('Yearly')
            ->assertSee('Total Sales')
            ->assertSee('Total Therapist Commission')
            ->assertSee('Net Income for the Spa')
            ->assertSee('Top Services')
            ->assertSee('Therapist Commission')
            ->assertSee('sales-chart');
    }
}
