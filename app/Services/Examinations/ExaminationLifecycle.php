<?php

namespace App\Services\Examinations;

use App\Models\ExamSubject;
use App\Services\Results\PublishedReadiness;
use App\Services\Results\VerifiedClassSource;
use App\Support\MarksDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExaminationLifecycle
{
    public const NEXT = ['Draft' => 'Scheduled', 'Scheduled' => 'In Progress', 'In Progress' => 'Marks Entry', 'Marks Entry' => 'Processing', 'Processing' => 'Completed', 'Completed' => 'Archived'];

    public function __construct(private ExaminationMutation $mutation, private ExaminationScheduling $scheduling) {}

    public function transition(int $actorId, int $version, int $examId, array $data): void
    {
        $this->mutation->run($actorId, $version, $examId, (int) $data['expected_revision'], function ($exam, $actor) use ($data): void {
            abort_unless((self::NEXT[$exam->status] ?? null) === $data['target'], 409, 'Unsupported or unavailable lifecycle transition.');
            if (in_array($data['target'], ['Completed', 'Archived'], true)) {
                abort_unless(filter_var($data['confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN) && trim($data['reason'] ?? '') !== '', 422);
                app(PublishedReadiness::class)->examination($exam);
                $audit = ['from' => $exam->status, 'to' => $data['target'], 'reason' => $data['reason']];
                if ($data['target'] === 'Archived') {
                    abort_unless($exam->session->status === 'Completed', 409, 'Close the academic session before archival.');
                    abort_unless(filter_var($data['backup_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN) && preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,99}\z/D', $data['backup_reference'] ?? ''), 422, 'A successful archival backup checkpoint attestation is required.');
                    $audit += ['backup_reference' => $data['backup_reference'], 'backup_attested_by' => $actor->id, 'backup_attested_at' => now('UTC')->format('Y-m-d H:i:s.u')];
                }
                $exam->status = $data['target'];
                $this->mutation->audit($actor, 'exam.transitioned', 'Examination', $exam->id, $audit);

                return;
            }
            if ($exam->status === 'Marks Entry') {
                $classes = $exam->examClasses()->orderBy('id')->lockForUpdate()->get();
                $this->valid($classes->isNotEmpty(), 'Configure examination classes first.');
                foreach ($classes as $class) {
                    app(VerifiedClassSource::class)->load($class);
                }
                $exam->status = 'Processing';
                $this->mutation->audit($actor, 'exam.transitioned', 'Examination', $exam->id, ['from' => 'Marks Entry', 'to' => 'Processing', 'reason' => $data['reason']]);

                return;
            }
            $classes = $exam->examClasses()->orderBy('id')->lockForUpdate()->get();
            $this->valid($classes->isNotEmpty() && $exam->configuration_locked_at !== null, 'Finalize the configured examination rosters first.');
            foreach ($classes as $class) {
                $this->valid($class->roster_confirmed_at !== null, 'Every examination class requires an explicitly finalized roster.');
                $policy = $class->gradingPolicy;
                $this->valid(app(ProvisionInitialGradingPolicy::class)->validInitial($policy), 'An approved supported D06/A04 policy and complete grade bands are required.');
                $subjects = $class->examSubjects()->orderBy('id')->lockForUpdate()->get();
                $this->valid($subjects->isNotEmpty(), 'Each class requires valid configured subjects.');
                foreach ($subjects as $subject) {
                    MarksDecimal::configuration($subject);
                }
                $included = $class->participants()->where('roster_status', 'Included')->orderBy('id')->lockForUpdate()->get();
                foreach ($included as $participant) {
                    $this->valid($participant->currentSymbol()->exists() && $exam->symbol_year_locked_at !== null, 'Every Included participant requires a current symbol and locked BS year.');
                    foreach ($subjects->where('requirement_kind', 'Compulsory') as $subject) {
                        $this->valid($participant->participantSubjects()->where('exam_subject_id', $subject->id)->where('is_applicable', true)->exists(), 'Compulsory applicability is incomplete.');
                    }
                }
                foreach ($subjects as $subject) {
                    $applicable = DB::table('participant_subjects as ps')->join('exam_participants as p', 'p.id', '=', 'ps.participant_id')->where('ps.exam_subject_id', $subject->id)->where('ps.is_applicable', 1)->where('p.roster_status', 'Included')->exists();
                    if (! $applicable) {
                        continue;
                    }
                    $slot = $subject->schedule;
                    $this->valid($slot !== null, 'Schedule every applicable subject first.');
                    $start = $slot->starts_at->setTimezone('Asia/Kathmandu');
                    $end = $slot->ends_at->setTimezone('Asia/Kathmandu');
                    $this->valid($end > $start && $start->toDateString() >= $exam->starts_on->toDateString() && $end->toDateString() <= $exam->ends_on->toDateString(), 'Schedule endpoints must remain within examination dates.');
                    $this->valid(! $this->scheduling->conflicts($subject, $slot->starts_at, $slot->ends_at), 'Applicable student schedule conflict detected.');
                }
            }
            $today = now('Asia/Kathmandu')->toDateString();
            if ($exam->status === 'Scheduled') {
                $this->valid($today >= $exam->starts_on->toDateString(), 'The Kathmandu examination start date has not arrived.');
            }
            if ($exam->status === 'In Progress') {
                $this->valid($today >= $exam->ends_on->toDateString(), 'The Kathmandu examination end date has not arrived.');
                $unfinished = DB::table('exam_schedules')->whereIn('exam_subject_id', ExamSubject::whereIn('exam_class_id', $classes->pluck('id'))->select('id'))->where('ends_at', '>', now('UTC'))->lockForUpdate()->exists();
                $this->valid(! $unfinished, 'All scheduled examination intervals must finish before marks entry.');
            }
            $before = $exam->status;
            $exam->status = $data['target'];
            $this->mutation->audit($actor, 'exam.transitioned', 'Examination', $exam->id, ['from' => $before, 'to' => $exam->status, 'reason' => $data['reason']]);
        }, ($data['target'] ?? null) === 'Archived');
    }

    private function valid(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['readiness' => $message]);
        }
    }
}
