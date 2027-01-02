<?php

namespace Tests\Feature;

use App\Models\ExamSubject;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Students\TeacherRoster;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\PublishedResultTestCase;

class ClassTeacherResultsTest extends PublishedResultTestCase
{
    private function teacher(string $code): User
    {
        return User::findOrFail(CombinedTeacherFixtures::create(['teacher_code' => $code])->id);
    }

    private function assign(User $teacher, string $section, ?int $subject = null): TeacherAssignment
    {
        return TeacherAssignment::forceCreate(['class_id' => $this->f['offering'], 'section_label' => $section,
            'subject_id' => $subject, 'teacher_user_id' => $teacher->id, 'starts_at' => now()->subHour(),
            'status' => 'Active', 'assigned_by' => $this->admin->id, 'reason' => 'Synthetic academic duty']);
    }

    private function loginAs(User $staff): void
    {
        $this->actingAs($staff)->withSession(['staff_auth_version' => $staff->auth_version]);
    }

    public function test_real_roster_all_subjects_stored_merit_and_published_pdf_are_confined_to_one_live_section(): void
    {
        $class = $this->verifiedRun();
        DB::table('academic_sessions')->where('id', $class->session_id)->update(['status' => 'Active']);
        $actor = $this->teacher('TCH0301');
        $other = $this->teacher('TCH0302');
        $a = $this->assign($actor, 'A');
        $b = $this->assign($other, 'B');
        $results = $class->studentResults()->with('participant')->get()->groupBy('participant.section_label');
        $own = $results['A']->first();
        $foreign = $results['B']->first();
        $path = '/teacher/classes/'.$a->id.'/results';
        $pdf = $path.'/'.$own->id.'/pdf';
        $this->get($path)->assertForbidden();
        $this->get($pdf)->assertForbidden();
        $this->loginAs($actor);
        $this->get('/teacher/dashboard')->assertOk()->assertSee('Class Teacher')->assertSee('Results &amp; Merit', false);
        $this->get('/teacher/classes')->assertOk()->assertSee('Class Teacher')->assertSee('View Roster');
        $this->get('/teacher/classes/'.$a->id.'/roster')->assertOk()->assertSee($own->document()['identity']['student_code'])
            ->assertDontSee($foreign->document()['identity']['student_code']);
        $page = $this->get($path)->assertOk()->assertSee('Verified')->assertSee('All subject results')
            ->assertSee('Merit List')->assertSee($own->document()['identity']['symbol'])
            ->assertDontSee($foreign->document()['identity']['symbol'])->assertDontSee('Marksheet PDF')
            ->assertDontSee('guardian_phone')->assertDontSee('Save Marks');
        foreach ($own->document()['subjects'] as $line) {
            $page->assertSee($line['configuration']['name_snapshot']);
        }
        $this->assertSame(2, $page->viewData('records')->total());
        $this->assertSame($results['A']->whereNotNull('rank_number')->sortBy('rank_number')->pluck('rank_number')->all(),
            $page->viewData('merit')->pluck('rank_number')->all());
        $this->get($pdf)->assertForbidden();
        $this->get($path.'?section_label=B')->assertUnprocessable();
        $this->get('/teacher/classes/'.$b->id.'/results')->assertForbidden();
        $this->get($path.'/'.$foreign->id.'/pdf')->assertNotFound();
        $this->get('/admin/results?exam_class_id='.$class->id)->assertForbidden();
        $this->postJson('/admin/results/publication', $this->publicationPayload($class))->assertForbidden();
        $this->loginAs($this->admin);
        $this->post('/admin/results/publication', $this->publicationPayload($class))->assertRedirect()->assertSessionHasNoErrors();
        $this->loginAs($actor);
        $this->get($path)->assertOk()->assertSee('Published')->assertSee(route('teacher.class-results.pdf', [$a->id, $own->id]))
            ->assertDontSee(route('teacher.class-results.pdf', [$a->id, $foreign->id]));
        $this->assertStringStartsWith('%PDF-', $this->get($pdf)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent());
        $this->get($path.'/'.$foreign->id.'/pdf')->assertNotFound();
        $this->loginAs($other);
        $this->get('/teacher/classes/'.$b->id.'/results')->assertOk()->assertSee($foreign->document()['identity']['symbol'])
            ->assertDontSee($own->document()['identity']['symbol']);
        $this->get($pdf)->assertForbidden();
        $this->loginAs($this->admin);
        $this->post('/admin/results/publication', $this->publicationPayload($class, ['action' => 'withdraw',
            'withdrawal_category' => 'incorrect']))->assertRedirect()->assertSessionHasNoErrors();
        $this->loginAs($actor);
        $this->get($path)->assertOk()->assertSee('No verified or published results')->assertDontSee($own->document()['identity']['symbol']);
        $this->get($pdf)->assertNotFound();
        $this->get($path.'?exam_class_id='.$class->id)->assertNotFound();
    }

    public function test_class_scope_does_not_authorize_subject_access_and_ended_rows_fail_closed(): void
    {
        $this->prepareResultSource();
        DB::table('academic_sessions')->where('id', $this->f['session'])->update(['status' => 'Active']);
        $actor = $this->teacher('TCH0301');
        $assignment = $this->assign($actor, 'A');
        $this->loginAs($actor);
        $this->assertFalse(TeacherAssignment::currentFor($actor)->exists());
        $path = '/teacher/classes/'.$assignment->id.'/results';
        $this->get($path)->assertOk()->assertSee('No verified or published results');
        $this->get('/teacher/examinations/'.$assignment->id.'/subjects/'.$this->resultSubjects[0].'/roster')->assertForbidden();
        $this->postJson('/teacher/marks-entry', $this->sourceScope($this->resultSubjects[0], 'A') + ['action' => 'save'])->assertForbidden();
        $first = ExamSubject::findOrFail($this->resultSubjects[0]);
        $subject = $this->assign($actor, 'A', $first->subject_id);
        $this->get('/teacher/classes/'.$subject->id.'/results')->assertForbidden();
        $this->assertSame([$subject->id], TeacherAssignment::currentFor($actor)->pluck('id')->all());
        $this->assertFalse(TeacherAssignment::accessibleTo($actor, ['session_id' => $this->f['session'], 'class_id' => $first->class_id,
            'section_label' => 'A', 'subject_id' => ExamSubject::findOrFail($this->resultSubjects[1])->subject_id])->exists());
        $roster = app(TeacherRoster::class)->query($actor, $assignment);
        $this->assertSame(2, $roster->count());
        $this->assertSame(1, app(TeacherRoster::class)->assignments($actor)->whereNull('subject_id')->count());
        $this->get('/teacher/classes/'.$assignment->id.'/roster')->assertOk()->assertSee('Results &amp; Merit', false);
        $this->get('/teacher/classes/'.$subject->id.'/roster')->assertOk()->assertDontSee('Results &amp; Merit', false);
        $assignment->forceFill(['ends_at' => now(), 'status' => 'Ended'])->save();
        $this->assertSame(0, $roster->count());
        $this->get($path)->assertForbidden();
        $this->get('/teacher/classes/'.$assignment->id.'/roster')->assertForbidden();
        $this->assertTrue(TeacherAssignment::currentFor($actor)->whereKey($subject->id)->exists());
        $this->get('/teacher/classes/'.$subject->id.'/roster')->assertOk();
        $this->get('/teacher/classes/'.$assignment->id.'/results/1/pdf')->assertForbidden();
    }
}
