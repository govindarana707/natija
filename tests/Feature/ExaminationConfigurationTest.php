<?php

namespace Tests\Feature;

use App\Models\Examination;
use App\Models\ExamSubject;
use App\Models\SchoolProfile;
use App\Models\User;
use App\Services\Examinations\ConfigureExamination;
use App\Services\Results\GradingRegistry;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ExaminationDatabaseTestCase;

class ExaminationConfigurationTest extends ExaminationDatabaseTestCase
{
    private User $admin;

    private array $f;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test', 'phone' => '000', 'principal_name' => 'Synthetic Principal']);
        $this->admin = User::forceCreate(['name' => 'Synthetic Admin', 'username' => 'config.admin', 'password' => 'synthetic-password', 'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
        $session = $this->academicSession();
        [$offering] = $this->scope($session);
        $exam = DB::table('examinations')->insertGetId($this->examRow($session, 'EXM000099'));
        $policy = GradingRegistry::VERSION;
        $class = DB::table('exam_classes')->insertGetId($this->examClassRow($exam, $session, $offering));
        $subject = $this->subject($offering, 'MATH-9', 'Compulsory');
        $this->f = compact('exam', 'class', 'session', 'offering', 'policy', 'subject');
    }

    private function url(?int $subject = null): string
    {
        return '/admin/examinations/'.$this->f['exam'].'/classes/'.$this->f['class'].'/subjects'.($subject ? '/'.$subject : '');
    }

    private function payload(array $changes = []): array
    {
        return array_replace(['expected_revision' => Examination::findOrFail($this->f['exam'])->revision, 'subject_id' => $this->f['subject'], 'credit_hours' => '4.00', 'mode' => 'Both', 'theory_max' => '75.25', 'theory_pass' => '0', 'practical_max' => '24.75', 'practical_pass' => '10.25'], $changes);
    }

    public function test_result_system_remains_editable_before_entry_and_checks_revision_and_role(): void
    {
        $exam = Examination::findOrFail($this->f['exam']);
        $url = '/admin/examinations/'.$exam->id.'/result-system';
        $payload = ['expected_revision' => $exam->revision, 'result_system' => 'Percentage'];
        $this->get('/admin/examinations/'.$exam->id.'?tab=settings')->assertOk()->assertSee('Result system')->assertSee('GPA')->assertSee('Percentage');
        $this->patchJson($url, ['result_system' => 'Legacy'] + $payload)->assertUnprocessable();
        $this->patch($url, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Percentage', $exam->refresh()->result_system);
        $this->assertDatabaseHas('audit_events', ['action' => 'exam.result_system_changed', 'entity_id' => $exam->id]);
        $this->patchJson($url, ['result_system' => 'GPA'] + $payload)->assertConflict();
        $exam->status = 'Scheduled';
        $exam->save();
        $this->patch($url, ['expected_revision' => $exam->revision, 'result_system' => 'GPA'])->assertRedirect();
        $this->assertSame('GPA', $exam->refresh()->result_system);
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->patchJson($url, $payload)->assertForbidden();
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
        unset($edit['subject_id'],$edit['credit_hours']);
        $this->patch($this->url($subject->id), $edit)->assertRedirect();
        $this->assertNull($subject->refresh()->practical_max);
        $this->assertSame(2, $subject->revision);
        $this->assertSame(3, Examination::find($this->f['exam'])->revision);
        $this->patchJson($this->url($subject->id), $edit)->assertConflict();
        $this->get('/admin/examinations/'.$this->f['exam'].'?exam_class_id='.$this->f['class'].'&edit_subject='.$subject->id)->assertOk()->assertSee('100.00')->assertSee('Save Configuration');
        $second = $this->subject($this->f['offering'], 'PRACT-9', 'Compulsory');
        $this->post($this->url(), $this->payload(['subject_id' => $second, 'mode' => 'Practical', 'theory_max' => null, 'theory_pass' => null]))->assertRedirect();
        $this->assertDatabaseHas('exam_subjects', ['subject_id' => $second, 'theory_max' => null, 'practical_max' => '24.75', 'requirement_kind' => 'Compulsory']);
        $this->assertDatabaseCount('audit_events', 3);
    }

    public function test_invalid_components_forged_scopes_and_admin_boundaries(): void
    {
        foreach ([['theory_max' => '0'], ['theory_max' => '75.255'], ['practical_pass' => '25'], ['theory_pass' => '-1'], ['full_marks' => '100'], ['credit_hours' => '0'], ['status' => 'Completed'], ['mode' => 'Theory', 'practical_max' => '1']] as $bad) {
            $this->postJson($this->url(), $this->payload($bad))->assertUnprocessable();
        }
        [$wrong] = $this->scope($this->f['session'], 'Class 10');
        $foreign = $this->subject($wrong, 'MATH-10');
        $this->postJson($this->url(), $this->payload(['subject_id' => 999999]))->assertUnprocessable();
        $foreignClass = DB::table('exam_classes')->insertGetId($this->examClassRow(DB::table('examinations')->insertGetId($this->examRow($this->f['session'], 'EXM000002', 'Another Exam')), $this->f['session'], $wrong));
        $this->postJson(str_replace('/classes/'.$this->f['class'], '/classes/'.$foreignClass, $this->url()), $this->payload())->assertNotFound();
        $this->get('/admin/examinations/'.$this->f['exam'].'?exam_class_id='.$foreignClass)->assertNotFound();
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->postJson($this->url(), $this->payload())->assertForbidden();
        $this->assertDatabaseCount('exam_subjects', 0);
    }

    public function test_global_marking_lock_and_historical_records(): void
    {
        DB::table('academic_sessions')->where('id', $this->f['session'])->update(['label' => '2082']);
        [$newClass] = $this->scope($this->f['session'], 'Class 8');
        $this->assertNotSame($newClass, $this->f['offering']);
        $fixture = $this->rosterFixture();
        DB::table('marks')->insert(['participant_id' => $fixture['participant'], 'exam_class_id' => $fixture['class'], 'class_id' => $fixture['offering'], 'section_label' => $fixture['cohort'], 'exam_subject_id' => $fixture['examSubject']]);
        $this->assertNull(Examination::find($fixture['exam'])->configuration_locked_at);
        [$siblingOffering] = $this->scope($fixture['session'], 'Class 12');
        $siblingSubject = $this->subject($siblingOffering, 'SIBLING-8');
        $siblingClass = DB::table('exam_classes')->insertGetId($this->examClassRow($fixture['exam'], $fixture['session'], $siblingOffering));
        $this->postJson('/admin/examinations/'.$fixture['exam'].'/classes/'.$siblingClass.'/subjects', $this->payload(['expected_revision' => 1, 'subject_id' => $siblingSubject]))->assertConflict();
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
        $data = ['expected_revision' => 1, 'class_id' => $second, 'grading_version' => $this->f['policy']];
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

    public function test_configuration_page_shows_lifecycle_and_filters_availability(): void
    {
        $this->post($this->url(), $this->payload())->assertRedirect();
        $subject = ExamSubject::sole();
        $url = '/admin/examinations/'.$this->f['exam'];

        $this->get($url)->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=utf-8')
            ->assertSee('Examination details')
            ->assertSee('aria-current="step"', false);

        $this->get($url.'?tab=classes')->assertOk()
            ->assertSee('Subject Configuration')
            ->assertSee('Participants &amp; Schedule', false);

        $this->get($url.'?tab=marks')->assertOk()
            ->assertSee('Subject-wise Marks Entry Availability')
            ->assertSee($subject->name_snapshot)
            ->assertDontSee("\u{00C2}\u{00B7}")
            ->assertDontSee("\u{00E2}\u{2020}\u{2019}");

        $this->get($url.'?availability_status=Verified')->assertOk()
            ->assertSee('No cohorts match these filters.');
    }

    public function test_configuration_tabs_preserve_class_and_save_context(): void
    {
        $url = '/admin/examinations/'.$this->f['exam'];
        $class = $this->f['class'];

        foreach (['overview', 'classes', 'subjects', 'marks', 'settings'] as $tab) {
            $this->get($url.'?tab='.$tab.'&exam_class_id='.$class)
                ->assertOk()->assertViewHas('activeTab', $tab);
        }

        $this->get($url.'?tab=subjects&exam_class_id='.$class)->assertOk()
            ->assertSee('No subjects are configured for this class.')
            ->assertSee('Add Subject')->assertDontSee('name="result_system"', false);
        $this->post($this->url(), $this->payload())->assertRedirect(
            route('admin.examinations.show', ['exam' => $this->f['exam'], 'tab' => 'subjects', 'exam_class_id' => $class])
        );
        $this->get($url.'?tab=marks&availability_status=Verified')->assertOk()
            ->assertViewHas('activeTab', 'marks')->assertSee('No cohorts match these filters.');
        $this->getJson($url.'?tab=unknown')->assertUnprocessable();
    }

    public function test_subject_dialog_preserves_input_and_validates_components(): void
    {
        $url = '/admin/examinations/'.$this->f['exam'].'?tab=subjects&exam_class_id='.$this->f['class'];
        $this->get($url)->assertOk()
            ->assertSee('+ Add Subject')
            ->assertSee('name="credit_hours"', false)
            ->assertSee('data-assessment="Practical"', false)
            ->assertSee('data-full-marks', false);

        $this->from($url)->post($this->url(), $this->payload(['theory_pass' => '99']))
            ->assertRedirect($url)->assertSessionHasErrors('theory_pass');
        $this->get($url)->assertOk()
            ->assertSee('data-open-on-load="true"', false)
            ->assertSee('value="99"', false);

        $this->postJson($this->url(), $this->payload(['mode' => 'Theory']))
            ->assertUnprocessable()->assertJsonValidationErrors(['practical_max', 'practical_pass']);
        $this->post($this->url(), $this->payload())->assertRedirect();
        $subject = ExamSubject::sole();
        $this->get($url.'&edit_subject='.$subject->id)->assertOk()
            ->assertSee('Edit Subject')->assertSee('Stored credit hours cannot be changed here.')
            ->assertSee('value="4.00" readonly', false);
    }
}
