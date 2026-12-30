<?php

namespace App\Services\Results;

use App\Models\ExamClass;
use App\Models\Examination;

class PublishedReadiness
{
    public function classResult(ExamClass $class): ExamClass
    {
        abort_unless($class->isPublished() && $class->published_at && $class->verified_source_revision === $class->source_revision && $class->verified_by && $class->verified_at, 409, 'Current verified publication required. Resolve withdrawn classes before proceeding.');
        app(ResultProcessingService::class)->assertCurrentOutput($class);

        return $class;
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
