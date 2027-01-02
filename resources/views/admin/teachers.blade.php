@extends('layouts.admin')
@section('title','Teachers')
@section('preview-note', '')
@section('content')
<div data-academic-structure class="subjects-page"><div class="dashboard-heading"><div><h1 class="page-title">Teachers</h1><p class="page-subtitle">Official identity and professional records.</p></div><a class="btn btn-primary" href="{{ route('admin.teachers.create') }}">Add Teacher</a></div>
@if(session('teacherRegistered'))<div class="alert alert-success" role="status">{{ session('teacherRegistered') }}</div>@endif
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<form class="compact-filters dashboard-panel" method="GET" action="{{ route('admin.teachers') }}"><div class="filter-search"><label for="teacher-search" class="form-label">Search teachers</label><input id="teacher-search" name="search" class="form-control form-control-sm" maxlength="150" value="{{ $filters['search']??'' }}" placeholder="ID, name, email or contact"></div><div class="filter-status"><label for="teacher-status" class="form-label">Employment status</label><select id="teacher-status" name="status" class="form-select form-select-sm"><option value="">All statuses</option>@foreach(['Active','OnLeave','Left','Retired'] as $status)<option @selected(($filters['status']??'')===$status)>{{ $status }}</option>@endforeach</select></div>
    <div class="filter-status">
        <label for="teacher-session" class="form-label">Academic session</label>
        <select id="teacher-session" name="session_id" class="form-select form-select-sm">
            @if (!$sessionId)
                <option value="">No active session</option>
            @endif
            @foreach ($sessions as $session)
                <option value="{{ $session->id }}" @selected($session->id == $sessionId)>{{ $session->label }}</option>
            @endforeach
        </select>
    </div>
    <div class="filter-status">
        <label for="class-teacher" class="form-label">Class Teacher</label>
        <select id="class-teacher" name="class_teacher" class="form-select form-select-sm">
            <option value="">All teachers</option>
            <option value="assigned" @selected(($filters['class_teacher'] ?? '') === 'assigned')>Assigned</option>
            <option value="unassigned" @selected(($filters['class_teacher'] ?? '') === 'unassigned')>Unassigned</option>
        </select>
    </div>
    <button class="btn btn-sm btn-primary">Filter</button><a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.teachers') }}">Reset</a></form>
<x-admin.panel title="Teachers" heading-id="teachers-heading"><x-slot:count>{{ $teachers->total() }} matching / {{ $total }} teachers</x-slot:count><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Teacher ID</th><th>Name</th><th>Contact</th><th>Email</th><th>Status</th><th>Class Teacher</th><th>Actions</th></tr></thead><tbody>@forelse($teachers as $row)<tr><td>{{ $row->teacher_code }}</td><td>{{ $row->full_name }}</td><td>{{ $row->phone }}</td><td>{{ $row->email??'Not provided' }}</td><td>{{ $row->employment_status }}</td>
    <td class="small">
        @forelse ($row->teacherAssignments as $duty)
            <span class="text-nowrap">{{ $duty->schoolClass->name }}@if (filled($duty->section_label)) · {{ $duty->section_label }}@endif</span>@unless ($loop->last), @endunless
        @empty
            <span class="text-secondary">Not assigned</span>
        @endforelse
    </td>
    <td><a class="btn btn-sm btn-outline-secondary" data-teacher-view="{{ $row->teacher_code }}" aria-controls="teacher-details" aria-haspopup="dialog" aria-label="View {{ $row->full_name }}" href="{{ route('admin.teachers.show', ['teacher' => $row->teacher_code] + $listFilters) }}">View</a></td></tr>@empty<tr><td colspan="7">No teachers match this selection.</td></tr>@endforelse</tbody></table></div><x-admin.pagination :paginator="$teachers" /></x-admin.panel>
@include('admin.partials.teacher-registration')
</div>
<div class="modal fade teacher-profile" id="teacher-details" tabindex="-1" aria-labelledby="teacher-details-title" aria-hidden="true"
     data-list-url="{{ route('admin.teachers', $listFilters) }}">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            @if ($detail)
                @include('admin.partials.teacher-details')
            @endif
        </div>
    </div>
</div>
@endsection
