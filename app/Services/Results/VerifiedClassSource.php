<?php

namespace App\Services\Results;

use App\Models\EnrollmentSubjectChoice;
use App\Models\ExamClass;
use App\Models\MarksBatch;
use App\Models\ParticipantSubject;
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
        $class->load(['gradingPolicy.bands', 'classOffering.schoolClass', 'session']);
        $policy = $class->gradingPolicy;
        $this->valid(app(ProvisionInitialGradingPolicy::class)->validInitial($policy), 'Supported approved grading policy/bands required.');
        $policyData = $policy->only(['id', 'name', 'version', 'rounding_mode', 'display_places', 'policy_contract']);
        $policyData['bands'] = $policy->bands->sortBy('lower_percent')->values()->map(fn ($b) => $b->only(['id', 'lower_percent', 'upper_percent', 'upper_inclusive', 'grade_code', 'grade_point', 'is_ng']))->all();
        $subjects = $class->examSubjects()->with('subjectOffering:id,subject_id')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $this->valid($subjects->isNotEmpty(), 'Missing subject configuration.');
        $configs = [];
        $subjectMeta = [];
        foreach ($subjects as $subject) {
            $configs[$subject->id] = MarksDecimal::configuration($subject);
            $this->valid(MarksDecimal::cents($subject->credit_hours) > 0, 'Positive subject credit required.');
            $subjectMeta[] = $subject->only(['id', 'subject_offering_id', 'code_snapshot', 'name_snapshot', 'requirement_kind', 'credit_hours', 'theory_max', 'theory_pass', 'practical_max', 'practical_pass', 'revision']);
        }
        $all = $class->participants()->with(['currentSymbol', 'student:id,identity_revision'])->orderBy('student_id')->orderBy('id')->lockForUpdate()->get();
        $participants = $all->where('roster_status', 'Included')->keyBy('id');
        $this->valid($participants->isNotEmpty(), 'No Included participants to process.');
        $psRows = ParticipantSubject::where('exam_class_id', $class->id)->whereIn('participant_id', $participants->keys())->where('is_applicable', true)->orderBy('id')->lockForUpdate()->get();
        $psById = $psRows->keyBy('id');
        $byParticipant = $psRows->groupBy('participant_id');
        $choices = EnrollmentSubjectChoice::whereIn('id', $psRows->pluck('choice_id')->filter())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $required = [];
        $students = [];
        $participantMeta = [];
        foreach ($participants as $participant) {
            $this->valid($participant->currentSymbol !== null && $class->examination->symbol_year_locked_at !== null, 'Current symbols and locked BS year required.');
            $mine = $byParticipant->get($participant->id, collect());
            $this->valid($mine->isNotEmpty(), 'Participant has no applicable subjects.');
            foreach ($subjects->where('requirement_kind', 'Compulsory') as $subject) {
                $this->valid($mine->where('exam_subject_id', $subject->id)->count() === 1, 'Compulsory subject coverage is incomplete.');
            }
            $students[$participant->id] = ['participant' => $participant, 'subjects' => []];
            foreach ($mine as $ps) {
                $subject = $subjects->get($ps->exam_subject_id);
                $this->valid($subject !== null && $ps->cohort_id === $participant->cohort_id && $ps->class_offering_id === $class->class_offering_id, 'Out-of-scope participant applicability.');
                if ($subject->requirement_kind === 'Optional') {
                    $choice = $choices->get($ps->choice_id);
                    $this->valid($choice !== null && $choice->enrollment_id === $participant->enrollment_id && $choice->class_offering_id === $class->class_offering_id && $choice->subject_offering_id === $subject->subject_offering_id, 'Optional choice evidence is out of scope.');
                } else {
                    $this->valid($ps->choice_id === null, 'Unexpected optional choice on compulsory subject.');
                }
                $required[$subject->id.':'.$ps->cohort_id][] = $ps->id;
            }
            $participantMeta[] = ['id' => $participant->id, 'student_id' => $participant->student_id, 'identity_revision' => $participant->student->identity_revision, 'enrollment_id' => $participant->enrollment_id, 'cohort_id' => $participant->cohort_id, 'roster_revision' => $participant->roster_revision, 'identity' => $participant->identity_snapshot, 'roll' => $participant->roll_snapshot, 'symbol_id' => $participant->currentSymbol->id, 'symbol' => $participant->currentSymbol->symbol];
        }
        $batches = MarksBatch::where('exam_class_id', $class->id)->orderBy('id')->lockForUpdate()->get();
        $batches->load(['entries' => fn ($q) => $q->orderBy('id')->lockForUpdate(), 'currentSubmission' => fn ($q) => $q->lockForUpdate()->with(['marks' => fn ($m) => $m->orderBy('id')->lockForUpdate()])]);
        $covered = [];
        $sourceMeta = [];
        foreach ($batches as $batch) {
            $key = $batch->exam_subject_id.':'.$batch->cohort_id;
            if (! isset($required[$key])) {
                $this->valid($batch->entries->isEmpty() && $batch->current_submission_id === null, 'Out-of-scope marks batch contains data.');

                continue;
            }
            $header = $batch->currentSubmission;
            $this->valid($batch->status === 'Verified' && $header !== null && $header->status === 'Verified' && $header->reviewed_by !== null && $header->reviewed_at !== null && trim($header->review_reason ?? '') !== '', 'Every required batch needs its current explicitly Verified submission.');
            $this->valid($batch->class_offering_id === $class->class_offering_id && $header->draft_revision === $batch->draft_revision && $header->submission_no === $batch->last_submission_no, 'Submission revisions or scope are stale.');
            $expected = $required[$key];
            sort($expected, SORT_NUMERIC);
            $actual = $header->marks->pluck('participant_subject_id')->sort()->values()->all();
            $entryIds = $batch->entries->pluck('participant_subject_id')->sort()->values()->all();
            $this->valid($actual === $expected && $entryIds === $expected, 'Verified snapshots must exactly cover the applicable scope.');
            $entries = $batch->entries->keyBy('participant_subject_id');
            $valuesMeta = [];
            foreach ($header->marks as $mark) {
                $ps = $psById->get($mark->participant_subject_id);
                $subject = $subjects->get($ps->exam_subject_id);
                $entry = $entries->get($ps->id);
                $config = $configs[$subject->id];
                $values = $this->marks->values($mark->only(['theory_mark', 'practical_mark', 'theory_absent', 'practical_absent']), null, $config);
                foreach (['theory', 'practical'] as $part) {
                    $this->valid($config[$part]['max'] === null || $values[$part.'_mark'] !== null || $values[$part.'_absent'], 'Verified required component remains missing.');
                }
                $this->valid($mark->marks_entry_id === $entry->id && $mark->author_id === $entry->created_by && $mark->last_editor_id === $entry->last_modified_by && $values == $this->marks->values([], $entry, $config), 'Current draft identity/authorship does not match the verified snapshot.');
                $this->valid(! isset($covered[$ps->id]), 'Duplicate verified subject coverage.');
                $covered[$ps->id] = true;
                $configuration = $subject->only(['code_snapshot', 'name_snapshot', 'requirement_kind', 'credit_hours', 'theory_max', 'theory_pass', 'practical_max', 'practical_pass']);
                $students[$ps->participant_id]['subjects'][$ps->id] = ['subject_id' => $subject->subjectOffering->subject_id, 'exam_subject_id' => $subject->id, 'participant_subject_id' => $ps->id, 'submitted_mark_id' => $mark->id, 'configuration' => $configuration, 'marks' => $values];
                $valuesMeta[] = ['id' => $mark->id, 'participant_subject_id' => $ps->id, 'entry_id' => $entry->id, 'entry_revision' => $entry->revision, 'author_id' => $mark->author_id, 'last_editor_id' => $mark->last_editor_id, 'values' => $values];
            }
            $sourceMeta[] = ['batch_id' => $batch->id, 'draft_revision' => $batch->draft_revision, 'submission_id' => $header->id, 'submission_no' => $header->submission_no, 'reviewed_by' => $header->reviewed_by, 'reviewed_at' => $header->reviewed_at->format('Y-m-d H:i:s.u'), 'review_reason' => $header->review_reason, 'marks' => $valuesMeta];
            unset($required[$key]);
        }
        $this->valid($required === [] && count($covered) === $psRows->count(), 'Required Pending/Draft/Submitted/Returned or missing batches block processing.');
        $manifest = ['calculation_version' => ResultCalculator::VERSION, 'exam_id' => $class->exam_id, 'bs_year' => $class->examination->symbol_bs_year, 'class' => ['id' => $class->id, 'source_revision' => $class->source_revision, 'configuration_revision' => $class->configuration_revision, 'roster_revision' => $class->roster_revision], 'participants' => $participantMeta, 'subjects' => $subjectMeta, 'verified_sources' => $sourceMeta, 'policy' => $policyData];

        return ['students' => $students, 'policy' => $policyData, 'manifest' => $manifest];
    }
}
