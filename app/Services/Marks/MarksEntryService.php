<?php

namespace App\Services\Marks;

use App\Authorization\MarksAccess;
use App\Models\AcademicSession;
use App\Models\AuditEvent;
use App\Models\ExamClass;
use App\Models\Examination;
use App\Models\ExamSubject;
use App\Models\Mark;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Results\ExactArithmetic;
use App\Support\MarksDecimal;
use App\Support\SectionLabel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MarksEntryService
{
    public function withScope(int $actorId, int $version, array $data, callable $work): mixed
    {
        return DB::transaction(function () use ($actorId, $version, $data, $work) {
            abort_unless(SchoolProfile::whereKey(1)->lockForUpdate()->first(), 409);
            $actor = User::whereKey($actorId)->lockForUpdate()->first();
            abort_unless($actor && $actor->auth_version === $version, 403);
            if (in_array($data['action'] ?? '', ['verify', 'return', 'correct'], true)) {
                Gate::forUser($actor)->authorize('review', Mark::class);
            }
            $hint = MarksAccess::subjects($actor)->whereKey($data['exam_subject_id'])->first();
            abort_unless($hint, 403);
            $sectionLabel = SectionLabel::normalize($data['section_label']);
            abort_unless(MarksAccess::allowed($actor, $hint, $sectionLabel), 403);
            if ($actor->role === 'Teacher') {
                Teacher::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            }
            Student::whereIn('id', DB::table('exam_participants')->where('exam_class_id', $hint->exam_class_id)->where('section_label', $sectionLabel)->select('student_id'))->orderBy('id')->lockForUpdate()->get(['id']);
            $session = AcademicSession::whereKey($hint->examClass->session_id)->lockForUpdate()->firstOrFail();
            SchoolClass::whereKey($hint->class_id)->lockForUpdate()->firstOrFail();
            Subject::whereKey($hint->subject_id)->lockForUpdate()->firstOrFail();
            $assignment = null;
            if ($actor->role === 'Teacher') {
                $assignment = TeacherAssignment::currentFor($actor)->where('class_id', $hint->class_id)->where('section_label', $sectionLabel)->where('subject_id', $hint->subject_id)->lockForUpdate()->first();
                abort_unless($assignment, 403);
            }
            $exam = Examination::whereKey($hint->examClass->exam_id)->lockForUpdate()->firstOrFail();
            $class = ExamClass::whereKey($hint->exam_class_id)->lockForUpdate()->firstOrFail();
            $subject = ExamSubject::whereKey($hint->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('enter', [Mark::class, $subject, $sectionLabel]);
            abort_unless($exam->id === (int) $data['exam_id'] && $class->class_id === (int) $data['class_id'] && $class->session_id === $session->id && $class->class_id === $subject->class_id, 403);
            abort_unless($exam->revision === (int) $data['expected_exam_revision'] && $class->configuration_revision === (int) $data['configuration_revision'] && $class->roster_revision === (int) $data['roster_revision'], 409, 'Examination configuration/roster changed. Refresh.');
            abort_unless($class->source_revision === (int) $data['source_revision'], 409, 'Class marks changed. Refresh.');
            abort_unless(in_array($exam->status, ['Marks Entry', 'Processing'], true)
                && $exam->configuration_locked_at && $class->roster_confirmed_at
                && in_array($session->status, ['Planned', 'Active'], true), 409, 'This examination is closed for marks entry.');
            abort_if($class->published_at, 409, 'Publication permanently seals this class.');
            if ($exam->status === 'Marks Entry') {
                $end = SubjectExaminationTiming::endAt($exam, $subject);
                abort_unless($end && now('UTC')->greaterThanOrEqualTo($end), 409, 'Marks entry opens after the examination interval ends.');
            }
            $roster = Mark::where('exam_subject_id', $subject->id)->where('section_label', $sectionLabel)
                ->whereHas('participant', fn ($q) => $q->where('roster_status', 'Included'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $this->valid($roster->isNotEmpty(), 'No applicable marks in this scope.');
            Gate::forUser($actor)->authorize('enter', [Mark::class, $subject, $sectionLabel]);
            if ($actor->role === 'Teacher') {
                abort_unless(TeacherAssignment::currentFor($actor)->whereKey($assignment->id)->lockForUpdate()->exists(), 403);
            }

            return $work($actor, $assignment, $exam, $class, $subject, $sectionLabel, MarksDecimal::configuration($subject), $roster);
        }, 3);
    }

    public function values(array $row, ?Mark $entry, array $config, string $prefix = 'marks'): array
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
        $action = $data['action'] ?? 'save';
        $this->valid(in_array($action, ['save', 'submit', 'return', 'verify', 'correct'], true), 'Unknown marks operation.');
        $rows = $data['rows'] ?? [];
        $this->valid(is_array($rows) && count($rows) >= 1 && count($rows) <= 1000, 'Select between one and 1000 marks.');
        $this->valid($action === 'save' || in_array($data['confirmed'] ?? null, [true, 1, '1', 'yes', 'on', 'true'], true), 'Explicit confirmation required.');
        $reason = trim($data['reason'] ?? '');
        $this->valid(! in_array($action, ['return', 'verify', 'correct'], true) || ($reason !== '' && mb_strlen($reason) <= 1000), 'A review or correction reason is required.');
        $this->withScope($actorId, $version, $data, function ($actor, $assignment, $exam, $class, $subject, $sectionLabel, $config, $roster) use ($action, $rows, $reason) {
            $changes = [];
            $time = now();
            foreach ($rows as $index => $row) {
                $id = (int) $row['mark_id'];
                $mark = $roster->get($id);
                abort_unless($mark, 403, 'Student is outside the frozen scope.');
                $this->valid(! array_key_exists($id, $changes), 'Duplicate marks row.');
                abort_unless($mark->revision === (int) $row['expected_revision'], 409, 'Mark changed. Refresh.');
                abort_unless($exam->status === 'Marks Entry' || $action === 'correct' || $mark->correction_authorized_by, 409, 'Processing permits only explicitly authorized corrections.');
                $updates = $this->transition($mark, $actor, $assignment, $action, $row, $config, $reason, $time, $index);
                $changes[$id] = $updates;
            }
            $changes = array_filter($changes);
            if (! $changes) {
                return;
            }
            abort_if($class->hasOutput() && $action !== 'correct', 409, 'Only controlled correction can invalidate class output.');
            $correlation = (string) Str::uuid();
            foreach ($changes as $id => $updates) {
                $mark = $roster->get($id);
                $before = $mark->getAttributes() + ['source_revision' => $class->source_revision, 'exam_revision' => $exam->revision,
                    'configuration_revision' => $class->configuration_revision, 'roster_revision' => $class->roster_revision];
                $mark->forceFill($updates + ['revision' => $mark->revision + 1]);
                $actionName = match ($action) {
                    'save' => 'marks.draft_saved','submit' => 'marks.submitted','return' => 'marks.returned','verify' => 'marks.verified','correct' => 'marks.correction_authorized',
                };
                $receipt = $this->evidence($actor, $actionName, 'Mark', $mark->id, $correlation, $reason, $before, $mark->getAttributes() + ['source_revision' => $class->source_revision + 1]);
                if ($action === 'correct' && $class->hasOutput()) {
                    $this->invalidate($class, $actor, $receipt, $correlation, $reason);
                }
                $mark->audit_id = $receipt->id;
                $mark->save();
            }
            $class->source_revision++;
            $class->save();
        });
    }

    private function transition(Mark $mark, User $actor, ?TeacherAssignment $assignment, string $action, array $row, array $config, string $reason, $time, int $index): array
    {
        $allowed = match ($action) {
            'save' => ['Pending', 'Draft', 'Returned'],
            'submit' => ['Draft'],
            'verify','return' => ['Submitted'],
            'correct' => ['Verified'],
        };
        abort_unless(in_array($mark->status, $allowed, true), 409, 'Mark is locked or no longer eligible.');
        $clearReview = ['reviewed_by' => null, 'reviewed_at' => null, 'review_reason' => null];
        if ($action === 'save') {
            $values = $this->values($row, $mark, $config, 'rows.'.$index);
            if ($mark->only(array_keys($values)) == $values) {
                return [];
            }

            return $values + $clearReview + ['status' => 'Draft', 'submitted_by' => null, 'submitted_at' => null,
                'author_id' => $mark->author_id ?? $actor->id,
                'original_assignment_id' => $mark->author_id ? $mark->original_assignment_id : $assignment?->id,
                'last_editor_id' => $actor->id];
        }
        $this->valid(! array_diff(array_keys($row), ['mark_id', 'expected_revision']), 'Workflow actions cannot change scores.');
        if (in_array($action, ['submit', 'verify'], true)) {
            $values = $this->values([], $mark, $config);
            foreach (['theory', 'practical'] as $part) {
                $this->valid($config[$part]['max'] === null || $values[$part.'_mark'] !== null || $values[$part.'_absent'], 'Required components remain missing. Supply zero or explicit absence when appropriate.');
            }
        }
        if ($action === 'submit') {
            return ['status' => 'Submitted', 'submitted_by' => $actor->id, 'submitted_at' => $time];
        }
        $review = ['reviewed_by' => $actor->id, 'reviewed_at' => $time, 'review_reason' => $reason];

        return $review + match ($action) {
            'verify' => ['status' => 'Verified', 'correction_authorized_by' => null, 'correction_authorized_at' => null],
            'return' => ['status' => 'Returned'],
            'correct' => ['status' => 'Returned', 'correction_authorized_by' => $actor->id, 'correction_authorized_at' => $time],
        };
    }

    private function evidence(User $actor, string $action, string $type, int $id, string $correlation, string $reason, array $before, array $after): AuditEvent
    {
        return AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => $action, 'entity_type' => $type, 'entity_id' => $id,
            'correlation_id' => $correlation, 'reason' => $reason !== '' ? $reason : null, 'before_data' => $before, 'after_data' => $after, 'occurred_at' => now()]);
    }

    private function invalidate(ExamClass $class, User $actor, AuditEvent $receipt, string $correlation, string $reason): void
    {
        $before = $class->only(['result_generation', 'source_revision', 'result_state', 'verified_by', 'verified_source_revision', 'verified_at', 'processed_by', 'processed_at', 'processing_request_key']);
        $before['input_sha256'] = bin2hex($class->input_digest);
        $before['outputs_sha256'] = hash('sha256', ExactArithmetic::canonical($class->studentResults()->orderBy('participant_id')->lockForUpdate()->get()->map(fn ($row) => [$row->participant_id, bin2hex($row->document_digest)])->all()));
        $this->evidence($actor, 'results.invalidated', 'ExamClass', $class->id, $correlation, $reason, $before, ['result_state' => 'Pending', 'authorization_event_id' => $receipt->id]);
        $class->forceFill(['result_state' => 'Pending', 'revision' => $class->revision + 1, 'processed_by' => null, 'processed_at' => null, 'processed_source_revision' => null,
            'input_digest' => null, 'processing_request_key' => null, 'verified_at' => null, 'verified_source_revision' => null, 'verified_by' => null, 'correction_event_id' => $receipt->id])->save();
        $class->studentResults()->delete();
    }

    public function valid(bool $valid, string $message, string $field = 'marks'): void
    {
        if (! $valid) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
