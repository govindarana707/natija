<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\PublishedResultTestCase;

class PublicationsFoundationTest extends PublishedResultTestCase
{
    public function test_publication_requires_review_and_attestation_and_preserves_output(): void
    {
        $verified = $this->verifiedRun();
        $body = $this->publicationPayload($verified);
        $url = '/admin/results/publication';
        $this->postJson($url, array_replace($body, ['backup_confirmed' => 0]))->assertUnprocessable();
        $this->postJson($url, array_replace($body, ['class_revision' => $verified->revision + 1]))->assertConflict();
        $this->assertDatabaseCount('student_results', 4);
        $this->assertSame(0, DB::table('student_results')->whereNotNull('lookup_digest')->count());
        $evidence = DB::table('student_results')->orderBy('id')->pluck('document_digest', 'id')->all();
        $this->post($url, $body)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($verified->fresh()->isPublished());
        $this->assertSame($verified->grant_epoch + 1, $verified->fresh()->grant_epoch);
        $this->assertSame($evidence, DB::table('student_results')->orderBy('id')->pluck('document_digest', 'id')->all());
        $this->assertSame(1, DB::table('exam_classes')->where('result_state', 'Published')->count());
        $this->assertFalse(Schema::hasTable('publications'));
        $this->assertDatabaseHas('audit_events', ['entity_id' => $verified->id, 'action' => 'results.published']);
        $this->populatedRollbackRefused();
    }

    public function test_single_publication_is_sealed_with_terminal_withdrawal_and_no_replacement(): void
    {
        $class = $this->verifiedRun();
        $this->post('/admin/results/publication', $this->publicationPayload($class))->assertRedirect()->assertSessionHasNoErrors();
        $published = $class->fresh();
        $this->assertSame('Published', $published->result_state);
        $this->assertNotNull($published->published_by);
        $this->assertNotNull($published->published_at);
        $this->assertSame(4, DB::table('student_results')->whereNotNull('lookup_digest')->count());
        $this->rejected(fn () => DB::table('exam_classes')->where('id', $class->id)->update(['publication_reason' => 'Forged', 'revision' => $published->revision + 1]), 1644, 'Published class remains sealed');
        $this->rejected(fn () => DB::table('student_results')->delete(), 1644, 'Sealed results');
        $this->post('/admin/results/publication', $this->publicationPayload($published, ['action' => 'withdraw', 'withdrawal_category' => 'incorrect']))->assertRedirect()->assertSessionHasNoErrors();
        $terminal = $published->fresh();
        $this->assertSame('Withdrawn', $terminal->result_state);
        $this->assertFalse($terminal->isPublished());
        $this->assertSame($published->published_at->format('U.u'), $terminal->published_at->format('U.u'));
        $this->assertSame($published->grant_epoch + 1, $terminal->grant_epoch);
        $this->assertSame(0, DB::table('student_results')->whereNotNull('lookup_digest')->count());
        $this->assertDatabaseCount('student_results', 4);
        $this->rejected(fn () => DB::table('exam_classes')->where('id', $class->id)->update(['result_state' => 'Published', 'revision' => $terminal->revision + 1]), 1644, 'Withdrawal is terminal');
        $this->assertDatabaseHas('audit_events', ['action' => 'results.withdrawn', 'entity_id' => $class->id]);
    }
}
