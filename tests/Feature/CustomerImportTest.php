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
            ->assertSessionHas('error', 'The file header must include customer_name and contact_number.');

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_cashier_cannot_view_or_reach_customer_import_routes(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $file = $this->csvFile("customer_name,contact_number\nMaria Santos,09171234567\n");

        $this->actingAs($cashier)->get(route('customers'))
            ->assertOk()
            ->assertDontSee('Import CSV / Excel');
        $this->get(route('customers.import.form'))->assertForbidden();
        $this->post(route('customers.import'), ['file' => $file])->assertForbidden();
        $this->get(route('customers.import.template'))->assertForbidden();

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_import_rejects_an_unsupported_file_extension_with_a_clear_error(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Storage::fake('local');
        $file = UploadedFile::fake()->createWithContent('customers.pdf', "%PDF-1.4\nnot a spreadsheet");

        $this->actingAs($admin)->from(route('customers'))->post(route('customers.import'), ['file' => $file])
            ->assertRedirect(route('customers'))
            ->assertSessionHasErrors([
                'file' => 'The customer import must be a CSV, TXT, or Excel (.xlsx, .xls) file.',
            ]);

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_import_rejects_a_spoofed_xlsx_upload_with_non_spreadsheet_content(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Storage::fake('local');
        $file = UploadedFile::fake()->createWithContent('customers.xlsx', "%PDF-1.4\nspoofed content");

        $this->actingAs($admin)->from(route('customers'))->post(route('customers.import'), ['file' => $file])
            ->assertRedirect(route('customers'))
            ->assertSessionHasErrors([
                'file' => 'The customer import must be a CSV, TXT, or Excel (.xlsx, .xls) file.',
            ]);

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_admin_imports_customers_from_an_xlsx_workbook(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $file = $this->xlsxFile([
            ['customer_name', 'contact_number'],
            ['Maria Santos', '0917-123-4567'],
            ['', ''],
            ['Ana Reyes', '+639181234567'],
            ['Invalid Row', '12345'],
        ]);

        $this->actingAs($admin)->post(route('customers.import'), ['file' => $file])
            ->assertRedirect(route('customers'))
            ->assertSessionHas('import_result', [
                'imported' => 2,
                'rejected' => [[
                    'row' => 5,
                    'name' => 'Invalid Row',
                    'contact' => '12345',
                    'reason' => 'Invalid phone number format',
                ]],
                'total' => 3,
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
    }

    public function test_admin_imports_customers_from_a_binary_xls_workbook(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $file = $this->binaryXlsFile([
            ['customer_name', 'contact_number'],
            ['Juan Dela Cruz', '09171234567'],
            ['Clara Mendoza', '+639191234567'],
        ]);

        $this->actingAs($admin)->post(route('customers.import'), ['file' => $file])
            ->assertRedirect(route('customers'))
            ->assertSessionHas('import_result', [
                'imported' => 2,
                'rejected' => [],
                'total' => 2,
            ]);

        $this->assertDatabaseCount('customers', 2);
        $this->assertDatabaseHas('customers', [
            'customer_name' => 'Juan Dela Cruz',
            'contact_number' => '09171234567',
        ]);
        $this->assertDatabaseHas('customers', [
            'customer_name' => 'Clara Mendoza',
            'contact_number' => '+639191234567',
        ]);
    }

    public function test_admin_imports_customers_from_a_spreadsheetml_xls_file(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $xml = <<<'XML'
<?xml version="1.0"?>
<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">
    <Worksheet ss:Name="Customers">
        <Table>
            <Row>
                <Cell><Data ss:Type="String">customer_name</Data></Cell>
                <Cell><Data ss:Type="String">contact_number</Data></Cell>
            </Row>
            <Row>
                <Cell><Data ss:Type="String">Elena Cruz</Data></Cell>
                <Cell><Data ss:Type="String">09175551234</Data></Cell>
            </Row>
        </Table>
    </Worksheet>
</Workbook>
XML;

        Storage::fake('local');
        $file = UploadedFile::fake()->createWithContent('customers.xls', $xml);

        $this->actingAs($admin)->post(route('customers.import'), ['file' => $file])
            ->assertRedirect(route('customers'))
            ->assertSessionHas('import_result', [
                'imported' => 1,
                'rejected' => [],
                'total' => 1,
            ]);

        $this->assertDatabaseHas('customers', [
            'customer_name' => 'Elena Cruz',
            'contact_number' => '09175551234',
        ]);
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

    /**
     * @param  list<list<string>>  $rows
     */
    private function xlsxFile(array $rows, string $filename = 'customers.xlsx'): UploadedFile
    {
        $sharedStrings = [];
        $sharedIndex = [];
        $sheetRowsXml = '';

        foreach ($rows as $rowOffset => $cells) {
            $rowNum = $rowOffset + 1;
            $cellsXml = '';

            foreach ($cells as $colOffset => $value) {
                if ($value === '') {
                    continue;
                }

                $colLetter = chr(ord('A') + $colOffset);
                if (! array_key_exists($value, $sharedIndex)) {
                    $sharedIndex[$value] = count($sharedStrings);
                    $sharedStrings[] = $value;
                }

                $cellsXml .= '<c r="'.$colLetter.$rowNum.'" t="s"><v>'.$sharedIndex[$value].'</v></c>';
            }

            if ($cellsXml !== '') {
                $sheetRowsXml .= '<row r="'.$rowNum.'">'.$cellsXml.'</row>';
            }
        }

        $siXml = '';
        foreach ($sharedStrings as $text) {
            $siXml .= '<si><t>'.htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></si>';
        }

        $entries = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
                .'</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                .'</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                .'<sheets><sheet name="Customers" sheetId="1" r:id="rId1"/></sheets>'
                .'</workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
                .'</Relationships>',
            'xl/sharedStrings.xml' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'.count($sharedStrings).'" uniqueCount="'.count($sharedStrings).'">'
                .$siXml
                .'</sst>',
            'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .'<sheetData>'.$sheetRowsXml.'</sheetData>'
                .'</worksheet>',
        ];

        Storage::fake('local');

        return UploadedFile::fake()->createWithContent($filename, $this->buildZip($entries));
    }

    /**
     * @param  array<string, string>  $entries
     */
    private function buildZip(array $entries): string
    {
        $localData = '';
        $centralDir = '';
        $offset = 0;

        foreach ($entries as $name => $content) {
            $compressed = gzdeflate($content);
            $crc = crc32($content);
            $uncompLen = strlen($content);
            $compLen = strlen($compressed);
            $nameLen = strlen($name);

            $localHeader = "\x50\x4b\x03\x04"
                .pack('vvvvvVVVvv', 20, 0, 8, 0, 0, $crc, $compLen, $uncompLen, $nameLen, 0)
                .$name;
            $centralHeader = "\x50\x4b\x01\x02"
                .pack('vvvvvvVVVvvvvvVV', 20, 20, 0, 8, 0, 0, $crc, $compLen, $uncompLen, $nameLen, 0, 0, 0, 0, 0, $offset)
                .$name;

            $localData .= $localHeader.$compressed;
            $centralDir .= $centralHeader;
            $offset += strlen($localHeader) + $compLen;
        }

        $eocd = "\x50\x4b\x05\x06"
            .pack('vvvvVVv', 0, 0, count($entries), count($entries), strlen($centralDir), $offset, 0);

        return $localData.$centralDir.$eocd;
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function binaryXlsFile(array $rows, string $filename = 'customers.xls'): UploadedFile
    {
        $record = static fn (int $opcode, string $payload): string => pack('vv', $opcode, strlen($payload)).$payload;

        $sharedStrings = [];
        $sharedIndex = [];
        $cellRecords = '';

        foreach ($rows as $rowIndex => $cells) {
            foreach ($cells as $colIndex => $value) {
                if (! array_key_exists($value, $sharedIndex)) {
                    $sharedIndex[$value] = count($sharedStrings);
                    $sharedStrings[] = $value;
                }
                $cellRecords .= $record(0x00FD, pack('vvvV', $rowIndex, $colIndex, 0, $sharedIndex[$value]));
            }
        }

        $sstPayload = pack('VV', count($sharedStrings), count($sharedStrings));
        foreach ($sharedStrings as $text) {
            $utf16 = mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');
            $sstPayload .= pack('vC', mb_strlen($text, 'UTF-8'), 0x01).$utf16;
        }

        $globals = $record(0x0809, pack('vvvvVV', 0x0600, 0x0005, 0, 0, 0, 0))
            .$record(0x00FC, $sstPayload)
            .$record(0x000A, '');
        $sheet = $record(0x0809, pack('vvvvVV', 0x0600, 0x0010, 0, 0, 0, 0))
            .$cellRecords
            .$record(0x000A, '');
        $workbook = $globals.$sheet;

        $workbookSize = max(4096, strlen($workbook));
        $workbookPadded = str_pad($workbook, (int) (ceil($workbookSize / 512) * 512), "\x00");
        $workbookSectors = intdiv(strlen($workbookPadded), 512);
        $dirSectorSid = $workbookSectors;
        $fatSectorSid = $dirSectorSid + 1;

        $fatEntries = [];
        for ($i = 0; $i < $workbookSectors; $i++) {
            $fatEntries[] = ($i + 1 < $workbookSectors) ? ($i + 1) : -2;
        }
        $fatEntries[] = -2; // directory sector
        $fatEntries[] = -3; // FAT sector
        while (count($fatEntries) < 128) {
            $fatEntries[] = -1;
        }
        $fatSector = pack('l*', ...$fatEntries);

        $dirEntry = static function (string $name, int $type, int $startSid, int $size): string {
            $utf16Name = $name === '' ? '' : mb_convert_encoding($name."\x00", 'UTF-16LE', 'UTF-8');
            $nameField = str_pad($utf16Name, 64, "\x00");
            $nameLen = $name === '' ? 0 : strlen($utf16Name);

            return $nameField
                .pack('vCClll', $nameLen, $type, 1, -1, -1, -1)
                .str_repeat("\x00", 36)
                .pack('lVV', $startSid, $size, 0);
        };

        $dirSector = $dirEntry('Root Entry', 5, -2, 0)
            .$dirEntry('Workbook', 2, 0, strlen($workbookPadded))
            .$dirEntry('', 0, -1, 0)
            .$dirEntry('', 0, -1, 0);

        $difat = [$fatSectorSid];
        while (count($difat) < 109) {
            $difat[] = -1;
        }

        $header = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"
            .str_repeat("\x00", 16)
            .pack('vvvvvv', 0x003E, 0x0003, 0xFFFE, 9, 6, 0)
            .str_repeat("\x00", 8)
            .pack('VlVVlVlV', 1, $dirSectorSid, 0, 4096, -2, 0, -2, 0)
            .pack('l*', ...$difat);

        Storage::fake('local');

        return UploadedFile::fake()->createWithContent($filename, $header.$workbookPadded.$dirSector.$fatSector);
    }
}
