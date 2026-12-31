@extends('layouts.admin')
@section('title','Students')
@section('preview-note','Database-backed student identity. Enrollment/history is separate and read-only.')
@section('content')
<div data-academic-structure class="students-page">
    <div class="dashboard-heading">
        <div>
            <h1 class="page-title">Students</h1>
            <p class="page-subtitle">Permanent student identity and separate academic records.</p>
        </div>
        <a class="btn btn-primary" href="{{ route('admin.students.create') }}">Add Student</a>
    </div>
    <div class="d-flex flex-wrap gap-2 column-gap-3 small mb-2">
        <a href="{{ route('admin.enrollment-lifecycle') }}">Enrollment Lifecycle</a>
        <a href="{{ route('admin.exports', ['kind' => 'students'] + array_intersect_key($filters, array_flip(['search', 'status', 'session_id', 'class_id', 'section_label']))) }}">Export Students (XLSX, up to 1000 rows per export page)</a>
    </div>
    @if(session('studentRegistered'))<div class="alert alert-success" role="status">{{ session('studentRegistered') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    <form method="GET" action="{{ route('admin.students') }}" class="compact-filters dashboard-panel" data-student-filters>
        <div class="filter-search">
            <label class="form-label" for="student-search">Search students</label>
            <input id="student-search" name="search" type="search" maxlength="150" class="form-control form-control-sm"
                value="{{ $filters['search'] ?? '' }}" placeholder="Student ID or name">
        </div>
        <div class="student-filter-field">
            <label class="form-label" for="filter-session_id">Academic session</label>
            <select id="filter-session_id" name="session_id" class="form-select form-select-sm">
                <option value="">All sessions</option>
                @foreach ($sessions as $session)
                    <option value="{{ $session->id }}" @selected(($filters['session_id'] ?? '') == $session->id)>{{ $session->label }}</option>
                @endforeach
            </select>
        </div>
        <div class="student-filter-field">
            <label class="form-label" for="filter-class_id">Class</label>
            <select id="filter-class_id" name="class_id" class="form-select form-select-sm">
                <option value="">All classes</option>
                @foreach ($classes as $class)
                    <option value="{{ $class->id }}" data-session="{{ $class->session_id }}" data-mode="{{ $class->section_mode }}"
                        @selected(($filters['class_id'] ?? '') == $class->id)>{{ $class->name }} ({{ $sessions->get($class->session_id)?->label }})</option>
                @endforeach
            </select>
        </div>
        <div class="student-filter-field">
            <label class="form-label" for="filter-section">Section label</label>
            <input id="filter-section" name="section_label" class="form-control form-control-sm" maxlength="40"
                value="{{ $filters['section_label'] ?? '' }}" placeholder="{{ $sectionless ? 'Sectionless' : 'All sections' }}" @disabled($sectionless)>
        </div>
        <div class="filter-status">
            <label class="form-label" for="student-status">Identity status</label>
            <select id="student-status" name="status" class="form-select form-select-sm">
                <option value="">All statuses</option>
                @foreach (['Active', 'Archived'] as $status)
                    <option @selected(($filters['status'] ?? '') === $status)>{{ $status }}</option>
                @endforeach
            </select>
        </div>
        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-sm btn-primary">Filter</button>
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.students') }}">Reset</a>
        </div>
    </form>

    <x-admin.panel title="Students" heading-id="students-heading">
        <x-slot:count>{{ $students->total() }} matching / {{ $total }} students</x-slot:count>
        <div class="table-responsive">
            <table class="table align-middle mb-0" aria-labelledby="students-heading">
                <thead>
                    <tr><th scope="col">Student ID</th><th scope="col">Name</th><th scope="col">Status</th><th scope="col">Actions</th></tr>
                </thead>
                <tbody>
                    @forelse ($students as $item)
                        <tr>
                            <td>{{ $item->student_code }}</td>
                            <td>{{ $item->full_name }}</td>
                            <td>{{ $item->status }}</td>
                            <td>
                                <a class="btn btn-sm btn-outline-secondary" data-student-view="{{ $item->id }}"
                                    href="{{ route('admin.students.show', [$item->id] + $listFilters) }}"
                                    aria-haspopup="dialog" aria-controls="student-details"
                                    aria-label="View {{ $item->full_name }}">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4">No students match this selection.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-admin.pagination :paginator="$students" />
    </x-admin.panel>
    @include('admin.partials.student-registration')
</div>

<div class="modal fade" id="student-details" tabindex="-1" aria-labelledby="student-detail" aria-hidden="true"
    data-list-url="{{ route('admin.students', $listFilters) }}">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            @if ($detail && !isset($correcting) && !$errors->studentCorrection->any())
                @include('admin.partials.student-details')
            @endif
        </div>
    </div>
</div>
@endsection
