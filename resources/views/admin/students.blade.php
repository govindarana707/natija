@extends('layouts.admin')
@section('title','Students')
@section('preview-note','The roster follows the selected academic session. Choose All sessions to find unenrolled students.')
@section('content')
<div data-academic-structure class="students-page">
    <div class="dashboard-heading">
        <h1 class="page-title">Students</h1>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.enrollment-lifecycle') }}">Enrollment Lifecycle</a>
            <a class="btn btn-sm btn-outline-secondary" title="Up to 1,000 rows per export page"
               href="{{ route('admin.exports', ['kind' => 'students'] + array_intersect_key($filters, array_flip(['search', 'status', 'session_id', 'class_id', 'section_label']))) }}">Export Excel</a>
            <a class="btn btn-sm btn-primary" href="{{ route('admin.students.create') }}">Add Student</a>
        </div>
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
        <div class="student-filter-field" @if ($sectionless) hidden @endif>
            <label class="form-label" for="filter-section">Section</label>
            <input id="filter-section" name="section_label" class="form-control form-control-sm" maxlength="40"
                value="{{ $filters['section_label'] ?? '' }}" placeholder="All sections" @disabled($sectionless)>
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

    <x-admin.panel title="Student roster" heading-id="students-heading" class="student-roster">
        <x-slot:count>
            <span class="student-counts">
                <span>Total <strong>{{ $students->total() }}</strong></span>
                <span>Male <strong>{{ $counts->get('male', 0) }}</strong></span>
                <span>Female <strong>{{ $counts->get('female', 0) }}</strong></span>
            </span>
            <span class="visually-hidden">{{ $students->total() }} matching / {{ $total }} students</span>
        </x-slot:count>
        <div class="table-responsive">
            <table class="table align-middle mb-0" aria-labelledby="students-heading">
                <thead>
                    <tr>
                    <th scope="col">Student</th>
                    <th scope="col">Class</th>
                    <th scope="col">Roll</th>
                    <th scope="col">Gender</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="text-end">Actions</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($students as $item)
                    @php($entry = $item->enrollments->first())
                    <tr>
                        <th scope="row">
                            <span class="fw-semibold">{{ $item->full_name }}</span>
                            <span class="student-code">{{ $item->student_code }}</span>
                        </th>
                        <td>
                            @if ($entry)
                                {{ $entry->schoolClass->name }}{{ filled($entry->section_label) ? ' · '.$entry->section_label : '' }}
                            @else
                                <span class="text-secondary">Unenrolled</span>
                            @endif
                        </td>
                        <td class="text-nowrap">{{ $entry?->roll_number ?? '—' }}</td>
                        <td>{{ $item->gender }}</td>
                        <td>
                            {{ $item->status }}
                            @if ($entry && $entry->status !== 'Active')
                                <small class="d-block text-secondary">{{ $entry->status }} enrollment</small>
                            @endif
                        </td>
                        <td class="text-end">
                            <a class="btn btn-sm btn-outline-secondary" data-student-view="{{ $item->id }}"
                                href="{{ route('admin.students.show', [$item->id] + $listFilters) }}"
                                aria-haspopup="dialog" aria-controls="student-details"
                                aria-label="View {{ $item->full_name }}">View</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6">No students match this selection.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($students->hasPages())
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 pt-2 mt-2 border-top">
                <span class="small text-secondary">{{ $students->firstItem() }}–{{ $students->lastItem() }} of {{ $students->total() }} students</span>
                <nav aria-label="Student pages" class="d-flex align-items-center gap-1">
                    @if ($students->previousPageUrl())
                        <a class="btn btn-sm btn-outline-secondary" href="{{ $students->previousPageUrl() }}">Previous</a>
                    @endif
                    @foreach ($students->getUrlRange(max(1, $students->currentPage() - 1), min($students->lastPage(), $students->currentPage() + 1)) as $page => $url)
                        @if ($page === $students->currentPage())
                            <span class="btn btn-sm btn-primary" aria-current="page">{{ $page }}</span>
                        @else
                            <a class="btn btn-sm btn-outline-secondary" href="{{ $url }}" aria-label="Page {{ $page }}">{{ $page }}</a>
                        @endif
                    @endforeach
                    @if ($students->nextPageUrl())
                        <a class="btn btn-sm btn-outline-secondary" href="{{ $students->nextPageUrl() }}">Next</a>
                    @endif
                </nav>
            </div>
        @endif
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
