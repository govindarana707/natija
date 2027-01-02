<?php

namespace App\Services\Examinations;

use App\Models\ExamClass;
use App\Models\Examination;
use App\Models\ExamParticipant;
use App\Models\SchoolProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExaminationSymbols
{
    public function __construct(private ExaminationMutation $mutation) {}

    private function valid(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['symbol' => $message]);
        }
    }

    private function checkExamination(Examination $exam): void
    {
        $classIds = $exam->examClasses()->pluck('id');
        abort_if(DB::table('exam_classes')->whereIn('id', $classIds)->where('result_generation', '>', 0)->lockForUpdate()->exists(), 409, 'Published or processed history requires deferred rekey/revision services.');
        abort_unless(in_array($exam->status, ['Draft', 'Scheduled', 'In Progress', 'Marks Entry'], true), 409);
    }

    private function assign(Examination $exam, ExamParticipant $participant, User $actor, string $mode, ?string $raw, string $reason): void
    {
        abort_if($participant->symbol !== null, 409, 'This participant already owns a permanent symbol.');
        $this->valid(in_array($mode, ['Manual', 'Automatic'], true), 'Invalid allocation mode.');
        $symbol = null;
        $year = null;
        if ($mode === 'Manual') {
            $raw = trim($raw ?? '');
            $this->valid((bool) preg_match('/^[A-Za-z0-9-]{1,30}$/D', $raw), 'Use 1–30 ASCII letters, digits or hyphens.');
            $symbol = strtoupper($raw);
            $this->valid(! ExamParticipant::where('symbol', $symbol)->lockForUpdate()->exists(), 'This symbol is already reserved, including excluded participants.');
        } else {
            $year = $exam->symbol_bs_year;
            $school = SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
            $number = $school->next_symbol;
            for ($attempt = 0; $attempt < 100 && $number <= 999999; $attempt++, $number++) {
                $candidate = (string) $year.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
                if (! ExamParticipant::where('symbol', $candidate)->lockForUpdate()->exists()) {
                    $symbol = $candidate;
                    break;
                }
            }
            $this->valid($symbol !== null && $number >= 1, 'Symbol sequence exhausted or collision retry bound reached.');
            $school->next_symbol = $number + 1;
            $school->save();
        }

        $participant->forceFill([
            'symbol' => $symbol, 'allocation_mode' => $mode, 'allocation_bs_year' => $year,
            'allocated_by' => $actor->id, 'allocated_at' => now(),
        ])->save();
        $exam->symbol_year_locked_at ??= now();
        $this->mutation->audit($actor, 'exam.symbol_allocated', 'ExamParticipant', $participant->id, [
            'symbol' => $symbol, 'mode' => $mode, 'bs_year' => $year, 'reason' => $reason,
        ]);
    }

    // Runs inside the roster mutation transaction before finalization is saved.
    public function allocateMissing(Examination $exam, ExamClass $class, User $actor): void
    {
        abort_unless($exam->status === 'Draft' && $class->exam_id === $exam->id && $class->roster_confirmed_at === null, 409);
        $this->checkExamination($exam);
        $participants = $class->participants()->where('roster_status', 'Included')->whereNull('symbol')
            ->orderBy('student_id')->orderBy('id')->lockForUpdate()->get();
        foreach ($participants as $participant) {
            $this->assign($exam, $participant, $actor, 'Automatic', null, 'Automatically allocated during participant finalization.');
        }
    }

    public function allocate(int $actorId, int $version, int $examId, int $classId, array $data): void
    {
        $this->mutation->run($actorId, $version, $examId, (int) $data['expected_revision'], function ($exam, $actor) use ($classId, $data): void {
            $class = $exam->examClasses()->whereKey($classId)->lockForUpdate()->firstOrFail();
            abort_unless($class->roster_confirmed_at !== null, 409, 'Finalize the roster first.');
            $this->checkExamination($exam);
            $participant = $class->participants()->whereKey($data['participant_id'])->where('roster_status', 'Included')->lockForUpdate()->firstOrFail();
            $this->assign($exam, $participant, $actor, $data['mode'], $data['symbol'] ?? null, $data['reason']);
            $class->source_revision++;
            $class->save();
        });
    }
}
