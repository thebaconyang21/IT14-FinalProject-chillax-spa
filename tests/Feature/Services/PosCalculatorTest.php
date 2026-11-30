<?php

namespace Tests\Feature\Services;

use App\Models\Service;
use App\Services\PosCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosCalculatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_calculation_applies_configured_therapist_share_to_happy_hour_price(): void
    {
        $service = Service::create([
            'service_name' => 'Swedish Massage',
            'duration' => 60,
            'happy_hour_price' => 300,
            'regular_price' => 350,
        ]);

        $calculated = app(PosCalculator::class)->calculate($service, [], false, '2026-11-27', '10:00');

        $this->assertSame(300.0, $calculated['service_price']);
        $this->assertSame(300.0, $calculated['subtotal']);
        $this->assertSame(180.0, $calculated['commission']);
    }
}
