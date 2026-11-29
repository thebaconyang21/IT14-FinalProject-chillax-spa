<?php

namespace App\Services;

use App\Models\Customer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CustomerImporter
{
    /**
     * @return array{
     *     imported: int,
     *     rejected: list<array{row: int, name: string, contact: string, reason: string}>,
     *     total: int
     * }
     */
    public function import(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        $handle = $path === false ? false : fopen($path, 'rb');

        if ($handle === false) {
            throw new InvalidArgumentException('Unable to read the uploaded customer file.');
        }

        try {
            $header = fgetcsv($handle, null, ',', '"', '');

            if ($header === false) {
                throw new InvalidArgumentException('The uploaded customer file is empty.');
            }

            if (isset($header[0]) && is_string($header[0])) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]) ?? $header[0];
            }

            $header = array_map(
                static fn (mixed $column): string => mb_strtolower(trim((string) $column)),
                $header,
            );
            $nameIndex = array_search('customer_name', $header, true);
            $contactIndex = array_search('contact_number', $header, true);

            if ($nameIndex === false || $contactIndex === false) {
                throw new InvalidArgumentException('The CSV header must include customer_name and contact_number.');
            }

            $rows = [];
            $seenContacts = [];
            $total = 0;
            $rowNumber = 1;

            while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
                $rowNumber++;

                if (count($row) === 1 && $row[0] === null) {
                    continue;
                }

                $total++;
                $name = trim((string) ($row[$nameIndex] ?? ''));
                $contact = trim((string) ($row[$contactIndex] ?? ''));
                $normalizedContact = preg_replace('/[\s-]+/', '', $contact) ?? '';
                $reasons = [];

                if ($name === '') {
                    $reasons[] = 'Missing customer name';
                } elseif (mb_strlen($name) > 100) {
                    $reasons[] = 'Customer name must not exceed 100 characters';
                }

                if ($normalizedContact === '') {
                    $reasons[] = 'Missing contact number';
                } elseif (preg_match('/^(09|\+639)\d{9}$/', $normalizedContact) !== 1) {
                    $reasons[] = 'Invalid phone number format';
                }

                if ($normalizedContact !== '') {
                    if (array_key_exists($normalizedContact, $seenContacts)) {
                        $reasons[] = 'Duplicate of row '.$seenContacts[$normalizedContact];
                    } else {
                        $seenContacts[$normalizedContact] = $rowNumber;
                    }
                }

                $rows[] = [
                    'row' => $rowNumber,
                    'name' => $name,
                    'contact' => $contact,
                    'normalized_contact' => $normalizedContact,
                    'reasons' => $reasons,
                ];
            }
        } finally {
            fclose($handle);
        }

        $contacts = array_values(array_unique(array_filter(
            array_column($rows, 'normalized_contact'),
            static fn (string $contact): bool => $contact !== '',
        )));
        $existingContacts = [];

        foreach (array_chunk($contacts, 500) as $contactChunk) {
            $existingContacts = [
                ...$existingContacts,
                ...Customer::query()->whereIn('contact_number', $contactChunk)->pluck('contact_number')->all(),
            ];
        }

        $existingContacts = array_fill_keys($existingContacts, true);
        $importedRows = [];
        $rejected = [];

        foreach ($rows as $row) {
            if ($row['normalized_contact'] !== '' && isset($existingContacts[$row['normalized_contact']])) {
                $row['reasons'][] = 'Duplicate phone number (already in customers)';
            }

            if ($row['reasons'] !== []) {
                $rejected[] = [
                    'row' => $row['row'],
                    'name' => $row['name'],
                    'contact' => $row['contact'],
                    'reason' => implode('; ', $row['reasons']),
                ];

                continue;
            }

            $importedRows[] = [
                'customer_name' => $row['name'],
                'contact_number' => $row['normalized_contact'],
            ];
        }

        DB::transaction(function () use ($importedRows): void {
            foreach ($importedRows as $customer) {
                Customer::create($customer);
            }
        });

        return [
            'imported' => count($importedRows),
            'rejected' => $rejected,
            'total' => $total,
        ];
    }
}
