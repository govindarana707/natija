<?php

namespace Tests\Feature;

use App\Models\ExamClass;
use App\Models\Examination;
use App\Models\StudentResult;
use App\Services\Results\PublicResultAccess;
use App\Services\Results\ResultDocument;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PublicResultSheetTest extends TestCase
{
    private function sampleResult(string $configured, ?string $sealed = null): StudentResult
    {
        $document = [
            'school' => ['name' => 'Synthetic Academy', 'address' => 'Kathmandu', 'logo' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/aX8AAAAASUVORK5CYII='],
            'identity' => ['full_name' => 'Synthetic Student', 'symbol' => 'SYM001', 'class' => 'Class 10',
                'section' => null, 'roll_number' => '07', 'dob' => '2010-01-01', 'session' => '2083'],
            'exam' => 'Terminal Examination',
            'subjects' => [[
                'configuration' => ['code_snapshot' => 'ENG', 'name_snapshot' => 'English',
                    'credit_hours' => '4.00', 'theory_pass' => '30.00', 'practical_pass' => '10.00'],
                'subject_max' => '100.00', 'subject_obtained' => '85.00', 'grade_code' => 'A', 'grade_point' => '3.60',
            ]],
            'totals' => ['gpa_display' => '3.60', 'result_status' => 'Pass', 'obtained_total' => '85.00',
                'applicable_max_total' => '100.00', 'percentage_display' => '85.00'],
        ];
        if ($sealed !== null) {
            $document['result_system'] = $sealed;
        }
        $exam = (new Examination)->forceFill(['result_system' => $configured]);
        $class = new ExamClass;
        $class->setRelation('examination', $exam);
        $result = new StudentResult;
        $result->setRawAttributes(['document_snapshot' => json_encode($document),
            'document_digest' => StudentResult::digest($document)]);
        $result->setRelation('examClass', $class);

        return $result;
    }

    public function test_public_gpa_sheet_and_pdf(): void
    {
        $this->checkSheet('GPA', ['S.N.', 'Subject Code', 'Subject Name', 'Credit Hour', 'Grade', 'Grade Point'],
            ['Grade Point Average (GPA):', 'Result Status:'], ['Full Marks', 'Marks Obtained', 'Total Marks', 'Percentage']);
    }

    public function test_public_percentage_sheet_and_pdf(): void
    {
        $this->checkSheet('Percentage', ['S.N.', 'Subject Code', 'Subject Name', 'Full Marks', 'Marks Obtained'],
            ['Total Marks', 'Percentage', 'Result Status'], ['GPA', 'Grade Point']);
    }

    public function test_unconfigured_legacy_snapshot_uses_gpa_presentation(): void
    {
        $result = $this->sampleResult('Legacy');
        $sheet = app(ResultDocument::class)->project($result);
        $this->assertSame('GPA', $sheet['system']);
        $this->assertArrayNotHasKey('result_system', $result->document());
    }

    private function checkSheet(string $system, array $columns, array $summary, array $excluded): void
    {
        // The older sealed document has no format key. The examination supplies it.
        $result = $this->sampleResult($system);
        $this->mock(PublicResultAccess::class, function ($mock) use ($result) {
            $mock->shouldReceive('view')->times(4)->andReturnUsing(
                function () use ($result) {
                    $sheet = app(ResultDocument::class)->project($result);

                    return $sheet;
                }
            );
        });

        $html = $this->get('/results/view')->assertOk()->getContent();
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        $labels = fn ($nodes) => array_map(fn ($node) => trim($node->textContent), iterator_to_array($nodes));
        $this->assertSame($columns, $labels($xpath->query('//table[contains(@class, "grade-subject-table")]//th')));
        $this->assertSame($summary, $labels($xpath->query('//table[contains(@class, "grade-sheet-summary")]//strong')));
        $this->assertSame($system === 'GPA' ? 'GRADE SHEET' : 'MARK SHEET',
            trim($xpath->query('//h3[contains(@class, "grade-sheet-title")]')->item(0)->textContent));
        $this->assertStringNotContainsString('<strong>Section</strong>', $html);
        if ($system === 'GPA') {
            $this->assertStringContainsString('IMPORTANT NOTICE', $html);
            $this->assertStringContainsString('class="grade-school-logo"', $html);
            $this->assertStringContainsString('not a substitute for the original academic document', $html);
            $pairs = $xpath->query('//table[contains(@class, "grade-info-pair")]//tr');
            $this->assertSame(['Name', ':', 'Synthetic Student'], array_values(array_filter($labels($pairs->item(0)->childNodes), fn ($value) => $value !== '')));
        } else {
            $this->assertStringNotContainsString('IMPORTANT NOTICE', $html);
        }
        foreach ($excluded as $label) {
            $this->assertStringNotContainsString($label, $html);
        }

        $pdf = $this->get('/results/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $extractor = (new ExecutableFinder)->find('pdftotext');
        if ($extractor) {
            $pdfPath = tempnam(sys_get_temp_dir(), 'natija-pdf-');
            $textPath = tempnam(sys_get_temp_dir(), 'natija-text-');
            try {
                file_put_contents($pdfPath, $pdf);
                (new Process([$extractor, $pdfPath, $textPath]))->mustRun();
                $text = file_get_contents($textPath);
            } finally {
                unlink($pdfPath);
                unlink($textPath);
            }
            if ($system === 'GPA') {
                $this->assertStringContainsString('IMPORTANT NOTICE', $text);
                $this->assertStringContainsString('Electronically generated document', $text);
                $this->assertStringContainsString('Powered by NATIJA', $text);
            }
            foreach (array_merge($columns, $summary) as $label) {
                $this->assertStringContainsString($label, $text);
            }
            foreach ($excluded as $label) {
                $this->assertStringNotContainsString($label, $text);
            }
        }
    }
}
