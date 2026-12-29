<?php

namespace App\Services\Examinations;

use App\Models\AuditEvent;
use App\Models\Enrollment;
use App\Models\EnrollmentSubjectChoice;
use App\Models\ExamClass;
use App\Models\ExamParticipant;
use App\Models\ParticipantSubject;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExaminationRoster
{
    public function __construct(private ExaminationMutation $mutation) {}

    private function valid(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['roster' => $message]);
        }
    }

    public function candidates(ExamClass $class, bool $locking = false): Collection
    {
        $date = $class->examination->starts_on->toDateString();
        $query = Enrollment::where('session_id', $class->session_id)->where('starts_on', '<=', $date)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $date))
            ->whereNotIn('status', ['Pending', 'Cancelled'])->orderBy('student_id')->orderBy('id');
        if ($locking) {
            $query->lockForUpdate();
        }
        $all = $query->get();
        $rows = $all->where('class_offering_id', $class->class_offering_id);
        foreach ($rows as $entry) {
            $this->valid($all->where('student_id', $entry->student_id)->count() === 1, 'Ambiguous enrollment history at examination start.');
            if ($entry->status === 'Active') {
                $this->valid($entry->confirmed_at !== null && $entry->confirmed_at <= CarbonImmutable::parse($date, 'Asia/Kathmandu')->endOfDay()->utc(), 'Enrollment activation must be verifiable by the examination reference date.');
            }
            if ($entry->status !== 'Active') {
                $proof = AuditEvent::where('entity_type', 'Enrollment')->where('entity_id', $entry->id)->whereIn('action', ['student.enrolled', 'student.enrollment_activated'])->where('after_data->status', 'Active')->where('occurred_at', '<=', CarbonImmutable::parse($date, 'Asia/Kathmandu')->endOfDay()->utc())->exists();
                $this->valid($proof, 'Historical eligibility lacks verifiable prior activation.');
            }
            $this->valid($entry->cohort()->where('class_offering_id', $class->class_offering_id)->exists(), 'Invalid historical cohort alignment.');
        }

        return $rows;
    }

    public function applicable(ExamClass $class, Enrollment $entry, ?ExamParticipant $participant = null, bool $confirmingZero = false): array
    {
        $subjects = $class->examSubjects()->orderBy('id')->get();
        $this->valid($subjects->isNotEmpty(), 'Configure examination subjects first.');
        $at = CarbonImmutable::parse($class->examination->starts_on->toDateString(), 'Asia/Kathmandu')->utc();
        $choices = EnrollmentSubjectChoice::where('enrollment_id', $entry->id)->where('selected_at', '<=', $at)
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $at))->orderBy('id')->lockForUpdate()->get();
        $this->valid($choices->groupBy('subject_offering_id')->every(fn ($rows) => $rows->count() === 1), 'Ambiguous optional choices.');
        foreach ($choices as $choice) {
            $configured = $subjects->firstWhere('subject_offering_id', $choice->subject_offering_id);
            $this->valid($choice->class_offering_id === $entry->class_offering_id && $configured && $configured->requirement_kind === 'Optional' && User::whereKey($choice->selected_by)->where('role', 'Admin')->exists(), 'Unapproved or out-of-scope optional choice.');
        }
        if ($subjects->contains('requirement_kind', 'Optional') && $choices->isEmpty()) {
            $this->valid($confirmingZero || ($participant && $participant->optional_zero_confirmed_by !== null && $participant->optional_zero_confirmed_at !== null), 'Explicit Admin zero optional-choice confirmation is required.');
        }
        $out = [];
        foreach ($subjects as $subject) {
            $choice = $choices->firstWhere('subject_offering_id', $subject->subject_offering_id);
            if ($subject->requirement_kind === 'Compulsory' || $choice) {
                $out[$subject->id] = $choice?->id;
            }
        }

        return $out;
    }

    public function apply(int $actorId, int $version, int $examId, int $classId, array $data): void
    {
        $this->mutation->run($actorId, $version, $examId, (int) $data['expected_revision'], function ($exam, $actor) use ($classId, $data): void {
            abort_unless($exam->status === 'Draft', 409, 'Roster changes require Draft.');
            $class = $exam->examClasses()->whereKey($classId)->lockForUpdate()->firstOrFail();
            abort_unless($class->roster_confirmed_at === null && $class->roster_revision === (int) $data['roster_revision'], 409, 'Roster is finalized or stale.');
            abort_if(DB::table('marks_batches')->where('exam_class_id', $class->id)->lockForUpdate()->exists() || DB::table('result_runs')->where('exam_class_id', $class->id)->lockForUpdate()->exists(), 409, 'Historical marks/results prevent roster changes.');
            $rows = $this->candidates($class, true);
            $participants = $class->participants()->orderBy('id')->lockForUpdate()->get();
            if ($data['action'] === 'prepare') {
                app(ExaminationScheduling::class)->configurationComplete($exam);
                foreach ($rows as $entry) {
                    $existing = ExamParticipant::where('exam_id', $exam->id)->where('student_id', $entry->student_id)->lockForUpdate()->first();
                    $this->valid(! $existing || ($existing->exam_class_id === $class->id && $existing->enrollment_id === $entry->id), 'Existing participation cannot be retargeted after enrollment changes.');
                    if (! $existing) {
                        ExamParticipant::forceCreate($this->snapshot($entry, $class) + ['exam_id' => $exam->id, 'exam_class_id' => $class->id, 'class_offering_id' => $class->class_offering_id, 'student_id' => $entry->student_id, 'enrollment_id' => $entry->id, 'cohort_id' => $entry->cohort_id, 'roster_status' => 'Included', 'reason' => $data['reason'], 'recorded_by' => $actor->id, 'roster_revision' => $class->roster_revision + 1]);
                    }
                }
            } elseif ($data['action'] === 'confirm_zero') {
                $participant = $participants->firstWhere('id', (int) $data['participant_id']);
                abort_unless($participant && $participant->roster_status === 'Included', 404);
                $entry = $rows->firstWhere('id', $participant->enrollment_id);
                $this->valid($entry && $entry->student_id === $participant->student_id && $entry->cohort_id === $participant->cohort_id, 'Eligibility changed.');
                $this->valid($class->examSubjects()->where('requirement_kind', 'Optional')->exists(), 'No optional subjects configured.');
                $applicable = $this->applicable($class, $entry, $participant, true);
                $this->valid(count($applicable) === $class->examSubjects()->where('requirement_kind', 'Compulsory')->count(), 'Effective optional choices exist.');
                abort_if($participant->optional_zero_confirmed_at !== null, 409, 'Already confirmed.');
                $participant->forceFill(['optional_zero_confirmed_by' => $actor->id, 'optional_zero_confirmed_at' => now()])->save();
            } elseif (in_array($data['action'], ['exclude', 'restore'], true)) {
                $participant = $participants->firstWhere('id', (int) $data['participant_id']);
                abort_unless($participant, 404);
                $this->valid($rows->contains('id', $participant->enrollment_id), 'Admin cannot override enrollment eligibility.');
                $participant->forceFill(['optional_zero_confirmed_by' => null, 'optional_zero_confirmed_at' => null, 'roster_status' => $data['action'] === 'exclude' ? 'Excluded' : 'Included', 'reason' => $data['reason'], 'recorded_by' => $actor->id, 'roster_revision' => $class->roster_revision + 1])->save();
            } else {
                $this->valid($participants->isNotEmpty(), 'Prepare a roster before finalization.');
                $this->valid($rows->count() === $participants->count() && $rows->pluck('id')->sort()->values()->all() === $participants->pluck('enrollment_id')->sort()->values()->all(), 'Roster eligibility changed; reconcile before finalization.');
                app(ExaminationScheduling::class)->finalizationReady($class);
                foreach ($participants as $participant) {
                    $entry = $rows->firstWhere('id', $participant->enrollment_id);
                    $this->valid($entry && $entry->student_id === $participant->student_id && $entry->cohort_id === $participant->cohort_id, 'Historical roster scope mismatch.');
                    if ($participant->roster_status === 'Included') {
                        $applicable = $this->applicable($class, $entry, $participant);
                        $this->valid(! $participant->participantSubjects()->exists(), 'Unexpected pre-finalization applicability history.');
                        foreach ($applicable as $subject => $choice) {
                            ParticipantSubject::forceCreate(['participant_id' => $participant->id, 'exam_class_id' => $class->id, 'class_offering_id' => $class->class_offering_id, 'cohort_id' => $participant->cohort_id, 'exam_subject_id' => $subject, 'choice_id' => $choice, 'is_applicable' => true]);
                        }
                    }
                    $participant->forceFill($this->snapshot($entry, $class) + ['roster_revision' => $class->roster_revision + 1])->save();
                }
                $class->roster_confirmed_by = $actor->id;
                $class->roster_confirmed_at = now();
            }
            $class->roster_revision++;
            $class->source_revision++;
            $class->save();
            $exam->configuration_locked_at ??= now();
            $this->mutation->audit($actor, 'exam.roster_'.$data['action'], 'ExamClass', $class->id, ['roster_revision' => $class->roster_revision, 'reason' => $data['reason'], 'participant_id' => $data['participant_id'] ?? null]);
        });
    }

    private function snapshot(Enrollment $entry, ExamClass $class): array
    {
        $student = $entry->student;

        return ['identity_snapshot' => ['student_code' => $student->student_code, 'full_name' => $student->full_name, 'dob' => $student->dob->toDateString(), 'class' => $class->classOffering->schoolClass->name, 'section' => $entry->cohort->section?->name, 'session' => $class->session->label], 'roll_snapshot' => $entry->rollAllocation?->roll_number];
    }
}
