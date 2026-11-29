<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_imports_valid_rows_and_skips_blank_lines(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $file = $this->csvFile(
            "\xEF\xBB\xBF Customer_Name , CONTACT_NUMBER\r\n".
            " Maria Santos ,0917-123-4567\r\n".
            "\r\n".
            "Ana Reyes,+639181234567\r\n"
        );

        $response = $this->actingAs($admin)->post(route('customers.import'), ['file' => $file]);

        $response->assertRedirect(route('customers'))
            ->assertSessionHas('import_result', [
                'imported' => 2,
                'rejected' => [],
                'total' => 2,
            ]);
        $this->assertDatabaseCount('customers', 2);
        $this->assertDatabaseHas('customers', [
            'customer_name' => 'Maria Santos',
            'contact_number' => '09171234567',
        ]);
        $this->assertDatabaseHas('customers', [
            'customer_name' => 'Ana Reyes',
            'contact_number' => '+639181234567',
        ]);

        $this->get(route('customers'))
            ->assertOk()
            ->assertSee('Imported 2 of 2 rows');
    }

    public function test_admin_can_open_the_import_form_and_download_its_template(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('customers.import.form'))
            ->assertOk()
            ->assertSee('customer-import-modal', false)
            ->assertSee('Import Customers');

        $this->get(route('customers.import.template'))
            ->assertDownload('customers-template.csv')
            ->assertStreamedContent(
                "customer_name,contact_number\n".
                "\"Maria Santos\",09171234567\n".
                "\"Juan Dela Cruz\",09181234567\n".
                "\"Ana Reyes\",+639191234567\n"
            );
    }

    public function test_import_rejects_a_blank_customer_name(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $file = $this->csvFile("customer_name,contact_number\n   ,09171234567\n");

        $this->actingAs($admin)->post(route('customers.import'), ['file' => $file])
            ->assertRedirect(route('customers'))
            ->assertSessionHas('import_result', [
                'imported' => 0,
                'rejected' => [[
                    'row' => 2,
                    'name' => '',
                    'contact' => '09171234567',
                    'reason' => 'Missing customer name',
                ]],
                'total' => 1,
            ]);

        $this->assertDatabaseCount('customers', 0);

        $this->get(route('customers'))
            ->assertOk()
            ->assertSee('Download rejected rows')
            ->assertSee('Missing customer name');
    }

    public function test_import_reports_all_reasons_that_a_row_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $file = $this->csvFile("customer_name,contact_number\n,12345\n");

        $this->actingAs($admin)->post(route('customers.import'), ['file' => $file])
            ->assertRedirect(route('customers'))
            ->assertSessionHas('import_result', [
                'imported' => 0,
                'rejected' => [[
                    'row' => 2,
                    'name' => '',
                    'contact' => '12345',
                    'reason' => 'Missing customer name; Invalid phone number format',
                ]],
                'total' => 1,
            ]);

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_import_rejects_an_invalid_phone_number_format(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $file = $this->csvFile("customer_name,contact_number\nInvalid Phone,12345\n");

        $this->actingAs($admin)->post(route('customers.import'), ['file' => $file])
            ->assertRedirect(route('customers'))
            ->assertSessionHas('import_result', [
                'imported' => 0,
                'rejected' => [[
                    'row' => 2,
                    'name' => 'Invalid Phone',
                    'contact' => '12345',
                    'reason' => 'Invalid phone number format',
                ]],
                'total' => 1,
            ]);

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_import_rejects_a_customer_name_longer_than_100_characters(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $file = $this->csvFile('customer_name,contact_number'.PHP_EOL.str_repeat('a', 101).',09171234567'.PHP_EOL);

        $this->actingAs($admin)->post(route('customers.import'), ['file' => $file])
            ->assertRedirect(route('customers'))
            ->assertSessionHas('import_result', function (array $result): bool {
                return $result['imported'] === 0
                    && $result['total'] === 1
                    && $result['rejected'][0]['row'] === 2
                    && $result['rejected'][0]['reason'] === 'Customer name must not exceed 100 characters';
            });

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_import_rejects_a_missing_contact_number(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $file = $this->csvFile("customer_name,contact_number\nNo Number,\n");

        $this->actingAs($admin)->post(route('customers.import'), ['file' => $file])
            ->assertRedirect(route('customers'))
            ->assertSessionHas('import_result', [
                'imported' => 0,
                'rejected' => [[
                    'row' => 2,
                    'name' => 'No Number',
                    'contact' => '',
                    'reason' => 'Missing contact number',
                ]],
                'total' => 1,
            ]);

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_import_rejects_a_duplicate_contact_from_an_earlier_file_row(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $file = $this->csvFile(
            "customer_name,contact_number\n".
            "First Customer,09171234567\n".
            "\n".
            "Second Customer,0917-123-4567\n"
        );

        $this->actingAs($admin)->post(route('customers.import'), ['file' => $file])
            ->assertRedirect(route('customers'))
            ->assertSessionHas('import_result', [
                'imported' => 1,
                'rejected' => [[
                    'row' => 4,
                    'name' => 'Second Customer',
                    'contact' => '0917-123-4567',
                    'reason' => 'Duplicate of row 2',
                ]],
                'total' => 2,
            ]);

        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseHas('customers', ['customer_name' => 'First Customer']);
        $this->assertDatabaseMissing('customers', ['customer_name' => 'Second Customer']);
    }

    public function test_import_rejects_a_contact_that_already_exists_in_customers(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Customer::create([
            'customer_name' => 'Existing Customer',
            'contact_number' => '09171234567',
        ]);
        $file = $this->csvFile("customer_name,contact_number\nDuplicate Customer,09171234567\n");

        $this->actingAs($admin)->post(route('customers.import'), ['file' => $file])
            ->assertRedirect(route('customers'))
            ->assertSessionHas('import_result', [
                'imported' => 0,
                'rejected' => [[
                    'row' => 2,
                    'name' => 'Duplicate Customer',
                    'contact' => '09171234567',
                    'reason' => 'Duplicate phone number (already in customers)',
                ]],
                'total' => 1,
            ]);

        $this->assertDatabaseCount('customers', 1);
    }

    public function test_import_shows_a_friendly_error_for_an_empty_file(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $file = $this->csvFile('', 'empty.csv');

        $this->actingAs($admin)->post(route('customers.import'), ['file' => $file])
            ->assertRedirect(route('customers'))
            ->assertSessionHas('error', 'The uploaded customer file is empty.');

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_import_shows_a_friendly_error_when_the_header_is_missing(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $file = $this->csvFile("Maria Santos,09171234567\n");

        $this->actingAs($admin)->post(route('customers.import'), ['file' => $file])
            ->assertRedirect(route('customers'))
            ->assertSessionHas('error', 'The CSV header must include customer_name and contact_number.');

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_cashier_cannot_view_or_reach_customer_import_routes(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $file = $this->csvFile("customer_name,contact_number\nMaria Santos,09171234567\n");

        $this->actingAs($cashier)->get(route('customers'))
            ->assertOk()
            ->assertDontSee('Import CSV');
        $this->get(route('customers.import.form'))->assertForbidden();
        $this->post(route('customers.import'), ['file' => $file])->assertForbidden();
        $this->get(route('customers.import.template'))->assertForbidden();

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_import_rejects_a_non_csv_or_txt_upload_with_a_clear_error(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Storage::fake('local');
        $file = UploadedFile::fake()->createWithContent('customers.pdf', 'not a CSV file');

        $this->actingAs($admin)->from(route('customers'))->post(route('customers.import'), ['file' => $file])
            ->assertRedirect(route('customers'))
            ->assertSessionHasErrors([
                'file' => 'The customer import must be a CSV or TXT file.',
            ]);

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_import_rejects_files_larger_than_2_mb(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Storage::fake('local');
        $file = UploadedFile::fake()->create('oversized.csv', 2049, 'text/csv');

        $this->actingAs($admin)->from(route('customers'))->post(route('customers.import'), ['file' => $file])
            ->assertRedirect(route('customers'))
            ->assertSessionHasErrors([
                'file' => 'The customer import file must not exceed 2 MB.',
            ]);

        $this->assertDatabaseCount('customers', 0);
    }

    private function csvFile(string $content, string $filename = 'customers.csv'): UploadedFile
    {
        Storage::fake('local');

        return UploadedFile::fake()->createWithContent($filename, $content);
    }
}
