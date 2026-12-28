<?php

namespace App\Services\Results;

use App\Models\ExamClass;
use App\Models\ResultRun;
use App\Models\SchoolProfile;
use App\Models\StudentResult;
use App\Models\SubjectResult;
use App\Services\Examinations\ExaminationMutation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ResultProcessingService
{
    public function __construct(private ExaminationMutation $mutation, private VerifiedClassSource $source, private ResultCalculator $calculator, private MeritRanking $merit) {}

    private function valid(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['results' => $message]);
        }
    }

    private function revisions($class, array $data): void
    {
        abort_unless($class->source_revision === (int) $data['source_revision'] && $class->configuration_revision === (int) $data['configuration_revision'] && $class->roster_revision === (int) $data['roster_revision'], 409, 'Class source/configuration/roster changed.');
    }

    public function process(int $actorId, int $version, int $examId, int $classId, array $data): ResultRun
    {
        $result = null;
        // Null parent revision is limited to this idempotent operation; new work checks it below.
        $this->mutation->run($actorId, $version, $examId, null, function ($exam, $actor) use ($classId, $data, &$result) {
            Gate::forUser($actor)->authorize('process', ResultRun::class);
            abort_unless($exam->status === 'Processing', 409, 'Explicitly open Processing after full examination readiness.');
            $class = $exam->examClasses()->whereKey($classId)->lockForUpdate()->firstOrFail();
            $this->revisions($class, $data);
            abort_if($class->publications()->lockForUpdate()->exists(), 409, 'Publication history requires deferred replacement/invalidation services.');
            $source = $this->source->load($class);
            $manifest = ExactArithmetic::canonical($source['manifest']);
            $key = strtolower($data['request_key']);
            $byKey = ResultRun::where('request_key', $key)->lockForUpdate()->first();
            if ($byKey) {
                abort_unless($byKey->exam_class_id === $class->id && $byKey->source_revision === $class->source_revision && $byKey->grading_policy_id === $class->grading_policy_id && $byKey->calculation_version === ResultCalculator::VERSION, 409, 'Request key belongs to another source identity.');
            }
            $existing = $byKey ?? ResultRun::where('exam_class_id', $class->id)->where('source_revision', $class->source_revision)->where('grading_policy_id', $class->grading_policy_id)->where('calculation_version', ResultCalculator::VERSION)->lockForUpdate()->first();
            if ($existing) {
                abort_unless(ExactArithmetic::canonical($existing->input_manifest) === $manifest, 409, 'Stored and current source manifests differ.');
                if ($existing->status === 'Complete') {
                    $result = $existing;

                    return false;
                }
                abort_unless($existing->status === 'Failed' && $existing->request_key === $key && ! $existing->studentResults()->exists() && $existing->verified_at === null, 409, 'Unsealed legacy staging requires controlled reconciliation.');
            }
            abort_unless($exam->revision === (int) $data['expected_exam_revision'], 409, 'Examination changed. Refresh before new processing.');
            $prepared = [];
            foreach ($source['students'] as $id => $student) {
                $calculated = $this->calculator->calculate($student['subjects'], $source['policy']['bands']);
                $this->valid(in_array($calculated['result_status'], ['Pass', 'NG'], true), 'Incomplete/invalid results cannot seal a class run.');
                $this->valid(strlen($calculated['exact']['obtained']) <= 14 && strlen($calculated['exact']['maximum']) <= 14 && strlen($calculated['exact']['credits']) <= 14 && ($calculated['exact']['weighted'] === null || strlen($calculated['exact']['weighted']) <= 20), 'Calculated values exceed approved fixed-precision storage.');
                $prepared[$id] = $calculated + ['student_code' => $student['participant']->identity_snapshot['student_code'], 'comparability_snapshot' => $this->calculator->descriptor($student['subjects'], $source['policy'])];
            }
            $prepared = $this->merit->rank($prepared);
            if ($existing) {
                $run = $existing;
                $run->forceFill(['status' => 'Running', 'failure_code' => null, 'processed_at' => null, 'rank_ready' => false])->save();
            } else {
                $next = $class->last_run_number + 1;
                abort_if(ResultRun::where('exam_class_id', $class->id)->where('run_no', '>=', $next)->exists(), 409, 'Run counter requires approved reconciliation.');
                $run = ResultRun::forceCreate(['exam_class_id' => $class->id, 'run_no' => $next, 'source_revision' => $class->source_revision, 'configuration_revision' => $class->configuration_revision, 'roster_revision' => $class->roster_revision, 'grading_policy_id' => $class->grading_policy_id, 'calculation_version' => ResultCalculator::VERSION, 'request_key' => $key, 'status' => 'Running', 'school_snapshot' => SchoolProfile::findOrFail(1)->only(['name', 'address', 'phone', 'email', 'principal_name', 'logo_path']), 'policy_snapshot' => $source['policy'], 'input_manifest' => $source['manifest'], 'processed_by' => $actor->id]);
                $class->last_run_number = $next;
                $class->save();
            }
            foreach ($prepared as $id => $calculated) {
                $input = $source['students'][$id];
                $participant = $input['participant'];
                $record = StudentResult::forceCreate(array_intersect_key($calculated, array_flip(['applicable_max_total', 'obtained_total', 'percentage_display', 'weighted_grade_sum', 'credit_sum', 'gpa_display', 'result_status', 'comparability_signature', 'comparability_snapshot', 'rank_number'])) + ['result_run_id' => $run->id, 'exam_class_id' => $class->id, 'participant_id' => $id, 'identity_snapshot' => array_replace($participant->identity_snapshot, ['symbol' => $participant->currentSymbol->symbol, 'roll_number' => $participant->roll_snapshot])]);
                foreach ($input['subjects'] as $psId => $subject) {
                    SubjectResult::forceCreate($calculated['subjects'][$psId] + ['student_result_id' => $record->id, 'participant_id' => $id, 'participant_subject_id' => $psId, 'submitted_mark_id' => $subject['submitted_mark_id'], 'configuration_snapshot' => $subject['configuration'] + ['subject_id' => $subject['subject_id']]]);
                }
            }
            $run->forceFill(['status' => 'Complete', 'processed_at' => now(), 'rank_ready' => true])->save();
            $this->mutation->audit($actor, $existing ? 'results.run_retried' : 'results.processed', 'ResultRun', $run->id, ['run_no' => $run->run_no, 'source_revision' => $run->source_revision, 'students' => count($prepared), 'manifest_sha256' => hash('sha256', $manifest)]);
            $result = $run;

            return true;
        });

        return $result;
    }

    public function verify(int $actorId, int $version, int $examId, int $classId, int $runId, array $data): void
    {
        $this->mutation->run($actorId, $version, $examId, (int) $data['expected_exam_revision'], function ($exam, $actor) use ($classId, $runId, $data): void {
            abort_unless($exam->status === 'Processing', 409);
            $class = $exam->examClasses()->whereKey($classId)->lockForUpdate()->firstOrFail();
            $this->revisions($class, $data);
            $run = ResultRun::whereKey($runId)->where('exam_class_id', $class->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('verify', $run);
            abort_unless($run->status === 'Complete' && $run->rank_ready && $run->verified_at === null && $run->source_revision === $class->source_revision && $run->configuration_revision === $class->configuration_revision && $run->roster_revision === $class->roster_revision && $run->grading_policy_id === $class->grading_policy_id && $run->calculation_version === ResultCalculator::VERSION, 409, 'Run is stale, unsupported or already verified.');
            abort_if($class->publications()->lockForUpdate()->exists(), 409, 'Publication workflow remains unavailable.');
            $this->assertCurrentOutput($class, $run);
            $run->forceFill(['verified_by' => $actor->id, 'verified_at' => now(), 'verified_source_revision' => $run->source_revision])->save();
            $this->mutation->audit($actor, 'results.verified', 'ResultRun', $run->id, ['source_revision' => $run->source_revision, 'reason' => $data['reason']]);
        });
    }

    public function assertCurrentOutput(ExamClass $class, ResultRun $run): void
    {
        abort_unless($run->status === 'Complete' && $run->rank_ready && $run->source_revision === $class->source_revision && $run->configuration_revision === $class->configuration_revision && $run->roster_revision === $class->roster_revision && $run->grading_policy_id === $class->grading_policy_id && $run->calculation_version === ResultCalculator::VERSION, 409, 'Result revision is stale or unsupported.');
        $source = $this->source->load($class);
        abort_unless(ExactArithmetic::canonical($source['manifest']) === ExactArithmetic::canonical($run->input_manifest), 409, 'Current inputs differ from the sealed manifest.');
        $records = $run->studentResults()->with('subjectResults')->orderBy('participant_id')->get()->keyBy('participant_id');
        $this->valid($records->count() === count($source['students']), 'Incomplete class output.');
        foreach ($source['students'] as $id => $input) {
            $record = $records->get($id);
            $this->valid($record !== null && in_array($record->result_status, ['Pass', 'NG'], true), 'Invalid/incomplete student output.');
            $this->valid($record->subjectResults->count() === count($input['subjects']), 'Incomplete subject output.');
            $actual = $record->subjectResults->keyBy('participant_subject_id');
            foreach ($input['subjects'] as $psId => $subject) {
                $output = $actual->get($psId);
                $this->valid($output !== null && $output->submitted_mark_id === $subject['submitted_mark_id'], 'Subject output has the wrong verified source.');
            }
            $this->valid($record->result_status === 'Pass' ? ($record->rank_number !== null && $record->gpa_display !== null) : ($record->rank_number === null && $record->gpa_display === null), 'Invalid merit/GPA eligibility.');
        }
    }
}
