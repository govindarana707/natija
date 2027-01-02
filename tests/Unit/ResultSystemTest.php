<?php

namespace Tests\Unit;

use App\Services\Results\ResultSystem;
use PHPUnit\Framework\TestCase;

class ResultSystemTest extends TestCase
{
    public function test_legacy_evidence_is_unchanged_and_keeps_its_presentation(): void
    {
        $document = ['totals' => ['obtained_total' => '85.00', 'applicable_max_total' => '100.00',
            'percentage_display' => '85.00', 'gpa_display' => '3.92', 'result_status' => 'Pass']];

        $this->assertSame($document, ResultSystem::seal($document, 'Legacy'));
        $this->assertSame('Legacy', ResultSystem::format($document));
        $this->assertSame(['Total marks' => '85.00 / 100.00', 'Percentage' => '85.00%',
            'GPA' => '3.92', 'Result' => 'Pass'], ResultSystem::summary($document['totals'], 'Legacy'));
    }

    public function test_selected_formats_project_the_same_subject_evidence(): void
    {
        $line = ['configuration' => ['code_snapshot' => 'MATH', 'name_snapshot' => 'Mathematics',
            'credit_hours' => '4.00', 'theory_pass' => '30.00', 'practical_pass' => '10.00'],
            'subject_max' => '100.00', 'subject_obtained' => '85.00', 'grade_code' => 'A+', 'grade_point' => '4.00'];

        $this->assertSame(['code' => 'MATH', 'name' => 'Mathematics', 'credit' => '4.00',
            'grade' => 'A+', 'point' => '4.00'], ResultSystem::subject($line, 'GPA'));
        $this->assertSame(['code' => 'MATH', 'name' => 'Mathematics', 'full_marks' => '100.00',
            'pass_marks' => '40.00', 'obtained' => '85.00'], ResultSystem::subject($line, 'Percentage'));
        $this->assertSame('Percentage', ResultSystem::format(ResultSystem::seal([], 'Percentage')));
    }
}
