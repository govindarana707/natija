<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\StudentResult;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublishedResultTestCase;

class Ds05ProgressionTest extends PublishedResultTestCase
{
    public function test_promotion_requires_published_pass_fresh_preview_and_preserves_scoped_rolls(): void
    {
        $run = $this->verifiedRun();
        $this->post('/admin/results/publication', $this->publicationPayload($run))->assertRedirect();
        $result = StudentResult::where('exam_class_id', $run->id)->where('result_status', 'Pass')->firstOrFail();
        $source = Enrollment::findOrFail($result->participant->enrollment_id);
        DB::table('academic_sessions')->where('id', $source->session_id)->update(['status' => 'Active']);
        $config = ['class_id' => $source->class_id, 'expected_revision' => 1, 'confirmed' => 1,
            'is_final_class' => 0, 'progression_exam_class_id' => $run->id, 'reason' => 'Select published evidence'];
        $this->post('/admin/lifecycle-configuration', $config)->assertRedirect()->assertSessionHasNoErrors();
        // Resolve the source-class examination before progression.
        $this->post('/admin/examinations/'.$this->f['exam'].'/transition', ['expected_revision' => $this->examRevision(), 'target' => 'Completed', 'reason' => 'Published source complete', 'confirmed' => 1])->assertRedirect();
        $target = DB::table('academic_sessions')->insertGetId(['label' => '2084', 'starts_on' => '2027-04-14', 'ends_on' => '2028-04-13']);
        [$class, $section] = $this->scope($target, 'Class 11', 'Sectioned');
        $this->travelTo(CarbonImmutable::parse('2027-04-15 00:00:00', 'UTC'));
        $data = ['operation' => 'promotion', 'request_key' => '12345678-0000-4000-8000-000000000009', 'reason' => 'Synthetic promotion', 'class_id' => $class, 'section_label' => $section, 'starts_on' => '2027-04-14', 'entries' => [['enrollment_id' => $source->id, 'expected_revision' => 1, 'roll_mode' => 'Automatic']]];
        // Capture the encrypted confirmation token from the server-rendered confirmation view.
        $response = $this->post('/admin/enrollment-lifecycle/preview', $data)->assertOk();
        $token = $response->viewData('token');
        DB::table('classes')->where('id', $class)->update(['display_order' => 1, 'revision' => 2]);
        $this->post('/admin/enrollment-lifecycle/apply', ['preview_token' => $token, 'confirmed' => 1])->assertConflict();
        $this->assertSame('Active', $source->fresh()->status);
        $response = $this->post('/admin/enrollment-lifecycle/preview', $data)->assertOk();
        $token = $response->viewData('token');
        $this->post('/admin/enrollment-lifecycle/apply', ['preview_token' => $token, 'confirmed' => 1])->assertRedirect();
        $destination = Enrollment::where('previous_enrollment_id', $source->id)->sole();
        $this->assertSame('Promoted', $source->fresh()->status);
        $this->assertSame($source->roll_number, $source->fresh()->roll_number);
        $this->assertSame('1', $destination->roll_number);
        $this->assertSame(2, $destination->roll_next_number);
        $this->assertSame('Pending', $destination->status);
        $this->post('/admin/enrollment-lifecycle/apply', ['preview_token' => $token, 'confirmed' => 1])->assertRedirect();
        $this->assertSame(1, Enrollment::where('previous_enrollment_id', $source->id)->count());
        $this->post('/admin/lifecycle-configuration', array_replace($config, ['expected_revision' => 2, 'is_final_class' => 1]))->assertConflict();
        $failing = StudentResult::where('exam_class_id', $run->id)->where('result_status', '<>', 'Pass')->firstOrFail();
        $data['request_key'] = '12345678-0000-4000-8000-000000000010';
        $data['entries'][0]['enrollment_id'] = $failing->participant->enrollment_id;
        $this->post('/admin/enrollment-lifecycle/preview', $data)->assertConflict();
        $this->assertSame(1, Enrollment::where('session_id', $target)->count());
        $this->assertSame(4, DB::table('exam_participants')->where('exam_id', $this->f['exam'])->count());
        $this->assertDatabaseHas('exam_classes', ['id' => $run->id, 'result_state' => 'Published']);
    }
}
