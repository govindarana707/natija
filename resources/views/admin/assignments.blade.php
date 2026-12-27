@extends('layouts.admin')
@section('title', 'Subject Assignments')
@section('preview-note', 'Official assignment records / Historical responsibility is preserved.')
@section('content')
<div class="subjects-page" data-academic-structure>
    <div class="dashboard-heading"><div><h1 class="page-title">Subject Assignments</h1><p class="page-subtitle">Teacher responsibility and retained assignment history.</p></div><a class="btn btn-primary" href="{{ route('admin.assignments.create') }}">Add Assignment</a></div>
    @if(session('assignmentSaved'))<p class="small" role="status">{{ session('assignmentSaved') }}</p>@endif
    <form method="get" action="{{ route('admin.assignments') }}" class="compact-filters dashboard-panel">
        <div class="filter-search"><label class="form-label" for="assignment-search">Search</label><input id="assignment-search" name="search" class="form-control form-control-sm" value="{{ $filters['search'] ?? '' }}" maxlength="150" placeholder="Teacher or subject"></div>
        <div class="filter-status"><label class="form-label" for="assignment-session">Academic session</label><select id="assignment-session" name="session_id" class="form-select form-select-sm"><option value="">All sessions</option>@foreach($sessions as $session)<option value="{{ $session->id }}" @selected(($filters['session_id'] ?? '') == $session->id)>{{ $session->label }}</option>@endforeach</select></div>
        <div class="filter-status"><label class="form-label" for="assignment-status">Status</label><select id="assignment-status" name="status" class="form-select form-select-sm"><option value="">All statuses</option>@foreach(['Planned','Active','Ended','Cancelled'] as $status)<option @selected(($filters['status'] ?? '') === $status)>{{ $status }}</option>@endforeach</select></div>
        <button class="btn btn-sm btn-primary">Filter</button><a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.assignments') }}">Reset</a>
    </form>
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <x-admin.panel title="Assignments" heading-id="assignments-heading"><x-slot:count>{{ $assignments->total() }} matching / {{ $total }} assignments</x-slot:count>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0"><caption class="visually-hidden">Official teacher assignment history. Effective dates are UTC.</caption><thead><tr><th>Session</th><th>Teacher</th><th>Class</th><th>Section</th><th>Subject</th><th>Effective interval (UTC)</th><th>Status</th><th>Action</th></tr></thead><tbody>
        @forelse($assignments as $assignment)<tr><td>{{ $assignment->classOffering->session->label }}</td><td>{{ $assignment->teacher->teacher_code }} / {{ $assignment->teacher->full_name }}</td><td>{{ $assignment->classOffering->schoolClass->name }}</td><td>{{ $assignment->cohort->section?->name ?? 'Sectionless' }}</td><td>{{ $assignment->subjectOffering->subject->code }} / {{ $assignment->subjectOffering->subject->name }}</td><td>{{ $assignment->starts_at->format('Y-m-d H:i:s') }} / {{ $assignment->ends_at?->format('Y-m-d H:i:s') ?? 'Open' }}</td><td>{{ $assignment->status }}</td><td>@if($assignment->status === 'Planned')<details><summary>Manage</summary><form method="POST" action="{{ route('admin.assignments.lifecycle', $assignment) }}">@csrf<input type="hidden" name="expected_updated_at" value="{{ $assignment->updated_at->format('Y-m-d H:i:s.u') }}"><label class="form-label" for="assignment-reason-{{ $assignment->id }}">Reason</label><input id="assignment-reason-{{ $assignment->id }}" name="reason" class="form-control form-control-sm" maxlength="500" required><label class="small"><input type="checkbox" name="confirmed" value="1" required> Confirm operation</label><div class="d-flex gap-2"><button name="action" value="activate" class="btn btn-sm btn-primary">Activate</button><button name="action" value="cancel" class="btn btn-sm btn-outline-secondary">Cancel Planned</button></div></form></details>@elseif($assignment->status === 'Active')<span class="small text-secondary">Ending/reassignment await marks readiness.</span>@else—@endif</td></tr>
        @empty<tr><td colspan="8" class="text-secondary">No assignments match this selection.</td></tr>@endforelse
        </tbody></table></div>
        {{ $assignments->links() }}
    </x-admin.panel>
    @if(isset($creating)) @include('admin.partials.assignment-creation') @endif
</div>
@endsection
