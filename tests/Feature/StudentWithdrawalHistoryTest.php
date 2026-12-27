<?php

namespace Tests\Feature;

use App\Models\SchoolProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\ResultDatabaseTestCase;

class StudentWithdrawalHistoryTest extends ResultDatabaseTestCase
{
    private User $admin;

    private array $fixture;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_12_22_001200_create_student_and_subject_results.php', '2026_12_22_001300_create_publications_and_current_pointer.php', '2026_12_22_001400_create_result_access_security.php', '2026_12_22_001600_create_audit_events.php', '2026_12_23_000100_add_temporary_password_expiry_to_users.php'] as $file) {
            $this->migrateFile($file);
        }
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test', 'phone' => '000', 'principal_name' => 'Test Principal']);
        $this->admin = User::forceCreate(['name' => 'Synthetic Admin', 'username' => 'correction.admin', 'password' => 'synthetic-password', 'role' => 'Admin', 'status' => 'Active', 'auth_version' => 1, 'must_change_password' => false]);
        $this->fixture = $this->resultFixture();
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
    }

    public function test_withdrawal_preserves_finalized_roster_marks_and_published_history(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-07-20 00:00:00', 'UTC'));
        $f = $this->fixture;
        DB::table('academic_sessions')->where('id', $f['session'])->update(['status' => 'Active']);
        DB::table('exam_classes')->where('id', $f['class'])->update(['roster_confirmed_by' => $f['actor'], 'roster_confirmed_at' => '2026-07-16 00:00:00']);
        DB::table('result_runs')->where('id', $f['run'])->update(['status' => 'Complete', 'processed_at' => '2026-07-17 01:00:00', 'rank_ready' => 1]);
        DB::table('result_runs')->where('id', $f['run'])->update(['verified_by' => $f['actor'], 'verified_at' => '2026-07-17 02:00:00', 'verified_source_revision' => 1]);
        $publication = DB::table('publications')->insertGetId(['exam_class_id' => $f['class'], 'result_run_id' => $f['run'], 'published_by' => $f['actor'], 'published_at' => '2026-07-17 03:00:00', 'reason' => 'Synthetic finalized history', 'template_version' => 'synthetic-v1']);
        DB::table('exam_classes')->where('id', $f['class'])->update(['current_publication_id' => $publication]);
        $participant = DB::table('exam_participants')->where('id', $f['participant'])->first();
        $marks = DB::table('submitted_marks')->where('id', $f['mark'])->first();
        $result = DB::table('student_results')->where('id', $f['studentResult'])->first();
        $this->post('/admin/students/'.$f['student'].'/enrollments/'.$f['enrollment'].'/withdraw', ['confirmation' => 1, 'reason' => 'Approved withdrawal without academic success condition', 'expected_revision' => 1])->assertRedirect();
        $this->assertDatabaseHas('enrollments', ['id' => $f['enrollment'], 'status' => 'Withdrawn']);
        $this->assertEquals($participant, DB::table('exam_participants')->where('id', $f['participant'])->first());
        $this->assertEquals($marks, DB::table('submitted_marks')->where('id', $f['mark'])->first());
        $this->assertEquals($result, DB::table('student_results')->where('id', $f['studentResult'])->first());
        $this->assertSame($publication, DB::table('exam_classes')->where('id', $f['class'])->value('current_publication_id'));
        $this->assertDatabaseCount('audit_events', 1);
    }
}
