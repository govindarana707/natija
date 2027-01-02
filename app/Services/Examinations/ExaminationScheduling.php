<?php

namespace App\Services\Examinations;

use App\Models\ExamClass;
use App\Models\Examination;
use App\Models\ExamSubject;
use App\Support\MarksDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExaminationScheduling
{
    public function __construct(private ExaminationMutation $mutation) {}

    public function configurationComplete(Examination $exam): void
    {
        $classes = $exam->examClasses()->orderBy('id')->lockForUpdate()->get();
        abort_unless($classes->isNotEmpty(), 409, 'Configure examination classes first.');
        foreach ($classes as $class) {
            $subjects = $class->examSubjects()->orderBy('id')->lockForUpdate()->get();
            abort_unless($subjects->isNotEmpty(), 409, 'Configure every examination class before roster preparation.');
            foreach ($subjects as $subject) {
                MarksDecimal::configuration($subject);
            }
        }
    }

    private function eligible(ExamSubject $subject): array
    {
        $class = $subject->examClass;
        if ($class->roster_confirmed_at) {
            return DB::table('marks as ps')->join('exam_participants as p', 'p.id', '=', 'ps.participant_id')->where('ps.exam_subject_id', $subject->id)->where('p.roster_status', 'Included')->orderBy('p.student_id')->lockForUpdate()->pluck('p.student_id')->all();
        }
        $roster = app(ExaminationRoster::class);
        $entries = $roster->candidates($class, true);
        $participants = $class->participants()->orderBy('id')->lockForUpdate()->get();
        abort_unless($participants->isNotEmpty() && $entries->pluck('id')->sort()->values()->all() === $participants->pluck('enrollment_id')->sort()->values()->all(), 409, 'Prepare and reconcile eligible rosters before preliminary scheduling.');
        $ids = [];
        foreach ($participants as $participant) {
            $entry = $entries->firstWhere('id', $participant->enrollment_id);
            abort_unless($entry && $entry->student_id === $participant->student_id && $entry->section_label === $participant->section_label, 409, 'Prepared eligibility scope changed.');
            if ($participant->roster_status === 'Included' && array_key_exists($subject->id, $roster->applicable($class))) {
                $ids[] = $participant->student_id;
            }
        }

        return $ids;
    }

    private function interval(ExamSubject $subject, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $exam = $subject->examClass->examination;
        abort_unless($end > $start && $start->setTimezone('Asia/Kathmandu')->toDateString() >= $exam->starts_on->toDateString() && $end->setTimezone('Asia/Kathmandu')->toDateString() <= $exam->ends_on->toDateString(), 409, 'Schedule endpoints must remain within examination dates.');
    }

    public function conflicts(ExamSubject $subject, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        $students = $this->eligible($subject);
        $others = ExamSubject::where('id', '<>', $subject->id)->where('starts_at', '<', $end->utc())->where('ends_at', '>', $start->utc())->with('examClass.examination')->orderBy('id')->lockForUpdate()->get();
        foreach ($others as $slot) {
            if (array_intersect($students, $this->eligible($slot))) {
                return true;
            }
        }

        return false;
    }

    public function finalizationReady(ExamClass $class): void
    {
        $this->configurationComplete($class->examination);
        foreach ($class->examination->examClasses()->orderBy('id')->lockForUpdate()->get() as $scope) {
            foreach ($scope->examSubjects()->orderBy('id')->lockForUpdate()->get() as $subject) {
                if ($subject->starts_at === null && $subject->ends_at === null) {
                    continue;
                }
                if ($this->eligible($subject) === []) {
                    continue;
                }
                $slot = $subject;
                abort_unless($slot->starts_at && $slot->ends_at, 409, 'The subject schedule is incomplete.');
                $this->interval($subject, $slot->starts_at, $slot->ends_at);
                abort_if($this->conflicts($subject, $slot->starts_at, $slot->ends_at), 409, 'Eligible student schedule conflict blocks finalization.');
            }
        }
    }

    public function save(int $actorId, int $version, int $examId, int $classId, array $data): void
    {
        $this->mutation->run($actorId, $version, $examId, (int) $data['expected_revision'], function ($exam, $actor) use ($classId, $data): void {
            abort_unless($exam->status === 'Draft', 409, 'Scheduling changes require Draft.');
            $class = $exam->examClasses()->whereKey($classId)->lockForUpdate()->firstOrFail();
            $this->configurationComplete($exam);
            abort_if(DB::table('marks')->where('exam_class_id', $class->id)->where('status', '<>', 'Pending')->lockForUpdate()->exists() || $class->hasOutput(), 409, 'Marks/result readiness is unavailable for historical rescheduling.');
            $subject = $class->examSubjects()->whereKey($data['exam_subject_id'])->lockForUpdate()->firstOrFail();
            $start = CarbonImmutable::createFromFormat('!Y-m-d\TH:i:s', $data['starts_at'], 'Asia/Kathmandu');
            $end = CarbonImmutable::createFromFormat('!Y-m-d\TH:i:s', $data['ends_at'], 'Asia/Kathmandu');
            if ($end <= $start || $start->toDateString() < $exam->starts_on->toDateString() || $end->toDateString() > $exam->ends_on->toDateString()) {
                throw ValidationException::withMessages(['schedule' => 'Both local endpoints must be within examination dates, with end after start.']);
            }
            if ($this->conflicts($subject, $start, $end)) {
                throw ValidationException::withMessages(['schedule' => 'An applicable student already has an overlapping examination interval.']);
            }
            abort_unless(($subject->schedule_revision ?? 0) === (int) $data['schedule_revision'], 409, 'Schedule changed. Refresh before retrying.');
            $reason = $subject->starts_at === null
                ? 'Created subject examination schedule.'
                : 'Updated subject examination schedule.';
            $fields = ['starts_at', 'ends_at', 'location', 'schedule_revision'];
            $before = $subject->only($fields);
            $subject->forceFill([
                'starts_at' => $start->utc(),
                'ends_at' => $end->utc(),
                'location' => $data['location'] ?? null,
                'schedule_revision' => ($subject->schedule_revision ?? 0) + 1,
            ])->save();
            $this->mutation->audit($actor, 'exam.schedule_saved', 'ExamSubject', $subject->id, ['reason' => $reason, 'before' => $before, 'after' => $subject->only($fields)]);
        });
    }
}
