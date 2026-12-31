<?php

namespace Tests\Feature\Database;

use App\Models\ExamClass;
use App\Models\StudentResult;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\PublishedResultTestCase;

class ResultRevisionsTest extends PublishedResultTestCase
{
    public function test_complete_generation_includes_ties_and_unique_participant_evidence(): void
    {
        $this->prepareResultSource();
        $this->openProcessing();
        $payload = $this->resultPayload();
        $this->post('/admin/results/process', $payload)->assertRedirect()->assertSessionHasNoErrors();
        $class = ExamClass::findOrFail($this->f['class']);
        $this->assertSame('Processed', $class->result_state);
        $this->assertSame(1, $class->result_generation);
        $this->assertSame($class->source_revision, $class->processed_source_revision);
        $this->assertSame(4, $class->studentResults()->count());
        $this->assertSame(4, $class->studentResults()->distinct()->count('participant_id'));
        $this->assertSame(2, $class->studentResults()->where('rank_number', 1)->count());
        $this->assertSame(1, $class->studentResults()->where('rank_number', 3)->count());
        $this->assertSame(1, $class->studentResults()->where('result_status', 'NG')->whereNull('rank_number')->whereNull('gpa_display')->count());
        $this->assertSame(4, $class->studentResults()->whereNull('lookup_digest')->count());
        $this->assertDatabaseCount('student_results', 4);
        $this->assertDatabaseHas('audit_events', ['entity_id' => $class->id, 'action' => 'results.processed']);
        $this->populatedRollbackRefused();
        $this->assertSame(4, StudentResult::count());
    }

    public function test_verified_evidence_preserves_components_versions_and_detects_json_tampering(): void
    {
        $run = $this->verifiedRun();
        $this->assertSame('Verified', $run->result_state);
        $this->assertSame($run->source_revision, $run->verified_source_revision);
        $this->assertNotNull($run->verified_at);
        $this->assertNotNull($run->verified_by);
        $this->assertNull($run->published_at);
        $this->assertFalse($run->isPublished());
        foreach ($run->studentResults as $record) {
            $document = $record->document();
            $this->assertCount(2, $document['subjects']);
            $this->assertSame($record->student_id, $record->participant->student_id);
            $this->assertSame($run->id, $record->examClass->id);
            $this->assertSame(32, strlen($record->document_digest));
            $this->assertSame(StudentResult::digest($document), $record->document_digest);
            $this->assertSame($document, $record->fresh()->document());
            $this->assertNull($record->lookup_digest);
            foreach (['document_digest', 'document_snapshot', 'comparability_signature', 'lookup_digest'] as $field) {
                $this->assertArrayNotHasKey($field, $record->toArray());
            }
            $document['identity']['full_name'] = 'Forged';
            $record->forceFill(['document_snapshot' => $document]);
            try {
                $record->document();
                $this->fail('Modified evidence must not render');
            } catch (HttpExceptionInterface $e) {
                $this->assertSame(409, $e->getStatusCode());
            }
        }
    }

    public function test_sealed_class_denies_late_insert_mutation_deletion_and_state_spoofing(): void
    {
        $class = $this->verifiedRun();
        $row = (array) DB::table('student_results')->first();
        unset($row['id']);
        $this->rejected(fn () => DB::table('student_results')->insert($row), 1644, 'Only included');
        foreach (['rank_number' => 11, 'applicable_max_total' => '50.00', 'document_snapshot' => '{}', 'document_digest' => str_repeat('a', 32), 'participant_id' => 99999, 'student_id' => 90909] as $key => $value) {
            $this->rejected(fn () => DB::table('student_results')->where('participant_id', $row['participant_id'])->update([$key => $value]), 1644, 'Sealed academic output');
        }
        $this->rejected(fn () => DB::table('student_results')->delete(), 1644, 'Sealed results');
        $this->rejected(fn () => DB::table('exam_classes')->where('id', $class->id)->update(['source_revision' => $class->source_revision + 1]), 1644, 'Frozen class source');
        $this->rejected(fn () => DB::table('exam_classes')->where('id', $class->id)->update(['result_state' => 'Pending', 'revision' => $class->revision + 1]), 1644, 'Audited');
        $this->assertSame('Verified', $class->fresh()->result_state);
        $this->assertSame(4, $class->studentResults()->count());
        $this->assertSame($class->result_generation, $class->fresh()->result_generation);
    }
}
