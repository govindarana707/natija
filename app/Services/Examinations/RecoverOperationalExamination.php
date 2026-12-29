<?php

namespace App\Services\Examinations;

use App\Models\AuditEvent;
use App\Models\Examination;
use App\Models\ExamSubject;
use App\Models\SubjectOffering;
use App\Services\Results\ExactArithmetic;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Approved A02: fixed local EXM000001 recovery only. No general configure-lock override. */
class RecoverOperationalExamination
{
    private const ACTION = 'exam.operational_recovery_';

    public function snapshot(): array
    {
        $out = [];
        foreach (['exam_classes', 'exam_subjects', 'exam_schedules', 'exam_participants', 'participant_symbols', 'participant_subjects'] as $table) {
            $q = DB::table($table);
            if ($table === 'exam_classes') {
                $q->where('id', 1);
            } elseif ($table === 'exam_schedules') {
                $q->whereIn('exam_subject_id', DB::table('exam_subjects')->where('exam_class_id', 1)->select('id'));
            } elseif ($table === 'participant_symbols') {
                $q->whereIn('participant_id', DB::table('exam_participants')->where('exam_class_id', 1)->select('id'));
            } else {
                $q->where('exam_class_id', 1);
            }
            $rows = $q->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
            $out[$table] = ['count' => count($rows), 'digest' => hash('sha256', ExactArithmetic::canonical($rows))];
        }

        return $out;
    }

    private function target(): void
    {
        $db = DB::connection();
        $host = $db->getConfig('host');
        $name = $db->getDatabaseName();
        $local = app()->environment('local') && $name === 'natija';
        $isolated = app()->environment('testing') && getenv('NATIJA_MYSQL_TESTS') === '1' && preg_match('/\Anatija_academic_test_[a-f0-9]{16}\z/D', $name);
        abort_unless($db->getDriverName() === 'mysql' && in_array($host, ['127.0.0.1', 'localhost', '::1'], true) && ($local || $isolated), 403, 'Only the approved local target or owned isolated tests are supported.');
    }

