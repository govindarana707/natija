@extends('layouts.admin')
@section('title', 'Examination Participants & Schedule')
@section('preview-note', 'Examination participants and optional subject schedules.')
@section('content')
<div class="exam-workflow-page">
    <header class="exam-page-header">
        <div>
            <p class="exam-context">Participants &amp; Schedule</p>
            <h1 class="page-title">{{ $exam->name }}</h1>
            <div class="exam-heading-meta">
                <span>Class <strong>{{ $class->schoolClass->name }}</strong></span>
                <span>Session <strong>{{ $exam->session->label }}</strong></span>
                <span class="exam-state-badge">{{ $class->roster_confirmed_at ? 'Participants finalized' : ($participants->total() ? 'Participants prepared' : 'Not prepared') }}</span>
            </div>
        </div>
        <a class="btn btn-sm btn-outline-primary exam-action" href="{{ route('admin.examinations.show', $exam) }}">
            <x-icon name="list" /> Back to examination
        </a>
    </header>

    @if(session('workflowSaved'))<div class="alert alert-success" role="status">{{ session('workflowSaved') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    @php
        $sectionless = $class->schoolClass->section_mode === 'Sectionless';
        $participantsEditable = ! $class->roster_confirmed_at && $exam->status === 'Draft';
    @endphp
    <section class="dashboard-panel" aria-labelledby="participants-heading">
        <div class="exam-participants-heading">
            <div>
                <h2 id="participants-heading" class="panel-heading">Participants</h2>
                <p class="exam-section-count">{{ trans_choice(':count participant|:count participants', $participants->total()) }}</p>
            </div>
            @if($missingSymbols && $recoveryMessage)
                <p role="alert">{{ $recoveryMessage }}</p>
            @elseif($missingSymbols)
                <form method="POST" action="{{ route('admin.examinations.symbols', [$exam, $class]) }}">
                    @csrf
                    <input type="hidden" name="action" value="recover">
                    <input type="hidden" name="expected_revision" value="{{ $exam->revision }}">
                    <button type="submit" class="btn btn-sm btn-primary">Generate Missing Symbols</button>
                </form>
            @elseif($participantsEditable)
                <form method="POST" action="{{ route('admin.examinations.roster', [$exam, $class]) }}">
                    @csrf
                    <input type="hidden" name="action" value="prepare">
                    <input type="hidden" name="expected_revision" value="{{ $exam->revision }}">
                    <input type="hidden" name="roster_revision" value="{{ $class->roster_revision }}">
                    <button type="submit" class="btn btn-sm btn-primary">Prepare Participants</button>
                </form>
            @endif
        </div>
        @if($participants->total())
            <div class="table-responsive" tabindex="0" role="region" aria-label="Participants table">
                <table class="table align-middle exam-data-table">
                    <thead><tr>
                        <th scope="col">Student</th><th scope="col">Roll number</th>
                        @unless($sectionless)<th scope="col">Section</th>@endunless
                        <th scope="col">Symbol number</th><th scope="col">Status</th>@if($participantsEditable)<th scope="col">Action</th>@endif
                    </tr></thead>
                    <tbody>
                    @foreach($participants as $participant)
                        <tr>
                            <th scope="row">{{ $participant->identity_snapshot['full_name'] }}
                                <span class="exam-cell-detail">Student ID: {{ $participant->identity_snapshot['student_code'] }}</span>
                            </th>
                            <td>{{ $participant->roll_snapshot ?? 'Not allocated' }}</td>
                            @unless($sectionless)<td>{{ $participant->identity_snapshot['section'] ?? 'Not recorded' }}</td>@endunless
                            <td>{{ $participant->symbol ?? ($participant->roster_status === 'Included' ? 'Pending' : '—') }}</td>
                            <td><span class="exam-state-badge" data-status="{{ $participant->roster_status }}">{{ $participant->roster_status }}</span></td>
                            @if($participantsEditable)
                                <td>
                                    @php
                                        $action = $participant->roster_status === 'Included' ? 'exclude' : 'restore';
                                        $label = $action === 'exclude' ? 'Exclude' : 'Restore';
                                    @endphp
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#participant-action"
                                            data-action="{{ $action }}" data-participant-id="{{ $participant->id }}" data-label="{{ $label }}" data-student="{{ $participant->identity_snapshot['full_name'] }}">{{ $label }}</button>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <x-admin.pagination :paginator="$participants" />
        @else
            <p class="exam-empty">No participants have been prepared.</p>
        @endif
        @if($participantsEditable && $participants->total())
            <button type="button" class="btn btn-primary mt-2" data-bs-toggle="modal" data-bs-target="#participant-action"
                    data-action="finalize" data-label="Finalize Participants">Finalize Participants</button>
        @endif
    </section>

    <details class="dashboard-panel exam-optional-schedule" @if($errors->any() && old('exam_subject_id')) open @endif>
        <summary>Examination Schedule (Optional)</summary>
        @include('admin.partials.examination-schedule')
    </details>

    @if($participantsEditable)
        @include('admin.partials.participant-action')
    @endif
</div>
@endsection
