<?php

namespace App\Services\Examinations;

use App\Models\ExamSchedule;
use App\Models\ExamSubject;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExaminationScheduling
{
    public function __construct(private ExaminationMutation $mutation) {}

    public function conflicts(ExamSubject $subject, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        $students = DB::table('participant_subjects as ps')->join('exam_participants as p', 'p.id', '=', 'ps.participant_id')->where('ps.exam_subject_id', $subject->id)->where('ps.is_applicable', 1)->where('p.roster_status', 'Included')->select('p.student_id');

        return DB::table('exam_schedules as s')->join('participant_subjects as ps', 'ps.exam_subject_id', '=', 's.exam_subject_id')->join('exam_participants as p', 'p.id', '=', 'ps.participant_id')
            ->where('s.exam_subject_id', '<>', $subject->id)->where('ps.is_applicable', 1)->where('p.roster_status', 'Included')->whereIn('p.student_id', $students)
            ->where('s.starts_at', '<', $end->utc())->where('s.ends_at', '>', $start->utc())->lockForUpdate()->exists();
    }

    public function save(int $actorId, int $version, int $examId, int $classId, array $data): void
    {
        $this->mutation->run($actorId, $version, $examId, (int) $data['expected_revision'], function ($exam, $actor) use ($classId, $data): void {
            abort_unless($exam->status === 'Draft', 409, 'Scheduling changes require Draft.');
            $class = $exam->examClasses()->whereKey($classId)->lockForUpdate()->firstOrFail();
            abort_unless($class->roster_confirmed_at !== null, 409, 'Finalize applicability before conflict-safe scheduling.');
            abort_if(DB::table('marks_batches')->where('exam_class_id', $class->id)->lockForUpdate()->exists() || DB::table('result_runs')->where('exam_class_id', $class->id)->lockForUpdate()->exists(), 409, 'Marks/result readiness is unavailable for historical rescheduling.');
            $subject = $class->examSubjects()->whereKey($data['exam_subject_id'])->lockForUpdate()->firstOrFail();
            $start = CarbonImmutable::createFromFormat('!Y-m-d\TH:i:s', $data['starts_at'], 'Asia/Kathmandu');
            $end = CarbonImmutable::createFromFormat('!Y-m-d\TH:i:s', $data['ends_at'], 'Asia/Kathmandu');
            if ($end <= $start || $start->toDateString() < $exam->starts_on->toDateString() || $end->toDateString() > $exam->ends_on->toDateString()) {
                throw ValidationException::withMessages(['schedule' => 'Both local endpoints must be within examination dates, with end after start.']);
            }
            if ($this->conflicts($subject, $start, $end)) {
                throw ValidationException::withMessages(['schedule' => 'An applicable student already has an overlapping examination interval.']);
            }
            $schedule = ExamSchedule::where('exam_subject_id', $subject->id)->lockForUpdate()->first();
            abort_unless(($schedule?->revision ?? 0) === (int) $data['schedule_revision'], 409, 'Schedule changed. Refresh before retrying.');
            $before = $schedule?->only(['starts_at', 'ends_at', 'location', 'revision']);
            $schedule ??= new ExamSchedule(['exam_subject_id' => $subject->id]);
            $schedule->fill(['starts_at' => $start->utc(), 'ends_at' => $end->utc(), 'location' => $data['location'] ?? null]);
            $schedule->revision = ($schedule->exists ? $schedule->revision : 0) + 1;
            $schedule->save();
            $this->mutation->audit($actor, 'exam.schedule_saved', 'ExamSchedule', $schedule->id, ['reason' => $data['reason'], 'before' => $before, 'after' => $schedule->only(['starts_at', 'ends_at', 'location', 'revision'])]);
        });
    }
}
