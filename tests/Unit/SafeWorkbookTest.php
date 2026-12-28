<?php

namespace Tests\Unit;

use App\Services\Spreadsheets\SafeWorkbook;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;
use ZipArchive;

class SafeWorkbookTest extends TestCase
{
    public function test_real_template_roundtrip_and_formula_macro_link_archive_and_row_limits(): void
    {
        $safe = new SafeWorkbook;
        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('Marks')->setCellValue('A1', 'Student ID')->setCellValue('A2', 'ST000001');
        $book->createSheet()->setTitle('_NATIJA')->setCellValue('A1', 'Metadata');
        $bytes = $safe->output($book);
        $path = tempnam(sys_get_temp_dir(), 'natija_safe_');
        try {
            file_put_contents($path, $bytes);
            $read = $safe->read($path);
            $this->assertSame('ST000001', $read->getSheet(0)->getCell('A2')->getValue());
            $read->disconnectWorksheets();
            $cases = [
                ['xl/worksheets/sheet1.xml', '<worksheet><sheetData><row r="2"><c r="A2"><f>1+1</f><v>2</v></c></row></sheetData></worksheet>'],
                ['xl/vbaProject.bin', 'macro'],
                ['xl/_rels/workbook.xml.rels', '<Relationships><Relationship TargetMode="External" Target="https://example.invalid/private" /></Relationships>'],
                ['xl/worksheets/sheet1.xml', '<!DOCTYPE worksheet [<!ENTITY x SYSTEM "file:///private">]><worksheet/>'],
                ['xl/worksheets/sheet1.xml', '<worksheet><sheetData><row r="1002"/></sheetData></worksheet>'],
                ['xl/sharedStrings.xml', str_repeat('X', 10000001)],
                ['../escape.xml', 'escape'],
            ];
            foreach ($cases as [$name,$content]) {
                file_put_contents($path, $bytes);
                $zip = new ZipArchive;
                $zip->open($path);
                $zip->addFromString($name, $content);
                $zip->close();
                try {
                    $safe->read($path);
                    $this->fail('Expected unsafe workbook rejection');
                } catch (ValidationException $e) {
                    $this->assertNotEmpty($e->errors()['file']);
                }
            }
            file_put_contents($path, str_repeat('X', 5000001));
            try {
                $safe->read($path);
                $this->fail('Expected size rejection');
            } catch (ValidationException $e) {
                $this->assertStringContainsString('5,000,000', $e->getMessage());
            }
        } finally {
            unlink($path);
        }
    }

    public function test_exported_untrusted_names_remain_literal_strings(): void
    {
        $values = ['=WEBSERVICE("https://example.invalid")', '+cmd', '@SUM(A1)', '-1'];
        $bytes = (new SafeWorkbook)->table(['Name'], array_map(fn ($v) => [$v], $values), 'Export', ['Source' => 'PUBLISHED revision 9']);
        $path = tempnam(sys_get_temp_dir(), 'natija_literal_');
        try {
            file_put_contents($path, $bytes);
            $book = (new Xlsx)->load($path);
            $this->assertSame('PUBLISHED revision 9', $book->getSheetByName('_NATIJA_EXPORT')->getCell('B1')->getValue());
            foreach ($values as $i => $value) {
                $cell = $book->getSheet(0)->getCell([1, $i + 2]);
                $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
                $this->assertSame($value, $cell->getValue());
            }
            $book->disconnectWorksheets();
        } finally {
            unlink($path);
        }
    }
}