    public function apply(int $actorId, int $version, string $phase, array $data): array
    {
        $this->target();
        abort_unless(in_array($phase, ['subjects', 'schedules', 'finalize'], true) && ($data['expected_revision'] ?? null) === 20 && filter_var($data['confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN) && trim($data['reason'] ?? '') !== '' && ($data['approval_reference'] ?? null) === 'B17-A01-A02-owner-approved' && Str::isUuid($data['request_key'] ?? ''), 422);
        $fingerprint = hash('sha256', ExactArithmetic::canonical($data));
        $outcome = [];
        app(ExaminationMutation::class)->run($actorId, $version, 1, null, function ($exam, $actor) use ($phase, $data, $fingerprint, &$outcome) {
            $existing = AuditEvent::where('actor_id', $actor->id)->where('action', self::ACTION.$phase)->where('correlation_id', $data['request_key'])->first();
            if ($existing) {
                abort_unless(hash_equals($existing->after_data['fingerprint'], $fingerprint), 409, 'Conflicting recovery retry.');
                $outcome = $existing->after_data['outcome'];

                return false;
            }
            abort_if(AuditEvent::where('action', self::ACTION.$phase)->exists(), 409, 'Recovery phase already committed; retry its original key.');
            $previous = $phase === 'subjects' ? null : AuditEvent::where('action', self::ACTION.($phase === 'schedules' ? 'subjects' : 'schedules'))->sole();
            $expected = $previous?->after_data['outcome']['revision'] ?? 20;
            abort_unless($exam->session->status === 'Active' && $exam->code === 'EXM000001' && $exam->id === 1 && $exam->status === 'Draft' && $exam->revision === $expected && $exam->symbol_bs_year === 2083 && $exam->starts_on->toDateString() === '2026-12-30' && $exam->ends_on->toDateString() === '2026-12-30' && $exam->configuration_locked_at && $exam->symbol_year_locked_at, 409, 'Recovery baseline changed.');
            $parent = $exam->only(['session_id', 'exam_type_id', 'code', 'name', 'name_normalized', 'starts_on', 'ends_on', 'symbol_bs_year', 'configuration_locked_at', 'symbol_year_locked_at']);
            abort_unless($exam->configuration_locked_at->format('Y-m-d H:i:s.u') === '2026-12-28 19:02:25.639265' && $exam->symbol_year_locked_at->format('Y-m-d H:i:s.u') === '2026-12-28 19:02:25.858170', 409, 'Approved lock timestamps changed.');
            $classes = $exam->examClasses()->orderBy('id')->lockForUpdate()->get();
            abort_unless($classes->pluck('id')->all() === [1, 2, 3, 4, 5] && $classes->pluck('class_offering_id')->all() === [6, 7, 8, 9, 10], 409, 'Unexpected recovery scope.');
            $first = $classes->first();
            abort_unless([$first->configuration_revision, $first->roster_revision, $first->source_revision] === [6, 3, 15] && $first->roster_confirmed_at, 409, 'Frozen Class 1 baseline changed.');
            abort_unless($first->roster_confirmed_at->format('Y-m-d H:i:s.u') === '2026-12-28 19:02:25.807743', 409, 'Approved roster confirmation changed.');
            $before = $this->snapshot();
            abort_unless(array_column(array_values($before), 'count') === [1, 5, 5, 7, 7, 35], 409, 'Frozen record inventory changed.');
            if ($previous) {
                abort_unless(ExactArithmetic::canonical($previous->after_data['outcome']['preserved']) === ExactArithmetic::canonical($before), 409, 'Frozen preservation digest changed between phases.');
            }
            foreach (['marks_batches', 'result_runs', 'publications'] as $table) {
                abort_if(DB::table($table)->whereIn('exam_class_id', [1, 2, 3, 4, 5])->lockForUpdate()->exists(), 409, 'Downstream history blocks recovery.');
            }
            $eligibility = [];
            foreach ($classes->where('id', '>', 1) as $candidateClass) {
                $entries = app(ExaminationRoster::class)->candidates($candidateClass, true);
                abort_unless($entries->count() === [2 => 5, 3 => 9, 4 => 6, 5 => 10][$candidateClass->id], 409, 'Eligible recovery roster inventory changed.');
                $eligibility[$candidateClass->id] = $entries->map(fn ($e) => $e->only(['id', 'student_id', 'cohort_id', 'revision', 'starts_on', 'ends_on', 'confirmed_at']))->values()->all();
            }
            $eligibilityDigest = hash('sha256', ExactArithmetic::canonical($eligibility));
            if ($previous) {
                abort_unless($previous->after_data['outcome']['eligibility_digest'] === $eligibilityDigest, 409, 'Eligibility changed between recovery phases.');
            }
            $ids = [];
            foreach ($classes->where('id', '>', 1) as $class) {
                abort_unless(! $class->roster_confirmed_at && app(ProvisionInitialGradingPolicy::class)->validInitial($class->gradingPolicy) && $class->classOffering->status === 'Active', 409, 'Recovery class is no longer eligible.');
                if ($phase === 'subjects') {
                    abort_unless([$class->configuration_revision, $class->roster_revision, $class->source_revision] === [1, 1, 1] && ! $class->examSubjects()->exists() && ! $class->participants()->exists(), 409, 'Missing-only recovery requires untouched classes.');
                    $sources = SubjectOffering::where('class_offering_id', $class->class_offering_id)->with('subject')->orderBy('id')->lockForUpdate()->get();
                    $codes = $sources->pluck('subject.code')->sort()->values()->all();
                    abort_unless($codes === ['ENG', 'MATH', 'NEP', 'SCI', 'SOC'], 409, 'Unexpected subject offering set.');
                    foreach ($sources as $source) {
                        abort_unless($source->requirement_kind === 'Compulsory' && $source->credit_hours === '1.00', 409);
                        $fields = app(ConfigureExamination::class)->newSubjectAttributes($class, $source, ['mode' => 'Theory', 'theory_max' => '100.00', 'theory_pass' => '35.00']);
                        $s = ExamSubject::forceCreate($fields);
                        $ids[] = $s->id;
                        $class->configuration_revision++;
                        $class->source_revision++;
                        $class->save();
                        $exam->revision++;
                        app(ExaminationMutation::class)->audit($actor, 'exam.subject_added', 'ExamSubject', $s->id, $s->only(['exam_class_id', 'subject_offering_id', 'theory_max', 'theory_pass']));
                    }
                } elseif ($phase === 'schedules') {
                    abort_unless($class->examSubjects()->count() === 5 && ! $class->participants()->exists(), 409, 'Schedule phase requires untouched complete subject configuration.');
                }
            }
            if ($phase === 'subjects') {
                $exam->save();
            }
            if ($phase === 'schedules') {
                foreach ($classes->where('id', '>', 1) as $class) {
                    app(ExaminationRoster::class)->apply($actor->id, $actor->auth_version, 1, $class->id, ['action' => 'prepare', 'expected_revision' => Examination::findOrFail(1)->revision, 'roster_revision' => $class->roster_revision, 'reason' => $data['reason'], 'confirmed' => 1]);
                }
                foreach ($classes->where('id', '>', 1) as $class) {
                    foreach ($class->examSubjects()->orderBy('id')->get() as $i => $subject) {
                        abort_if($subject->schedule()->exists(), 409, 'Only missing schedules may be added.');
                        $start = CarbonImmutable::parse('2026-12-30 09:00:00', 'Asia/Kathmandu')->addMinutes(45 * $i);
                        app(ExaminationScheduling::class)->save($actor->id, $actor->auth_version, 1, $class->id, ['expected_revision' => Examination::findOrFail(1)->revision, 'schedule_revision' => 0, 'exam_subject_id' => $subject->id, 'starts_at' => $start->format('Y-m-d\TH:i:s'), 'ends_at' => $start->addMinutes(45)->format('Y-m-d\TH:i:s'), 'reason' => $data['reason'], 'location' => $class->classOffering->schoolClass->name]);
                        $ids[] = $subject->id;
                    }
                }
            }
            if ($phase === 'finalize') {
                foreach ($classes->where('id', '>', 1) as $class) {
                    app(ExaminationRoster::class)->apply($actor->id, $actor->auth_version, 1, $class->id, ['action' => 'finalize', 'expected_revision' => Examination::findOrFail(1)->revision, 'roster_revision' => $class->roster_revision, 'reason' => $data['reason'], 'confirmed' => 1]);
                }
                foreach ($classes->where('id', '>', 1) as $class) {
                    foreach ($class->participants()->where('roster_status', 'Included')->orderBy('id')->get() as $participant) {
                        abort_if($participant->symbols()->exists(), 409, 'No symbol reuse or replacement is permitted.');
                        app(ExaminationSymbols::class)->allocate($actor->id, $actor->auth_version, 1, $class->id, ['expected_revision' => Examination::findOrFail(1)->revision, 'participant_id' => $participant->id, 'current_symbol_id' => 0, 'mode' => 'Automatic', 'reason' => $data['reason']]);
                        $ids[] = $participant->id;
                    }
                }
                app(ExaminationLifecycle::class)->transition($actor->id, $actor->auth_version, 1, ['expected_revision' => Examination::findOrFail(1)->revision, 'target' => 'Scheduled', 'reason' => $data['reason'], 'confirmed' => 1]);
            }
            $after = $this->snapshot();
            abort_unless($before === $after && ExactArithmetic::canonical($parent) === ExactArithmetic::canonical(Examination::findOrFail(1)->only(array_keys($parent))), 409, 'Immutable recovery evidence changed.');
            $outcome = ['phase' => $phase, 'revision' => Examination::findOrFail(1)->revision, 'created_ids' => $ids, 'preserved' => $after, 'eligibility_digest' => $eligibilityDigest];
            AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => self::ACTION.$phase, 'entity_type' => 'Examination', 'entity_id' => 1, 'correlation_id' => $data['request_key'], 'reason' => $data['reason'], 'after_data' => ['fingerprint' => $fingerprint, 'approval_reference' => $data['approval_reference'], 'outcome' => $outcome], 'occurred_at' => now()]);

            return false;
        });

        return json_decode(ExactArithmetic::canonical($outcome), true, 512, JSON_THROW_ON_ERROR);
    }
}
