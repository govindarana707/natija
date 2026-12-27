<?php

namespace App\Services\Marks;

use App\Authorization\MarksAccess;
use App\Models\AcademicSession;
use App\Models\ClassOffering;
use App\Models\Cohort;
use App\Models\ExamClass;
use App\Models\Examination;
use App\Models\ExamSubject;
use App\Models\MarksBatch;
use App\Models\MarksEntry;
use App\Models\ParticipantSubject;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Examinations\ExaminationMutation;
use App\Support\MarksDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class MarksEntryService
{
    public function withScope(int $actorId, int $version, array $data, callable $work, bool $review = false): mixed
    {
        return DB::transaction(function () use ($actorId, $version, $data, $work, $review) {
            abort_unless(SchoolProfile::whereKey(1)->lockForUpdate()->first(), 409);
            $actor = User::whereKey($actorId)->lockForUpdate()->first();
            abort_unless($actor && $actor->auth_version === $version, 403);
            if ($review) {
                Gate::forUser($actor)->authorize('review', MarksBatch::class);
            }
            $hint = MarksAccess::subjects($actor)->whereKey($data['exam_subject_id'])->first();
            abort_unless($hint, 403);
            $hintCohort = MarksAccess::cohorts($actor, $hint)->whereKey($data['cohort_id'])->first();
            abort_unless($hintCohort, 403);
            if ($actor->role === 'Teacher') {
                Teacher::where('user_id', $actor->id)->lockForUpdate()->firstOrFail();
            }
            Student::whereIn('id', DB::table('exam_participants')->where('exam_class_id', $hint->exam_class_id)->where('cohort_id', $hintCohort->id)->select('student_id'))->orderBy('id')->lockForUpdate()->get(['id']);
            $session = AcademicSession::whereKey($hint->examClass->session_id)->lockForUpdate()->firstOrFail();
            ClassOffering::whereKey($hint->class_offering_id)->lockForUpdate()->firstOrFail();
            $cohort = Cohort::whereKey($hintCohort->id)->where('class_offering_id', $hint->class_offering_id)->lockForUpdate()->firstOrFail();
            SubjectOffering::whereKey($hint->subject_offering_id)->lockForUpdate()->firstOrFail();
            $assignment = null;
            if ($actor->role === 'Teacher') {
                $assignment = TeacherAssignment::currentFor($actor)->where('class_offering_id', $hint->class_offering_id)->where('cohort_id', $cohort->id)->where('subject_offering_id', $hint->subject_offering_id)->lockForUpdate()->first();
                abort_unless($assignment, 403);
            }
            $exam = Examination::whereKey($hint->examClass->exam_id)->lockForUpdate()->firstOrFail();
            $class = ExamClass::whereKey($hint->exam_class_id)->lockForUpdate()->firstOrFail();
            $subject = ExamSubject::whereKey($hint->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('enter', [MarksBatch::class, $subject, $cohort]);
            abort_unless($exam->id === (int) $data['exam_id'] && $class->class_offering_id === (int) $data['class_offering_id'] && $class->session_id === $session->id && $cohort->class_offering_id === $subject->class_offering_id, 403);
            abort_unless($exam->revision === (int) $data['expected_exam_revision'] && $class->configuration_revision === (int) $data['configuration_revision'] && $class->roster_revision === (int) $data['roster_revision'], 409, 'Examination configuration/roster changed. Refresh.');
            abort_unless($exam->status === 'Marks Entry' && $exam->configuration_locked_at !== null && $class->roster_confirmed_at !== null && in_array($session->status, ['Planned', 'Active'], true), 409, 'This examination is not open for ordinary marks entry.');
            abort_if($class->resultRuns()->lockForUpdate()->exists() || $class->publications()->lockForUpdate()->exists(), 409, 'Processed/published marks require deferred controlled revision services.');
            $config = MarksDecimal::configuration($subject);
            $roster = ParticipantSubject::where('exam_subject_id', $subject->id)->where('cohort_id', $cohort->id)->where('is_applicable', true)->whereHas('participant', fn ($q) => $q->where('roster_status', 'Included'))->orderBy('id')->lockForUpdate()->get();
            $this->valid($roster->isNotEmpty(), 'No applicable students in this examination scope.');
            $batch = MarksBatch::where('exam_subject_id', $subject->id)->where('cohort_id', $cohort->id)->lockForUpdate()->first();
            abort_unless(($batch?->draft_revision ?? 0) === (int) $data['batch_revision'], 409, 'Draft changed. Refresh before retrying.');
            abort_unless($review ? $batch?->status === 'Submitted' : (! $batch || in_array($batch->status, ['Pending', 'Draft', 'Returned'], true)), 409, 'Submission is not eligible for this operation.');
            if ($batch?->current_submission_id) {
                abort_unless($batch->currentSubmission?->status === ($review ? 'Submitted' : 'Returned'), 409, 'Current submission is locked.');
            }
            if ($batch?->status === 'Returned') {
                abort_unless($batch->current_submission_id !== null, 409, 'Missing return review history.');
            }
            $entries = $batch ? $batch->entries()->orderBy('id')->lockForUpdate()->get()->keyBy('participant_subject_id') : collect();

            // Recheck the effective interval after any waits on the batch/entry locks.
            Gate::forUser($actor)->authorize('enter', [MarksBatch::class, $subject, $cohort]);

            return $work($actor, $assignment, $exam, $class, $subject, $cohort, $config, $roster, $batch, $entries);
        }, 3);
    }

    public function values(array $row, ?MarksEntry $entry, array $config, string $prefix = 'marks'): array
    {
        $out = [];
        foreach (['theory', 'practical'] as $component) {
            $mark = $component.'_mark';
            $flag = $component.'_absent';
            $absent = array_key_exists($flag, $row) ? (bool) $row[$flag] : (bool) ($entry?->$flag ?? false);
            $value = array_key_exists($mark, $row) ? $row[$mark] : ($absent ? null : $entry?->$mark);
            $cents = MarksDecimal::cents($value, $prefix.'.'.$mark);
            $this->valid(! $absent || $cents === null, 'Absent components must have no numeric mark.', $prefix.'.'.$mark);
            $max = $config[$component]['max'];
            $this->valid($max !== null || ($cents === null && ! $absent), 'Inapplicable components cannot contain marks or absence.', $prefix.'.'.$mark);
            $this->valid($cents === null || ($max !== null && $cents <= $max), 'Marks exceed this component maximum.', $prefix.'.'.$mark);
            $out[$mark] = MarksDecimal::format($cents);
            $out[$flag] = $absent;
        }

        return $out;
    }

    public function save(int $actorId, int $version, array $data): void
    {
        $this->valid(count(array_unique(array_column($data['rows'], 'participant_subject_id'))) === count($data['rows']), 'Duplicate student marks rows are not allowed.');
        $this->withScope($actorId, $version, $data, function ($actor, $assignment, $exam, $class, $subject, $cohort, $config, $roster, $batch, $entries) use ($data): void {
            $changes = [];
            foreach ($data['rows'] as $index => $row) {
                $id = (int) $row['participant_subject_id'];
                abort_unless($roster->contains('id', $id), 403, 'Student is outside the applicable frozen scope.');
                $entry = $entries->get($id);
                abort_unless(($entry?->revision ?? 0) === (int) $row['expected_revision'], 409, 'Student marks changed. Refresh.');
                $values = $this->values($row, $entry, $config, 'rows.'.$index);
                $before = $entry?->only(['theory_mark', 'practical_mark', 'theory_absent', 'practical_absent']) ?? ['theory_mark' => null, 'theory_absent' => false, 'practical_mark' => null, 'practical_absent' => false];
                if ($before != $values) {
                    $changes[$id] = [$entry, $values];
                }
            }
            if (! $changes && (! $batch || $batch->status === 'Draft')) {
                return;
            }
            $batch ??= MarksBatch::forceCreate(['exam_subject_id' => $subject->id, 'exam_class_id' => $class->id, 'class_offering_id' => $class->class_offering_id, 'cohort_id' => $cohort->id, 'status' => 'Pending', 'draft_revision' => 1, 'last_submission_no' => 0]);
            foreach ($changes as $id => [$entry,$values]) {
                if ($entry) {
                    $entry->forceFill($values + ['last_modified_by' => $actor->id, 'revision' => $entry->revision + 1])->save();
                } else {
                    MarksEntry::forceCreate($values + ['batch_id' => $batch->id, 'participant_subject_id' => $id, 'exam_subject_id' => $subject->id, 'cohort_id' => $cohort->id, 'created_by' => $actor->id, 'created_assignment_id' => $assignment?->id, 'last_modified_by' => $actor->id, 'revision' => 1]);
                }
            }
            $batch->forceFill(['status' => 'Draft', 'draft_revision' => $batch->draft_revision + 1])->save();
            $class->source_revision++;
            $class->save();
            app(ExaminationMutation::class)->audit($actor, 'marks.draft_saved', 'MarksBatch', $batch->id, ['draft_revision' => $batch->draft_revision, 'changed_rows' => array_keys($changes)]);
        });
    }

    public function valid(bool $valid, string $message, string $field = 'marks'): void
    {
        if (! $valid) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
