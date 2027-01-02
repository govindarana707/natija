<?php

namespace App\Services\Teachers;

use App\Models\Teacher;
use App\Models\TeacherAssignment;
use Illuminate\Support\Facades\DB;

final class AssignmentDirectory
{
    public function records(array $filters, string $tab): array
    {
        $query = TeacherAssignment::query()
            ->select(['id', 'teacher_user_id', 'class_id', 'section_label', 'subject_id', 'status', 'starts_at', 'ends_at', 'updated_at'])
            ->with(['teacher:id,teacher_code,full_name', 'schoolClass:id,session_id,name', 'schoolClass.session:id,label', 'subject:id,code,name']);

        if ($tab === 'history') {
            $query->whereIn('status', ['Ended', 'Cancelled']);
        } else {
            $query->whereNotNull('subject_id')->whereIn('status', ['Active', 'Planned']);
        }
        $total = (clone $query)->count();
        if ($filters['session_id'] ?? null) {
            $query->whereHas('schoolClass', fn ($q) => $q->where('session_id', $filters['session_id']));
        }
        foreach (['class_id', 'teacher_user_id', 'subject_id', 'status'] as $field) {
            if ($filters[$field] ?? null) {
                $query->where($field, $filters[$field]);
            }
        }
        if (filled($filters['search'] ?? null)) {
            $term = $filters['search'];
            $query->where(fn ($q) => $q->whereHas('teacher', fn ($t) => $t->whereRaw('LOCATE(?,full_name)>0', [$term])->orWhereRaw('LOCATE(?,teacher_code)>0', [$term]))
                ->orWhereHas('subject', fn ($s) => $s->whereRaw('LOCATE(?,code)>0', [$term])->orWhereRaw('LOCATE(?,name)>0', [$term])));
        }
        $assignments = $query->orderByDesc('starts_at')->orderByDesc('id')->paginate(15);

        return compact('assignments', 'total');
    }

    public function responsibilities(array $filters): array
    {
        // Section labels are scalar. Keep known scopes even after a duty ends or a student leaves.
        $sections = DB::table('enrollments')->select('class_id', 'section_label')
            ->union(DB::table('teacher_assignments')->select('class_id', 'section_label'));
        $current = TeacherAssignment::whereNull('subject_id')->where('status', 'Active')
            ->select(['id', 'teacher_user_id', 'class_id', 'section_label', 'starts_at', 'ends_at', 'updated_at']);
        $query = DB::table('classes as c')
            ->join('academic_sessions as s', 's.id', '=', 'c.session_id')
            ->leftJoinSub($sections, 'scope', 'scope.class_id', '=', 'c.id')
            ->leftJoinSub($current, 'duty', function ($join) {
                $join->on('duty.class_id', '=', 'c.id')->on('duty.section_label', '=', 'scope.section_label');
            })
            ->leftJoinSub(Teacher::select('id', 'teacher_code', 'full_name'), 'staff', 'staff.id', '=', 'duty.teacher_user_id')
            ->where(fn ($q) => $q->whereNotNull('duty.id')
                ->orWhere(fn ($q) => $q->where('s.status', 'Active')->where('c.status', 'Active')))
            ->select(['c.id as class_id', 'c.name', 'c.section_mode', 's.id as session_id', 's.label', 'scope.section_label',
                'duty.id', 'duty.teacher_user_id', 'duty.starts_at', 'duty.ends_at', 'duty.updated_at', 'staff.teacher_code', 'staff.full_name']);

        if ($filters['session_id'] ?? null) {
            $query->where('c.session_id', $filters['session_id']);
        }
        if ($filters['class_id'] ?? null) {
            $query->where('c.id', $filters['class_id']);
        }
        if ($filters['teacher_user_id'] ?? null) {
            $query->where('duty.teacher_user_id', $filters['teacher_user_id']);
        }
        if (filled($filters['search'] ?? null)) {
            $query->where(fn ($q) => $q->whereRaw('LOCATE(?,staff.full_name)>0', [$filters['search']])
                ->orWhereRaw('LOCATE(?,staff.teacher_code)>0', [$filters['search']]));
        }

        $counts = (clone $query)->select([])->selectRaw('COUNT(duty.id) as assigned, COUNT(*) - COUNT(duty.id) as unassigned')
            ->first();
        if (($filters['status'] ?? null) === 'Assigned') {
            $query->whereNotNull('duty.id');
        } elseif (($filters['status'] ?? null) === 'Unassigned') {
            $query->whereNull('duty.id');
        }
        $assignments = $query->orderByDesc('s.starts_on')->orderBy('c.display_order')->orderBy('c.id')->orderBy('scope.section_label')
            ->paginate(15);

        return compact('assignments', 'counts');
    }
}
