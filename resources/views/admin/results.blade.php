@extends('layouts.admin')
@section('title', 'Results')
@section('preview-note', '')
@section('content')
<div class="results-page" data-results-ui>
    <div class="dashboard-heading mb-2">
        <h1 class="page-title">Results</h1>
        @if ($class?->hasOutput())
            <div class="dashboard-actions" data-result-scope>
                @foreach (['results' => 'Export Results', 'merit' => 'Export Merit List'] as $kind => $text)
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.exports', ['kind' => $kind, 'exam_class_id' => $class->id, 'result_generation' => $class->result_generation, 'section_label' => $section]) }}">{{ $text }} (XLSX)</a>
                @endforeach
            </div>
        @endif
    </div>
    @if (session('resultsSaved'))<p role="status" class="alert alert-success py-2 small">{{ session('resultsSaved') }}</p>@endif
    @if ($errors->any())<div class="alert alert-danger py-2 small" role="alert">{{ $errors->first() }}</div>@endif

    <form action="{{ route('admin.results') }}" method="get" class="compact-filters dashboard-panel" data-result-filters
          data-classes="{{ $options->toJson() }}">
        <div>
            <label class="form-label" for="result-exam">Examination</label>
            <select id="result-exam" name="exam_id" class="form-select form-select-sm">
                <option value="">Select examination</option>
                @foreach ($exams as $option)
                    <option value="{{ $option->id }}" @selected($exam?->is($option))>{{ $option->code }} · {{ $option->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label" for="result-class">Class</label>
            <select id="result-class" name="exam_class_id" class="form-select form-select-sm" @disabled(! $exam)>
                <option value="">Select class</option>
                @foreach ($options->where('exam', $exam?->id) as $option)
                    <option value="{{ $option['id'] }}" @selected($class?->id === $option['id'])>{{ $option['name'] }}</option>
                @endforeach
            </select>
        </div>
        <div data-result-sections{{ $sectionLabels ? '' : ' hidden' }}>
            <label class="form-label" for="result-cohort">Section</label>
            <select id="result-cohort" name="section_label" class="form-select form-select-sm" @disabled(! $sectionLabels)>
                <option value="">All sections</option>
                @foreach ($sectionLabels as $label)
                    <option value="{{ $label }}" @selected($section === $label)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn btn-sm btn-primary" type="submit">Load</button>
        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.results') }}">Reset</a>
    </form>

    <p class="small text-secondary" data-result-prompt role="status" hidden>Load the selection to update results.</p>
    <div data-result-scope>
        @if (! $class)
            <div class="dashboard-panel result-empty" id="review">
                <span id="merit"></span>
                @if ($exams->isEmpty()) No examinations have been created.
                @elseif (! $exam) Select an examination and class to view results and merit.
                @elseif ($options->where('exam', $exam->id)->isEmpty()) No classes are configured for this examination.
                @else Select a class to view its results and merit.
                @endif
            </div>
        @else
            <div class="dashboard-panel result-overview mb-2">
                <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center">
                    <h2 class="fs-6 mb-0">{{ $class->schoolClass->name }}@if (filled($section)) · Section {{ $section }}@endif</h2>
                    <span class="small text-secondary">{{ $exam->status }} · {{ $class->result_state === 'Pending' ? 'Not processed' : $class->result_state }}</span>
                </div>
                <dl class="result-metrics">
                    <div><dt>Students</dt><dd>{{ $summary['students'] }}</dd></div>
                    <div><dt>Verified marks · whole class</dt><dd>{{ $summary['verified'] }} / {{ $summary['expected'] }}</dd></div>
                    <div><dt>Pass</dt><dd>{{ $summary['pass'] ?? '—' }}</dd></div>
                    <div><dt>NG</dt><dd>{{ $summary['ng'] ?? '—' }}</dd></div>
                    <div><dt>Publication</dt><dd>{{ $class->published_at ? $class->result_state : 'Not published' }}</dd></div>
                </dl>
                <div id="review">
                    @if ($summary['blocker'])
                        <p class="mb-0 small text-secondary" role="status">{{ $summary['blocker'] }}</p>
                    @endif
                    @if ($summary['action'])
                        @include('admin.partials.result-action', ['action' => $summary['action']])
                    @endif
                </div>
            </div>
            @if ($records)
                @include('admin.partials.result-list', ['rows' => $records, 'ranking' => false])
                @if ($gradeSheet)
                    <section id="grade-sheet" aria-label="Grade sheet preview">
                        <a class="btn btn-sm btn-outline-secondary" href="{{ request()->fullUrlWithoutQuery(['grade_sheet']) }}">Close Preview</a>
                        <x-marksheet-preview :school="$gradeSheet['school']['name']" :sheet="$gradeSheet" />
                    </section>
                @endif
                <section id="merit" class="mt-2">
                    @include('admin.partials.result-list', ['rows' => $merit, 'ranking' => true])
                </section>
            @else
                <p class="dashboard-panel result-empty" id="merit">No results or merit list yet. Process this class once all marks are verified.</p>
            @endif
        @endif
    </div>
</div>
@endsection
