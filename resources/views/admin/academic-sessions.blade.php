@extends('layouts.admin')
@section('title', 'Academic Sessions')
@section('preview-note', 'Database-backed academic sessions - Editing and lifecycle actions are not available yet.')
@section('content')
<div>
    <div class="dashboard-heading">
        <div><h1 class="page-title">Academic Sessions</h1><p class="page-subtitle">Academic session labels use BS; dates use AD.</p></div>
        <div class="dashboard-actions"><button class="btn btn-primary" type="button" disabled title="Creation integration pending">Add Session</button></div>
    </div>
    @if ($errors->any())
    <div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <section class="dashboard-panel" aria-label="Sessions">
        <form method="GET" action="{{ route('admin.academic-sessions') }}" class="compact-filters">
            <div class="filter-search"><label class="form-label" for="session-search">Search sessions</label><input name="search" class="form-control form-control-sm" type="search" id="session-search" maxlength="30" value="{{ $filters['search'] ?? '' }}" placeholder="Search by session label"></div>
            <div class="filter-status"><label class="form-label" for="session-filter">Status</label><select name="status" id="session-filter" class="form-select form-select-sm"><option value="">All statuses</option>@foreach (['Planned', 'Active', 'Completed', 'Archived'] as $status)<option @selected(($filters['status'] ?? '') === $status)>{{ $status }}</option>@endforeach</select></div>
            <div class="filter-reset d-flex gap-2"><button type="submit" class="btn btn-sm btn-primary">Filter</button><a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.academic-sessions') }}">Reset</a></div>
        </form>
        <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Academic sessions table">
            <table class="table align-middle mb-0"><caption class="visually-hidden">Academic sessions. Dates are AD.</caption><thead><tr><th scope="col">Session (BS)</th><th scope="col">Start date (AD)</th><th scope="col">End date (AD)</th><th scope="col">Status</th></tr></thead><tbody>
                @forelse ($sessions as $session)
                <tr><th scope="row">{{ $session->label }}</th><td>{{ $session->starts_on->format('Y-m-d') }}</td><td>{{ $session->ends_on->format('Y-m-d') }}</td><td>{{ $session->status }}</td></tr>
                @empty
                <tr><td colspan="4" class="text-center text-secondary py-3">{{ $totalSessions === 0 ? 'No academic sessions have been created.' : 'No sessions match your filters.' }}</td></tr>
                @endforelse
            </tbody></table>
        </div>
        <p class="small text-secondary mt-2 mb-2" aria-live="polite">{{ $sessions->total() }} matching of {{ $totalSessions }} sessions - Showing {{ $sessions->firstItem() ?? 0 }} to {{ $sessions->lastItem() ?? 0 }}</p>
        @if ($sessions->hasPages())
        <nav aria-label="Session pagination" class="d-flex align-items-center gap-2">
            @if ($sessions->previousPageUrl())<a class="btn btn-sm btn-outline-secondary" href="{{ $sessions->previousPageUrl() }}">Previous</a>@endif
            <span class="small">Page {{ $sessions->currentPage() }} of {{ $sessions->lastPage() }}</span>
            @if ($sessions->nextPageUrl())<a class="btn btn-sm btn-outline-secondary" href="{{ $sessions->nextPageUrl() }}">Next</a>@endif
        </nav>
        @endif
    </section>
</div>
@endsection
