<?php

namespace Tests\Feature;

use App\Models\Mark;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ResultWorkflowTestCase;

class ProcessingReadinessTest extends ResultWorkflowTestCase
{
    public function test_processing_requires_every_current_verified_batch_across_sections_and_is_atomic(): void
    {
        $this->prepareResultSource(false);
        $url = '/admin/examinations/'.$this->f['exam'].'/transition';
        $payload = ['expected_revision' => $this->examRevision(), 'target' => 'Processing', 'reason' => 'Explicit readiness review', 'confirmed' => 1];
        $this->postJson($url, $payload)->assertUnprocessable();
        $this->assertDatabaseHas('examinations', ['id' => $this->f['exam'], 'status' => 'Marks Entry']);
        $this->assertSame($payload['expected_revision'], $this->examRevision());
        $last = Mark::where('exam_class_id', $this->f['class'])->where('status', 'Submitted')->firstOrFail();
        $this->post('/admin/marks-entry', $this->sourceScope($last->exam_subject_id, $last->section_label) + ['action' => 'verify', 'reason' => 'Final current source verified', 'confirmed' => 1])->assertRedirect();
        $this->post($url, $payload)->assertRedirect();
        $this->assertDatabaseHas('examinations', ['id' => $this->f['exam'], 'status' => 'Processing']);
        $this->postJson($url, ['expected_revision' => $this->examRevision(), 'target' => 'Completed', 'reason' => 'Forbidden skip', 'confirmed' => 1])->assertConflict();
    }

    public function test_inconsistent_verified_snapshot_and_unauthorized_actor_cannot_advance(): void
    {
        $this->prepareResultSource();
        $this->rejected(fn () => DB::table('marks')->where('theory_mark', '90.00')->limit(1)->update(['theory_mark' => '89.00']), 1644, 'revision');
        DB::table('exam_subjects')->where('theory_max', '100.00')->update(['theory_max' => '89.00']);
        $url = '/admin/examinations/'.$this->f['exam'].'/transition';
        $data = ['expected_revision' => $this->examRevision(), 'target' => 'Processing', 'reason' => 'Review', 'confirmed' => 1];
        $this->postJson($url, $data)->assertUnprocessable();
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->postJson($url, $data)->assertForbidden();
        $this->assertSame(0, DB::table('exam_classes')->sum('result_generation'));
    }
}
