<?php

namespace Tests\Feature;

use App\Models\TeacherAssignment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ExaminationWorkflowTestCase;

class TeacherExaminationsTest extends ExaminationWorkflowTestCase
{
    public function test_read_only_projection_uses_exact_assignment_and_frozen_roster_without_private_fields(): void
    {
        $this->finalizeRoster();
        $this->travelTo(CarbonImmutable::parse('2026-07-05', 'UTC'));
        $account = CombinedTeacherFixtures::account(['name' => 'Synthetic Teacher', 'username' => 'scope.teacher', 'password' => 'synthetic-password', 'role' => 'Teacher', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $teacher = CombinedTeacherFixtures::create(['teacher_code' => 'TCH0001', 'user_id' => $account->id, 'full_name' => 'Synthetic Educator', 'gender' => 'Test', 'dob' => '1990-01-01', 'phone' => '000', 'address' => 'Private teacher address', 'qualification' => 'Test', 'designation' => 'Teacher', 'joining_date' => '2025-01-01']);
        $assignment = TeacherAssignment::forceCreate(['teacher_user_id' => $teacher->id, 'class_offering_id' => $this->f['offering'], 'cohort_id' => $this->f['cohort'], 'subject_offering_id' => $this->f['subject'], 'starts_at' => '2026-05-01', 'ends_at' => '2026-08-01', 'status' => 'Active', 'reason' => 'Private assignment reason', 'assigned_by' => $this->admin->id]);
        $this->actingAs($account)->withSession(['staff_auth_version' => 1]);
        $this->get('/teacher/examinations')->assertOk()->assertSee('EXM000001')->assertDontSee('Private assignment reason');
        $url = '/teacher/examinations/'.$assignment->id.'/subjects/'.$this->f['examSubject'].'/roster';
        $this->get($url)->assertOk()->assertSee('ST000001')->assertSee('Synthetic Student')->assertDontSee('2010-01-01')->assertDontSee('Synthetic Guardian')->assertDontSee('Test Address')->assertViewHas('students', function ($rows) {
            $this->assertSame(['student_code', 'full_name', 'roll_snapshot', 'symbol'], array_keys((array) $rows->first()));

            return true;
        });
        DB::table('enrollments')->where('id', $this->f['enrollment'])->update(['status' => 'Withdrawn', 'ends_on' => '2026-07-05']);
        $this->get($url)->assertOk()->assertSee('ST000001');
        $this->get('/teacher/examinations/999/subjects/'.$this->f['examSubject'].'/roster')->assertForbidden();
        $otherOffering = $this->subjectOffering($this->f['offering'], 'OTHER-9', 'Compulsory');
        $otherSubject = DB::table('exam_subjects')->insertGetId($this->examSubjectRow($this->f['class'], $this->f['offering'], $otherOffering));
        $this->get('/teacher/examinations/'.$assignment->id.'/subjects/'.$otherSubject.'/roster')->assertForbidden();
        $assignment->status = 'Planned';
        $assignment->save();
        $this->get($url)->assertForbidden();
        $assignment->status = 'Active';
        $assignment->starts_at = '2026-08-01';
        $assignment->ends_at = '2026-09-01';
        $assignment->save();
        $this->get($url)->assertForbidden();
        $assignment->starts_at = '2026-05-01';
        $assignment->save();
        $teacher->employment_status = 'OnLeave';
        $teacher->save();
        $this->get('/teacher/examinations')->assertOk()->assertSee('No examinations in your current assignment scope.');
        $this->get($url)->assertForbidden();
        $this->post($url, [])->assertStatus(405);
    }

    public function test_cross_subject_teacher_and_admin_direct_access_are_denied(): void
    {
        $this->get('/teacher/examinations')->assertForbidden();
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->get('/teacher/examinations')->assertOk()->assertSee('No examinations in your current assignment scope.');
        $this->get('/teacher/examinations/1/subjects/'.$this->f['examSubject'].'/roster')->assertForbidden();
        $this->getJson('/teacher/examinations?session_id[]=1')->assertUnprocessable();
        $this->app['env'] = 'production';
        $this->get('/teacher/examinations')->assertNotFound();
    }
}
