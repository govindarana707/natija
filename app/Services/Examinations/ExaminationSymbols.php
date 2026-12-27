<?php

namespace App\Services\Examinations;

use App\Models\IdentifierSequence;
use App\Models\ParticipantSymbol;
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

    public function allocate(int $actorId, int $version, int $examId, int $classId, array $data): void
    {
        $this->mutation->run($actorId, $version, $examId, (int) $data['expected_revision'], function ($exam, $actor) use ($classId, $data): void {
            $class = $exam->examClasses()->whereKey($classId)->lockForUpdate()->firstOrFail();
            abort_unless($class->roster_confirmed_at !== null, 409, 'Finalize the roster first.');
            $classIds = $exam->examClasses()->pluck('id');
            abort_if(DB::table('publications')->whereIn('exam_class_id', $classIds)->lockForUpdate()->exists() || DB::table('result_runs')->whereIn('exam_class_id', $classIds)->lockForUpdate()->exists(), 409, 'Published or processed history requires deferred rekey/revision services.');
            abort_unless(in_array($exam->status, ['Draft', 'Scheduled', 'In Progress', 'Marks Entry'], true), 409);
            $participant = $class->participants()->whereKey($data['participant_id'])->where('roster_status', 'Included')->lockForUpdate()->firstOrFail();
            $old = $participant->symbols()->where('is_current', true)->lockForUpdate()->first();
            abort_unless(($old?->id ?? 0) === (int) $data['current_symbol_id'], 409, 'Symbol changed. Refresh before retrying.');
            $symbol = null;
            $year = null;
            if ($data['mode'] === 'Manual') {
                $raw = trim($data['symbol'] ?? '');
                $this->valid((bool) preg_match('/^[A-Za-z0-9-]{1,30}$/D', $raw), 'Use 1–30 ASCII letters, digits or hyphens.');
                $symbol = strtoupper($raw);
                $this->valid(! ParticipantSymbol::where('symbol', $symbol)->lockForUpdate()->exists(), 'This symbol is already reserved, including retired history.');
            } else {
                $year = $exam->symbol_bs_year;
                $sequence = IdentifierSequence::where('kind', 'Symbol')->where('scope_key', 'bs:'.$year)->lockForUpdate()->first();
                $prior = ParticipantSymbol::where('allocation_mode', 'Automatic')->where('allocation_bs_year', $year);
                if (! $sequence) {
                    $this->valid(! (clone $prior)->lockForUpdate()->exists(), 'Existing automatic symbols require approved sequence reconciliation.');
                    $sequence = IdentifierSequence::forceCreate(['kind' => 'Symbol', 'scope_key' => 'bs:'.$year, 'next_number' => 1]);
                }
                $number = $sequence->next_number;
                $this->valid(! (clone $prior)->whereRaw('CAST(SUBSTRING(symbol,5) AS UNSIGNED) >= ?', [$number])->lockForUpdate()->exists(), 'Backwards symbol counter requires approved reconciliation.');
                for ($attempt = 0; $attempt < 100 && $number <= 999999; $attempt++,$number++) {
                    $candidate = (string) $year.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
                    if (! ParticipantSymbol::where('symbol', $candidate)->lockForUpdate()->exists()) {
                        $symbol = $candidate;
                        break;
                    }
                }
                $this->valid($symbol !== null && $number >= 1, 'Symbol sequence exhausted or collision retry bound reached.');
                $sequence->next_number = $number + 1;
                $sequence->save();
            }
            if ($old) {
                $old->forceFill(['is_current' => false, 'correction_reason' => $data['reason']])->save();
            }
            $created = ParticipantSymbol::forceCreate(['participant_id' => $participant->id, 'symbol' => $symbol, 'allocation_mode' => $data['mode'], 'allocation_bs_year' => $year, 'is_current' => true, 'allocated_by' => $actor->id, 'allocated_at' => now(), 'correction_reason' => $old ? $data['reason'] : null]);
            $exam->symbol_year_locked_at ??= now();
            $class->source_revision++;
            $class->save();
            $this->mutation->audit($actor, $old ? 'exam.symbol_corrected' : 'exam.symbol_allocated', 'ParticipantSymbol', $created->id, ['participant_id' => $participant->id, 'previous_symbol_id' => $old?->id, 'symbol' => $created->symbol, 'reason' => $data['reason']]);
        });
    }
}
