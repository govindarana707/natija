<?php

namespace App\Services\Students;

use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;

class TeacherRoster
{
    private function entries(mixed $subject): Query
    {
        $now = now('UTC')->format('Y-m-d H:i:s.u');
        $today = now('Asia/Kathmandu')->format('Y-m-d');

        return DB::table('enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')->join('class_offerings as o', 'o.id', '=', 'e.class_offering_id')->join('academic_sessions as session', 'session.id', '=', 'e.session_id')->where('session.status', 'Active')->whereColumn('e.starts_on', '>=', 's.admission_date')->join('classes as c', 'c.id', '=', 'o.class_id')->join('cohorts as co', 'co.id', '=', 'e.cohort_id')->leftJoin('sections as sec', 'sec.id', '=', 'co.section_id')->leftJoin('roll_allocations as r', 'r.id', '=', 'e.roll_allocation_id')->join('subject_offerings as so', 'so.class_offering_id', '=', 'e.class_offering_id')->where('so.id', $subject)->where('so.is_active', 1)
            ->where('e.status', 'Active')->where('s.status', 'Active')->where('o.status', 'Active')->where('co.status', 'Active')->where('e.starts_on', '<=', $today)->whereNull('e.ends_on')
            ->where(function (Query $q) use ($now): void {
                $q->where('so.requirement_kind', 'Compulsory')->orWhere(fn (Query $q) => $q->where('so.requirement_kind', 'Optional')->whereExists(fn (Query $choice) => $choice->selectRaw('1')->from('enrollment_subject_choices as choice')->whereColumn('choice.enrollment_id', 'e.id')->whereColumn('choice.class_offering_id', 'e.class_offering_id')->whereColumn('choice.subject_offering_id', 'so.id')->where('choice.selected_at', '<=', $now)->where(fn (Query $dates) => $dates->whereNull('choice.ended_at')->orWhere('choice.ended_at', '>', $now))));
            });
    }

    public function assignments(User $actor): Builder
    {
        return TeacherAssignment::query()->currentFor($actor)->select(['teacher_assignments.id', 'teacher_assignments.class_offering_id', 'teacher_assignments.cohort_id', 'teacher_assignments.subject_offering_id'])
            ->selectSub($this->entries(DB::raw('teacher_assignments.subject_offering_id'))->whereColumn('e.cohort_id', 'teacher_assignments.cohort_id')->whereColumn('e.class_offering_id', 'teacher_assignments.class_offering_id')->selectRaw('COUNT(DISTINCT s.id)'), 'total_students')
            ->with(['classOffering:id,session_id,class_id', 'classOffering.session:id,label', 'classOffering.schoolClass:id,name', 'cohort:id,section_id', 'cohort.section:id,name', 'subjectOffering:id,subject_id', 'subjectOffering.subject:id,code,name']);
    }

    public function assignment(User $actor, int $id): TeacherAssignment
    {
        $record = TeacherAssignment::with(['classOffering:id,session_id,class_id', 'cohort:id,section_id'])->find($id);
        abort_unless($record, 403);
        $scope = ['session_id' => $record->classOffering->session_id, 'class_offering_id' => $record->class_offering_id, 'cohort_id' => $record->cohort_id, 'subject_offering_id' => $record->subject_offering_id, 'section_id' => $record->cohort->section_id];
        abort_unless(TeacherAssignment::query()->accessibleTo($actor, $scope)->whereKey($id)->exists(), 403);

        return $record;
    }

    public function query(User $actor, TeacherAssignment $record): Query
    {
        $scope = ['session_id' => $record->classOffering->session_id, 'class_offering_id' => $record->class_offering_id, 'cohort_id' => $record->cohort_id, 'subject_offering_id' => $record->subject_offering_id, 'section_id' => $record->cohort->section_id];

        return $this->entries($record->subject_offering_id)->where('e.session_id', $scope['session_id'])->where('e.class_offering_id', $scope['class_offering_id'])->where('e.cohort_id', $scope['cohort_id'])
            ->whereExists(TeacherAssignment::query()->accessibleTo($actor, $scope)->whereKey($record->id)->selectRaw('1')->toBase())
            ->select(['s.student_code as student_id', 's.full_name', 'r.roll_number', 'c.name as class', 'sec.name as section']);
    }
}
