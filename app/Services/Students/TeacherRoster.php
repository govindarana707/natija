<?php

namespace App\Services\Students;

use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;

class TeacherRoster
{
    private function entries(): Query
    {
        $today = now('Asia/Kathmandu')->toDateString();

        return DB::table('enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')->join('classes as c', 'c.id', '=', 'e.class_id')->join('academic_sessions as session', 'session.id', '=', 'e.session_id')->where('session.status', 'Active')->where('e.status', 'Active')->where('s.status', 'Active')->where('c.status', 'Active')->whereColumn('e.starts_on', '>=', 's.admission_date')->where('e.starts_on', '<=', $today)->whereNull('e.ends_on');
    }

    private function current(User $actor): Builder
    {
        $classIds = TeacherAssignment::currentClassTeacherFor($actor)->select('teacher_assignments.id');

        return TeacherAssignment::where(fn ($query) => $query->currentFor($actor)->orWhereIn('teacher_assignments.id', $classIds));
    }

    public function assignments(User $actor): Builder
    {
        return $this->current($actor)->select(['teacher_assignments.id', 'teacher_assignments.class_id', 'teacher_assignments.section_label', 'teacher_assignments.subject_id'])->selectSub($this->entries()->whereColumn('e.section_label', 'teacher_assignments.section_label')->whereColumn('e.class_id', 'teacher_assignments.class_id')->selectRaw('COUNT(DISTINCT s.id)'), 'total_students')->with(['schoolClass:id,session_id,name,section_mode,status', 'schoolClass.session:id,label', 'subject:id,code,name']);
    }

    public function assignment(User $actor, int $id): TeacherAssignment
    {
        $record = TeacherAssignment::with('schoolClass')->find($id);
        abort_unless($record, 403);
        if ($record->subject_id === null) {
            abort_unless(TeacherAssignment::currentClassTeacherFor($actor)->whereKey($id)->exists(), 403);

            return $record;
        }
        $scope = ['session_id' => $record->schoolClass->session_id, 'class_id' => $record->class_id, 'section_label' => $record->section_label, 'subject_id' => $record->subject_id];
        abort_unless(TeacherAssignment::accessibleTo($actor, $scope)->whereKey($id)->exists(), 403);

        return $record;
    }

    public function query(User $actor, TeacherAssignment $assignment): Query
    {
        $live = $this->current($actor)->whereKey($assignment->getKey())
            ->where('teacher_assignments.class_id', $assignment->class_id)
            ->where('teacher_assignments.section_label', $assignment->section_label)
            ->where('teacher_assignments.subject_id', $assignment->subject_id)
            ->selectRaw('1');

        return $this->entries()->whereExists($live->toBase())->where('e.class_id', $assignment->class_id)->where('e.section_label', $assignment->section_label)->select(['s.student_code as student_id', 's.full_name', 'e.roll_number', 'c.name as class', 'e.section_label as section']);
    }
}
