<?php

namespace Tests\Feature\Database;

use App\Models\ExamClass;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\ExaminationDatabaseTestCase;

class ResultRunsTest extends ExaminationDatabaseTestCase
{
    public function test_single_current_header_and_scope_generation_are_not_forgeable(): void
    {
        $f = $this->rosterFixture();
        foreach (['result_runs', 'result_revisions', 'subject_results', 'publications'] as $retired) {
            $this->assertFalse(Schema::hasTable($retired));
        }
        $origin = ExamClass::sole();
        $this->assertSame('Pending', $origin->result_state);
        $this->assertSame(0, $origin->result_generation);
        $this->assertSame(1, $origin->grant_epoch);
        $this->assertNull($origin->processing_request_key);
        $this->assertFalse($origin->hasOutput());
        $this->assertFalse($origin->isPublished());
        $this->assertDatabaseCount('student_results', 0);
        [$other] = $this->scope($f['session'], 'Class 10');
        $row = $this->examClassRow($f['exam'], $f['session'], $other);
        foreach (['result_state' => 'Published', 'result_generation' => 2, 'revision' => 3, 'correction_event_id' => 999] as $key => $value) {
            $this->rejected(fn () => DB::table('exam_classes')->insert([$key => $value] + $row), 1644, 'Class results start pending');
        }
        $this->rejected(fn () => DB::table('exam_classes')->update(['result_state' => 'Processed', 'revision' => 2]), 1644, 'Complete class of verified marks required');
        $this->assertSame('Pending', $origin->fresh()->result_state);
        $this->populatedRollbackRefused();
        $this->assertSame($f['class'], $origin->fresh()->id);
    }

    public function test_generation_and_source_tokens_cannot_be_reused_across_class_headers(): void
    {
        $f = $this->rosterFixture();
        $class = ExamClass::sole();
        $this->assertSame($f['exam'], $class->examination->id);
        $this->assertSame($f['offering'], $class->schoolClass->id);
        $this->assertSame($f['session'], $class->session->id);
        $this->assertSame(1, $class->participants->count());
        $this->assertSame(1, $class->examSubjects->count());
        $this->assertFalse($class->isFillable('processing_request_key'));
        $this->assertFalse($class->isFillable('processed_by'));
        $this->assertFalse($class->isFillable('verified_source_revision'));
        $this->rejected(fn () => DB::table('exam_classes')->update(['processing_request_key' => (string) Str::uuid()]), 1644, 'Result provenance');
        $this->assertDatabaseMissing('exam_classes', ['result_state' => 'Verified']);
        $this->assertNull($class->fresh()->processing_request_key);
    }
}
