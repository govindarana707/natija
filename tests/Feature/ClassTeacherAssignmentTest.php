<?php

namespace Tests\Feature;

use App\Models\TeacherAssignment;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\TeacherManagementTestCase;

class ClassTeacherAssignmentTest extends TeacherManagementTestCase
{
    protected bool $completeTeacherSchema = true;

    private function scopeData(): array
    {
        $this->travelTo(CarbonImmutable::parse('2026-05-15 00:00:00', 'UTC'));
        $session = $this->academicSession();
        DB::table('academic_sessions')->where('id', $session)->update(['status' => 'Active']);
        [$class,$label] = $this->scope($session);

        return ['session_id' => $session, 'class_id' => $class, 'teacher_user_id' => $this->officialTeacher()->id,
            'section_label' => $label, 'reason' => 'Initial responsibility', 'confirmed' => 1];
    }

    public function test_immediate_assignment_duplicate_guards_handoff_and_removal_keep_history_and_subjects(): void
    {
        $args = $this->scopeData();
        $next = $this->officialTeacher('TCH0002');
        $subject = TeacherAssignment::forceCreate(['class_id' => $args['class_id'], 'section_label' => '',
            'subject_id' => $this->subject($args['class_id']), 'teacher_user_id' => $args['teacher_user_id'],
            'starts_at' => now()->subDay(), 'status' => 'Active', 'assigned_by' => $this->admin->id, 'reason' => 'Teaching']);
        $this->post('/admin/teacher-assignments/class-teacher', $args)->assertRedirect()->assertSessionHasNoErrors();
        $first = TeacherAssignment::whereNull('subject_id')->sole();
        $this->assertSame($args['teacher_user_id'], $first->teacher_user_id);
        $this->get('/admin/teacher-assignments')->assertOk()->assertSee('Class Teacher')->assertSee('Subject Teacher');
        $this->get('/admin/classes')->assertOk()->assertSee('Class Teacher')->assertSee('Synthetic Educator');
        $this->postJson('/admin/teacher-assignments/class-teacher', ['teacher_user_id' => $next->id] + $args)->assertUnprocessable();
        try {
            $duplicate = new TeacherAssignment;
            $duplicate->forceFill($first->only(['class_id', 'section_label', 'subject_id', 'status', 'starts_at', 'reason', 'assigned_by']));
            $duplicate->teacher_user_id = $next->id;
            $duplicate->save();
            $this->fail('Class teacher slot must be unique');
        } catch (QueryException $e) {
            $this->assertSame(1062, $e->errorInfo[1]);
        }
        $this->travel(1)->second();
        $operation = ['action' => 'reassign', 'replacement_teacher_user_id' => $next->id, 'reason' => 'Staff transfer',
            'confirmed' => 1, 'expected_updated_at' => $first->updated_at->format('Y-m-d H:i:s.u')];
        $url = '/admin/teacher-assignments/'.$first->id.'/lifecycle';
        $this->post($url, $operation)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($url, $operation)->assertConflict();
        $current = TeacherAssignment::whereNull('subject_id')->where('status', 'Active')->sole();
        $this->assertSame($next->id, $current->teacher_user_id);
        $this->assertTrue($first->fresh()->ends_at->equalTo($current->starts_at));
        $this->travel(1)->second();
        $this->post('/admin/teacher-assignments/'.$current->id.'/lifecycle', [
            'action' => 'end', 'confirmed' => 1, 'reason' => 'Responsibility removed',
            'expected_updated_at' => $current->updated_at->format('Y-m-d H:i:s.u'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/admin/teachers?class_teacher=assigned')->assertOk()
            ->assertSee('No teachers match this selection.');
        $this->get('/admin/teacher-assignments?tab=history')->assertOk()->assertSee('2 matching / 2 assignments')
            ->assertSee('Class Teacher')->assertDontSee('data-operation=', false);
        $this->get('/admin/teacher-assignments?tab=classes')->assertOk()->assertSee('0 assigned · 1 unassigned');
        $this->assertSame('Active', $subject->fresh()->status);
        $this->assertSame(2, TeacherAssignment::whereNull('subject_id')->where('status', 'Ended')->count());
        $this->assertSame(3, DB::table('audit_events')->where('entity_type', 'TeacherAssignment')->where('actor_id', $this->admin->id)->count());
    }

    public function test_class_assignment_directory_includes_vacant_sections_and_preserves_history(): void
    {
        $args = $this->scopeData();
        [$offering] = $this->scope($args['session_id'], 'Class 10', 'Sectioned');
        DB::table('enrollments')->insert($this->enrollmentRow($args['session_id'], $offering, 'B', $this->student(), $this->admin->id));
        $url = '/admin/teacher-assignments?tab=classes';
        $this->get($url)->assertOk()->assertSee('0 assigned · 2 unassigned')
            ->assertSee('Sectionless')->assertSee('Section B')->assertSee('Appoint')->assertSee('assignment-change');
        $this->from($url)->post('/admin/teacher-assignments/class-teacher', ['class_id' => $offering, 'section_label' => 'A'] + $args)
            ->assertRedirect($url)->assertSessionHasNoErrors();
        $this->get($url.'&session_id='.$args['session_id'].'&class_id='.$offering)->assertOk()
            ->assertSee('1 assigned · 1 unassigned')->assertSee('Section A')->assertSee('Section B')
            ->assertSee('Reassign')->assertSee('data-operation="end"', false)->assertSee('name="expected_updated_at"', false);
        $this->get($url.'&status=Unassigned')->assertOk()->assertSee('Section B')->assertDontSee('Section A')
            ->assertDontSee('data-operation="reassign"', false);
        $this->get($url.'&teacher_user_id='.$args['teacher_user_id'])->assertOk()
            ->assertSee('1 assigned · 0 unassigned')->assertDontSee('Section B');
        $this->get('/admin/teacher-assignments')->assertOk()->assertSee('No assignments match');
        $this->getJson($url.'&teacher_user_id[]=1')->assertUnprocessable();
    }

    public function test_directory_groups_active_duties_by_teacher_and_filters_within_the_selected_session(): void
    {
        $args = $this->scopeData();
        $otherSession = $this->academicSession('2084');
        $this->officialTeacher('TCH0002');
        [$sectioned] = $this->scope($args['session_id'], 'Class 10', 'Sectioned');
        foreach ([$args, ['class_id' => $sectioned, 'section_label' => 'A'] + $args, ['class_id' => $sectioned, 'section_label' => 'B'] + $args] as $payload) {
            $this->post('/admin/teacher-assignments/class-teacher', $payload)->assertSessionHasNoErrors()->assertRedirect();
        }

        $this->get('/admin/teachers')->assertOk()->assertSee('Class Teacher')->assertSee('Not assigned')
            ->assertSeeInOrder(['Class 9', 'Class 10 · A', 'Class 10 · B'])
            ->assertViewHas('teachers', function ($teachers) {
                $this->assertCount(2, $teachers);
                foreach ($teachers as $teacher) {
                    $this->assertTrue($teacher->relationLoaded('teacherAssignments'));
                    foreach ($teacher->teacherAssignments as $duty) {
                        $this->assertTrue($duty->relationLoaded('schoolClass'));
                    }
                }

                return true;
            });
        $this->get('/admin/teachers?class_teacher=assigned&status=Active')->assertOk()
            ->assertSee('TCH0001')->assertDontSee('TCH0002')->assertSee('1 matching / 2 teachers');
        $this->get('/admin/teachers?class_teacher=unassigned')->assertOk()
            ->assertSee('TCH0002')->assertDontSee('TCH0001')->assertSee('Not assigned');
        $this->get('/admin/teachers?session_id='.$otherSession.'&class_teacher=unassigned')->assertOk()
            ->assertSee('2 matching / 2 teachers')->assertDontSee('Class 10')
            ->assertSee(route('admin.teachers.show', ['teacher' => 'TCH0001', 'session_id' => $otherSession, 'class_teacher' => 'unassigned']));
        $this->getJson('/admin/teachers?class_teacher=bad&session_id=999999')->assertInvalid(['class_teacher', 'session_id']);
    }

    public function test_teacher_detail_appointment_reassignment_and_removal_keep_both_profiles_current(): void
    {
        $payload = $this->scopeData() + ['from_teacher' => 'TCH0001'];
        $next = $this->officialTeacher('TCH0002');
        $profile = '/admin/teachers/TCH0001';
        $endpoint = '/admin/teacher-assignments/class-teacher';
        $this->get('/admin/teachers')->assertOk()->assertDontSee('Appoint as Class Teacher');
        $this->get($profile)->assertOk()->assertSee('Appoint as Class Teacher')->assertSee('No current class responsibility.')
            ->assertSee('id="teacher-appointment"', false)->assertSee('modal-dialog-centered')->assertSee('modal-dialog-scrollable')->assertSee('modal-fullscreen-sm-down')->assertSee('id="duty-scope"', false)
            ->assertDontSee('data-sectioned', false)->assertSee('name="confirmed"', false)
            ->assertSee('name="from_teacher" value="TCH0001"', false)->assertSee(route('admin.assignments.class-teacher'));
        $fragment = $this->get($profile, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertViewIs('admin.partials.teacher-details')
            ->assertSeeInOrder(['Personal details', 'Professional details', 'Class Teacher responsibilities', 'Appoint as Class Teacher', 'Subject assignments'])
            ->assertSee('data-open-duty', false)->assertSee('data-duty-back', false)
            ->assertDontSee('teacher-registration')->assertDontSee('data-bs-toggle="modal"', false);
        $this->assertSame(1, substr_count($fragment->getContent(), 'id="teacher-appointment"'));
        $this->assertDoesNotMatchRegularExpression('/class="[^"]*\bmodal(?: |")/', $fragment->getContent());

        $this->postJson($endpoint, ['from_teacher' => 'https://invalid.example'] + $payload)->assertUnprocessable();
        $this->post($endpoint, $payload)->assertRedirect(route('admin.teachers.show', 'TCH0001').'#teacher-details')
            ->assertSessionHas('assignmentSaved');
        $duty = TeacherAssignment::whereNull('subject_id')->sole();
        $transfer = route('admin.assignments.lifecycle', $duty);
        $this->get($profile)->assertOk()->assertSee('Currently assigned')->assertSee('Manage')->assertSee('Remove Class Teacher')
            ->assertSee('manage-'.$duty->id)->assertSee($transfer)->assertSee($next->teacher_code)
            ->assertViewHas('appointments', fn ($data) => $data['current']->sole()->is($duty));
        $this->get('/admin/teachers/'.$next->teacher_code)->assertOk()->assertSee('take-'.$duty->id)->assertSee('Reassign from')
            ->assertSee($transfer)->assertDontSee('manage-'.$duty->id);
        $this->postJson($endpoint, $payload)->assertUnprocessable();
        $this->travel(1)->second();
        $handoff = ['action' => 'reassign', 'replacement_teacher_user_id' => $next->id, 'from_teacher' => 'TCH0001',
            'reason' => 'Transfer from staff details', 'confirmed' => 1, 'expected_updated_at' => $duty->updated_at->format('Y-m-d H:i:s.u')];
        $this->post($transfer, $handoff)->assertRedirect(route('admin.teachers.show', 'TCH0001').'#teacher-details')
            ->assertSessionHasNoErrors();
        $this->postJson($transfer, $handoff)->assertConflict();
        $this->get($profile)->assertOk()->assertSee('Ended')->assertSee('No current class responsibility.');
        $new = TeacherAssignment::whereNull('subject_id')->where('status', 'Active')->sole();
        $this->assertSame($next->id, $new->teacher_user_id);
        $this->get('/admin/teachers/'.$next->teacher_code)->assertOk()->assertSee('manage-'.$new->id);
        $this->travel(1)->second();
        $this->post(route('admin.assignments.lifecycle', $new), [
            'action' => 'end', 'from_teacher' => $next->teacher_code, 'reason' => 'Class oversight ended', 'confirmed' => 1,
            'expected_updated_at' => $new->updated_at->format('Y-m-d H:i:s.u'),
        ])->assertRedirect(route('admin.teachers.show', $next->teacher_code).'#teacher-details')->assertSessionHasNoErrors();
        $this->get('/admin/teachers/'.$next->teacher_code)->assertOk()->assertSee('No current class responsibility.')
            ->assertSee('Ended')->assertDontSee('manage-'.$new->id);
        $this->assertSame(2, TeacherAssignment::whereNull('subject_id')->where('status', 'Ended')->count());
    }

    public function test_section_labels_sessions_and_staff_roles_are_enforced(): void
    {
        $args = $this->scopeData();
        $url = '/admin/teacher-assignments/class-teacher';
        $this->postJson($url, ['section_label' => 'A'] + $args)->assertUnprocessable();
        $this->postJson($url, ['teacher_user_id' => $this->admin->id] + $args)->assertNotFound();
        $this->postJson($url, ['confirmed' => 0] + $args)->assertUnprocessable();
        $this->postJson($url, ['teacher_user_id' => $this->officialTeacher('TCH0002', ['employment_status' => 'OnLeave'])->id] + $args)
            ->assertUnprocessable();
        $this->postJson($url, ['subject_id' => 1] + $args)->assertUnprocessable();
        $this->postJson($url, ['session_id' => $this->academicSession('2084')] + $args)->assertNotFound();
        [$offering] = $this->scope($args['session_id'], 'Class 10', 'Sectioned');
        $args['class_id'] = $offering;
        $this->postJson($url, $args)->assertUnprocessable();
        foreach (['A', 'B'] as $section) {
            $this->post($url, ['section_label' => $section] + $args)->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->get('/admin/teachers/TCH0001')->assertOk()
            ->assertSee('data-sectioned', false)
            ->assertSee('name="section_label"', false)
            ->assertViewHas('appointments', fn ($options) => $options['current']->pluck('section_label')->all() === ['A', 'B']);
        $this->postJson($url, ['section_label' => ' a '] + $args)->assertUnprocessable();
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->get('/admin/teachers/TCH0001', ['X-Requested-With' => 'XMLHttpRequest'])->assertForbidden();
        $this->postJson($url, ['section_label' => 'C'] + $args)->assertForbidden();
        $this->assertSame(2, TeacherAssignment::whereNull('subject_id')->count());
    }
}
