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
        $subject = $this->subject($offering);
        $teacher = $this->officialTeacher();
        foreach (range(1, 16) as $n) {
            TeacherAssignment::forceCreate(['teacher_user_id' => $teacher->id, 'class_id' => $offering, 'section_label' => $cohort, 'subject_id' => $subject, 'status' => 'Ended', 'starts_at' => '2026-01-01', 'ends_at' => '2026-02-01', 'reason' => 'Private reason', 'assigned_by' => $this->admin->id]);
        }
        $this->get('/admin/teacher-assignments')->assertOk()->assertSee('Subject Teachers')->assertSee('History')
            ->assertSee('No assignments match')->assertDontSee('Private reason');
        $this->get('/admin/teacher-assignments?tab=history')->assertOk()->assertSee('16 matching / 16 assignments')->assertSee('Sectionless')->assertSee('01 Jan 2026, 05:45')
            ->assertDontSee('data-operation=', false)->assertDontSee('table-responsive')->assertDontSee('Private reason')->assertDontSee('private/never-expose')->assertViewHas('assignments', fn ($rows) => $rows->count() === 15 && ! array_key_exists('assigned_by', $rows->first()->toArray()));
        $this->get('/admin/teacher-assignments?tab=history&page=2')->assertOk()->assertViewHas('assignments', fn ($rows) => $rows->count() === 1);
        $this->get('/admin/teacher-assignments?search=MATH&status=Ended&session_id='.$session)->assertOk()->assertSee('16 matching');
        $this->get('/admin/teacher-assignments?tab=history&teacher_user_id='.$teacher->id.'&subject_id='.$subject.'&class_id='.$offering)
            ->assertOk()->assertSee('16 matching')->assertSee('Page 1 of 2');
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
