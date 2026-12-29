@extends('layouts.admin')
@section('title','Examination Configuration')
@section('preview-note','Database-backed examination management. Operations require authorized scope and current revisions.')
@section('content')
<div class="dashboard-heading"><div><h1 class="page-title">{{ $exam->name }}</h1><p class="page-subtitle">{{ $exam->code }} Â· {{ $exam->status }} Â· Revision {{ $exam->revision }}</p></div><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.examinations') }}">Examinations</a></div>
@if(session('examSaved'))<div class="alert alert-success" role="status">{{ session('examSaved') }}</div>@endif
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="dashboard-panel mb-3"><div class="row g-2"><div class="col-sm-6"><strong>Academic session:</strong> {{ $exam->session->label }}</div><div class="col-sm-6"><strong>Type:</strong> {{ $exam->examType->name }}</div><div class="col-sm-6"><strong>Dates (AD):</strong> {{ $exam->starts_on->format('Y-m-d') }} â€“ {{ $exam->ends_on->format('Y-m-d') }}</div><div class="col-sm-6"><strong>Confirmed BS year:</strong> {{ $exam->symbol_bs_year }}</div></div><p class="small text-secondary mt-2 mb-0">Lifecycle: Draft â†’ Scheduled â†’ In Progress â†’ Marks Entry â†’ Processing â†’ Completed â†’ Archived. Use the explicit lifecycle controls below. Later result-processing transitions remain gated.</p></div>
<x-admin.panel title="Examination Classes" heading-id="exam-classes-heading"><x-slot:count>{{ $classes->total() }} classes</x-slot:count><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Class</th><th>Grading policy</th><th>Subjects</th><th>Action</th></tr></thead><tbody>@forelse($classes as $row)<tr><td>{{ $row->schoolClass->name }}</td><td>{{ $row->gradingPolicy->name }} v{{ $row->gradingPolicy->version }}</td><td>{{ $row->exam_subjects_count }}</td><td><a href="{{ route('admin.examinations.show',$exam) }}?exam_class_id={{ $row->id }}">Subject Configuration</a> / <a href="{{ route('admin.examinations.workflow',[$exam,$row]) }}">Roster & Schedule</a></td></tr>@empty<tr><td colspan="4">No examination classes.</td></tr>@endforelse</tbody></table></div><x-admin.pagination :paginator="$classes" /></x-admin.panel>
@include('admin.partials.examination-lifecycle')
@include('admin.partials.examination-configuration')
@endsection
