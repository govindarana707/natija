<?php

namespace App\Services\Examinations;

use App\Models\Examination;
use App\Models\ExamSubject;
use App\Services\Results\PublishedReadiness;
use App\Services\Results\VerifiedClassSource;
use App\Support\MarksDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ExaminationLifecycle
{
    public const NEXT = ['Draft' => 'Scheduled', 'Scheduled' => 'In Progress', 'In Progress' => 'Marks Entry', 'Marks Entry' => 'Processing', 'Processing' => 'Completed', 'Completed' => 'Archived'];

    public function __construct(private ExaminationMutation $mutation, private ExaminationScheduling $scheduling) {}

    private const ACTIONS = [
        'Scheduled' => 'Schedule Examination',
        'In Progress' => 'Start Examination',
        'Marks Entry' => 'Open Marks Entry',
        'Processing' => 'Start Processing',
        'Completed' => 'Complete Examination',
        'Archived' => 'Archive Examination',
    ];

    public function nextAction(Examination $exam): ?array
    {
        $target = self::NEXT[$exam->status] ?? null;
        if ($target === null) {
            return null;
        }

        try {
            $this->checkReadiness($exam, $target, false);
        } catch (ValidationException $error) {
            return ['blocker' => collect($error->errors())->flatten()->first()];
        } catch (HttpExceptionInterface $error) {
            if ($error->getStatusCode() !== 409) {
                throw $error;
            }

            return ['blocker' => $error->getMessage() ?: 'Review the current examination records before proceeding.'];
        }

        return ['target' => $target, 'label' => self::ACTIONS[$target]];
    }

    public function transition(int $actorId, int $version, int $examId, array $data): void
    {
        $this->mutation->run($actorId, $version, $examId, (int) $data['expected_revision'], function ($exam, $actor) use ($data): void {
            $target = $data['target'];
            abort_unless((self::NEXT[$exam->status] ?? null) === $target, 409, 'Unsupported or unavailable lifecycle transition.');
            $this->checkReadiness($exam, $target, true);

            $audit = [
                'from' => $exam->status,
                'to' => $target,
                'reason' => self::ACTIONS[$target].' requested by administrator. Readiness checks passed.',
            ];
            if ($target === 'Archived') {
                abort_unless(filter_var($data['backup_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN)
                    && preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,99}\z/D', $data['backup_reference'] ?? ''), 422, 'A successful archival backup checkpoint attestation is required.');
                $audit += ['backup_reference' => $data['backup_reference'], 'backup_attested_by' => $actor->id, 'backup_attested_at' => now('UTC')->format('Y-m-d H:i:s.u')];
            }

            $exam->status = $target;
            $this->mutation->audit($actor, 'exam.transitioned', 'Examination', $exam->id, $audit);
        }, ($data['target'] ?? null) === 'Archived');
    }

    private function checkReadiness(Examination $exam, string $target, bool $locking): void
    {
        if (in_array($target, ['Completed', 'Archived'], true)) {
            app(PublishedReadiness::class)->examination($exam);
            if ($target === 'Archived') {
                abort_unless($exam->session->status === 'Completed', 409, 'Close the academic session before archival.');
            }

            return;
        }

        $this->valid(in_array($exam->session->status, ['Planned', 'Active'], true), 'Historical sessions are read-only.');
        $classes = $exam->examClasses()->orderBy('id')->when($locking, fn ($query) => $query->lockForUpdate())->get();
        $this->valid($classes->isNotEmpty(), 'Configure examination classes first.');
        if ($target === 'Processing') {
            foreach ($classes as $class) {
                app(VerifiedClassSource::class)->load($class);
            }

            return;
        }

        $this->valid($exam->configuration_locked_at !== null, 'Finalize the configured examination rosters first.');
        foreach ($classes as $class) {
            $this->valid($class->roster_confirmed_at !== null, 'Every examination class requires an explicitly finalized roster.');
            $subjects = $class->examSubjects()->orderBy('id')->when($locking, fn ($query) => $query->lockForUpdate())->get();
            $this->valid($subjects->isNotEmpty(), 'Each class requires valid configured subjects.');
            foreach ($subjects as $subject) {
                MarksDecimal::configuration($subject);
            }
            $included = $class->participants()->where('roster_status', 'Included')->orderBy('id')->when($locking, fn ($query) => $query->lockForUpdate())->get();
            $applicability = DB::table('marks')->whereIn('participant_id', $included->modelKeys())
                ->get(['participant_id', 'exam_subject_id']);
            $byParticipant = $applicability->groupBy('participant_id');
            $applicableSubjects = $applicability->pluck('exam_subject_id')->flip();
            $compulsory = $subjects->where('requirement_kind', 'Compulsory')->modelKeys();
            foreach ($included as $participant) {
                $this->valid($participant->symbol !== null && $exam->symbol_year_locked_at !== null, 'Every Included participant requires a current symbol and locked BS year.');
                $assigned = $byParticipant->get($participant->id, collect())->pluck('exam_subject_id')->all();
                $this->valid(array_diff($compulsory, $assigned) === [], 'Compulsory applicability is incomplete.');
            }
            foreach ($subjects as $subject) {
                if (! $applicableSubjects->has($subject->id)) {
                    continue;
                }
                if ($subject->starts_at === null && $subject->ends_at === null) {
                    continue;
                }
                $this->valid($subject->starts_at !== null && $subject->ends_at !== null, 'The subject schedule is incomplete.');
                $start = $subject->starts_at->setTimezone('Asia/Kathmandu');
                $end = $subject->ends_at->setTimezone('Asia/Kathmandu');
                $this->valid($end > $start && $start->toDateString() >= $exam->starts_on->toDateString() && $end->toDateString() <= $exam->ends_on->toDateString(), 'Schedule endpoints must remain within examination dates.');
                $this->valid(! $this->scheduling->conflicts($subject, $subject->starts_at, $subject->ends_at), 'Applicable student schedule conflict detected.');
            }
        }
        $today = now('Asia/Kathmandu')->toDateString();
        if ($exam->status === 'Scheduled') {
            $this->valid($today >= $exam->starts_on->toDateString(), 'The Kathmandu examination start date is '.$exam->starts_on->toDateString().'.');
        }
        if ($exam->status === 'In Progress') {
            $this->valid($today >= $exam->ends_on->toDateString(), 'The Kathmandu examination end date is '.$exam->ends_on->toDateString().'.');
            $unfinished = ExamSubject::whereIn('exam_class_id', $classes->pluck('id'))->where('ends_at', '>', now('UTC'))->when($locking, fn ($query) => $query->lockForUpdate())->exists();
            $this->valid(! $unfinished, 'All scheduled examination intervals must finish before marks entry.');
        }
    }

    private function valid(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['readiness' => $message]);
        }
    }
}
