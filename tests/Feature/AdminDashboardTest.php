<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\ExamClass;
use App\Models\Mark;
use App\Models\Subject;
use App\Services\Dashboard\AdminDashboard;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\PublishedResultTestCase;

class AdminDashboardTest extends PublishedResultTestCase
{
    public function test_counts_active_filter_recovery_and_confidential_activities(): void
    {
        DB::table('academic_sessions')->where('id', $this->f['session'])->update(['status' => 'Active']);
        $other = $this->academicSession('2084');
        DB::table('examinations')->insert($this->examRow($other, 'EXM000009', 'Other session exam'));
        CombinedTeacherFixtures::create(['teacher_code' => 'TCH0001', 'full_name' => 'Named Teacher', 'dob' => '1980-01-01', 'gender' => 'Female', 'phone' => '0000000000', 'address' => 'Locality', 'qualification' => 'BEd', 'designation' => 'Teacher', 'joining_date' => '2026-04-01', 'employment_status' => 'Active']);
        AuditEvent::forceCreate(['actor_id' => $this->admin->id, 'actor_kind' => 'Staff', 'action' => 'student.registered', 'entity_type' => 'Student', 'entity_id' => $this->f['student'], 'correlation_id' => '12345678-0000-4000-8000-000000000001', 'reason' => 'PRIVATE REASON', 'after_data' => ['dob' => 'PRIVATE DOB', 'password' => 'PRIVATE SECRET'], 'occurred_at' => '2026-07-15 10:00:00']);
        AuditEvent::forceCreate(['actor_id' => $this->admin->id, 'actor_kind' => 'Staff', 'action' => 'staff.password_changed', 'entity_type' => 'User', 'entity_id' => $this->admin->id, 'correlation_id' => '12345678-0000-4000-8000-000000000002', 'after_data' => ['token' => 'HIDDEN TOKEN'], 'occurred_at' => '2026-07-15 11:00:00']);
        $response = $this->get('/admin/dashboard')->assertOk()->assertSee('Synthetic School')->assertSee($this->admin->name)->assertSee('2026-07-15 15:45 NPT')->assertDontSee('Other session exam')->assertDontSee('PRIVATE')->assertDontSee('HIDDEN TOKEN')->assertDontSee('Frontend preview')->assertDontSee('Sample data')->assertDontSee('512')->assertSee('aria-controls="academic-menu"', false)->assertSee('aria-controls="teachers-menu"', false)->assertSee('aria-controls="results-menu"', false);
        $counts = collect($response->viewData('statistics'))->pluck('value', 'label');
        $this->assertSame(1, $counts['Students']);
        $this->assertSame(1, $counts['Teachers']);
        $this->assertSame(Subject::count(), $counts['Subjects']);
        $this->assertSame(1, $counts['Examinations']);
        $this->assertSame('Roster not finalized', $response->viewData('examinations')[0]['progress']);
        DB::table('examinations')->where('id', $this->f['exam'])->update(['configuration_locked_at' => now()]);
        $offering = $this->scope($this->f['session'], 'Class 10')[0];
        DB::table('exam_classes')->insert($this->examClassRow($this->f['exam'], $this->f['session'], $offering));
        $blocked = $this->get('/admin/dashboard')->assertOk()->assertSee('Recovery approval required');
        $this->assertSame([], $blocked->viewData('pendingWork'));
        $this->assertFalse($blocked->viewData('showMarksAction'));
        $teacher = CombinedTeacherFixtures::account(['name' => 'Synthetic Teacher', 'username' => 'dashboard.teacher', 'password' => 'synthetic-password', 'role' => 'Teacher', 'status' => 'Active', 'auth_version' => 1, 'must_change_password' => false]);
        $this->actingAs($teacher)->withSession(['staff_auth_version' => 1]);
        $this->get('/admin/dashboard')->assertForbidden();
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
        $this->admin->forceFill(['must_change_password' => true, 'temporary_password_expires_at' => now()->addHours(24)])->save();
        $this->get('/admin/dashboard')->assertRedirect(route('staff.password-required'));
    }

