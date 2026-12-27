<?php

namespace Tests\Feature;

use App\Models\MarksSubmission;
use Illuminate\Support\Facades\DB;
use Tests\Support\MarksWorkflowTestCase;

class TeacherSubmissionsTest extends MarksWorkflowTestCase
{
    public function test_real_submitted_listing_filters_read_only_snapshot_and_account_settings_navigation(): void
    {
        [$user,$assignment] = $this->assignedTeacher();
        $this->get('/teacher/submitted-marks')->assertOk()->assertSee('No submitted marks match your current assignment scope.');
        $this->post($this->marksUrl(true), $this->draft(['theory_mark' => '20.00', 'practical_mark' => '10.00']))->assertRedirect();
        $this->post($this->marksUrl(true), $this->marksScope() + ['action' => 'submit', 'confirmed' => 1])->assertRedirect();
        $this->get('/teacher/submitted-marks')->assertOk()->assertSee('1 matching submissions')->assertSee('Submitted')->assertSee('<a class="dropdown-item" href="'.route('teacher.profile').'">Account settings</a>', false)->assertDontSee('data-preview-title="Account settings"', false);
        $this->get('/teacher/submitted-marks?status=Verified')->assertOk()->assertSee('No submitted marks match');
        $id = MarksSubmission::sole()->id;
        $this->get('/teacher/submitted-marks/'.$id)->assertOk()->assertSee('Read-only Student Marks')->assertSee('20.00')->assertSee('ST000001')->assertDontSee('2010-01-01')->assertDontSee('Synthetic Guardian')->assertDontSee('name="rows[', false);
        $this->post('/teacher/submitted-marks/'.$id, [])->assertStatus(405);
        $this->get('/teacher/marks-entry?returned=returned')->assertOk()->assertSee('Select an examination subject and cohort')->assertDontSee('data-teacher-marks', false);
    }

    public function test_assignment_revocation_forged_identifiers_and_production_deny_history_access(): void
    {
        [$user,$assignment] = $this->assignedTeacher();
        $this->post($this->marksUrl(true), $this->draft(['practical_mark' => '10.00']))->assertRedirect();
        $this->post($this->marksUrl(true), $this->marksScope() + ['action' => 'submit', 'confirmed' => 1])->assertRedirect();
        $id = MarksSubmission::sole()->id;
        $this->get('/teacher/submitted-marks/999')->assertForbidden();
        DB::table('teacher_assignments')->where('id', $assignment->id)->update(['status' => 'Ended', 'ends_at' => now()->subSecond()]);
        $this->get('/teacher/submitted-marks')->assertOk()->assertSee('No submitted marks match');
        $this->get('/teacher/submitted-marks/'.$id)->assertForbidden();
        $this->app['env'] = 'production';
        $this->get('/teacher/submitted-marks')->assertNotFound();
    }
}
