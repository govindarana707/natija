<?php

namespace App\Services\Results;

use App\Models\ExamClass;
use App\Models\Mark;
use App\Services\Examinations\ProvisionInitialGradingPolicy;
use App\Services\Marks\MarksEntryService;
use App\Support\MarksDecimal;
use Illuminate\Validation\ValidationException;

class VerifiedClassSource
{
    public function __construct(private MarksEntryService $marks) {}

    private function valid(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['readiness' => $message]);
        }
    }

    public function load(ExamClass $class): array
    {
        ExactArithmetic::available();
        $this->valid($class->roster_confirmed_at !== null && $class->examination->configuration_locked_at !== null, 'Roster and examination configuration must be locked.');
        $class->load(['gradingPolicy.bands', 'schoolClass', 'session']);
        $policy = $class->gradingPolicy;
        $this->valid(app(ProvisionInitialGradingPolicy::class)->validInitial($policy), 'Supported approved grading policy/bands required.');
        $policyData = $policy->only(['id', 'name', 'version', 'rounding_mode', 'display_places', 'policy_contract']);
        $policyData['bands'] = $policy->bands->sortBy('lower_percent')->values()->map(fn ($b) => $b->only(['id', 'lower_percent', 'upper_percent', 'upper_inclusive', 'grade_code', 'grade_point', 'is_ng']))->all();
        $subjects = $class->examSubjects()->with('subject:id,code,name,is_active')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $this->valid($subjects->isNotEmpty(), 'Missing subject configuration.');
        $configs = [];
        $subjectMeta = [];
        foreach ($subjects as $subject) {
            $configs[$subject->id] = MarksDecimal::configuration($subject);
            $this->valid(MarksDecimal::cents($subject->credit_hours) > 0, 'Positive subject credit required.');
            $subjectMeta[] = $subject->only(['id', 'subject_id', 'code_snapshot', 'name_snapshot', 'requirement_kind', 'credit_hours', 'theory_max', 'theory_pass', 'practical_max', 'practical_pass', 'revision']);
        }
        $all = $class->participants()->with(['student:id,identity_revision'])->orderBy('student_id')->orderBy('id')->lockForUpdate()->get();
        $participants = $all->where('roster_status', 'Included')->keyBy('id');
        $this->valid($participants->isNotEmpty(), 'No Included participants to process.');
        $marks = Mark::where('exam_class_id', $class->id)->orderBy('id')->lockForUpdate()->get();
        $byParticipant = $marks->groupBy('participant_id');
        $sourceMeta = [];
        $students = [];
        $participantMeta = [];
        foreach ($participants as $participant) {
            $this->valid($participant->symbol !== null && $class->examination->symbol_year_locked_at !== null, 'Current symbols and locked BS year required.');
            $mine = $byParticipant->get($participant->id, collect());
            $this->valid($mine->isNotEmpty(), 'Participant has no applicable subjects.');
            foreach ($subjects->where('requirement_kind', 'Compulsory') as $subject) {
                $this->valid($mine->where('exam_subject_id', $subject->id)->count() === 1, 'Compulsory subject coverage is incomplete.');
            }
            $students[$participant->id] = ['participant' => $participant, 'subjects' => []];
            foreach ($mine as $mark) {
                $subject = $subjects->get($mark->exam_subject_id);
                $this->valid($subject !== null && $mark->section_label === $participant->section_label && $mark->class_id === $class->class_id, 'Out-of-scope participant applicability.');
                $this->valid($subject->requirement_kind === 'Compulsory', 'Only compulsory subjects are supported.');
                $this->valid($mark->status === 'Verified' && $mark->correction_authorized_by === null && $mark->reviewed_by && $mark->reviewed_at && trim($mark->review_reason ?? '') !== '' && $mark->submitted_by && $mark->submitted_at && $mark->author_id && $mark->last_editor_id, 'Every included participant needs explicit current verification for each subject.');
                $config = $configs[$subject->id];
                $values = $this->marks->values($mark->only(['theory_mark', 'practical_mark', 'theory_absent', 'practical_absent']), null, $config);
                foreach (['theory', 'practical'] as $part) {
                    $this->valid($config[$part]['max'] === null || $values[$part.'_mark'] !== null || $values[$part.'_absent'], 'Verified required component remains missing.');
                }
                $configuration = $subject->only(['code_snapshot', 'name_snapshot', 'requirement_kind', 'credit_hours', 'theory_max', 'theory_pass', 'practical_max', 'practical_pass']);
                $students[$mark->participant_id]['subjects'][$mark->id] = ['subject_id' => $subject->subject_id, 'exam_subject_id' => $subject->id, 'mark_id' => $mark->id, 'mark_revision' => $mark->revision, 'configuration' => $configuration, 'marks' => $values];
                $sourceMeta[] = $mark->only(['id', 'revision', 'participant_id', 'exam_subject_id', 'author_id', 'original_assignment_id', 'last_editor_id', 'submitted_by', 'reviewed_by', 'review_reason', 'audit_id']) + ['submitted_at' => $mark->submitted_at->format('Y-m-d H:i:s.u'), 'reviewed_at' => $mark->reviewed_at->format('Y-m-d H:i:s.u'), 'values' => $values];
            }
            $participantMeta[] = ['id' => $participant->id, 'student_id' => $participant->student_id, 'identity_revision' => $participant->student->identity_revision, 'enrollment_id' => $participant->enrollment_id, 'section_label' => $participant->section_label, 'roster_revision' => $participant->roster_revision, 'identity' => $participant->identity_snapshot, 'roll' => $participant->roll_snapshot, 'symbol' => $participant->symbol];
        }
        $this->valid(count($sourceMeta) === $participants->count() * $subjects->count() && $marks->count() === count($sourceMeta), 'The verified class source must exactly match the Included roster.');
        $manifest = ['calculation_version' => ResultCalculator::VERSION, 'exam_id' => $class->exam_id, 'bs_year' => $class->examination->symbol_bs_year, 'class' => ['id' => $class->id, 'source_revision' => $class->source_revision, 'configuration_revision' => $class->configuration_revision, 'roster_revision' => $class->roster_revision], 'participants' => $participantMeta, 'subjects' => $subjectMeta, 'verified_sources' => $sourceMeta, 'policy' => $policyData];

        return ['students' => $students, 'policy' => $policyData, 'manifest' => $manifest];
    }
}
