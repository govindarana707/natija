<?php

namespace Tests\Feature;

use App\Models\TeacherAssignment;
use Tests\Support\TeacherManagementTestCase;

class AssignmentsTest extends TeacherManagementTestCase
{
    public function test_official_listing_filters_history_pagination_and_projection(): void
    {
        $this->get('/admin/teacher-assignments')->assertOk()->assertSee('No assignments match this selection.')->assertDontSee('Frontend preview · Sample data');
        $session = $this->academicSession();
        [$offering, $cohort] = $this->scope($session);
        $subject = $this->subjectOffering($offering);
        $teacher = $this->officialTeacher();
        foreach (range(1, 16) as $n) {
            TeacherAssignment::forceCreate(['teacher_user_id' => $teacher->id, 'class_offering_id' => $offering, 'cohort_id' => $cohort, 'subject_offering_id' => $subject, 'status' => 'Ended', 'starts_at' => '2026-01-01', 'ends_at' => '2026-02-01', 'reason' => 'Private reason', 'assigned_by' => $this->admin->id]);
        }
        $this->get('/admin/teacher-assignments')->assertOk()->assertSee('16 matching / 16 assignments')->assertSee('Sectionless')->assertDontSee('Private reason')->assertDontSee('private/never-expose')->assertViewHas('assignments', fn ($rows) => $rows->count() === 15 && ! array_key_exists('assigned_by', $rows->first()->toArray()));
        $this->get('/admin/teacher-assignments?page=2')->assertOk()->assertViewHas('assignments', fn ($rows) => $rows->count() === 1);
        $this->get('/admin/teacher-assignments?search=MATH&status=Ended&session_id='.$session)->assertOk()->assertSee('16 matching');
        $this->get('/admin/teacher-assignments?status=Active')->assertOk()->assertSee('No assignments match');
        $this->getJson('/admin/teacher-assignments?status=forged')->assertUnprocessable();
        $this->getJson('/admin/teacher-assignments?session_id[]=1')->assertUnprocessable();
        $this->get('/admin/teacher-assignments?page=999')->assertNotFound();
    }

    public function test_administrative_reads_preserve_role_session_and_preview_boundaries(): void
    {
        $this->app['env'] = 'production';
        $this->get('/admin/teacher-assignments')->assertNotFound();
        $this->app['env'] = 'testing';
        $this->actingAs($this->officialTeacher('TCH0099')->user)->withSession(['staff_auth_version' => 1]);
        $this->get('/admin/teacher-assignments')->assertForbidden();
        $this->admin->forceFill(['role' => 'Admin', 'auth_version' => 2])->save();
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
        $this->get('/admin/teacher-assignments')->assertRedirect('/login');
    }
}
