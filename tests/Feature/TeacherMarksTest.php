<?php

namespace Tests\Feature;

use App\Models\Mark;
use Illuminate\Support\Facades\DB;
use Tests\Support\MarksWorkflowTestCase;

class TeacherMarksTest extends MarksWorkflowTestCase
{
    public function test_assignment_expiry_is_rechecked_after_batch_lock_waits(): void
    {
        [$user, $assignment] = $this->assignedTeacher();
        $assignment->ends_at = now()->addMinute();
        $assignment->save();
        $expired = now()->addMinutes(2);
        DB::listen(function ($event) use ($expired): void {
            if (str_contains($event->sql, 'from `marks`') && str_contains($event->sql, 'for update')) {
                $this->travelTo($expired);
            }
        });
        $this->postJson($this->marksUrl(true), $this->draft())->assertForbidden();
        $this->assertSame('Pending', Mark::sole()->status);
        $this->assertNull(Mark::sole()->author_id);
        $this->assertSame('Pending', Mark::sole()->status);
        $this->assertNull(Mark::sole()->author_id);
    }

    public function test_teacher_live_scope_private_projection_navigation_and_original_authorship(): void
    {
        [$user,$assignment] = $this->assignedTeacher();
        $response = $this->get($this->selectedMarksUrl(true))->assertOk()->assertSee('Save Draft')->assertSee('Absent (Theory)')->assertSee('Roll No.')->assertDontSee('2010-01-01')->assertDontSee('Synthetic Guardian')->assertSee('Import Marks')->assertSee('<a class="dropdown-item" href="'.route('teacher.profile').'">Account settings</a>', false)->assertDontSee('data-preview-title="Account settings"', false);
        $this->assertStringNotContainsString('/admin/', $response->getContent());
        $this->assertMatchesRegularExpression('/href="[^" ]*\/teacher\/marks-entry"[^>]*aria-current="page"/', $response->getContent());
        $this->post($this->marksUrl(true), $this->draft(['theory_mark' => '10.00']))->assertRedirect();
        $this->assertSame($user->id, Mark::sole()->author_id);
        $this->assertSame($assignment->id, Mark::sole()->original_assignment_id);
        DB::table('enrollments')->where('id', $this->f['enrollment'])->update(['status' => 'Withdrawn', 'ends_on' => now('Asia/Kathmandu')->toDateString()]);
        $this->get($this->selectedMarksUrl(true))->assertOk()->assertSee('Synthetic Student');
        $this->get('/teacher/dashboard')->assertOk()->assertSee('data-marks-url="'.route('teacher.marks-entry').'"', false);
    }

    public function test_direct_cross_role_scope_expiry_and_production_access_fail_closed(): void
    {
        [$user,$assignment] = $this->assignedTeacher();
        $this->get('/admin/marks-entry')->assertForbidden();
        $this->postJson('/admin/marks-entry', $this->draft())->assertForbidden();
        $this->postJson($this->marksUrl(true), $this->draft([], ['section_label' => 'B']))->assertForbidden();
        $this->postJson($this->marksUrl(true), $this->draft([], ['section_label' => 999]))->assertUnprocessable();
        DB::table('teacher_assignments')->where('id', $assignment->id)->update(['status' => 'Ended', 'ends_at' => now()->subMinute()]);
        $this->get($this->selectedMarksUrl(true))->assertForbidden();
        $this->postJson($this->marksUrl(true), $this->draft())->assertForbidden();
        $this->app['env'] = 'production';
        $this->get('/teacher/marks-entry')->assertNotFound();
        $this->assertSame('Pending', Mark::sole()->status);
        $this->assertNull(Mark::sole()->author_id);
    }
}
