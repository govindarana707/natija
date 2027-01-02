@extends('layouts.admin')
@section('title', 'Examinations')
@section('preview-note', 'Database-backed examination configuration.')
@section('content')
<div class="examination-list-page">
    <header class="exam-list-header">
        <div>
            <h1 class="page-title">Examinations</h1>
            <p class="page-subtitle">Manage examination setup, schedules and academic scope.</p>
        </div>
        <button type="button" class="btn btn-primary" id="add-examination" data-bs-toggle="modal" data-bs-target="#create-examination">
            <span aria-hidden="true">+</span> Add Examination
        </button>
    </header>

    <section class="dashboard-panel" aria-labelledby="exam-overview-heading">
        <h2 id="exam-overview-heading" class="panel-heading">Examination overview</h2>
        <dl class="exam-list-overview">
            <div><dt>Total examinations</dt><dd>{{ $overview['total'] }}</dd></div>
            <div><dt>Scheduled</dt><dd>{{ $overview['scheduled'] }}</dd></div>
            <div><dt>Completed</dt><dd>{{ $overview['completed'] }}</dd></div>
        </dl>
        <p class="exam-help">Counts reflect the selected session and class.</p>
    </section>

    <form method="GET" action="{{ route('admin.examinations') }}" class="dashboard-panel exam-list-filters">
        <div><label for="exam-search" class="form-label">Search</label><input id="exam-search" class="form-control form-control-sm" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="150"></div>
        <div><label for="exam-session" class="form-label">Session</label><select id="exam-session" class="form-select form-select-sm" name="session_id">
            <option value="">All sessions</option>
            @foreach($sessions as $session)<option value="{{ $session->id }}" @selected(($filters['session_id'] ?? '') == $session->id)>{{ $session->label }}</option>@endforeach
        </select></div>
        <div><label for="exam-class-filter" class="form-label">Class</label><select id="exam-class-filter" class="form-select form-select-sm" name="class_id">
            <option value="">All classes</option>
            @foreach($offerings as $offering)<option value="{{ $offering->id }}" @selected(($filters['class_id'] ?? '') == $offering->id)>{{ $offering->session->label }} / {{ $offering->name }}</option>@endforeach
        </select></div>
        <div><label for="type-filter" class="form-label">Type</label><select id="type-filter" name="type_code" class="form-select form-select-sm">
            <option value="">All types</option>
            @foreach($types as $type)<option value="{{ $type }}" @selected(($filters['type_code'] ?? '') === $type)>{{ $type }}</option>@endforeach
        </select></div>
        <div><label for="status-filter" class="form-label">Status</label><select id="status-filter" name="status" class="form-select form-select-sm">
            <option value="">All statuses</option>
            @foreach($statuses as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ $status }}</option>@endforeach
        </select></div>
        <div class="exam-actions">
            <button class="btn btn-sm btn-primary">Filter</button>
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.examinations') }}">Reset</a>
        </div>
    </form>

    <x-admin.panel title="Examination listing" heading-id="exams-heading">
        <p class="exam-section-count">{{ $exams->total() }} matching / {{ $total }} examinations</p>
        <div class="table-responsive" tabindex="0" role="region" aria-label="Examinations table">
            <table class="table align-middle exam-data-table exam-list-table">
                <thead><tr>
                    <th scope="col">Examination</th><th scope="col">Session</th><th scope="col" class="exam-number">Classes</th>
                    <th scope="col">Type</th><th scope="col">Dates (AD)</th><th scope="col">Result system</th>
                    <th scope="col">Status</th><th scope="col">Action</th>
                </tr></thead>
                <tbody>
                @forelse($exams as $exam)
                    <tr>
                        <th scope="row">{{ $exam->name }}<span class="exam-cell-detail">{{ $exam->code }}</span></th>
                        <td>{{ $exam->session->label }}</td><td class="exam-number">{{ $exam->exam_classes_count }}</td>
                        <td>{{ $exam->type_code }}</td>
                        <td class="exam-list-dates">{{ $exam->starts_on->format('d M Y') }}<span class="exam-cell-detail">to {{ $exam->ends_on->format('d M Y') }}</span></td>
                        <td>{{ $exam->result_system }}</td>
                        <td><span class="exam-state-badge" data-status="{{ $exam->status }}">{{ $exam->status }}</span></td>
                        <td><a class="btn btn-sm btn-outline-primary exam-action" href="{{ route('admin.examinations.show', $exam) }}"><x-icon name="settings" /> View / Configure</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="exam-empty">No examinations match.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <x-admin.pagination :paginator="$exams" />
    </x-admin.panel>
</div>
@include('admin.partials.examination-create')
@endsection
