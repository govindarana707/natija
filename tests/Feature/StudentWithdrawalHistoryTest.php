<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublishedResultTestCase;

class StudentWithdrawalHistoryTest extends PublishedResultTestCase
{
    public function test_withdrawal_preserves_finalized_roster_marks_and_published_history(): void
    {
        $class = $this->verifiedRun();
        $this->post('/admin/results/publication', $this->publicationPayload($class))->assertSessionHasNoErrors();
        $this->travelTo(CarbonImmutable::parse('2026-07-20', 'UTC'));
        DB::table('academic_sessions')->where('id', $this->f['session'])->update(['status' => 'Active']);
        $record = $class->studentResults()->with('participant')->firstOrFail();
        $f = ['class' => $class->id, 'student' => $record->student_id, 'participant' => $record->participant_id, 'enrollment' => $record->participant->enrollment_id, 'studentResult' => $record->id];
        $before = DB::table('audit_events')->count();
        $publication = $class->fresh()->only(['grant_epoch', 'result_state', 'published_by', 'published_at', 'backup_reference']);
        $participant = DB::table('exam_participants')->where('id', $f['participant'])->first();
        $marks = DB::table('marks')->where('participant_id', $f['participant'])->orderBy('id')->get();
        $result = DB::table('student_results')->where('id', $f['studentResult'])->first();
        $this->post('/admin/students/'.$f['student'].'/enrollments/'.$f['enrollment'].'/withdraw', ['confirmation' => 1, 'reason' => 'Approved withdrawal without academic success condition', 'expected_revision' => 1])->assertRedirect();
        $this->assertDatabaseHas('enrollments', ['id' => $f['enrollment'], 'status' => 'Withdrawn']);
        $this->assertEquals($participant, DB::table('exam_participants')->where('id', $f['participant'])->first());
        $this->assertEquals($marks, DB::table('marks')->where('participant_id', $f['participant'])->orderBy('id')->get());
        $this->assertEquals($result, DB::table('student_results')->where('id', $f['studentResult'])->first());
        $this->assertEquals($publication, $class->fresh()->only(array_keys($publication)));
        $this->assertDatabaseCount('audit_events', $before + 1);
    }
}
