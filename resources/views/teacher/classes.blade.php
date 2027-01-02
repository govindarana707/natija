@extends('layouts.admin')
@section('title','My Classes & Subjects')
@section('preview-note','Read-only current assignments and authorized student rosters.')
@section('sidebar')<x-teacher.sidebar />@endsection
@section('staff-header')<x-admin.header :school="$preview['school']" :year="$preview['year']" role="Teacher" :dashboard="route('teacher.dashboard')" />@endsection
@section('content')
<div><div class="dashboard-heading"><div><h1 class="page-title">{{ isset($dashboard) ? 'Teacher Dashboard' : 'My Classes & Subjects' }}</h1><p class="page-subtitle">Open an assigned roster or review class results.</p></div>
        <div class="dashboard-actions">
            @if (isset($dashboard) && $options->contains(fn ($record) => $record->subject_id !== null))
                <a class="btn btn-sm btn-primary" data-marks-url="{{ route('teacher.marks-entry') }}" href="{{ route('teacher.marks-entry') }}">Marks Entry</a>
            @endif
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('teacher.examinations') }}">Examinations</a>
        </div>
    </div>
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<form class="compact-filters dashboard-panel mb-3" method="GET" action="{{ route('teacher.classes') }}">
<div class="filter-status"><label class="form-label" for="teacher-session">Academic session</label><select id="teacher-session" name="session_id" class="form-select form-select-sm"><option value="">All assigned sessions</option>@foreach($options->pluck('schoolClass.session')->unique('id') as $session)<option value="{{ $session->id }}" @selected(($filters['session_id']??'')==$session->id)>{{ $session->label }}</option>@endforeach</select></div>
<div class="filter-status"><label class="form-label" for="teacher-class">Class</label><select id="teacher-class" name="class_id" class="form-select form-select-sm"><option value="">All assigned classes</option>@foreach($options->pluck('schoolClass')->unique('id') as $class)<option value="{{ $class->id }}" @selected(($filters['class_id']??'')==$class->id)>{{ $class->name }}</option>@endforeach</select></div><button class="btn btn-sm btn-primary">Filter</button><a class="btn btn-sm btn-outline-secondary" href="{{ route('teacher.classes') }}">Reset</a></form>
<x-admin.panel title="Assigned Classes & Subjects" heading-id="teacher-classes-heading"><x-slot:count>{{ $assignments->total() }} assignments</x-slot:count><div class="table-responsive" tabindex="0" role="region" aria-label="Teacher assignments"><table class="table table-sm align-middle"><thead><tr><th>Class</th><th>Section</th><th>Subject Code</th><th>Subject Name</th><th class="text-end">Total Students</th><th>Action</th></tr></thead><tbody>@forelse($assignments as $assignment)<tr><td>{{ $assignment->schoolClass->name }}</td><td>{{ $assignment->section_label?:'Sectionless' }}</td>@if ($assignment->subject_id === null)
                <td colspan="2"><strong class="text-primary">Class Teacher</strong></td>
            @else
                <td>{{ $assignment->subject->code }}</td><td>{{ $assignment->subject->name }}</td>
            @endif<td class="text-end">{{ $assignment->total_students }}</td><td><a class="btn btn-sm btn-outline-secondary" href="{{ route('teacher.roster',$assignment->id) }}">View Roster</a>
                @if ($assignment->subject_id === null)
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('teacher.class-results', $assignment->id) }}">Results &amp; Merit</a>
                @endif
            </td></tr>@empty<tr><td colspan="6">No current assignments match these filters.</td></tr>@endforelse</tbody></table></div><x-admin.pagination :paginator="$assignments" /><p class="small text-secondary mt-2 mb-0">Counts include current eligible enrollments in each assignment.</p></x-admin.panel></div>
@endsection
