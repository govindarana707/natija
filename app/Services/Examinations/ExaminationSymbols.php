<?php

namespace App\Services\Examinations;

use App\Models\SchoolProfile;
use App\Models\ExamParticipant;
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
            abort_if($participant->symbol !== null, 409, 'This participant already owns a permanent symbol.');
            $this->valid(in_array($data['mode'], ['Manual', 'Automatic'], true), 'Invalid allocation mode.');
            $symbol = null;
            $year = null;
            if ($data['mode'] === 'Manual') {
                $raw = trim($data['symbol'] ?? '');
                $this->valid((bool) preg_match('/^[A-Za-z0-9-]{1,30}$/D', $raw), 'Use 1–30 ASCII letters, digits or hyphens.');
                $symbol = strtoupper($raw);
                $this->valid(! ExamParticipant::where('symbol', $symbol)->lockForUpdate()->exists(), 'This symbol is already reserved, including excluded participants.');
            } else {
                $year = $exam->symbol_bs_year;
                $school = SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
                $number = $school->next_symbol;
                for ($attempt = 0; $attempt < 100 && $number <= 999999; $attempt++,$number++) {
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
                'symbol' => $symbol, 'allocation_mode' => $data['mode'], 'allocation_bs_year' => $year,
                'allocated_by' => $actor->id, 'allocated_at' => now(),
            ])->save();
            $exam->symbol_year_locked_at ??= now();
            $class->source_revision++;
            $class->save();
            $this->mutation->audit($actor, 'exam.symbol_allocated', 'ExamParticipant', $participant->id, ['symbol' => $symbol, 'mode' => $data['mode'], 'bs_year' => $year, 'reason' => $data['reason']]);
        });
    }
}
