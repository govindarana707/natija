@extends('layouts.admin')
@section('title', 'Reports')
@section('preview-note', '')
@section('staff-header')<x-admin.header :school="$preview['school']" :year="$preview['year']" :identity="auth()->user()->name" />@endsection
@section('content')
<div class="academic-reports">
    <div class="dashboard-heading">
        <h1 class="page-title">Reports</h1>
        <div class="dashboard-actions">
            @if ($sources)
                <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.reports', $filters + ['export' => 'xlsx', 'revision' => $revision]) }}">Export Excel</a>
            @endif
        </div>
    </div>
    <form method="get" action="{{ route('admin.reports') }}" class="compact-filters dashboard-panel" data-report-filters>
        <div>
            <label class="form-label" for="report-session">Session</label>
            <select class="form-select form-select-sm" name="session_id" id="report-session">
                @forelse ($sessions as $year)
                    <option value="{{ $year->id }}" @selected($session?->is($year))>{{ $year->label }}</option>
                @empty
                    <option value="">No sessions</option>
                @endforelse
            </select>
        </div>
        <div>
            <label class="form-label" for="report-exam">Examination</label>
            <select class="form-select form-select-sm" name="exam_id" id="report-exam">
                @forelse ($exams as $option)
                    <option value="{{ $option->id }}" @selected($exam?->is($option))>{{ $option->name }}</option>
                @empty
                    <option value="">No examinations</option>
                @endforelse
            </select>
        </div>
        <div>
            <label class="form-label" for="report-class">Class</label>
            <select class="form-select form-select-sm" name="class_id" id="report-class">
                <option value="">All classes</option>
                @foreach ($classes as $class)
                    <option value="{{ $class->class_id }}" @selected(($filters['class_id'] ?? '') == $class->class_id)>{{ $class->schoolClass->name }}</option>
                @endforeach
            </select>
        </div>
        @if ($sections)
            <div>
                <label class="form-label" for="report-section">Section</label>
                <select class="form-select form-select-sm" name="section_label" id="report-section">
                    <option value="">All sections</option>
                    @foreach ($sections as $label)
                        <option @selected(($filters['section_label'] ?? '') === $label)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        @if ($subjects)
            <div class="subject-filter">
                <label for="report-subject" class="form-label">Subject statistics</label>
                <select id="report-subject" name="subject_id" class="form-select form-select-sm">
                    <option value="">All subjects</option>
                    @foreach ($subjects as $id => $name)
                        <option value="{{ $id }}" @selected(($filters['subject_id'] ?? '') == $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <button class="btn btn-sm btn-primary">Apply</button>
        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.reports') }}">Reset</a>
    </form>

    @if (! $sources)
        <p class="dashboard-panel small text-secondary" role="status">No current verified or published results for this selection.</p>
    @else
        <section class="report-kpis dashboard-panel" aria-label="Examination summary">
            @foreach ($headers['Summary'] as $index => $metric)
                <div>
                    <span>{{ $metric }}</span>
                    <strong>{{ $summary[$index] ?? '—' }}</strong>
                </div>
            @endforeach
        </section>
        @foreach (['Classes' => ['Class results', $classRows], 'Subjects' => ['Subject performance', $subjectRows], 'Merit' => ['Class merit lists', $merit]] as $type => [$title, $rows])
            <x-admin.panel :title="$title" :heading-id="'report-'.$type" class="report-block">
                @if ($type === 'Merit')
                    <p class="small text-secondary mb-2">Ranks are class-wide within each comparable cohort.</p>
                @endif
                <div class="table-responsive" role="region" aria-labelledby="report-{{ $type }}" tabindex="0">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr>@foreach ($headers[$type] as $field)<th scope="col">{{ $field }}</th>@endforeach</tr></thead>
                        <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                @foreach ($row as $value)
                                    @if ($loop->first)<th scope="row">{{ $value }}</th>
                                    @else<td>{{ $value === '' ? '—' : ($value ?? '—') }}</td>@endif
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($headers[$type]) }}" class="text-center text-secondary">No ranked students in this selection.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($type === 'Merit')
                    <x-admin.pagination :paginator="$merit" />
                @endif
            </x-admin.panel>
        @endforeach
    @endif
</div>
@endsection
