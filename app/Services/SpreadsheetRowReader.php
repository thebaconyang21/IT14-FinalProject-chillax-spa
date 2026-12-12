<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use SimpleXMLElement;
use ZipArchive;

class SpreadsheetRowReader
{
    /**
     * Read tabular rows from a CSV, TXT, XLSX, or XLS upload.
     *
     * @return list<array{row: int, cells: list<string>}>
     */
    public function read(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        if ($path === false || ! is_file($path)) {
            throw new InvalidArgumentException('Unable to read the uploaded customer file.');
        }

        $extension = mb_strtolower($file->getClientOriginalExtension());

        return match ($extension) {
            'csv', 'txt' => $this->readCsv($path),
            'xlsx' => $this->readXlsx($path),
            'xls' => $this->readXls($path),
            default => throw new InvalidArgumentException('The customer import must be a CSV, TXT, or Excel (.xlsx, .xls) file.'),
        };
    }

    /**
     * @return list<array{row: int, cells: list<string>}>
     */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new InvalidArgumentException('Unable to read the uploaded customer file.');
        }

        $rows = [];
        $rowNumber = 0;

        try {
            while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
                $rowNumber++;

                if ($rowNumber === 1 && isset($row[0]) && is_string($row[0])) {
                    $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', $row[0]) ?? $row[0];
                }

                if ($rowNumber > 1 && count($row) === 1 && $row[0] === null) {
                    continue;
                }

                $rows[] = [
                    'row' => $rowNumber,
                    'cells' => array_map(
                        static fn (mixed $value): string => (string) ($value ?? ''),
                        $row,
                    ),
                ];
            }
        } finally {
            fclose($handle);
        }

        return $rows;
    }

    /**
     * @return list<array{row: int, cells: list<string>}>
     */
    private function readXlsx(string $path): array
    {
        $entries = $this->readZipEntries($path);
        $sheetPath = $this->resolveFirstWorksheetPath($entries);

        if ($sheetPath === null || ! isset($entries[$sheetPath])) {
            throw new InvalidArgumentException('The uploaded Excel (.xlsx) file does not contain a readable worksheet.');
        }

        $sharedStrings = isset($entries['xl/sharedStrings.xml'])
            ? $this->parseSharedStrings($entries['xl/sharedStrings.xml'])
            : [];

        $worksheet = $this->parseXml($entries[$sheetPath]);
        if (! $worksheet instanceof SimpleXMLElement) {
            throw new InvalidArgumentException('The uploaded Excel (.xlsx) worksheet could not be parsed.');
        }

        $rows = [];
        $currentRowNumber = 0;
        $sheetRows = $worksheet->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') ?: [];

        foreach ($sheetRows as $rowElement) {
            $rowAttr = (string) ($rowElement['r'] ?? '');
            $currentRowNumber = ctype_digit($rowAttr) ? (int) $rowAttr : $currentRowNumber + 1;

            $cells = [];
            $nextColIndex = 0;

            foreach ($rowElement->children() as $cellElement) {
                if ($cellElement->getName() !== 'c') {
                    continue;
                }

                $ref = (string) ($cellElement['r'] ?? '');
                $colIndex = $ref !== '' ? $this->columnIndexFromReference($ref) : $nextColIndex;
                $nextColIndex = $colIndex + 1;

                $cells[$colIndex] = $this->extractXlsxCellValue($cellElement, $sharedStrings);
            }

            if ($cells === []) {
                continue;
            }

            $maxCol = max(array_keys($cells));
            $normalized = [];
            for ($i = 0; $i <= $maxCol; $i++) {
                $normalized[] = $cells[$i] ?? '';
            }

            if ($this->isBlankRow($normalized)) {
                continue;
            }

            $rows[] = [
                'row' => $currentRowNumber,
                'cells' => $normalized,
            ];
        }

        return $rows;
    }

    /**
     * @return list<array{row: int, cells: list<string>}>
     */
    private function readXls(string $path): array
    {
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new InvalidArgumentException('Unable to read the uploaded customer file.');
        }

        if ($contents === '') {
            return [];
        }

        if (str_starts_with($contents, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
            return $this->readBiff8Xls($contents);
        }

        $trimmed = ltrim($contents, "\xEF\xBB\xBF \t\r\n");

        if (stripos($trimmed, '<Workbook') !== false && stripos($trimmed, '<Worksheet') !== false) {
            return $this->readSpreadsheetMl($contents);
        }

        if (stripos($trimmed, '<table') !== false) {
            return $this->readHtmlTable($contents);
        }

        throw new InvalidArgumentException('The uploaded Excel (.xls) file could not be read.');
    }

    /**
     * @return array<string, string>
     */
    private function readZipEntries(string $path): array
    {
        if (class_exists(ZipArchive::class)) {
            $zip = new ZipArchive;
            if ($zip->open($path) !== true) {
                throw new InvalidArgumentException('Unable to read the uploaded Excel (.xlsx) file.');
            }

            $entries = [];
            try {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = $zip->getNameIndex($i);
                    if ($name === false || str_ends_with($name, '/')) {
                        continue;
                    }

                    $data = $zip->getFromIndex($i);
                    if ($data !== false) {
                        $entries[ltrim(str_replace('\\', '/', $name), '/')] = $data;
                    }
                }
            } finally {
                $zip->close();
            }

            return $entries;
        }

        return $this->readZipEntriesPurePhp($path);
    }

    /**
     * Pure-PHP ZIP reader fallback when ext-zip is unavailable.
     *
     * @return array<string, string>
     */
    private function readZipEntriesPurePhp(string $path): array
    {
        $data = file_get_contents($path);
        if ($data === false || strlen($data) < 22) {
            throw new InvalidArgumentException('Unable to read the uploaded Excel (.xlsx) file.');
        }

        $eocdPos = strrpos($data, "\x50\x4b\x05\x06");
        if ($eocdPos === false || $eocdPos + 22 > strlen($data)) {
            throw new InvalidArgumentException('Unable to read the uploaded Excel (.xlsx) file.');
        }

        $eocd = unpack('vtotalEntries/VcdSize/VcdOffset', substr($data, $eocdPos + 10, 10));
        if ($eocd === false) {
            throw new InvalidArgumentException('Unable to read the uploaded Excel (.xlsx) file.');
        }

        $offset = $eocd['cdOffset'];
        $entries = [];

        for ($i = 0; $i < $eocd['totalEntries']; $i++) {
            if ($offset + 46 > strlen($data) || substr($data, $offset, 4) !== "\x50\x4b\x01\x02") {
                break;
            }

            $header = unpack(
                'vmethod/vmtime/vmdate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen/vcommentLen/vdisk/vintAttr/VextAttr/VlocalOffset',
                substr($data, $offset + 10, 36),
            );
            if ($header === false) {
                break;
            }

            $name = substr($data, $offset + 46, $header['nameLen']);
            $offset += 46 + $header['nameLen'] + $header['extraLen'] + $header['commentLen'];

            if (str_ends_with($name, '/')) {
                continue;
            }

            $localOffset = $header['localOffset'];
            if ($localOffset + 30 > strlen($data) || substr($data, $localOffset, 4) !== "\x50\x4b\x03\x04") {
                continue;
            }

            $localHeader = unpack('vnameLen/vextraLen', substr($data, $localOffset + 26, 4));
            if ($localHeader === false) {
                continue;
            }

            $payloadOffset = $localOffset + 30 + $localHeader['nameLen'] + $localHeader['extraLen'];
            $compressed = substr($data, $payloadOffset, $header['compSize']);

            $content = match ($header['method']) {
                0 => $compressed,
                8 => @gzinflate($compressed),
                default => false,
            };

            if ($content !== false) {
                $entries[ltrim(str_replace('\\', '/', $name), '/')] = $content;
            }
        }

        return $entries;
    }

    /**
     * @param  array<string, string>  $entries
     */
    private function resolveFirstWorksheetPath(array $entries): ?string
    {
        if (isset($entries['xl/workbook.xml'])) {
            $workbook = $this->parseXml($entries['xl/workbook.xml']);
            $rels = isset($entries['xl/_rels/workbook.xml.rels'])
                ? $this->parseXml($entries['xl/_rels/workbook.xml.rels'])
                : null;

            if ($workbook instanceof SimpleXMLElement && $rels instanceof SimpleXMLElement) {
                $relMap = [];
                foreach ($rels->children() as $rel) {
                    $id = (string) ($rel['Id'] ?? '');
                    $target = (string) ($rel['Target'] ?? '');
                    if ($id !== '' && $target !== '') {
                        $relMap[$id] = ltrim($target, '/');
                    }
                }

                $sheets = $workbook->xpath('//*[local-name()="sheets"]/*[local-name()="sheet"]') ?: [];
                foreach ($sheets as $sheet) {
                    $rAttrs = $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                    $relId = (string) ($rAttrs['id'] ?? '');
                    if ($relId !== '' && isset($relMap[$relId])) {
                        $target = $relMap[$relId];

                        return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
                    }
                }
            }
        }

        if (isset($entries['xl/worksheets/sheet1.xml'])) {
            return 'xl/worksheets/sheet1.xml';
        }

        foreach (array_keys($entries) as $name) {
            if (preg_match('#^xl/worksheets/sheet\d+\.xml$#i', $name) === 1) {
                return $name;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function parseSharedStrings(string $xml): array
    {
        $root = $this->parseXml($xml);
        if (! $root instanceof SimpleXMLElement) {
            return [];
        }

        $strings = [];
        $items = $root->xpath('//*[local-name()="si"]') ?: [];

        foreach ($items as $item) {
            $parts = [];
            $textNodes = $item->xpath('.//*[local-name()="t"]') ?: [];
            foreach ($textNodes as $node) {
                $parts[] = (string) $node;
            }
            $strings[] = implode('', $parts);
        }

        return $strings;
    }

    /**
     * @param  list<string>  $sharedStrings
     */
    private function extractXlsxCellValue(SimpleXMLElement $cell, array $sharedStrings): string
    {
        $type = (string) ($cell['t'] ?? '');

        if ($type === 's') {
            $index = (int) ($cell->v ?? -1);

            return $sharedStrings[$index] ?? '';
        }

        if ($type === 'inlineStr') {
            $parts = [];
            $textNodes = $cell->xpath('.//*[local-name()="is"]//*[local-name()="t"]') ?: [];
            foreach ($textNodes as $node) {
                $parts[] = (string) $node;
            }

            return implode('', $parts);
        }

        if ($type === 'b') {
            return ((string) ($cell->v ?? '')) === '1' ? 'TRUE' : 'FALSE';
        }

        return (string) ($cell->v ?? '');
    }

    private function columnIndexFromReference(string $reference): int
    {
        if (preg_match('/^([A-Z]+)/i', $reference, $matches) !== 1) {
            return 0;
        }

        $letters = strtoupper($matches[1]);
        $index = 0;

        for ($i = 0; $i < strlen($letters); $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }

    private function parseXml(string $xml): ?SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $parsed = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

            return $parsed instanceof SimpleXMLElement ? $parsed : null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * @return list<array{row: int, cells: list<string>}>
     */
    private function readSpreadsheetMl(string $xml): array
    {
        $root = $this->parseXml($xml);
        if (! $root instanceof SimpleXMLElement) {
            throw new InvalidArgumentException('The uploaded Excel (.xls) file could not be read.');
        }

        $rows = [];
        $currentRowNumber = 0;
        $xmlRows = $root->xpath('(//*[local-name()="Worksheet"])[1]//*[local-name()="Table"]/*[local-name()="Row"]') ?: [];

        foreach ($xmlRows as $rowElement) {
            $ssNs = 'urn:schemas-microsoft-com:office:spreadsheet';
            $rowAttrs = $rowElement->attributes($ssNs);
            $rowIndexAttr = (string) ($rowAttrs['Index'] ?? '');
            $currentRowNumber = ctype_digit($rowIndexAttr) ? (int) $rowIndexAttr : $currentRowNumber + 1;

            $cells = [];
            $nextColIndex = 0;

            foreach ($rowElement->children() as $cellElement) {
                if ($cellElement->getName() !== 'Cell') {
                    continue;
                }

                $cellAttrs = $cellElement->attributes($ssNs);
                $colAttr = (string) ($cellAttrs['Index'] ?? '');
                $colIndex = ctype_digit($colAttr) ? ((int) $colAttr - 1) : $nextColIndex;
                $nextColIndex = $colIndex + 1;

                $dataNodes = $cellElement->xpath('./*[local-name()="Data"]') ?: [];
                $cells[$colIndex] = isset($dataNodes[0]) ? (string) $dataNodes[0] : '';
            }

            if ($cells === []) {
                continue;
            }

            $maxCol = max(array_keys($cells));
            $normalized = [];
            for ($i = 0; $i <= $maxCol; $i++) {
                $normalized[] = $cells[$i] ?? '';
            }

            if ($this->isBlankRow($normalized)) {
                continue;
            }

            $rows[] = [
                'row' => $currentRowNumber,
                'cells' => $normalized,
            ];
        }

        return $rows;
    }

    /**
     * @return list<array{row: int, cells: list<string>}>
     */
    private function readHtmlTable(string $html): array
    {
        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        try {
            $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $tables = $dom->getElementsByTagName('table');
        $table = $tables->item(0);
        if (! $table instanceof DOMElement) {
            return [];
        }

        $rows = [];
        $rowNumber = 0;
        foreach ($table->getElementsByTagName('tr') as $tr) {
            $rowNumber++;
            $cells = [];
            foreach ($tr->childNodes as $child) {
                if ($child instanceof DOMElement && in_array(strtolower($child->tagName), ['td', 'th'], true)) {
                    $cells[] = trim($child->textContent);
                }
            }

            if ($cells === [] || $this->isBlankRow($cells)) {
                continue;
            }

            $rows[] = [
                'row' => $rowNumber,
                'cells' => $cells,
            ];
        }

        return $rows;
    }

    /**
     * @return list<array{row: int, cells: list<string>}>
     */
    private function readBiff8Xls(string $oleData): array
    {
        $workbook = $this->extractOleWorkbookStream($oleData);
        if ($workbook === null) {
            throw new InvalidArgumentException('The uploaded Excel (.xls) file could not be read.');
        }

        $records = $this->parseBiffRecords($workbook);
        $sharedStrings = [];
        $grid = [];
        $inSheet = false;
        $pendingFormulaCell = null;

        foreach ($records as $record) {
            $opcode = $record['opcode'];
            $payload = $record['payload'];

            if ($opcode === 0x00FC) {
                $sharedStrings = $this->parseBiff8Sst($payload);

                continue;
            }

            if ($opcode === 0x0809 && strlen($payload) >= 4) {
                $substreamType = unpack('v', substr($payload, 2, 2))[1];
                if ($substreamType === 0x0010) {
                    if ($grid !== []) {
                        break;
                    }
                    $inSheet = true;
                }

                continue;
            }

            if ($opcode === 0x000A && $inSheet) {
                break;
            }

            if (! $inSheet) {
                continue;
            }

            if ($opcode === 0x0207 && $pendingFormulaCell !== null) {
                [$str] = $this->readBiff8String($payload, 0, true);
                $grid[$pendingFormulaCell['row']][$pendingFormulaCell['col']] = $str;
                $pendingFormulaCell = null;

                continue;
            }

            $pendingFormulaCell = null;

            if ($opcode === 0x00FD && strlen($payload) >= 10) {
                $cell = unpack('vrow/vcol/vxf/Vsst', substr($payload, 0, 10));
                $grid[$cell['row']][$cell['col']] = $sharedStrings[$cell['sst']] ?? '';
            } elseif (($opcode === 0x0204 || $opcode === 0x00D6) && strlen($payload) >= 8) {
                $cell = unpack('vrow/vcol/vxf', substr($payload, 0, 6));
                [$str] = $this->readBiff8String($payload, 6, true);
                $grid[$cell['row']][$cell['col']] = $str;
            } elseif ($opcode === 0x0203 && strlen($payload) >= 14) {
                $cell = unpack('vrow/vcol/vxf/eval', substr($payload, 0, 14));
                $grid[$cell['row']][$cell['col']] = $this->formatNumericCell($cell['val']);
            } elseif ($opcode === 0x027E && strlen($payload) >= 10) {
                $cell = unpack('vrow/vcol/vxf/Vrk', substr($payload, 0, 10));
                $grid[$cell['row']][$cell['col']] = $this->formatNumericCell($this->decodeRk($cell['rk']));
            } elseif ($opcode === 0x00BD && strlen($payload) >= 10) {
                $head = unpack('vrow/vcolFirst', substr($payload, 0, 4));
                $colLast = unpack('v', substr($payload, -2))[1];
                $pos = 4;
                for ($col = $head['colFirst']; $col <= $colLast && $pos + 6 <= strlen($payload) - 2; $col++) {
                    $rk = unpack('V', substr($payload, $pos + 2, 4))[1];
                    $grid[$head['row']][$col] = $this->formatNumericCell($this->decodeRk($rk));
                    $pos += 6;
                }
            } elseif ($opcode === 0x0205 && strlen($payload) >= 8) {
                $cell = unpack('vrow/vcol/vxf/Cval/CisErr', substr($payload, 0, 8));
                if ($cell['isErr'] === 0) {
                    $grid[$cell['row']][$cell['col']] = $cell['val'] === 1 ? 'TRUE' : 'FALSE';
                }
            } elseif ($opcode === 0x0006 && strlen($payload) >= 14) {
                $cell = unpack('vrow/vcol', substr($payload, 0, 4));
                $resultBytes = substr($payload, 6, 8);
                if (substr($resultBytes, 6, 2) === "\xFF\xFF") {
                    $kind = ord($resultBytes[0]);
                    if ($kind === 0) {
                        $pendingFormulaCell = ['row' => $cell['row'], 'col' => $cell['col']];
                    } elseif ($kind === 1) {
                        $grid[$cell['row']][$cell['col']] = ord($resultBytes[2]) === 1 ? 'TRUE' : 'FALSE';
                    }
                } else {
                    $num = unpack('e', $resultBytes)[1];
                    $grid[$cell['row']][$cell['col']] = $this->formatNumericCell($num);
                }
            }
        }

        if ($grid === []) {
            return [];
        }

        ksort($grid);
        $rows = [];
        foreach ($grid as $rowIdx => $cols) {
            $maxCol = max(array_keys($cols));
            $normalized = [];
            for ($c = 0; $c <= $maxCol; $c++) {
                $normalized[] = $cols[$c] ?? '';
            }
            if ($this->isBlankRow($normalized)) {
                continue;
            }
            $rows[] = [
                'row' => $rowIdx + 1,
                'cells' => $normalized,
            ];
        }

        return $rows;
    }

    private function extractOleWorkbookStream(string $data): ?string
    {
        if (strlen($data) < 512) {
            return null;
        }

        $sectorShift = unpack('v', substr($data, 30, 2))[1];
        $miniSectorShift = unpack('v', substr($data, 32, 2))[1];
        $sectorSize = 1 << $sectorShift;
        $miniSectorSize = 1 << $miniSectorShift;
        $firstDirSid = unpack('l', substr($data, 48, 4))[1];
        $miniCutoff = unpack('V', substr($data, 56, 4))[1];
        $firstMiniFatSid = unpack('l', substr($data, 60, 4))[1];
        $firstDifatSid = unpack('l', substr($data, 68, 4))[1];

        $fatSids = [];
        for ($i = 0; $i < 109; $i++) {
            $sid = unpack('l', substr($data, 76 + ($i * 4), 4))[1];
            if ($sid >= 0) {
                $fatSids[] = $sid;
            }
        }

        $difatSid = $firstDifatSid;
        $guard = 0;
        while ($difatSid >= 0 && $guard++ < 1024) {
            $sector = $this->readOleSector($data, $difatSid, $sectorSize);
            if ($sector === null) {
                break;
            }
            $intsPerSector = intdiv($sectorSize, 4) - 1;
            for ($i = 0; $i < $intsPerSector; $i++) {
                $sid = unpack('l', substr($sector, $i * 4, 4))[1];
                if ($sid >= 0) {
                    $fatSids[] = $sid;
                }
            }
            $difatSid = unpack('l', substr($sector, $intsPerSector * 4, 4))[1];
        }

        $fat = [];
        foreach ($fatSids as $sid) {
            $sector = $this->readOleSector($data, $sid, $sectorSize);
            if ($sector === null) {
                continue;
            }
            $entries = unpack('l*', $sector);
            if ($entries !== false) {
                array_push($fat, ...array_values($entries));
            }
        }

        $dirStream = $this->readOleChain($data, $firstDirSid, $fat, $sectorSize);
        if ($dirStream === '') {
            return null;
        }

        $rootMiniStream = '';
        $workbookEntry = null;
        $entryCount = intdiv(strlen($dirStream), 128);

        for ($i = 0; $i < $entryCount; $i++) {
            $entry = substr($dirStream, $i * 128, 128);
            $nameLen = unpack('v', substr($entry, 64, 2))[1];
            $type = ord($entry[66]);
            $startSid = unpack('l', substr($entry, 116, 4))[1];
            $size = unpack('V', substr($entry, 120, 4))[1];
            $rawName = substr($entry, 0, max(0, min(64, $nameLen - 2)));
            $name = mb_convert_encoding($rawName, 'UTF-8', 'UTF-16LE');

            if ($i === 0 && $type === 5 && $startSid >= 0 && $size > 0) {
                $rootMiniStream = substr($this->readOleChain($data, $startSid, $fat, $sectorSize), 0, $size);
            }

            if ($type === 2 && in_array(strtolower($name), ['workbook', 'book'], true)) {
                $workbookEntry = ['startSid' => $startSid, 'size' => $size];
            }
        }

        if ($workbookEntry === null || $workbookEntry['startSid'] < 0 || $workbookEntry['size'] === 0) {
            return null;
        }

        if ($workbookEntry['size'] >= $miniCutoff) {
            return substr($this->readOleChain($data, $workbookEntry['startSid'], $fat, $sectorSize), 0, $workbookEntry['size']);
        }

        $miniFatStream = $firstMiniFatSid >= 0 ? $this->readOleChain($data, $firstMiniFatSid, $fat, $sectorSize) : '';
        $miniFat = $miniFatStream !== '' ? array_values(unpack('l*', $miniFatStream) ?: []) : [];

        return substr($this->readMiniChain($rootMiniStream, $workbookEntry['startSid'], $miniFat, $miniSectorSize), 0, $workbookEntry['size']);
    }

    private function readOleSector(string $data, int $sid, int $sectorSize): ?string
    {
        $offset = ($sid + 1) * $sectorSize;
        if ($sid < 0 || $offset + $sectorSize > strlen($data)) {
            return null;
        }

        return substr($data, $offset, $sectorSize);
    }

    /**
     * @param  list<int>  $fat
     */
    private function readOleChain(string $data, int $startSid, array $fat, int $sectorSize): string
    {
        $out = '';
        $sid = $startSid;
        $visited = [];

        while ($sid >= 0 && ! isset($visited[$sid])) {
            $visited[$sid] = true;
            $sector = $this->readOleSector($data, $sid, $sectorSize);
            if ($sector === null) {
                break;
            }
            $out .= $sector;
            $sid = $fat[$sid] ?? -2;
        }

        return $out;
    }

    /**
     * @param  list<int>  $miniFat
     */
    private function readMiniChain(string $miniStream, int $startSid, array $miniFat, int $miniSectorSize): string
    {
        $out = '';
        $sid = $startSid;
        $visited = [];

        while ($sid >= 0 && ! isset($visited[$sid])) {
            $visited[$sid] = true;
            $offset = $sid * $miniSectorSize;
            if ($offset + $miniSectorSize > strlen($miniStream)) {
                break;
            }
            $out .= substr($miniStream, $offset, $miniSectorSize);
            $sid = $miniFat[$sid] ?? -2;
        }

        return $out;
    }

    /**
     * @return list<array{opcode: int, payload: string}>
     */
    private function parseBiffRecords(string $stream): array
    {
        $records = [];
        $pos = 0;
        $len = strlen($stream);

        while ($pos + 4 <= $len) {
            $head = unpack('vopcode/vlength', substr($stream, $pos, 4));
            $pos += 4;
            $payload = substr($stream, $pos, $head['length']);
            $pos += $head['length'];

            if ($head['opcode'] === 0x003C && $records !== []) {
                $last = array_key_last($records);
                if ($records[$last]['opcode'] === 0x00FC) {
                    $records[$last]['payload'] .= $payload;

                    continue;
                }
            }

            $records[] = [
                'opcode' => $head['opcode'],
                'payload' => $payload,
            ];
        }

        return $records;
    }

    /**
     * @return list<string>
     */
    private function parseBiff8Sst(string $payload): array
    {
        if (strlen($payload) < 8) {
            return [];
        }

        $uniqueCount = unpack('V', substr($payload, 4, 4))[1];
        $pos = 8;
        $strings = [];

        for ($i = 0; $i < $uniqueCount && $pos < strlen($payload); $i++) {
            [$text, $pos] = $this->readBiff8String($payload, $pos, true);
            $strings[] = $text;
        }

        return $strings;
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function readBiff8String(string $data, int $offset, bool $twoByteLength): array
    {
        $lenSize = $twoByteLength ? 2 : 1;
        if ($offset + $lenSize + 1 > strlen($data)) {
            return ['', strlen($data)];
        }

        $charCount = $twoByteLength
            ? unpack('v', substr($data, $offset, 2))[1]
            : ord($data[$offset]);
        $flags = ord($data[$offset + $lenSize]);
        $pos = $offset + $lenSize + 1;

        $richRuns = 0;
        if (($flags & 0x08) !== 0 && $pos + 2 <= strlen($data)) {
            $richRuns = unpack('v', substr($data, $pos, 2))[1];
            $pos += 2;
        }

        $extBytes = 0;
        if (($flags & 0x04) !== 0 && $pos + 4 <= strlen($data)) {
            $extBytes = unpack('V', substr($data, $pos, 4))[1];
            $pos += 4;
        }

        $isUtf16 = ($flags & 0x01) !== 0;
        $byteLen = $charCount * ($isUtf16 ? 2 : 1);
        $raw = substr($data, $pos, $byteLen);
        $pos += $byteLen + ($richRuns * 4) + $extBytes;

        $text = $isUtf16
            ? mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE')
            : mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');

        return [$text, $pos];
    }

    private function decodeRk(int $rk): float
    {
        if (($rk & 0x02) !== 0) {
            $intVal = $rk >> 2;
            if (($rk & 0x80000000) !== 0) {
                $intVal -= (1 << 30);
            }
            $value = (float) $intVal;
        } else {
            $packed = pack('VV', 0, $rk & 0xFFFFFFFC);
            $value = unpack('e', $packed)[1];
        }

        return ($rk & 0x01) !== 0 ? $value / 100.0 : $value;
    }

    private function formatNumericCell(float $value): string
    {
        if (fmod($value, 1.0) === 0.0 && abs($value) < 1e15) {
            return sprintf('%.0f', $value);
        }

        return rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
    }

    /**
     * @param  list<string>  $cells
     */
    private function isBlankRow(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (trim($cell) !== '') {
                return false;
            }
        }

        return true;
    }
}
