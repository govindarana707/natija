@extends('layouts.admin')
@section('title', 'Examination Configuration')
@section('preview-note', 'Database-backed examination management. Operations require authorized scope and current revisions.')
@section('content')
<div class="examination-configuration-page">
    <header class="exam-page-header">
        <div>
            <p class="exam-context">Examination configuration</p>
            <h1 class="page-title">{{ $exam->name }}</h1>
            <div class="exam-heading-meta">
                <span>Code <strong>{{ $exam->code }}</strong></span>
                <span>Revision <strong>{{ $exam->revision }}</strong></span>
                <span class="exam-state-badge">{{ $exam->status }}</span>
            </div>
        </div>
        <a class="btn btn-sm btn-outline-primary exam-action" href="{{ route('admin.examinations') }}">
            <x-icon name="list" /> Back to examinations
        </a>
    </header>

    @if(session('examSaved'))<div class="alert alert-success" role="status">{{ session('examSaved') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    <section class="dashboard-panel exam-overview" aria-labelledby="exam-overview-heading">
        <h2 id="exam-overview-heading" class="panel-heading">Examination details</h2>
        <dl class="exam-metadata">
            <div><dt>Academic session</dt><dd>{{ $exam->session->label }}</dd></div>
            <div><dt>Type</dt><dd>{{ $exam->type_code }}</dd></div>
            <div><dt>Dates (AD)</dt><dd>{{ $exam->starts_on->format('Y-m-d') }} &ndash; {{ $exam->ends_on->format('Y-m-d') }}</dd></div>
            <div><dt>Confirmed BS year</dt><dd>{{ $exam->symbol_bs_year }}</dd></div>
        </dl>
        <h3 class="exam-subheading">Lifecycle</h3>
        <div class="exam-stepper-scroll" tabindex="0" role="region" aria-label="Examination lifecycle">
            <ol class="exam-stepper">
                @foreach (\App\Http\Controllers\ExaminationController::STATUSES as $step)
                    <li @if($exam->status === $step) aria-current="step" @endif>
                        <span class="exam-step-dot" aria-hidden="true"></span>{{ $step }}
                    </li>
                @endforeach
            </ol>
        </div>
        <p class="exam-help">Use the lifecycle controls below for explicit, validated transitions.</p>
    </section>

    <x-admin.panel title="Examination Classes" heading-id="exam-classes-heading" class="exam-section">
        <p class="exam-section-count">{{ $classes->total() }} classes</p>
        <div class="table-responsive" tabindex="0" role="region" aria-label="Examination classes table">
            <table class="table align-middle exam-data-table">
                <thead><tr><th scope="col">Class</th><th scope="col">Grading policy</th><th scope="col" class="exam-number">Subjects</th><th scope="col">Actions</th></tr></thead>
                <tbody>
                @forelse($classes as $row)
                    <tr>
                        <th scope="row">{{ $row->schoolClass->name }}</th>
                        <td>{{ $row->grading_version }}</td>
                        <td class="exam-number">{{ $row->exam_subjects_count }}</td>
                        <td><div class="exam-actions">
                            <a class="btn btn-sm btn-outline-primary exam-action" href="{{ route('admin.examinations.show', ['exam' => $exam, 'exam_class_id' => $row->id]) }}">
                                <x-icon name="book" /> Subject Configuration
                            </a>
                            <a class="btn btn-sm btn-outline-secondary exam-action" href="{{ route('admin.examinations.workflow', [$exam, $row]) }}">
                                <x-icon name="calendar-check" /> Roster &amp; Schedule
                            </a>
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="exam-empty">No examination classes.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <x-admin.pagination :paginator="$classes" />
    </x-admin.panel>

    @include('admin.partials.examination-availability')

    @include('admin.partials.examination-lifecycle')
    @include('admin.partials.examination-configuration')
</div>
@endsection
