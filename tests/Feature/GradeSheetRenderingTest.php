<?php

namespace Tests\Feature;

use App\Services\Results\MarksheetPdf;
use App\Services\Results\ResultDocument;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class GradeSheetRenderingTest extends TestCase
{
    private function document(): array
    {
        return [
            'school' => ['name' => 'Synthetic Academy', 'address' => 'Kathmandu', 'logo' => null],
            'identity' => ['full_name' => 'A Very Long Synthetic Student Name', 'symbol' => 'SYM001',
                'class' => 'Class 10', 'section' => null, 'roll_number' => '07', 'dob' => '2010-01-01', 'session' => '2083'],
            'exam' => 'Terminal Examination',
            'subjects' => [[
                'configuration' => ['code_snapshot' => 'ENG', 'name_snapshot' => 'English Language and Literature',
                    'credit_hours' => '4.00', 'theory_pass' => '30.00', 'practical_pass' => '10.00'],
                'subject_max' => '100.00', 'subject_obtained' => '85.00', 'grade_code' => 'A', 'grade_point' => '3.60',
            ]],
            'totals' => ['gpa_display' => '3.60', 'result_status' => 'Pass', 'obtained_total' => '85.00',
                'applicable_max_total' => '100.00', 'percentage_display' => '85.00'],
        ];
    }

    public function test_gpa_web_and_pdf_use_the_same_stored_grade_sheet(): void
    {
        $document = ['result_system' => 'GPA'] + $this->document();
        $sheet = app(ResultDocument::class)->fromDocument($document);
        $school = $sheet['school']['name'];
        $web = Blade::render('<x-marksheet-preview :school="$school" :sheet="$sheet" />', compact('school', 'sheet'));
        $pdfHtml = view('pdf.marksheet', compact('sheet'))->render();

        foreach ([$web, $pdfHtml] as $html) {
            foreach (['GRADE SHEET', 'SYNTHETIC ACADEMY', 'Kathmandu', 'Terminal Examination', 'Subject Code',
                'Subject Name', 'Credit Hour', 'Grade Point', '3.60', 'Result Status', 'Class Teacher', 'Principal'] as $text) {
                $this->assertStringContainsString($text, $html);
            }
            foreach (['<strong>Section</strong>', 'Full marks', 'Pass marks', 'Obtained marks', 'Total marks', 'Percentage'] as $text) {
                $this->assertStringNotContainsString($text, $html);
            }
        }

        $this->assertStringStartsWith('%PDF-', app(MarksheetPdf::class)->render($sheet));
    }

    public function test_missing_credits_are_reported_without_inventing_values(): void
    {
        $document = ['result_system' => 'GPA'] + $this->document();
        unset($document['subjects'][0]['configuration']['credit_hours']);
        $sheet = app(ResultDocument::class)->fromDocument($document);
        $this->assertSame('-', $sheet['subjects'][0]['credit']);
        $this->assertSame(1, $sheet['missing_credit_hours']);
        $html = view('marksheets.result-sheet', compact('sheet'))->render();
        $this->assertStringContainsString('Credit hours are unavailable', $html);
    }

    public function test_short_gpa_sheet_fits_on_one_a4_page(): void
    {
        $document = ['result_system' => 'GPA'] + $this->document();
        $document['subjects'] = array_fill(0, 6, $document['subjects'][0]);
        $sheet = app(ResultDocument::class)->fromDocument($document);
        $pdf = app(MarksheetPdf::class)->render($sheet);

        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page\b/', $pdf));
        $this->assertStringContainsString('/MediaBox', $pdf);
    }

    public function test_gpa_pdf_handles_many_subjects(): void
    {
        $document = ['result_system' => 'GPA'] + $this->document();
        $subject = $document['subjects'][0];
        $document['subjects'] = array_fill(0, 75, $subject);
        $sheet = app(ResultDocument::class)->fromDocument($document);
        $pdf = app(MarksheetPdf::class)->render($sheet);
        $pages = preg_match_all('/\/Type\s*\/Page\b/', $pdf);
        $this->assertGreaterThan(1, $pages);
        $this->assertLessThan(10, $pages);
    }

    public function test_section_is_shown_when_present_and_percentage_keeps_its_layout(): void
    {
        $document = $this->document();
        $document['identity']['section'] = 'B';
        $gpa = app(ResultDocument::class)->fromDocument(['result_system' => 'GPA'] + $document);
        $html = view('marksheets.result-sheet', ['sheet' => $gpa])->render();
        $this->assertStringContainsString('<th scope="row">Section</th><td class="info-colon">:</td>', $html);
        $this->assertStringContainsString('<td class="info-value">B</td>', $html);

        $sheet = app(ResultDocument::class)->fromDocument(['result_system' => 'Percentage'] + $document);
        $html = view('pdf.marksheet', compact('sheet'))->render();
        $this->assertStringContainsString('Full Marks', $html);
        $this->assertStringContainsString('MARK SHEET', $html);
        $this->assertStringContainsString('Percentage', $html);
        $this->assertStringNotContainsString('Pass marks', $html);
        $this->assertStringNotContainsString('Grade Point', $html);
        $this->assertStringNotContainsString('GRADE SHEET', $html);
    }
}
