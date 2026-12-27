@extends('layouts.admin')
@section('title','Examination Roster')
@section('preview-note','Read-only confirmed examination roster / Current assignment authorization is revalidated on every request.')
@section('sidebar')<x-teacher.sidebar />@endsection
@section('staff-header')<x-admin.header :school="$preview['school']" :year="$preview['year']" role="Teacher" :dashboard="route('teacher.dashboard')" />@endsection
@section('content')
<div class="dashboard-heading"><div><h1 class="page-title">{{ $subject->examClass->examination->name }}</h1><p class="page-subtitle">{{ $subject->name_snapshot }} / {{ $scope->classOffering->schoolClass->name }} / {{ $scope->cohort->section?->name??'Sectionless' }}</p></div><a class="btn btn-sm btn-outline-secondary" href="{{ route('teacher.examinations') }}">Examinations</a></div>
<x-admin.panel title="Applicable Students" heading-id="teacher-exam-roster"><x-slot:count>{{ $students->total() }} students</x-slot:count><div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Student ID</th><th>Name</th><th>Roll</th><th>Symbol</th></tr></thead><tbody>@forelse($students as $student)<tr><td>{{ $student->student_code }}</td><td>{{ $student->full_name }}</td><td>{{ $student->roll_snapshot??'Not allocated' }}</td><td>{{ $student->symbol??'Not allocated' }}</td></tr>@empty<tr><td colspan="4">No applicable students in this assigned cohort.</td></tr>@endforelse</tbody></table></div><x-admin.pagination :paginator="$students" /></x-admin.panel>
@endsection
