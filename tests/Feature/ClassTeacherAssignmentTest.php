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
        $this->assertSame('Active', $subject->fresh()->status);
        $this->assertSame(2, TeacherAssignment::whereNull('subject_id')->where('status', 'Ended')->count());
        $this->assertSame(3, DB::table('audit_events')->where('entity_type', 'TeacherAssignment')->where('actor_id', $this->admin->id)->count());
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
        $this->postJson($url, ['section_label' => ' a '] + $args)->assertUnprocessable();
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->postJson($url, ['section_label' => 'C'] + $args)->assertForbidden();
        $this->assertSame(2, TeacherAssignment::whereNull('subject_id')->count());
    }
}
