<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

abstract class SecurityDatabaseTestCase extends ResultDatabaseTestCase
{
    protected const ACCESS = '2026_12_22_001400_create_result_access_security.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateFile('2026_12_22_001200_create_student_and_subject_results.php');
        $this->migrateFile('2026_12_22_001300_create_publications_and_current_pointer.php');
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

    protected function grantRow(array $f, string $session = 'synthetic-guest'): array
    {
        return ['session_id' => $session, 'token_digest' => str_repeat("\x81", 32), 'publication_id' => $f['publication'], 'student_result_id' => $f['studentResult'], 'student_id' => $f['student'], 'identity_revision' => 1, 'grant_epoch' => 1, 'issued_at' => '2026-07-17 03:00:00.123456', 'expires_at' => '2026-07-17 03:15:00.123456'];
    }

    protected function importRow(array $f): array
    {
        return ['batch_id' => $f['batch'], 'requested_by' => $f['actor'], 'request_key' => '00000000-0000-4000-8000-000000000001', 'template_version' => 'synthetic-v1', 'expected_draft_revision' => 1, 'expected_configuration_revision' => 1, 'expected_roster_revision' => 1, 'metadata_snapshot' => '{"synthetic_fixture":true}', 'source_name' => 'synthetic-marks.xlsx', 'file_checksum' => str_repeat("\x82", 32), 'size_bytes' => 100, 'row_count' => 1, 'private_path' => 'tmp/synthetic.xlsx', 'validation_report_path' => 'tmp/synthetic-report.json', 'created_at' => '2026-07-17 03:00:00.123456', 'delete_after' => '2026-07-18 03:00:00.123456'];
    }
}
