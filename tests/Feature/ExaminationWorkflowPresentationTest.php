<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\ExaminationWorkflowTestCase;

class ExaminationWorkflowPresentationTest extends ExaminationWorkflowTestCase
{
    public function test_finalized_roster_explains_schedule_restrictions(): void
    {
        $this->get($this->workflowUrl('workflow'))->assertOk()
            ->assertSee('Not prepared')
            ->assertSee('Prepare participants before adding a subject schedule');

        $this->finalizeRoster();
        $this->get($this->workflowUrl('workflow'))->assertOk()
            ->assertSee('Participants finalized')
            ->assertSee('name="schedule_revision"', false)
            ->assertDontSee('Prepare the eligible roster before scheduling.');

        DB::table('examinations')->where('id', $this->f['exam'])->update(['status' => 'Scheduled']);
        $this->get($this->workflowUrl('workflow'))->assertOk()
            ->assertSee('Participants finalized')
            ->assertSee('Scheduling is read-only while the examination is Scheduled.')
            ->assertDontSee('name="schedule_revision"', false)
            ->assertDontSee('Prepare the eligible roster before scheduling.');
    }

    public function test_schedule_is_chronological_and_sectionless_roster_omits_section(): void
    {
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        DB::table('exam_subjects')->where('id', $this->f['examSubject'])->update([
            'starts_at' => '2026-07-01 06:15:00', 'ends_at' => '2026-07-01 07:15:00', 'schedule_revision' => 1,
        ]);
        $early = $this->subject($this->f['offering'], 'ZZZ-9');
        DB::table('exam_subjects')->insert(array_replace(
            $this->examSubjectRow($this->f['class'], $this->f['offering'], $early),
            ['code_snapshot' => 'ZZZ-9', 'name_snapshot' => 'Early Synthetic',
                'starts_at' => '2026-07-01 04:15:00', 'ends_at' => '2026-07-01 05:15:00', 'schedule_revision' => 1]
        ));
        $this->get($this->workflowUrl('workflow'))->assertOk()
            ->assertSeeInOrder(['Early Synthetic', 'Synthetic Subject'])
            ->assertSee('10:00 AM')
            ->assertSee('Nepal Standard Time (NPT)')
            ->assertSee('Student ID:')
            ->assertDontSee('<th scope="col">Section</th>', false);
    }
}
