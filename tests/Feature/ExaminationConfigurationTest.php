<?php

namespace Tests\Feature;

use App\Models\Examination;
use App\Models\ExamSubject;
use App\Models\SchoolProfile;
use App\Models\User;
use App\Services\Examinations\ConfigureExamination;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\MarksDatabaseTestCase;

class ExaminationConfigurationTest extends MarksDatabaseTestCase
{
    private User $admin;

    private array $f;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->migrateFile('2026_12_22_001000_create_marks_submissions_and_snapshots.php');
        $this->migrateFile('2026_12_22_001100_create_result_runs.php');
        $this->migrateFile('2026_12_22_001200_create_student_and_subject_results.php');
        $this->migrateFile('2026_12_22_001300_create_publications_and_current_pointer.php');
        $this->migrateFile('2026_12_22_001600_create_audit_events.php');
        $this->migrateFile('2026_12_23_000100_add_temporary_password_expiry_to_users.php');
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test', 'phone' => '000', 'principal_name' => 'Synthetic Principal']);
        $this->admin = User::forceCreate(['name' => 'Synthetic Admin', 'username' => 'config.admin', 'password' => 'synthetic-password', 'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
        $session = $this->academicSession();
        [$offering] = $this->scope($session);
        $exam = DB::table('examinations')->insertGetId($this->examRow($session, 'EXM000099'));
        $policy = $this->policy();
        DB::table('grading_policies')->where('id', $policy)->update(['status' => 'Active', 'approved_by' => $this->admin->id, 'approved_at' => now()]);
        $class = DB::table('exam_classes')->insertGetId($this->examClassRow($exam, $session, $offering));
        $subject = $this->subjectOffering($offering, 'MATH-9', 'Compulsory');
        $this->f = compact('exam', 'class', 'session', 'offering', 'policy', 'subject');
    }

    private function url(?int $subject = null): string
    {
        return '/admin/examinations/'.$this->f['exam'].'/classes/'.$this->f['class'].'/subjects'.($subject ? '/'.$subject : '');
    }

    private function payload(array $changes = []): array
    {
        return array_replace(['expected_revision' => Examination::findOrFail($this->f['exam'])->revision, 'subject_offering_id' => $this->f['subject'], 'mode' => 'Both', 'theory_max' => '75.25', 'theory_pass' => '0', 'practical_max' => '24.75', 'practical_pass' => '10.25'], $changes);
    }

    public function test_components_snapshots_revisions_and_ui(): void
    {
        $this->post($this->url(), $this->payload())->assertRedirect();
        $subject = ExamSubject::sole();
        $this->assertSame('100.00', $subject->full_marks);
        $this->assertSame('75.25', $subject->theory_max);
        $this->assertSame('0.00', $subject->theory_pass);
        $this->assertSame('Compulsory', $subject->requirement_kind);
        $this->assertSame('4.00', $subject->credit_hours);
        $this->postJson($this->url(), $this->payload())->assertUnprocessable();
        $this->assertDatabaseCount('exam_subjects', 1);
        $edit = $this->payload(['subject_revision' => 1, 'mode' => 'Theory', 'theory_max' => '100', 'theory_pass' => '30', 'practical_max' => null, 'practical_pass' => null]);
        unset($edit['subject_offering_id']);
        $this->patch($this->url($subject->id), $edit)->assertRedirect();
        $this->assertNull($subject->refresh()->practical_max);
        $this->assertSame(2, $subject->revision);
        $this->assertSame(3, Examination::find($this->f['exam'])->revision);
        $this->patchJson($this->url($subject->id), $edit)->assertConflict();
        $this->get('/admin/examinations/'.$this->f['exam'].'?exam_class_id='.$this->f['class'].'&edit_subject='.$subject->id)->assertOk()->assertSee('100.00')->assertSee('Save Configuration');
        $second = $this->subjectOffering($this->f['offering'], 'PRACT-9', 'Optional');
        $this->post($this->url(), $this->payload(['subject_offering_id' => $second, 'mode' => 'Practical', 'theory_max' => null, 'theory_pass' => null]))->assertRedirect();
        $this->assertDatabaseHas('exam_subjects', ['subject_offering_id' => $second, 'theory_max' => null, 'practical_max' => '24.75', 'requirement_kind' => 'Optional']);
        $this->assertDatabaseCount('audit_events', 3);
    }

    public function test_invalid_components_forged_scopes_and_admin_boundaries(): void
    {
        foreach ([['theory_max' => '0'], ['theory_max' => '75.255'], ['practical_pass' => '25'], ['theory_pass' => '-1'], ['full_marks' => '100'], ['credit_hours' => '99'], ['status' => 'Completed'], ['mode' => 'Theory', 'practical_max' => '1']] as $bad) {
            $this->postJson($this->url(), $this->payload($bad))->assertUnprocessable();
        }
        [$wrong] = $this->scope($this->f['session'], 'Class 10');
        $foreign = $this->subjectOffering($wrong, 'MATH-10');
        $this->postJson($this->url(), $this->payload(['subject_offering_id' => $foreign]))->assertUnprocessable();
        $foreignClass = DB::table('exam_classes')->insertGetId($this->examClassRow(DB::table('examinations')->insertGetId($this->examRow($this->f['session'], 'EXM000002', 'Another Exam')), $this->f['session'], $wrong));
        $this->postJson(str_replace('/classes/'.$this->f['class'], '/classes/'.$foreignClass, $this->url()), $this->payload())->assertNotFound();
        $this->get('/admin/examinations/'.$this->f['exam'].'?exam_class_id='.$foreignClass)->assertNotFound();
        $this->admin->role = 'Teacher';
        $this->admin->save();
        $this->postJson($this->url(), $this->payload())->assertForbidden();
        $this->assertDatabaseCount('exam_subjects', 0);
    }

    public function test_global_marking_lock_and_historical_records(): void
    {
        DB::table('academic_sessions')->where('id', $this->f['session'])->update(['label' => '2082']);
        DB::table('classes')->update(['name' => 'Class 8', 'name_normalized' => 'class 8']);
        $fixture = $this->marksFixture();
        DB::table('marks_entries')->insert($fixture['entryRow']);
        $this->assertNull(Examination::find($fixture['exam'])->configuration_locked_at);
        $siblingOffering = DB::table('class_offerings')->insertGetId(['session_id' => $fixture['session'], 'class_id' => DB::table('class_offerings')->where('id', $this->f['offering'])->value('class_id')]);
        $siblingSubject = $this->subjectOffering($siblingOffering, 'SIBLING-8');
        $siblingClass = DB::table('exam_classes')->insertGetId($this->examClassRow($fixture['exam'], $fixture['session'], $siblingOffering));
        $this->postJson('/admin/examinations/'.$fixture['exam'].'/classes/'.$siblingClass.'/subjects', $this->payload(['expected_revision' => 1, 'subject_offering_id' => $siblingSubject]))->assertConflict();
        $this->postJson('/admin/examinations/'.$fixture['exam'].'/classes/'.$fixture['class'].'/subjects', $this->payload(['expected_revision' => 1]))->assertConflict();
        DB::table('examinations')->where('id', $this->f['exam'])->update(['configuration_locked_at' => now()]);
        $this->postJson($this->url(), $this->payload())->assertForbidden();
        DB::table('examinations')->where('id', $this->f['exam'])->update(['configuration_locked_at' => null, 'status' => 'Scheduled']);
        $this->postJson($this->url(), $this->payload())->assertForbidden();
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_class_addition_duplicates_scope_and_audit_rollback(): void
    {
        [$second] = $this->scope($this->f['session'], 'Class 10');
        $url = '/admin/examinations/'.$this->f['exam'].'/classes';
        $data = ['expected_revision' => 1, 'class_offering_id' => $second, 'grading_policy_id' => $this->f['policy']];
        $this->post($url, $data)->assertRedirect();
        $this->postJson($url, array_replace($data, ['expected_revision' => 2]))->assertUnprocessable();
        $this->assertDatabaseCount('exam_classes', 2);
        DB::unprepared("CREATE TRIGGER fail_subject_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic configuration audit failure'");
        try {
            app(ConfigureExamination::class)->subject($this->admin->id, 1, $this->f['exam'], $this->f['class'], null, $this->payload());
            $this->fail('Expected atomic rollback');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Synthetic configuration audit failure', $e->getMessage());
        }
        $this->assertDatabaseCount('exam_subjects', 0);
        $this->assertSame(2, Examination::find($this->f['exam'])->revision);
    }

    public function test_configuration_transactions_serialize_on_the_examination(): void
    {
        config(['database.connections.exam_configuration_contender' => config('database.connections.academic_testing')]);
        $primary = DB::connection('academic_testing');
        $other = DB::connection('exam_configuration_contender');
        $other->statement('SET SESSION innodb_lock_wait_timeout=1');
        $primary->beginTransaction();
        $primary->table('examinations')->where('id', $this->f['exam'])->lockForUpdate()->first();
        $data = $this->payload();
        try {
            DB::setDefaultConnection('exam_configuration_contender');
            app(ConfigureExamination::class)->subject($this->admin->id, 1, $this->f['exam'], $this->f['class'], null, $data);
            $this->fail('Concurrent configuration must not pass the examination lock.');
        } catch (QueryException $error) {
            $this->assertSame(1205, $error->errorInfo[1]);
        } finally {
            DB::setDefaultConnection('academic_testing');
            $primary->rollBack();
            DB::purge('exam_configuration_contender');
        }
        $this->assertDatabaseCount('exam_subjects', 0);
        $this->assertDatabaseCount('audit_events', 0);
        $this->post($this->url(), $this->payload())->assertRedirect();
    }
}
