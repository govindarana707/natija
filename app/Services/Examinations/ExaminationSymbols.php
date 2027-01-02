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

    public function recoveryBlock(Examination $exam, ExamClass $class): ?string
    {
        if (! in_array($exam->status, ['Draft', 'Scheduled', 'In Progress', 'Marks Entry'], true)
            || ! in_array($exam->session->status, ['Planned', 'Active'], true)
            || $exam->examClasses()->where('result_generation', '>', 0)->exists()) {
            return 'Historical or processed records are protected. Symbol recovery requires review.';
        }

        return null;
    }

    private function reserved(string $symbol): bool
    {
        // Noncanonical historical numbers remain permanently reserved.
        return DB::table('session_symbols')->where('symbol', $symbol)->exists()
            || ExamParticipant::where('symbol', $symbol)->exists();
    }

    private function assign(Examination $exam, ExamParticipant $participant, User $actor, string $mode, ?string $raw, string $reason): void
    {
        abort_if($participant->symbol !== null, 409, 'This participant already owns a permanent symbol.');
        $this->valid(in_array($mode, ['Manual', 'Automatic'], true), 'Invalid allocation mode.');
        $owner = ['session_id' => $exam->session_id, 'student_id' => $participant->student_id];
        $symbol = DB::table('session_symbols')->where($owner)->lockForUpdate()->value('symbol');
        $reused = $symbol !== null;
        if (! $reused) {
            $history = ExamParticipant::join('examinations as e', 'e.id', '=', 'exam_participants.exam_id')
                ->where('e.session_id', $exam->session_id)->where('student_id', $participant->student_id)
                ->whereNotNull('symbol')->exists();
            $this->valid(! $history, "Conflicting historical symbols for participant #{$participant->id}. Review the session assignment before continuing.");
        }
        $year = null;
        if ($reused) {
            $this->valid($mode !== 'Manual' || strtoupper(trim($raw ?? '')) === $symbol, 'This student already has a different session symbol.');
            $origin = ExamParticipant::where('symbol', $symbol)->where('student_id', $participant->student_id)
                ->orderBy('id')->first();
            $this->valid($origin !== null, "Missing symbol provenance for participant #{$participant->id}. Review the assignment.");
            $mode = $origin->allocation_mode;
            $year = $origin->allocation_bs_year;
        } elseif ($mode === 'Manual') {
            $raw = trim($raw ?? '');
            $this->valid((bool) preg_match('/^[A-Za-z0-9-]{1,30}$/D', $raw), 'Use 1–30 ASCII letters, digits or hyphens.');
            $symbol = strtoupper($raw);
            $this->valid(! $this->reserved($symbol), 'This symbol is already reserved, including excluded participants.');
        } else {
            $year = $exam->symbol_bs_year;
            $school = SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
            $number = $school->next_symbol;
            for ($attempt = 0; $attempt < 100 && $number <= 999999; $attempt++, $number++) {
                $candidate = (string) $year.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
                if (! $this->reserved($candidate)) {
                    $symbol = $candidate;
                    break;
                }
            }
            $this->valid($symbol !== null && $number >= 1, 'Symbol sequence exhausted or collision retry bound reached.');
            $school->next_symbol = $number + 1;
            $school->save();
        }

        if (! $reused) {
            DB::table('session_symbols')->insert($owner + ['symbol' => $symbol]);
        }

        $participant->forceFill([
            'symbol' => $symbol, 'allocation_mode' => $mode, 'allocation_bs_year' => $year,
            'allocated_by' => $actor->id, 'allocated_at' => now(),
        ])->save();
        $exam->symbol_year_locked_at ??= now();
        $this->mutation->audit($actor, 'exam.symbol_allocated', 'ExamParticipant', $participant->id, [
            'session_id' => $exam->session_id, 'reused' => $reused, 'symbol' => $symbol, 'mode' => $mode, 'bs_year' => $year, 'reason' => $reason,
        ]);
    }

    // ExaminationMutation locks the school counter before any session or participant reads.
    public function allocateMissing(Examination $exam, ExamClass $class, User $actor): void
    {
        abort_unless(DB::transactionLevel() > 0 && $class->exam_id === $exam->id, 409);
        abort_if($exam->examClasses()->where('result_generation', '>', 0)->lockForUpdate()->exists(), 409, 'Processed history is protected.');
        if (! $class->roster_confirmed_at) {
            abort_unless($exam->status === 'Draft', 409);
        } else {
            $block = $this->recoveryBlock($exam, $class);
            abort_if($block !== null, 409, $block);
        }
        $participants = $class->participants()->where('roster_status', 'Included')
            ->orderBy('student_id')->orderBy('id')->lockForUpdate()->get();
        foreach ($participants as $participant) {
            if ($participant->symbol !== null) {
                if (! $class->roster_confirmed_at) {
                    $this->valid(DB::table('session_symbols')->where([
                        'session_id' => $exam->session_id, 'student_id' => $participant->student_id, 'symbol' => $participant->symbol,
                    ])->exists(), "Review the historical symbol for participant #{$participant->id} before finalization.");
                }

                continue;
            }

            $this->assign($exam, $participant, $actor, 'Automatic', null, $class->roster_confirmed_at
                ? 'Recovered missing symbol on a finalized roster.'
                : 'Automatically allocated during participant finalization.');
        }
    }

    public function allocate(int $actorId, int $version, int $examId, int $classId, array $data): void
    {
        $this->mutation->run($actorId, $version, $examId, (int) $data['expected_revision'], function ($exam, $actor) use ($classId, $data): bool {
            $class = $exam->examClasses()->whereKey($classId)->lockForUpdate()->firstOrFail();
            abort_unless($class->roster_confirmed_at !== null, 409, 'Finalize the roster first.');
            if (! isset($data['participant_id']) && ! $class->participants()->where('roster_status', 'Included')->whereNull('symbol')->exists()) {
                return false;
            }
            if (isset($data['participant_id'])) {
                $blocked = $this->recoveryBlock($exam, $class);
                abort_if($blocked !== null, 409, $blocked);
                $participant = $class->participants()->whereKey($data['participant_id'])->where('roster_status', 'Included')->lockForUpdate()->firstOrFail();
                $this->assign($exam, $participant, $actor, $data['mode'], $data['symbol'] ?? null, $data['reason']);
            } else {
                $this->allocateMissing($exam, $class, $actor);
            }
            $class->source_revision++;
            $class->save();

            return true;
        });
    }
}
