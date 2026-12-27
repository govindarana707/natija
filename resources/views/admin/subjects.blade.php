@extends('layouts.admin')
@section('title','Subjects')
@section('preview-note','Database-backed subjects. Referenced masters are read-only.')
@section('content')
<div data-academic-structure>
<div class="dashboard-heading"><div><h1 class="page-title">Subjects</h1><p class="page-subtitle">Subject catalog and academic curriculum.</p></div><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#subject-master-editor">Add Subject</button></div>
@if(session('academicSaved'))<div class="alert alert-success" role="status">{{ session('academicSaved') }}</div>@endif
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<form class="compact-filters dashboard-panel" method="GET" action="{{ route('admin.subjects') }}"><div><label for="subject-search" class="form-label">Search subjects</label><input id="subject-search" name="search" class="form-control form-control-sm" maxlength="150" value="{{ $filters['search']??'' }}"></div><button class="btn btn-sm btn-primary">Filter</button><a href="{{ route('admin.subjects') }}" class="btn btn-sm btn-outline-secondary">Reset</a></form>
<x-admin.panel title="Subjects" heading-id="subjects-heading"><x-slot:count>{{ $subjects->total() }} matching / {{ $total }} subjects</x-slot:count><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Subject Code</th><th>Subject Name</th><th>Status</th><th>Action</th></tr></thead><tbody>@forelse($subjects as $item)<tr><td>{{ $item->code }}</td><td>{{ $item->name }}</td><td>{{ $item->is_active?'Active':'Archived' }}</td><td>@if($item->is_active && $item->subject_offerings_count==0)<a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.subjects.edit',$item) }}">Edit</a>@else Read-only @endif</td></tr>@empty<tr><td colspan="4">No subjects match this selection.</td></tr>@endforelse</tbody></table></div><x-admin.pagination :paginator="$subjects" /></x-admin.panel>
@include('admin.partials.master-form',['kind'=>'subject'])
</div>
@endsection