    public function test_required_scopes_distinguish_submitted_verified_and_current_publication(): void
    {
        $this->prepareResultSource(false);
        DB::table('academic_sessions')->where('id', $this->f['session'])->update(['status' => 'Active']);
        $data = app(AdminDashboard::class)->read($this->admin);
        $row = collect($data['examinations'])->firstWhere('name', 'Result Test Examination');
        $this->assertSame(4, $row['total']);
        $this->assertSame(4, $row['submitted']);
        $this->assertSame(3, $row['verified']);
        $this->assertSame(75, $row['percent']);
        $this->assertStringContainsString('verification', implode(' ', array_column($data['pendingWork'], 'label')));
        $mark = Mark::where('status', 'Submitted')->firstOrFail();
        $this->post('/admin/marks-entry', $this->sourceScope($mark->exam_subject_id, $mark->section_label) + ['action' => 'verify', 'reason' => 'Separate verification', 'confirmed' => 1])->assertRedirect();
        $this->openProcessing();
        $this->post('/admin/results/process', $this->resultPayload())->assertRedirect();
        $class = ExamClass::findOrFail($this->f['class']);
        $verify = $this->resultPayload();
        unset($verify['request_key']);
        $this->assertStringContainsString('awaiting verification', implode(' ', array_column(app(AdminDashboard::class)->read($this->admin)['pendingWork'], 'label')));
        $this->post('/admin/results/'.$class->result_generation.'/verify', $verify + ['reason' => 'Separate result review'])->assertRedirect();
        $this->assertStringContainsString('for publication', implode(' ', array_column(app(AdminDashboard::class)->read($this->admin)['pendingWork'], 'label')));
        config(['result_lookup.keys' => ['v1' => base64_encode(str_repeat('x', 32))], 'result_lookup.active_version' => 'v1']);
        $this->post('/admin/results/publication', $this->publicationPayload($class))->assertRedirect();
        $published = app(AdminDashboard::class)->read($this->admin);
        $this->assertSame('Published', collect($published['examinations'])->firstWhere('name', 'Result Test Examination')['status']);
        $this->post('/admin/results/publication', $this->publicationPayload($class, ['action' => 'withdraw', 'withdrawal_category' => 'incorrect']))->assertRedirect();
        $withdrawn = app(AdminDashboard::class)->read($this->admin);
        $this->assertSame('Withdrawn', collect($withdrawn['examinations'])->firstWhere('name', 'Result Test Examination')['status']);
    }

    public function test_returned_and_draft_scopes_offer_only_the_existing_marks_workflow(): void
    {
        $this->prepareResultSource(false);
        DB::table('academic_sessions')->where('id', $this->f['session'])->update(['status' => 'Active']);
        $mark = Mark::where('status', 'Submitted')->firstOrFail();
        $this->post('/admin/marks-entry', $this->sourceScope($mark->exam_subject_id, $mark->section_label) + ['action' => 'return', 'reason' => 'Review requires correction', 'confirmed' => 1])->assertRedirect();
        $returned = app(AdminDashboard::class)->read($this->admin);
        $row = collect($returned['examinations'])->firstWhere('name', 'Result Test Examination');
        $this->assertSame('Returned', $row['marksStatus']);
        $this->assertSame(3, $row['submitted']);
        $this->assertSame(3, $row['verified']);
        $task = collect($returned['pendingWork'])->first(fn ($t) => str_contains($t['label'], 'Correct returned'));
        $this->assertNotNull($task);
        $this->assertStringStartsWith(route('admin.marks-entry'), $task['url']);
        $scope = $this->sourceScope($mark->exam_subject_id, $mark->section_label);
        foreach ($scope['rows'] as &$row) {
            $row += ['theory_mark' => '88.00', 'practical_mark' => null, 'theory_absent' => false, 'practical_absent' => false];
        }
        unset($row);
        $this->post('/admin/marks-entry', $scope + ['action' => 'save'])->assertRedirect()->assertSessionHasNoErrors();
        $draft = app(AdminDashboard::class)->read($this->admin);
        $this->assertSame('Draft', collect($draft['examinations'])->firstWhere('name', 'Result Test Examination')['marksStatus']);
    }

    public function test_missing_context_zero_scopes_empty_activities_and_bounded_queries(): void
    {
        $this->get('/admin/dashboard')->assertOk()->assertSee('No Active academic session')->assertSee('No recent academic activities.');
        DB::table('academic_sessions')->where('id', $this->f['session'])->update(['status' => 'Active']);
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        $participant = DB::table('exam_participants')->sole();
        $this->post($this->workflowUrl(), $this->rosterPayload('exclude', ['participant_id' => $participant->id]))->assertRedirect();
        $this->post($this->workflowUrl(), $this->rosterPayload('finalize'))->assertRedirect();
        DB::enableQueryLog();
        $data = app(AdminDashboard::class)->read($this->admin);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame('No eligible marks', $data['examinations'][0]['progress']);
        $this->assertNull($data['examinations'][0]['percent']);
        $this->assertLessThan(30, $queries);
        $this->app['env'] = 'production';
        $this->get('/admin/dashboard')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->get('/admin/dashboard')->assertRedirect(route('preview.login'));
    }
}
