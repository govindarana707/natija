@extends('layouts.admin')
@section('title', 'Teacher Assignments')
@section('preview-note', 'Official assignment records / Historical responsibility is preserved.')
@section('content')
<div class="subjects-page" data-academic-structure>
    <div class="dashboard-heading"><div><h1 class="page-title">Teacher Assignments</h1><p class="page-subtitle">Teacher responsibility and retained assignment history.</p></div><a class="btn btn-primary" href="{{ route('admin.assignments.create') }}">Add Assignment</a></div>
    @if(session('assignmentSaved'))<p class="small" role="status">{{ session('assignmentSaved') }}</p>@endif
    <form method="get" action="{{ route('admin.assignments') }}" class="compact-filters dashboard-panel">
        <div class="filter-search"><label class="form-label" for="assignment-search">Search</label><input id="assignment-search" name="search" class="form-control form-control-sm" value="{{ $filters['search'] ?? '' }}" maxlength="150" placeholder="Teacher or subject"></div>
        <div class="filter-status"><label class="form-label" for="assignment-session">Academic session</label><select id="assignment-session" name="session_id" class="form-select form-select-sm"><option value="">All sessions</option>@foreach($sessions as $session)<option value="{{ $session->id }}" @selected(($filters['session_id'] ?? '') == $session->id)>{{ $session->label }}</option>@endforeach</select></div>
        <div class="filter-status"><label class="form-label" for="assignment-status">Status</label><select id="assignment-status" name="status" class="form-select form-select-sm"><option value="">All statuses</option>@foreach(['Planned','Active','Ended','Cancelled'] as $status)<option @selected(($filters['status'] ?? '') === $status)>{{ $status }}</option>@endforeach</select></div>
        <button class="btn btn-sm btn-primary">Filter</button><a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.assignments') }}">Reset</a>
    </form>
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <x-admin.panel title="Assignments" heading-id="assignments-heading"><x-slot:count>{{ $assignments->total() }} matching / {{ $total }} assignments</x-slot:count>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0"><caption class="visually-hidden">Official teacher assignment history. Effective dates are UTC.</caption><thead><tr><th>Session</th><th>Teacher</th><th>Class</th><th>Section</th><th>Responsibility</th><th>Effective interval (UTC)</th><th>Status</th><th>Action</th></tr></thead><tbody>
        @forelse($assignments as $assignment)<tr><td>{{ $assignment->schoolClass->session->label }}</td><td>{{ $assignment->teacher->teacher_code }} / {{ $assignment->teacher->full_name }}</td><td>{{ $assignment->schoolClass->name }}</td><td>{{ $assignment->section_label ?: 'Sectionless' }}</td><td>
            @if ($assignment->subject_id === null)
                <strong class="text-primary">Class Teacher</strong>
            @else
                <span class="small text-secondary">Subject Teacher · </span>{{ $assignment->subject->code }} / {{ $assignment->subject->name }}
            @endif
        </td><td>{{ $assignment->starts_at->format('Y-m-d H:i:s') }} / {{ $assignment->ends_at?->format('Y-m-d H:i:s') ?? 'Open' }}</td><td>{{ $assignment->status }}</td><td>@if($assignment->status === 'Planned')<details><summary>Manage</summary><form method="POST" action="{{ route('admin.assignments.lifecycle', $assignment) }}">@csrf<input type="hidden" name="expected_updated_at" value="{{ $assignment->updated_at->format('Y-m-d H:i:s.u') }}"><label class="form-label" for="assignment-reason-{{ $assignment->id }}">Reason</label><input id="assignment-reason-{{ $assignment->id }}" name="reason" class="form-control form-control-sm" maxlength="500" required><label class="small"><input type="checkbox" name="confirmed" value="1" required> Confirm operation</label><div class="d-flex gap-2"><button name="action" value="activate" class="btn btn-sm btn-primary">Activate</button><button name="action" value="cancel" class="btn btn-sm btn-outline-secondary">Cancel Planned</button></div></form></details>@elseif($assignment->status === 'Active')<details><summary>End / Reassign</summary><form method="POST" action="{{ route('admin.assignments.lifecycle',$assignment) }}">@csrf<input type="hidden" name="expected_updated_at" value="{{ $assignment->updated_at->format('Y-m-d H:i:s.u') }}"><label class="form-label" for="handoff-teacher-{{ $assignment->id }}">Replacement (reassignment only)</label><select class="form-select form-select-sm" id="handoff-teacher-{{ $assignment->id }}" name="replacement_teacher_user_id"><option value="">No replacement for ending</option>@foreach($eligibleTeachers as $candidate)<option value="{{ $candidate->id }}">{{ $candidate->teacher_code }} / {{ $candidate->full_name }}</option>@endforeach</select><label class="form-label" for="handoff-reason-{{ $assignment->id }}">Reason</label><input class="form-control form-control-sm" id="handoff-reason-{{ $assignment->id }}" name="reason" maxlength="500" required><label class="small"><input type="checkbox" name="confirmed" value="1" required> Confirm current-time handoff.</label><div class="d-flex gap-2"><button class="btn btn-sm btn-outline-secondary" name="action" value="end">{{ $assignment->subject_id === null ? 'Remove Class Teacher' : 'End Assignment' }}</button><button class="btn btn-sm btn-primary" name="action" value="reassign">Reassign</button></div></form></details>@else—@endif</td></tr>
        @empty<tr><td colspan="8" class="text-secondary">No assignments match this selection.</td></tr>@endforelse
        </tbody></table></div>
        {{ $assignments->links() }}
    </x-admin.panel>
    @include('admin.partials.class-teacher')
    @if(isset($creating)) @include('admin.partials.assignment-creation') @endif
</div>
@endsection
