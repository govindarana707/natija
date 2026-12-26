@extends('layouts.admin')
@section('title', 'Academic Sessions')
@section('preview-note', 'Database-backed academic sessions - Editing and lifecycle actions are not available yet.')
@section('content')
<div data-sessions-ui>
    <div class="dashboard-heading">
        <div><h1 class="page-title">Academic Sessions</h1><p class="page-subtitle">Academic session labels use BS; dates use AD.</p></div>
        <div class="dashboard-actions"><button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#session-editor">Add Session</button></div>
    </div>
    @if (session('sessionCreated'))<div class="alert alert-success" role="status">{{ session('sessionCreated') }}</div>@endif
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
    <div class="modal fade" id="session-editor" tabindex="-1" aria-labelledby="session-editor-title" aria-hidden="true" @if ($errors->sessionCreation->any()) data-open-session-editor @endif>
        <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
            <form method="POST" action="{{ route('admin.academic-sessions.store') }}" data-session-form>
                @csrf
                <div class="modal-header"><h2 class="modal-title fs-5" id="session-editor-title">Add Session</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close session form"></button></div>
                <div class="modal-body">
                    @if ($errors->sessionCreation->any())
                    <div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($errors->sessionCreation->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                    @endif
                    <div class="mb-3"><label class="form-label" for="session-name">Session label (BS)</label><input id="session-name" name="label" class="form-control form-control-sm" required maxlength="30" autocomplete="off" value="{{ is_string(old('label')) ? old('label') : '' }}"></div>
                    <div class="row g-2 mb-3"><div class="col-sm-6"><label class="form-label" for="session-start">Start date (AD)</label><input id="session-start" name="starts_on" class="form-control form-control-sm" type="date" required value="{{ is_string(old('starts_on')) ? old('starts_on') : '' }}"></div><div class="col-sm-6"><label class="form-label" for="session-end">End date (AD)</label><input id="session-end" name="ends_on" class="form-control form-control-sm" type="date" required value="{{ is_string(old('ends_on')) ? old('ends_on') : '' }}"></div></div>
                    <p class="small text-secondary mb-0">New sessions are created in Planned status. Editing and activation are not available yet.</p>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save Session</button></div>
            </form>
        </div></div>
    </div>
</div>
@endsection
