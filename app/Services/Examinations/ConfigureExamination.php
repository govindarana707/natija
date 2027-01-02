<?php

namespace App\Services\Examinations;

use App\Models\AcademicSession;
use App\Models\AuditEvent;
use App\Models\ExamClass;
use App\Models\Examination;
use App\Models\ExamSubject;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Subject;
use App\Models\User;
use App\Services\Results\GradingRegistry;
use App\Support\MarksDecimal;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ConfigureExamination
{
    public function resultSystem(int $actorId, int $version, int $examId, int $revision, string $system): void
    {
        app(ExaminationMutation::class)->run($actorId, $version, $examId, $revision, function (Examination $exam, User $actor) use ($system) {
            Gate::forUser($actor)->authorize('create', Examination::class);
            $this->valid(in_array($system, Examination::RESULT_SYSTEMS, true), 'result_system', 'Choose GPA or Percentage.');
            abort_unless($exam->canSelectResultSystem(), 409, 'Result system is locked after marks entry begins.');
            if ($exam->result_system === $system) {
                return false;
            }
            $before = $exam->only('result_system');
            $exam->result_system = $system;
            $this->audit($actor, 'exam.result_system_changed', 'Examination', $exam->id, $before, $exam->only('result_system'));
        });
    }

    public function available(Examination $exam, bool $locking = false): bool
    {
        if ($exam->status !== 'Draft' || $exam->configuration_locked_at !== null) {
            return false;
        }
        $classes = $exam->examClasses()->orderBy('id');
        if ($locking) {
            $classes->lockForUpdate();
        }
        $rows = $classes->get(['id', 'roster_confirmed_at']);
        if ($rows->contains(fn ($row) => $row->roster_confirmed_at !== null)) {
            return false;
        }
        $ids = $rows->pluck('id')->all();
        // Locking reads bypass an earlier repeatable-read snapshot after waiting for the exam lock.
        $exists = function ($query) use ($locking): bool {
            if ($locking) {
                $query->lockForUpdate();
            }

            return $query->exists();
        };
        if ($exists(DB::table('exam_participants')->whereIn('exam_class_id', $ids))) {
            return false;
        }
        if ($exists(DB::table('marks')->whereIn('exam_class_id', $ids))) {
            return false;
        }
        if ($exists(DB::table('exam_classes')->whereIn('id', $ids)->where('result_state', '<>', 'Pending'))) {
            return false;
        }

        return ! $exists(DB::table('exam_classes')->whereIn('id', $ids)->whereNotNull('published_at'));
    }

    public function addClass(int $actorId, int $version, int $examId, array $data): void
    {
        $this->change($actorId, $version, $examId, $data, function ($exam, $actor) use ($data) {
            $offering = SchoolClass::find($data['class_id']);
            $this->valid($offering && $offering->session_id === $exam->session_id && $offering->status === 'Active', 'class_id', 'Select an active class in this examination session.');
            $class = ExamClass::forceCreate(['exam_id' => $exam->id, 'session_id' => $exam->session_id, 'class_id' => $offering->id, 'grading_version' => GradingRegistry::VERSION]);
            $this->audit($actor, 'exam.class_added', 'ExamClass', $class->id, null, $class->only(['exam_id', 'class_id', 'grading_version']));
        }, ['class_id' => $data['class_id']]);
    }

    // Pure shared validation; this method never writes or authorizes a mutation.
    public function newSubjectAttributes(ExamClass $class, Subject $source, array $data): array
    {
        $this->valid($source->is_active, 'subject_id', 'Use an active subject in the exact class offering.');
        $values = [];
        foreach (['theory' => 'Theory', 'practical' => 'Practical'] as $key => $mode) {
            $applies = in_array($data['mode'], [$mode, 'Both'], true);
            $values[$key.'_max'] = $applies ? $data[$key.'_max'] : null;
            $values[$key.'_pass'] = $applies ? $data[$key.'_pass'] : null;
        }
        $fields = $values + ['exam_class_id' => $class->id, 'class_id' => $class->class_id, 'subject_id' => $source->id, 'code_snapshot' => $source->code, 'name_snapshot' => $source->name, 'requirement_kind' => 'Compulsory', 'credit_hours' => $data['credit_hours'], 'revision' => 1];
        MarksDecimal::configuration((new ExamSubject)->forceFill($fields));

        return $fields;
    }

    public function subject(int $actorId, int $version, int $examId, int $classId, ?int $subjectId, array $data): void
    {
        $this->change($actorId, $version, $examId, $data, function ($exam, $actor) use ($classId, $subjectId, $data) {
            $class = ExamClass::where('exam_id', $exam->id)->whereKey($classId)->lockForUpdate()->firstOrFail();
            $offering = $class->schoolClass;
            $this->valid($offering->status === 'Active', 'configuration', 'Class offering must remain Active.');
            $subject = $subjectId ? ExamSubject::where('exam_class_id', $class->id)->whereKey($subjectId)->lockForUpdate()->firstOrFail() : new ExamSubject;
            if ($subjectId) {
                abort_unless($subject->revision === (int) $data['subject_revision'], 409, 'Subject configuration changed; refresh.');
            }
            $source = Subject::whereKey($subjectId ? $subject->subject_id : $data['subject_id'])->first();
            $this->valid($source && $source->is_active, 'subject_id', 'Select an active subject offered in this class.');
            $master = $source;
            $this->valid($master && $master->is_active, 'subject_id', 'The subject master is inactive.');
            $before = $subjectId ? $subject->only(['theory_max', 'theory_pass', 'practical_max', 'practical_pass', 'revision']) : null;
            $values = [];
            foreach (['theory' => 'Theory', 'practical' => 'Practical'] as $key => $mode) {
                $applies = in_array($data['mode'], [$mode, 'Both'], true);
                $values[$key.'_max'] = $applies ? $data[$key.'_max'] : null;
                $values[$key.'_pass'] = $applies ? $data[$key.'_pass'] : null;
            }
            if (! $subjectId) {
                $subject->forceFill($this->newSubjectAttributes($class, $source, $data));
            } else {
                $subject->revision++;
            }
            $subject->fill($values)->save();
            $class->configuration_revision++;
            $class->source_revision++;
            $class->save();
            $this->audit($actor, $subjectId ? 'exam.subject_updated' : 'exam.subject_added', 'ExamSubject', $subject->id, $before, $subject->only(['exam_class_id', 'subject_id', 'theory_max', 'theory_pass', 'practical_max', 'practical_pass', 'revision']));
        }, ['exam_class_id' => $classId, 'exam_subject_id' => $subjectId, 'subject_id' => $data['subject_id'] ?? null]);
    }

    private function change(int $actorId, int $version, int $examId, array $data, callable $operation, array $scope): void
    {
        try {
            DB::transaction(function () use ($actorId, $version, $examId, $data, $operation, $scope) {
                abort_unless(SchoolProfile::whereKey(1)->lockForUpdate()->first(), 409);
                $actor = User::whereKey($actorId)->lockForUpdate()->first();
                abort_unless($actor && $actor->auth_version === $version, 403);
                Gate::forUser($actor)->authorize('create', Examination::class);
                $sessionId = Examination::whereKey($examId)->value('session_id');
                abort_unless($sessionId, 404);
                $session = AcademicSession::whereKey($sessionId)->lockForUpdate()->first();
                $this->valid(in_array($session->status, ['Planned', 'Active'], true), 'configuration', 'Historical sessions are read-only.');
                // Pre-read IDs only plan locks; callback revalidates the locked parent/child scope.
                if (isset($scope['exam_class_id'])) {
                    $plannedClass = ExamClass::where('exam_id', $examId)->whereKey($scope['exam_class_id'])->firstOrFail();
                    $offeringId = $plannedClass->class_id;
                    $sourceId = $scope['exam_subject_id'] ? ExamSubject::where('exam_class_id', $plannedClass->id)->whereKey($scope['exam_subject_id'])->firstOrFail()->subject_id : $scope['subject_id'];
                } else {
                    $offeringId = $scope['class_id'];
                    $sourceId = null;
                }
                $lockedOffering = SchoolClass::whereKey($offeringId)->lockForUpdate()->first();
                if ($sourceId) {
                    Subject::whereKey($sourceId)->lockForUpdate()->first();
                }
                if (isset($scope['class_id'])) {
                }
                $exam = Examination::whereKey($examId)->lockForUpdate()->firstOrFail();
                abort_unless($exam->session_id === $session->id, 409, 'Examination scope changed; retry.');
                $lockedClasses = $exam->examClasses()->orderBy('id')->lockForUpdate()->get(['id', 'class_id']);
                if (isset($plannedClass)) {
                    $lockedClass = $lockedClasses->firstWhere('id', $plannedClass->id);
                    abort_unless($lockedClass && $lockedClass->class_id === $lockedOffering?->id, 409, 'Class scope changed; retry.');
                    if ($scope['exam_subject_id']) {
                        $lockedSubject = ExamSubject::where('exam_class_id', $lockedClass->id)->whereKey($scope['exam_subject_id'])->lockForUpdate()->firstOrFail();
                        abort_unless($lockedSubject->subject_id === (int) $sourceId, 409, 'Subject scope changed; retry.');
                    }
                }
                Gate::forUser($actor)->authorize('configure', $exam);
                abort_unless($exam->revision === (int) $data['expected_revision'], 409, 'Examination changed; refresh.');
                abort_unless($this->available($exam, true), 409, 'Configuration is locked by marking, roster or result history.');
                $operation($exam, $actor);
                $exam->revision++;
                $exam->save();
            }, 3);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw ValidationException::withMessages(['configuration' => 'This class or subject is already configured.']);
            }
            throw $e;
        }
    }

    private function valid(bool $condition, string $field, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    private function audit(User $actor, string $action, string $type, int $id, ?array $before, array $after): void
    {
        AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => $action, 'entity_type' => $type, 'entity_id' => $id, 'correlation_id' => (string) Str::uuid(), 'before_data' => $before, 'after_data' => $after, 'occurred_at' => now()]);
    }
}
