<?php

namespace App\Services\Spreadsheets;

use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as Writer;
use ZipArchive;

class SafeWorkbook
{
    public const VERSION = 'NATIJA-MARKS-XLSX-v1';

    public function reject(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }

    public function read(string $path): Spreadsheet
    {
        $size = filesize($path);
        if (! $size || $size > 5000000) {
            $this->reject('XLSX files must be at most 5,000,000 bytes.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            $this->reject('Invalid XLSX archive.');
        }
        try {
            if ($zip->numFiles > 128) {
                $this->reject('Unsafe archive structure.');
            }
            $total = 0;
            $names = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = $stat['name'];
                $total += $stat['size'];
                if (isset($names[strtolower($name)]) || ! preg_match('~\A(?:\[Content_Types\]\.xml|_rels/\.rels|docProps/(?:app|core)\.xml|xl/(?:workbook\.xml|_rels/workbook\.xml\.rels|styles\.xml|sharedStrings\.xml|theme/theme1\.xml|worksheets/sheet[12]\.xml|worksheets/_rels/sheet[12]\.xml\.rels))\z~D', $name) || ($stat['encryption_method'] ?? 0) !== 0 || $stat['size'] > 10000000 || $total > 20000000 || $stat['size'] > max(1, $stat['comp_size']) * 200) {
                    $this->reject('Unsafe or excessive XLSX archive content.');
                }
                $names[strtolower($name)] = true;
                $xml = $zip->getFromIndex($i);
                if ($xml === false || ! mb_check_encoding($xml, 'UTF-8') || str_contains($xml, "\0") || preg_match('/<!DOCTYPE|<!ENTITY|encoding\s*=\s*[\'"](?!UTF-8|utf-8)/', $xml)) {
                    $this->reject('Unsafe XML content.');
                }
                $reader = new \XMLReader;
                $prior = libxml_use_internal_errors(true);
                try {
                    if (! $reader->XML($xml, 'UTF-8', LIBXML_NONET)) {
                        $this->reject('Invalid XML content.');
                    }
                    $nodes = 0;
                    $sheets = 0;
                    while ($reader->read()) {
                        if (++$nodes > 150000) {
                            $this->reject('Excessive workbook complexity.');
                        }
                        if ($reader->nodeType !== \XMLReader::ELEMENT) {
                            continue;
                        }
                        if ($reader->localName === 'sheet' && ++$sheets > 2) {
                            $this->reject('Only the two official template sheets are permitted.');
                        }
                        if ($reader->localName === 'col' && ((int) $reader->getAttribute('min') < 1 || (int) $reader->getAttribute('max') > 6)) {
                            $this->reject('Unexpected column dimensions.');
                        }
                        if (($reader->getAttribute('Target') !== null && preg_match('~://|\\\\|^/|\.\.~', $reader->getAttribute('Target'))) || in_array($reader->localName, ['f', 'definedName', 'formula', 'formula1', 'formula2', 'hyperlink', 'oleObject', 'externalReference'], true) || $reader->getAttribute('TargetMode') === 'External') {
                            $this->reject('Formulas, links and active workbook content are not accepted.');
                        }
                        if ($reader->localName === 'row' && (! ctype_digit($reader->getAttribute('r') ?? '') || (int) $reader->getAttribute('r') > 1001)) {
                            $this->reject('At most 1000 student rows are accepted.');
                        }
                        if ($reader->localName === 'c' && (! preg_match('/\A[A-F]([1-9][0-9]{0,3})\z/D', $reader->getAttribute('r') ?? '', $cellRow) || (int) $cellRow[1] > 1001)) {
                            $this->reject('Unexpected worksheet columns.');
                        }
                    }
                    if (libxml_get_errors()) {
                        $this->reject('Invalid XML content.');
                    }
                } finally {
                    $reader->close();
                    libxml_clear_errors();
                    libxml_use_internal_errors($prior);
                }
            }
            foreach (['[content_types].xml', 'xl/workbook.xml', 'xl/worksheets/sheet1.xml', 'xl/worksheets/sheet2.xml'] as $required) {
                if (! isset($names[$required])) {
                    $this->reject('Use the official two-sheet marks template.');
                }
            }
        } finally {
            $zip->close();
        }
        $reader = new Xlsx;
        $reader->setReadDataOnly(false)->setReadEmptyCells(false);
        try {
            $book = $reader->load($path);
        } catch (\Throwable) {
            $this->reject('Unable to read this XLSX template.');
        }
        if ($book->getSheetNames() !== ['Marks', '_NATIJA']) {
            $book->disconnectWorksheets();
            $this->reject('Use the official marks template without renamed sheets.');
        }

        return $book;
    }

    public function output(Spreadsheet $book): string
    {
        ob_start();
        try {
            $writer = new Writer($book);
            $writer->setPreCalculateFormulas(false);
            $writer->save('php://output');

            return ob_get_contents();
        } finally {
            ob_end_clean();
            $book->disconnectWorksheets();
        }
    }

    public function table(array $headers, iterable $rows, string $title = 'Export', array $metadata = []): string
    {
        return $this->tables([$title => [$headers, $rows]], $metadata);
    }

    public function tables(array $tables, array $metadata = []): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        foreach ($tables as $title => [$headers, $rows]) {
            if ($title !== array_key_first($tables)) {
                $sheet = $book->createSheet();
            }
            $sheet->setTitle($title);
            $this->writeRow($sheet, $headers, 1);
            $index = 2;
            foreach ($rows as $row) {
                $this->writeRow($sheet, $row, $index++);
            }
            $sheet->freezePane('A2');
            $sheet->getStyle('1:1')->getFont()->setBold(true);
        }
        if ($metadata) {
            $meta = $book->createSheet()->setTitle('_NATIJA_EXPORT');
            $r = 1;
            foreach ($metadata as $key => $value) {
                $meta->setCellValueExplicit([1, $r], (string) $key, DataType::TYPE_STRING);
                $meta->setCellValueExplicit([2, $r++], is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR) : (string) $value, DataType::TYPE_STRING);
            }
        }

        return $this->output($book);
    }

    private function writeRow(Worksheet $sheet, array $row, int $index): void
    {
        foreach (array_values($row) as $column => $value) {
            // Explicit strings prevent spreadsheet formula injection in names and labels.
            $sheet->setCellValueExplicit([$column + 1, $index], $value === null ? '' : (string) $value, DataType::TYPE_STRING);
        }
    }
}
