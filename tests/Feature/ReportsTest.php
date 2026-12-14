<?php

namespace Tests\Feature;

use App\Models\Commission;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_route_renders_report_tabs_and_tables(): void
    {
        $admin = User::factory()->create(['name' => 'Administrator', 'role' => 'admin']);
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

    public function test_daily_weekly_monthly_and_yearly_reports_aggregate_paid_sales_and_commissions(): void
    {
        $admin = $this->seedReportData();

        $expectedPeriods = [
            ['daily', '2026-11-30', 100.0, 60.0, 1],
            ['weekly', '2026-11-30', 300.0, 180.0, 2],
            ['monthly', '2026-11', 400.0, 240.0, 2],
            ['yearly', '2026', 1500.0, 900.0, 5],
        ];

        foreach ($expectedPeriods as [$period, $date, $sales, $commission, $transactions]) {
            $response = $this->actingAs($admin)->get(route('reports', [
                'period' => $period,
                'date' => $date,
            ]));

            $response->assertOk()->assertViewIs('reports');
            $summary = $response->viewData('summary');
            $this->assertSame($sales, $summary['sales'], "{$period} sales");
            $this->assertSame($commission, $summary['commission'], "{$period} commission");
            $this->assertSame($transactions, $summary['transactions'], "{$period} transaction count");

            if ($period === 'daily') {
                $this->assertSame('10 AM', $response->viewData('chartLabels')[0]);
                $this->assertSame(100.0, $response->viewData('chartSales')[0]);
                $this->assertSame(60.0, $response->viewData('chartCommissions')[0]);
            }
        }
    }

    public function test_top_services_report_uses_the_service_name_saved_on_the_transaction(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = Customer::create(['customer_name' => 'Snapshot Report Customer']);
        $service = Service::create([
            'service_name' => 'Original Report Service',
            'duration' => 60,
            'regular_price' => 500,
        ]);
        $therapist = Therapist::create(['therapist_name' => 'Snapshot Report Therapist']);
        $transaction = Transaction::create([
            'customer_id' => $customer->id,
            'user_id' => $admin->id,
            'transaction_date' => '2026-11-30 04:00:00',
            'total_amount' => 500,
            'amount_paid' => 500,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);
        TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'service_id' => $service->id,
            'service_name_snapshot' => 'Original Report Service',
            'therapist_id' => $therapist->id,
            'service_price' => 500,
            'quantity' => 1,
            'subtotal' => 500,
        ]);
        $service->update(['service_name' => 'Renamed Catalog Service']);

        $response = $this->actingAs($admin)->get(route('reports', [
            'period' => 'daily',
            'date' => '2026-11-30',
        ]));

        $response->assertOk()
            ->assertViewIs('reports');
        $this->assertSame('Original Report Service', $response->viewData('topServices')->first()->service_name);
    }

    #[DataProvider('reportPeriods')]
    public function test_admin_can_export_accurate_period_totals_as_csv(
        string $period,
        string $date,
        string $filename,
        string $sales,
        string $commission,
    ): void {
        $admin = $this->seedReportData();

        $response = $this->actingAs($admin)->get(route('reports.export', [
            'period' => $period,
            'date' => $date,
        ]));

        $response->assertDownload($filename);
        $rows = array_map(
            static fn (string $line): array => str_getcsv(rtrim($line, "\r")),
            explode("\n", $response->streamedContent()),
        );
        $summaryRows = [];
        foreach ($rows as $row) {
            if (in_array($row[0] ?? null, ['Total Sales', 'Total Therapist Commission'], true)) {
                $summaryRows[$row[0]] = $row;
            }
        }

        $this->assertSame(['Total Sales', $sales], $summaryRows['Total Sales'] ?? null);
        $this->assertSame(['Total Therapist Commission', $commission], $summaryRows['Total Therapist Commission'] ?? null);
    }

    /**
     * @return array<string, array{string, string, string, string, string}>
     */
    public static function reportPeriods(): array
    {
        return [
            'daily' => ['daily', '2026-11-30', 'chillax-spa-report-daily-2026-11-30.csv', '₱100.00', '₱60.00'],
            'weekly' => ['weekly', '2026-11-30', 'chillax-spa-report-weekly-2026-11-30.csv', '₱300.00', '₱180.00'],
            'monthly' => ['monthly', '2026-11', 'chillax-spa-report-monthly-2026-11-01.csv', '₱400.00', '₱240.00'],
            'yearly' => ['yearly', '2026', 'chillax-spa-report-yearly-2026-01-01.csv', '₱1,500.00', '₱900.00'],
        ];
    }

    private function seedReportData(): User
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = Customer::create(['customer_name' => 'Reports Customer']);
        $service = Service::create([
            'service_name' => 'Reports Massage',
            'duration' => 60,
            'regular_price' => 500,
        ]);
        $therapist = Therapist::create(['therapist_name' => 'Reports Therapist']);

        foreach ([
            ['2026-11-30 02:30:00', 100.0, 60.0, 'paid'],
            ['2026-12-01 03:00:00', 200.0, 120.0, 'paid'],
            ['2026-11-12 02:00:00', 300.0, 180.0, 'paid'],
            ['2026-10-15 02:00:00', 400.0, 240.0, 'paid'],
            ['2026-01-10 02:00:00', 500.0, 300.0, 'paid'],
            ['2026-11-30 05:00:00', 900.0, 540.0, 'unpaid'],
        ] as [$date, $amount, $commissionAmount, $status]) {
            $transaction = Transaction::create([
                'customer_id' => $customer->id,
                'user_id' => $admin->id,
                'transaction_date' => $date,
                'total_amount' => $amount,
                'amount_paid' => $status === 'paid' ? $amount : 0,
                'change_amount' => 0,
                'payment_method' => 'cash',
                'payment_status' => $status,
            ]);
            $detail = TransactionDetail::create([
                'transaction_id' => $transaction->id,
                'service_id' => $service->id,
                'therapist_id' => $therapist->id,
                'service_price' => $amount,
                'quantity' => 1,
                'subtotal' => $amount,
            ]);
            Commission::create([
                'therapist_id' => $therapist->id,
                'transaction_detail_id' => $detail->id,
                'commission_amount' => $commissionAmount,
                'commission_date' => substr($date, 0, 10),
            ]);
        }

        return $admin;
    }
}
