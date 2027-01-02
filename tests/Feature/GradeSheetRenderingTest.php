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
            'school' => ['name' => 'Synthetic Academy', 'address' => 'Kathmandu'],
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
            foreach (['GRADE SHEET', 'Synthetic Academy', 'Kathmandu', 'Terminal Examination', 'Subject Code',
                'Subject Name', 'Grade Point', '3.60', 'Result Status', 'Class Teacher', 'Principal'] as $text) {
                $this->assertStringContainsString($text, $html);
            }
            foreach (['<strong>Section</strong>', 'Full marks', 'Pass marks', 'Obtained marks', 'Total marks', 'Percentage'] as $text) {
                $this->assertStringNotContainsString($text, $html);
            }
        }

        $this->assertStringStartsWith('%PDF-', app(MarksheetPdf::class)->render($sheet));
    }

    public function test_section_is_shown_when_present_and_percentage_keeps_its_layout(): void
    {
        $document = $this->document();
        $document['identity']['section'] = 'B';
        $gpa = app(ResultDocument::class)->fromDocument(['result_system' => 'GPA'] + $document);
        $html = view('marksheets.result-sheet', ['sheet' => $gpa])->render();
        $this->assertStringContainsString('<strong>Section</strong><span>B</span>', $html);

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
