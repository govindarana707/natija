<?php

namespace App\Services\Results;

use App\Models\ExamClass;
use App\Models\Examination;
use App\Models\Publication;
use App\Models\ResultRun;

class PublishedReadiness
{
    public function classResult(ExamClass $class): ResultRun
    {
        $publication = Publication::whereKey($class->current_publication_id)->where('exam_class_id', $class->id)->lockForUpdate()->first();
        abort_unless($publication, 409, 'Current publication is required; unresolved withdrawals block readiness.');
        $run = ResultRun::whereKey($publication->result_run_id)->where('exam_class_id', $class->id)->lockForUpdate()->firstOrFail();
        abort_unless($run->verified_at && $run->verified_by && $run->verified_source_revision === $class->source_revision, 409, 'Current separate verification required.');
        abort_if($class->resultRuns()->where('id', '>', $run->id)->exists(), 409, 'A later result revision requires resolution.');
        app(ResultProcessingService::class)->assertCurrentOutput($class, $run);

        return $run;
    }

    public function examination(Examination $exam): void
    {
        $classes = $exam->examClasses()->orderBy('id')->lockForUpdate()->get();
        abort_unless($classes->isNotEmpty(), 409, 'Configure examination classes.');
        foreach ($classes as $class) {
            $this->classResult($class);
        }
    }
}
