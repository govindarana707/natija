<?php

namespace App\Services\Results;

use App\Models\ExamClass;
use App\Models\StudentResult;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class ClassTeacherResults
{
    public function assignment(User $actor, int $id): TeacherAssignment
    {
        $record = TeacherAssignment::currentClassTeacherFor($actor)->with('schoolClass.session')->whereKey($id)->first();
        abort_unless($record, 403);

        return $record;
    }

    public function examinations(TeacherAssignment $scope): Builder
    {
        return ExamClass::where('class_id', $scope->class_id)->where('session_id', $scope->schoolClass->session_id)
            ->whereIn('result_state', ['Verified', 'Published'])->whereNotNull('verified_at')->whereNotNull('verified_by')
            ->whereColumn('verified_source_revision', 'source_revision')
            ->whereColumn('processed_source_revision', 'source_revision')
            ->whereHas('studentResults.participant', fn ($q) => $q->where('roster_status', 'Included')
                ->where('section_label', $scope->section_label)->where('class_id', $scope->class_id))
            ->with('examination:id,name,code,starts_on,result_system');
    }

    public function students(User $actor, TeacherAssignment $scope): Builder
    {
        $current = TeacherAssignment::currentClassTeacherFor($actor)->whereKey($scope->id)
            ->where('class_id', $scope->class_id)->where('section_label', $scope->section_label);

        // Bind every read to the live assignment AND the sealed examination section.
        return StudentResult::whereExists($current->selectRaw('1')->toBase())
            ->whereIn('exam_class_id', $this->examinations($scope)->select('id')->toBase())
            ->whereHas('participant', fn ($q) => $q->where('class_id', $scope->class_id)
                ->whereColumn('exam_participants.exam_class_id', 'student_results.exam_class_id')
                ->where('section_label', $scope->section_label)->where('roster_status', 'Included'));
    }

    public function published(User $actor, int $assignment, int $id): StudentResult
    {
        $scope = $this->assignment($actor, $assignment);
        $record = $this->students($actor, $scope)->whereKey($id)->firstOrFail();
        $class = $record->examClass;
        abort_unless($class->isPublished() && $class->published_at, 403);
        app(PublishedReadiness::class)->classResult($class);

        return $record;
    }
}
