<?php

namespace Tests\Feature;

use App\Models\Examination;
use App\Services\Examinations\ExaminationSymbols;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ExaminationWorkflowTestCase;

class OperationalRecoveryTest extends ExaminationWorkflowTestCase
{
    // Exercise supported commands on the five-class academic fixture. The historical repair tool was retired.
    private function prepareClasses(): void
    {
        DB::table('examinations')->where('id', $this->f['exam'])->update(['revision' => 26]);
        $this->travelTo(CarbonImmutable::parse('2026-06-28 12:00 UTC'));
        DB::table('academic_sessions')->where('id', $this->f['session'])->update(['status' => 'Active']);
        $n = 1;
        foreach ([7, 5, 9, 6, 10] as $index => $size) {
            if ($index > 0) {
                [$offering, $label] = $this->scope($this->f['session'], 'Year '.$index);
                $class = DB::table('exam_classes')->insertGetId($this->examClassRow($this->f['exam'], $this->f['session'], $offering));
                $this->f['class'] = $class;
                $this->f['offering'] = $offering;
                $this->f['cohort'] = $label;
            }
            foreach (range($index === 0 ? 2 : 1, $size) as $number) {
                $student = $this->student('ST'.str_pad((string) ++$n, 6, '0', STR_PAD_LEFT));
                DB::table('enrollments')->insert($this->enrollmentRow($this->f['session'], $this->f['offering'], $this->f['cohort'], $student, $this->admin->id) + ['status' => 'Active']);
            }
            for ($i = $index === 0 ? 2 : 1; $i <= 5; $i++) {
                $code = 'SUB-'.$index.'-'.$i;
                $subject = $this->subject($this->f['offering'], $code);
                DB::table('exam_subjects')->insert(array_replace($this->examSubjectRow($this->f['class'], $this->f['offering'], $subject), ['code_snapshot' => $code]));
            }
        }
    }

    private function snapshot(): array
    {
        return collect(['exam_subjects', 'exam_participants', 'marks', 'school_profile'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
    }

    public function test_scheduled_classes_keep_sealed_rosters_symbols_and_applicability_on_replay(): void
    {
        $this->prepareClasses();
        foreach (DB::table('exam_classes')->orderBy('id')->pluck('id') as $id) {
            $this->f['class'] = $id;
            $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect()->assertSessionHasNoErrors();
        }
        // Scheduling checks every overlapping class, so all five preparations must precede any slot.
        foreach (DB::table('exam_classes')->orderBy('id')->pluck('id') as $id) {
            $this->f['class'] = $id;
            foreach (DB::table('exam_subjects')->where('exam_class_id', $id)->orderBy('id')->pluck('id') as $slot => $subject) {
                $hour = 10 + $slot;
                $this->post($this->workflowUrl('schedule'), [
                    'expected_revision' => Examination::findOrFail(1)->revision, 'schedule_revision' => 0,
                    'exam_subject_id' => $subject, 'starts_at' => '2026-07-15T'.$hour.':00:00',
                    'ends_at' => '2026-07-15T'.($hour + 1).':00:00', 'reason' => 'Per-subject timetable', 'confirmed' => 1,
                ])->assertRedirect()->assertSessionHasNoErrors();
            }
        }
        foreach (DB::table('exam_classes')->orderBy('id')->pluck('id') as $id) {
            $this->f['class'] = $id;
            $this->post($this->workflowUrl(), $this->rosterPayload('finalize'))->assertRedirect()->assertSessionHasNoErrors();
            foreach (DB::table('exam_participants')->where('exam_class_id', $id)->pluck('id') as $participant) {
                app(ExaminationSymbols::class)->allocate($this->admin->id, 1, $this->f['exam'], $id, [
                    'expected_revision' => Examination::find(1)->revision, 'mode' => 'Automatic',
                    'participant_id' => $participant, 'reason' => 'Synthetic scoped reservation',
                ]);
            }
        }
        $this->assertSame(25, DB::table('exam_subjects')->whereNotNull('starts_at')->whereNotNull('ends_at')->count());
        $this->assertDatabaseCount('exam_participants', 37);
        $this->assertSame(37, DB::table('exam_participants')->distinct()->count('symbol'));
        $this->assertDatabaseCount('marks', 185);
        $before = $this->snapshot();
        $endpoint = '/admin/examinations/1/transition';
        $payload = ['target' => 'Scheduled', 'expected_revision' => Examination::find(1)->revision,
            'reason' => 'Reviewed every class', 'confirmed' => 1];
        $this->post($endpoint, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($endpoint, $payload)->assertConflict();
        $this->assertSame($before, $this->snapshot());
        $this->assertSame('Scheduled', Examination::find(1)->status);
    }

    public function test_unauthorized_stale_and_failed_audit_cannot_repair_a_frozen_roster(): void
    {
        $this->prepareClasses();
        $payload = $this->rosterPayload();
        $before = $this->snapshot();
        $teacher = CombinedTeacherFixtures::account(['name' => 'Synthetic Teacher', 'username' => 'limited.staff',
            'password' => 'synthetic-only', 'role' => 'Teacher', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->actingAs($teacher)->postJson($this->workflowUrl(), $payload)->assertForbidden();
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
        $this->postJson($this->workflowUrl(), array_replace($payload, ['expected_revision' => 42]))->assertConflict();
        DB::unprepared("CREATE TRIGGER deny_roster_receipt BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='receipt failure'");
        $this->postJson($this->workflowUrl(), $payload)->assertServerError();
        $this->assertSame(26, Examination::findOrFail(1)->revision);
        $this->assertSame($before, $this->snapshot());
        $this->assertNull(Examination::findOrFail(1)->configuration_locked_at);
    }
}
