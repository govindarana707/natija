<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

abstract class SecurityDatabaseTestCase extends ResultDatabaseTestCase
{
    protected const ACCESS = '2026_12_22_001400_create_result_access_security.php';

    protected function setUp(): void
    {
        parent::setUp();
    }

    protected function securityFixture(): array
    {
        $f = $this->resultFixture();
        DB::table('student_results')->where('id', $f['studentResult'])->update($this->passValues());
        $otherStudent = $this->student('ST000002');
        $enrollment = DB::table('enrollments')->insertGetId($this->enrollmentRow($f['session'], $f['offering'], $f['cohort'], $otherStudent, $f['actor']));
        $participant = DB::table('exam_participants')->insertGetId(array_replace($f['row'], ['student_id' => $otherStudent, 'enrollment_id' => $enrollment, 'identity_snapshot' => '{"student_code":"ST000002","full_name":"Synthetic Student","dob":"2010-01-01"}']));
        $otherResult = DB::table('student_results')->insertGetId(array_replace($f['studentRow'], ['participant_id' => $participant, 'identity_snapshot' => '{"student_code":"ST000002","full_name":"Synthetic Student","dob":"2010-01-01"}'], $this->passValues()));
        DB::table('result_runs')->where('id', $f['run'])->update(['status' => 'Complete', 'rank_ready' => 1, 'processed_at' => '2026-07-17 01:00:00']);
        DB::table('result_runs')->where('id', $f['run'])->update(['verified_by' => $f['actor'], 'verified_at' => '2026-07-17 02:00:00', 'verified_source_revision' => 1]);
        $publication = DB::table('publications')->insertGetId(['exam_class_id' => $f['class'], 'result_run_id' => $f['run'], 'published_by' => $f['actor'], 'published_at' => '2026-07-17 03:00:00', 'reason' => 'Synthetic security fixture', 'template_version' => 'synthetic-v1']);
        DB::table('exam_classes')->where('id', $f['class'])->update(['current_publication_id' => $publication]);

        return $f + compact('publication', 'otherStudent', 'otherResult');
    }

    protected function sessionRow(string $id, ?int $user = null): array
    {
        return ['id' => $id, 'user_id' => $user, 'payload' => 'synthetic-private-payload', 'last_activity' => 1];
    }

    protected function lookupRow(array $f): array
    {
        return ['publication_id' => $f['publication'], 'student_result_id' => $f['studentResult'], 'key_version' => 'synthetic-v1', 'lookup_digest' => str_repeat("\x80", 32), 'identity_revision' => 1];
    }
}
