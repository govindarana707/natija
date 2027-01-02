@extends('layouts.admin')
@section('title','Assigned Student Roster')
@section('preview-note','Read-only assigned roster. Symbols and marks belong to their examination modules.')
@section('sidebar')<x-teacher.sidebar />@endsection
@section('staff-header')<x-admin.header :school="$preview['school']" :year="$preview['year']" role="Teacher" :dashboard="route('teacher.dashboard')" />@endsection
@section('content')
<div class="dashboard-heading"><div><h1 class="page-title">Assigned Student Roster</h1><p class="page-subtitle">{{ $record->schoolClass->name }} · {{ $record->section_label ?: 'Sectionless' }} · {{ $record->subject_id === null ? 'Class Teacher' : 'Subject Teacher' }}</p></div>@if ($record->subject_id === null)
        <a class="btn btn-sm btn-outline-primary" href="{{ route('teacher.class-results', $record->id) }}">Results &amp; Merit</a>
    @endif
    <a class="btn btn-sm btn-outline-secondary" href="{{ route('teacher.classes') }}">Back to My Classes &amp; Subjects</a></div>
<p class="small"><a href="{{ route('teacher.exports',['kind'=>'students','assignment_id'=>request()->route('assignment')]) }}">Export Assigned Roster (XLSX)</a></p>
<x-admin.panel title="Students" heading-id="teacher-roster-heading"><x-slot:count>{{ $rows->total() }} students</x-slot:count><div class="table-responsive" tabindex="0" role="region" aria-label="Assigned students"><table class="table table-sm align-middle"><thead><tr><th>Student ID</th><th>Full Name</th><th>Roll No.</th><th>Class</th><th>Section</th></tr></thead><tbody>@forelse($rows as $row)<tr><td>{{ $row->student_id }}</td><td>{{ $row->full_name }}</td><td>{{ $row->roll_number??'Not allocated' }}</td><td>{{ $row->class }}</td><td>{{ $row->section?:'Sectionless' }}</td></tr>@empty<tr><td colspan="5">No currently eligible students in this assigned scope.</td></tr>@endforelse</tbody></table></div><x-admin.pagination :paginator="$rows" /></x-admin.panel>
@endsection
