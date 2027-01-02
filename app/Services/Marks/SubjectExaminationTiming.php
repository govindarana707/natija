<?php

namespace App\Services\Marks;

use App\Models\Examination;
use App\Models\ExamSubject;
use Carbon\CarbonImmutable;

class SubjectExaminationTiming
{
    public static function endAt(Examination $exam, ExamSubject $subject): ?CarbonImmutable
    {
        if ($subject->starts_at === null && $subject->ends_at === null) {
            // The examination end date includes the whole Nepal-local day.
            return CarbonImmutable::parse($exam->ends_on->toDateString(), 'Asia/Kathmandu')
                ->addDay()->startOfDay()->utc();
        }

        if ($subject->starts_at === null || $subject->ends_at === null) {
            return null;
        }

        $start = CarbonImmutable::instance($subject->starts_at)->utc();
        $end = CarbonImmutable::instance($subject->ends_at)->utc();

        return $end->greaterThan($start) ? $end : null;
    }
}
