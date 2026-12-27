@extends('layouts.admin')
@section('title', 'Classes & Sections')
@section('preview-note', 'Database-backed academic structure. Historical edits and conversions are restricted.')
@section('content')
<div data-academic-structure class="classes-page">
    <div class="dashboard-heading"><div><h1 class="page-title">Classes &amp; Sections</h1><p class="page-subtitle">Reusable masters and session-wise academic structure.</p></div><div class="dashboard-actions">@if (isset($editingMaster))<a class="btn btn-outline-secondary" href="{{ route('admin.classes') }}">Back to Classes &amp; Sections</a>@else<button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#class-master-editor">Add Class</button><button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#section-master-editor">Add Section</button>@endif</div></div>
    @if (session('academicSaved'))<div class="alert alert-success" role="status">{{ session('academicSaved') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form method="GET" action="{{ route('admin.classes') }}" class="compact-filters dashboard-panel">
        <div class="filter-status"><label class="form-label" for="class-session">Academic session</label><select name="session_id" id="class-session" class="form-select form-select-sm"><option value="">All sessions</option>@foreach ($sessions as $session)<option value="{{ $session->id }}" @selected(($filters['session_id'] ?? '') == $session->id)>{{ $session->label }}</option>@endforeach</select><span class="small text-secondary">Most recent 100 sessions</span></div>
        <div class="filter-search"><label class="form-label" for="class-search">Search classes or sections</label><input name="search" id="class-search" class="form-control form-control-sm" type="search" maxlength="60" value="{{ $filters['search'] ?? '' }}" placeholder="Class or section name"></div>
        <button class="btn btn-sm btn-primary" type="submit">Filter</button><a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.classes') }}">Reset</a>
    </form>
    <x-admin.panel title="Classes" heading-id="classes-heading">
        <x-slot:count>{{ $classes->total() }} matching / {{ $totals['classes'] }} classes</x-slot:count>
        <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Class masters"><table class="table align-middle mb-0"><thead><tr><th scope="col">Class</th><th scope="col">Order</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead><tbody>
            @forelse ($classes as $class)<tr><th scope="row">{{ $class->name }}</th><td>{{ $class->display_order }}</td><td>{{ $class->is_active ? 'Active' : 'Archived' }}</td><td>@if ($class->is_active && $class->class_offerings_count === 0)<a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.masters.edit', ['class', $class->id]) }}">Edit</a>@else<span class="small text-secondary">Read-only</span>@endif</td></tr>@empty<tr><td colspan="4" class="text-center text-secondary py-3">No classes match this selection.</td></tr>@endforelse
        </tbody></table></div><x-admin.pagination :paginator="$classes" />
    </x-admin.panel>
    <x-admin.panel title="Sections" heading-id="sections-heading">
        <x-slot:count>{{ $sections->total() }} matching / {{ $totals['sections'] }} sections</x-slot:count>
        <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Section masters"><table class="table align-middle mb-0"><thead><tr><th scope="col">Section</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead><tbody>
            @forelse ($sections as $section)<tr><th scope="row">{{ $section->name }}</th><td>{{ $section->is_active ? 'Active' : 'Archived' }}</td><td>@if ($section->is_active && $section->cohorts_count === 0)<a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.masters.edit', ['section', $section->id]) }}">Edit</a>@else<span class="small text-secondary">Read-only</span>@endif</td></tr>@empty<tr><td colspan="3" class="text-center text-secondary py-3">No sections match this selection.</td></tr>@endforelse
        </tbody></table></div><x-admin.pagination :paginator="$sections" />
    </x-admin.panel>
    @include('admin.partials.master-form', ['kind' => 'class'])
    @include('admin.partials.master-form', ['kind' => 'section'])
</div>
@endsection
