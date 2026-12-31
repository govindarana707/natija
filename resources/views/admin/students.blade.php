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
                            <td><a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.students.show', [$item->id] + $filters) }}">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="4">No students match this selection.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-admin.pagination :paginator="$students" />
    </x-admin.panel>
@if($detail)<x-admin.panel title="Student details" heading-id="student-detail"><a class="btn btn-sm btn-outline-secondary mb-2" href="{{ route('admin.students.correct',$detail->id) }}">Correct Identity</a><h3 class="fs-6">Student identity</h3><dl class="row">@foreach(['student_code'=>'Student ID','full_name'=>'Full name','dob'=>'Date of birth (AD)','gender'=>'Gender','admission_date'=>'Admission date (AD)','guardian_name'=>'Guardian name','guardian_contact'=>'Guardian contact','student_contact'=>'Student contact','address'=>'Address','email'=>'Email','status'=>'Identity status'] as $field=>$label)<dt class="col-sm-4">{{ $label }}</dt><dd class="col-sm-8">{{ $detail->$field instanceof \DateTimeInterface ? $detail->$field->format('Y-m-d') : ($detail->$field??'Not provided') }}</dd>@endforeach</dl>@include('admin.partials.student-enrollment')<h3 class="fs-6">Academic enrollment/history</h3><p class="small text-secondary">Session enrollment and roll numbers are separate from the permanent Student ID. Lifecycle changes require explicit preview, confirmation and readiness checks.</p><div class="table-responsive"><table class="table"><thead><tr><th>Session</th><th>Class</th><th>Section</th><th>Roll No.</th><th>Status</th><th>Start (AD)</th><th>End (AD)</th><th>Action</th></tr></thead><tbody>@forelse($history as $entry)<tr><td>{{ $entry->session->label }}</td><td>{{ $entry->schoolClass->name }}</td><td>{{ $entry->section_label?:'Sectionless' }}</td><td>{{ $entry->roll_number }}</td><td>{{ $entry->status }}</td><td>{{ $entry->starts_on->format('Y-m-d') }}</td><td>{{ $entry->ends_on?->format('Y-m-d')??'Open' }}</td><td>@if($entry->status==='Pending')<form method="POST" action="{{ route('admin.students.enrollment.activate',[$detail->id,$entry->id]) }}">@csrf<label class="small"><input type="checkbox" name="confirmation" value="1" required> Confirm activation</label><button class="btn btn-sm btn-outline-primary">Activate</button></form>@elseif($entry->status==='Active')<details><summary>Withdraw</summary><form method="POST" action="{{ route('admin.students.enrollment.withdraw',[$detail->id,$entry->id]) }}">@csrf<input type="hidden" name="expected_revision" value="{{ $entry->revision }}"><label class="small" for="withdraw-reason-{{ $entry->id }}">Withdrawal reason</label><input id="withdraw-reason-{{ $entry->id }}" name="reason" class="form-control form-control-sm" required maxlength="500"><label class="small"><input type="checkbox" name="confirmation" value="1" required> Confirm withdrawal today (Kathmandu)</label><button class="btn btn-sm btn-outline-secondary">Withdraw</button></form></details>@else Read-only @endif</td></tr>@empty<tr><td colspan="8">No academic enrollments recorded.</td></tr>@endforelse</tbody></table></div><x-admin.pagination :paginator="$history" /></x-admin.panel>@endif
@include('admin.partials.student-registration')
</div>
@endsection
