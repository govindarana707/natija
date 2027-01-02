@extends('layouts.admin')
@section('title', 'Examination Roster & Schedule')
@section('preview-note', 'Official examination roster / Finalized history is immutable through ordinary operations.')
@section('content')
<div class="exam-workflow-page">
    <header class="exam-page-header">
        <div>
            <p class="exam-context">Roster &amp; Schedule</p>
            <h1 class="page-title">{{ $exam->name }}</h1>
            <div class="exam-heading-meta">
                <span>Class <strong>{{ $class->schoolClass->name }}</strong></span>
                <span class="exam-state-badge" data-status="{{ $class->roster_confirmed_at ? 'Included' : 'Pending' }}">
                    {{ $class->roster_confirmed_at ? 'Roster finalized' : ($participants->total() > 0 ? 'Roster prepared' : 'Not prepared') }}
                </span>
            </div>
        </div>
        <a class="btn btn-sm btn-outline-primary exam-action" href="{{ route('admin.examinations.show', $exam) }}">
            <x-icon name="list" /> Back to examination
        </a>
    </header>

    @if(session('workflowSaved'))<div class="alert alert-success" role="status">{{ session('workflowSaved') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    <section class="dashboard-panel" aria-labelledby="workflow-overview">
        <h2 id="workflow-overview" class="panel-heading">Roster overview</h2>
        <dl class="exam-metadata">
            <div><dt>Academic session</dt><dd>{{ $exam->session->label }}</dd></div>
            <div><dt>Reference date (Nepal)</dt><dd>{{ $exam->starts_on->format('d M Y') }}</dd></div>
            <div><dt>Participants</dt><dd>{{ $participants->total() }}</dd></div>
            <div><dt>Subjects</dt><dd>{{ $subjects->total() }}</dd></div>
        </dl>
    </section>

    @if(!$class->roster_confirmed_at && $exam->status === 'Draft')
        <form method="POST" action="{{ route('admin.examinations.roster', [$exam, $class]) }}" class="dashboard-panel">
            @csrf
            <h2 class="panel-heading">Roster controls</h2>
            <input type="hidden" name="expected_revision" value="{{ $exam->revision }}">
            <input type="hidden" name="roster_revision" value="{{ $class->roster_revision }}">
            <div class="row g-2">
                <div class="col-md-5">
                    <label class="form-label" for="roster-reason">Reason</label>
                    <input class="form-control form-control-sm" id="roster-reason" name="reason" maxlength="500" required value="{{ is_string(old('reason')) ? old('reason') : '' }}">
                </div>
                <div class="col-md-7">
                    <label class="form-label" for="roster-participant">Participant for exclusion or restoration</label>
                    <select class="form-select form-select-sm" id="roster-participant" name="participant_id">
                        <option value="">Not applicable</option>
                        @foreach($participants as $participant)
                            <option value="{{ $participant->id }}">{{ $participant->identity_snapshot['student_code'] }} / {{ $participant->identity_snapshot['full_name'] }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <label class="small my-2"><input type="checkbox" name="confirmed" value="1" required> Confirm this roster operation.</label>
            <div class="exam-actions">
                <button class="btn btn-sm btn-primary" name="action" value="prepare">Prepare Eligible Roster</button>
                <button class="btn btn-sm btn-outline-secondary" name="action" value="exclude">Exclude</button>
                <button class="btn btn-sm btn-outline-secondary" name="action" value="restore">Restore</button>
                <button class="btn btn-sm btn-primary" name="action" value="finalize">Finalize Roster</button>
            </div>
            <p class="exam-help">Configure all examination subjects before preparation. Prepare all rosters and schedules before finalization. Conflicts and eligibility are revalidated. Finalization freezes identity, enrollment, cohort and subject applicability.</p>
        </form>
    @elseif(!$class->roster_confirmed_at)
        <p class="exam-help">Roster editing is unavailable in this examination state.</p>
    @endif

    @php $sectionless = $class->schoolClass->section_mode === 'Sectionless'; @endphp
    <x-admin.panel title="Participants" heading-id="roster-participants">
        <p class="exam-section-count">{{ $participants->total() }} participants</p>
        <div class="table-responsive" tabindex="0" role="region" aria-label="Participants table">
            <table class="table align-middle exam-data-table">
                <thead><tr>
                    <th scope="col">Student</th><th scope="col">Roll number</th>
                    @unless($sectionless)<th scope="col">Section</th>@endunless
                    <th scope="col">Status</th><th scope="col">Symbol number</th>
                </tr></thead>
                <tbody>
                @forelse($participants as $participant)
                    <tr>
                        <th scope="row">{{ $participant->identity_snapshot['full_name'] }}
                            <span class="exam-cell-detail">Student ID: {{ $participant->identity_snapshot['student_code'] }}</span>
                        </th>
                        <td>{{ $participant->roll_snapshot ?? 'Not allocated' }}</td>
                        @unless($sectionless)<td>{{ $participant->identity_snapshot['section'] ?? 'Not recorded' }}</td>@endunless
                        <td><span class="exam-state-badge" data-status="{{ $participant->roster_status }}">{{ $participant->roster_status }}</span></td>
                        <td>{{ $participant->symbol ?? 'Not allocated' }} @include('admin.partials.examination-symbol')</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $sectionless ? 4 : 5 }}" class="exam-empty">No participants prepared.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <x-admin.pagination :paginator="$participants" />
    </x-admin.panel>

    @include('admin.partials.examination-schedule')
</div>
@endsection
