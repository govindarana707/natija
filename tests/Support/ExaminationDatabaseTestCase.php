<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

abstract class ExaminationDatabaseTestCase extends AcademicDatabaseTestCase
{
    protected const CORE = '2026_12_22_000500_create_examination_scopes.php';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_12_22_000200_create_academic_scopes_and_curriculum.php', '2026_12_22_000300_create_rolls_and_enrollments.php', '2026_12_22_000400_create_teacher_assignments_and_sequences.php', '2026_12_22_000450_create_grading_policies.php', self::CORE] as $file) {
            $this->migrateFile($file);
        }
    }

    protected function examRow(int $session, string $code = 'EXM000001', string $name = 'First Terminal'): array
    {
        $type = DB::table('exam_types')->value('id') ?? DB::table('exam_types')->insertGetId(['name' => 'Terminal', 'name_normalized' => 'terminal']);

        return ['session_id' => $session, 'exam_type_id' => $type, 'code' => $code, 'name' => $name, 'name_normalized' => strtolower($name), 'starts_on' => '2026-07-01', 'ends_on' => '2026-07-15', 'symbol_bs_year' => 2083];
    }

    protected function policy(): int
    {
        return DB::table('grading_policies')->value('id') ?? DB::table('grading_policies')->insertGetId(['name' => 'Synthetic policy', 'version' => 1, 'policy_contract' => '{"synthetic_fixture":true}']);
    }

    protected function examClassRow(int $exam, int $session, int $offering): array
    {
        return ['exam_id' => $exam, 'session_id' => $session, 'class_offering_id' => $offering, 'grading_policy_id' => $this->policy()];
    }

    protected function examSubjectRow(int $examClass, int $offering, int $subject, string $kind = 'Compulsory'): array
    {
        return ['exam_class_id' => $examClass, 'class_offering_id' => $offering, 'subject_offering_id' => $subject, 'code_snapshot' => 'SYNTHETIC-1', 'name_snapshot' => 'Synthetic Subject', 'requirement_kind' => $kind, 'credit_hours' => '4.00', 'theory_max' => '75.00', 'theory_pass' => '0.00', 'practical_max' => '25.00', 'practical_pass' => '0.00'];
    }
}
