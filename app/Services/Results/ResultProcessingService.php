<?php

namespace App\Services\Results;

use App\Models\AuditEvent;
use App\Models\ExamClass;
use App\Models\Mark;
use App\Models\SchoolProfile;
use App\Models\StudentResult;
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

    private function calculate(ExamClass $class, ?Mark $proposal = null): array
    {
        $source = $this->source->load($class, $proposal);
        $digest = hash('sha256', ExactArithmetic::canonical($source['manifest']), true);
        $prepared = [];
        foreach ($source['students'] as $id => $student) {
            $calculated = $this->calculator->calculate($student['subjects'], $source['policy']['bands']);
            $this->valid(in_array($calculated['result_status'], ['Pass', 'NG'], true), 'Incomplete or invalid result.');
            foreach (['obtained' => 14, 'maximum' => 14, 'credits' => 14, 'weighted' => 20] as $key => $limit) {
                $this->valid(strlen((string) ($calculated['exact'][$key] ?? '')) <= $limit, 'Result exceeds approved precision.');
            }
            $prepared[$id] = $calculated + ['student_code' => $student['participant']->identity_snapshot['student_code'],
                'comparability_snapshot' => $this->calculator->descriptor($student['subjects'], $source['policy'])];
        }

        return [$digest, $this->merit->rank($prepared), $source];
    }

    private function output(ExamClass $class, array $input, array $calculated, array $school): array
    {
        $participant = $input['participant'];
        $identity = array_replace($participant->identity_snapshot, ['symbol' => $participant->symbol, 'roll_number' => $participant->roll_snapshot]);
        $lines = [];
        foreach ($input['subjects'] as $id => $subject) {
            $lines[] = $calculated['subjects'][$id] + $subject;
        }
        $totals = array_intersect_key($calculated, array_flip(['applicable_max_total', 'obtained_total', 'percentage_display', 'weighted_grade_sum', 'credit_sum', 'gpa_display', 'result_status', 'rank_number']));
        $document = ['school' => $school, 'identity' => $identity, 'exam' => $class->examination->name, 'subjects' => $lines, 'totals' => $totals,
            'exact' => $calculated['exact'], 'grading_version' => $class->grading_version, 'calculation_version' => ResultCalculator::VERSION,
            'comparability' => $calculated['comparability_snapshot']];

        $document = ResultSystem::seal($document, $class->examination->result_system);

        return $totals + ['exam_class_id' => $class->id, 'participant_id' => $participant->id, 'student_id' => $participant->student_id,
            'comparability_signature' => $calculated['comparability_signature'], 'document_snapshot' => $document, 'document_digest' => StudentResult::digest($document)];
    }

    public function replacement(ExamClass $class, array $school, ?Mark $proposal = null): array
    {
        [$digest, $prepared, $source] = $this->calculate($class, $proposal);
        $outputs = [];
        foreach ($prepared as $id => $calculated) {
            $outputs[$id] = $this->output($class, $source['students'][$id], $calculated, $school);
        }

        return [$digest, $outputs];
    }

    public function process(int $actorId, int $version, int $examId, int $classId, array $data): ExamClass
    {
        $result = null;
        $this->mutation->run($actorId, $version, $examId, null, function ($exam, $actor) use ($classId, $data, &$result) {
            Gate::forUser($actor)->authorize('process', StudentResult::class);
            abort_unless($exam->status === 'Processing', 409, 'Open Processing first.');
            $class = $exam->examClasses()->whereKey($classId)->lockForUpdate()->firstOrFail();
            $this->revisions($class, $data);
            $key = strtolower($data['request_key']);
            abort_if($class->published_at || ExamClass::where('processing_request_key', $key)->whereKeyNot($class->id)->exists(), 409, 'Class sealed or conflicting request key.');
            if ($class->hasOutput()) {
                $this->assertCurrentOutput($class);
                $result = $class;

                return false;
            }
            abort_if(AuditEvent::where('action', 'results.processed')->where('after_data->request_key', $key)->exists(), 409, 'Retired processing request.');
            abort_unless($exam->revision === (int) $data['expected_exam_revision'], 409, 'Examination changed. Refresh.');
            [$digest,$prepared,$source] = $this->calculate($class);
            $school = SchoolProfile::findOrFail(1)->only(['name', 'address', 'phone', 'email', 'principal_name', 'logo_path']);
            $school['logo'] = app(ResultDocument::class)->logo($school['logo_path']);
            unset($school['logo_path']);
            abort_if($class->studentResults()->exists(), 409, 'Unexpected pending output.');
            foreach ($source['students'] as $id => $student) {
                $calculated = $prepared[$id];
                StudentResult::forceCreate($this->output($class, $source['students'][$id], $calculated, $school));
            }
            $class->forceFill(['result_state' => 'Processed', 'revision' => $class->revision + 1, 'result_generation' => $class->result_generation + 1,
                'processing_request_key' => $key, 'input_digest' => $digest, 'processed_by' => $actor->id, 'processed_at' => now(),
                'processed_source_revision' => $class->source_revision])->save();
            $this->mutation->audit($actor, 'results.processed', 'ExamClass', $class->id, ['request_key' => $key, 'generation' => $class->result_generation, 'source_revision' => $class->source_revision, 'students' => count($prepared), 'input_sha256' => bin2hex($digest)]);
            $result = $class;

            return true;
        });

        return $result;
    }

    public function verify(int $actorId, int $version, int $examId, int $classId, int $generation, array $data): void
    {
        $this->mutation->run($actorId, $version, $examId, (int) $data['expected_exam_revision'], function ($exam, $actor) use ($classId, $generation, $data) {
            $class = $exam->examClasses()->whereKey($classId)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('verify', [StudentResult::class, $class]);
            $this->revisions($class, $data);
            abort_unless($exam->status === 'Processing' && $class->result_state === 'Processed' && $generation === $class->result_generation, 409, 'Verify only the current processed class.');
            $this->assertCurrentOutput($class);
            $class->forceFill(['result_state' => 'Verified', 'verified_by' => $actor->id, 'verified_at' => now(), 'verified_source_revision' => $class->source_revision, 'revision' => $class->revision + 1])->save();
            $this->mutation->audit($actor, 'results.verified', 'ExamClass', $classId, ['generation' => $generation, 'source_revision' => $class->source_revision, 'reason' => $data['reason']]);
        });
    }

    public function assertCurrentOutput(ExamClass $class): void
    {
        abort_unless($class->hasOutput() && $class->processed_source_revision === $class->source_revision, 409, 'Current processed output required.');
        [$digest,$prepared,$source] = $this->calculate($class);
        abort_unless(hash_equals($class->input_digest, $digest), 409, 'Verified inputs have changed.');
        $records = $class->studentResults()->orderBy('participant_id')->lockForUpdate()->get()->keyBy('participant_id');
        $this->valid($records->count() === count($prepared), 'Incomplete class output.');
        $school = $records->first()->document()['school'];
        foreach ($prepared as $id => $calculated) {
            $record = $records->get($id);
            $this->valid($record !== null, 'Missing student output.');
            $record->document();
            foreach ($this->output($class, $source['students'][$id], $calculated, $school) as $field => $value) {
                if ($field !== 'document_snapshot') {
                    $this->valid($value === $record->$field, 'Sealed output differs from recalculation.');
                }
            }
        }
    }
}
