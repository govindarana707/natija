@extends('layouts.admin')
@section('title', 'Class Results')
@section('preview-note', '')
@section('sidebar')<x-teacher.sidebar />@endsection
@section('staff-header')<x-admin.header :school="$preview['school']" :year="$preview['year']" role="Teacher" :dashboard="route('teacher.dashboard')" :identity="auth()->user()->name" />@endsection
@section('content')
<div class="class-teacher-page">
    <div class="dashboard-heading">
        <div>
            <h1 class="page-title">{{ $scope->schoolClass->name }}@if ($scope->section_label !== '') · Section {{ $scope->section_label }}@endif</h1>
            <p class="page-subtitle">Class Teacher · Read-only results</p>
        </div>
        <div class="dashboard-actions">
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('teacher.classes') }}">My Classes</a>
            <a class="btn btn-sm btn-outline-primary" href="{{ route('teacher.roster', $scope->id) }}">Student Roster</a>
        </div>
    </div>
    @if ($selected)
        @php
            $system = $selected->examination->result_system;
            $columns = \App\Services\Results\ResultSystem::columns($system);
            $metrics = \App\Services\Results\ResultSystem::metrics($system);
        @endphp
        <form method="get" class="compact-filters dashboard-panel p-2">
            <div class="filter-search">
                <label class="form-label" for="teacher-exam">Examination</label>
                <select class="form-select form-select-sm" id="teacher-exam" name="exam_class_id" required>
                    @foreach ($exams as $exam)
                        <option value="{{ $exam->id }}" @selected($selected->is($exam))>{{ $exam->examination->code }} · {{ $exam->examination->name }}</option>
                    @endforeach
                </select>
            </div>
            <button class="btn btn-primary btn-sm">Load</button>
            <a href="#merit" class="btn btn-sm btn-outline-secondary">Merit List</a>
            <span class="small text-primary">{{ $selected->result_state }}</span>
        </form>
        <x-admin.panel title="All subject results" heading-id="teacher-results" class="mb-2">
            <x-slot:count>{{ $records->total() }} students</x-slot:count>
            <div class="table-responsive" role="region" aria-labelledby="teacher-results" tabindex="0">
                <table class="table table-sm small align-middle mb-0">
                    <thead><tr><th>Student</th><th>Subject</th>@foreach ($columns as $label)<th>{{ $label }}</th>@endforeach<th>Result</th></tr></thead>
                    @foreach ($records as $record)
                        @php
                            $sheet = $record->document();
                            $summary = \App\Services\Results\ResultSystem::summary($sheet['totals'], $system);
                        @endphp
                        <tbody>
                        @foreach ($sheet['subjects'] as $line)
                            <tr>
                                @if ($loop->first)
                                    <th scope="rowgroup" rowspan="{{ count($sheet['subjects']) }}" class="align-top">
                                        {{ $sheet['identity']['full_name'] }}
                                        <span class="d-block text-secondary fw-normal">{{ $sheet['identity']['symbol'] }}</span>
                                        @foreach ($summary as $metric => $value)
                                            <span class="d-block fw-normal">{{ $metric }}: {{ $value }}</span>
                                        @endforeach
                                        @if (in_array($system, ['GPA', 'Percentage', 'Legacy'], true))
                                            <a class="d-block mt-1 fw-normal" href="{{ request()->fullUrlWithQuery(['grade_sheet' => $record->id]) }}#grade-sheet">{{ $system === 'Percentage' ? 'Mark Sheet Preview' : 'Grade Sheet Preview' }}</a>
                                        @endif
                                        @if ($selected->isPublished())
                                            <a class="d-inline-block mt-1 fw-normal" href="{{ route('teacher.class-results.pdf', [$scope->id, $record->id]) }}">Marksheet PDF</a>
                                        @endif
                                    </th>
                                @endif
                                <td>{{ $line['configuration']['name_snapshot'] }}</td>
                                @php($values = \App\Services\Results\ResultSystem::subject($line, $system))
                                @foreach ($columns as $key => $label)
                                    <td>{{ $values[$key] }}</td>
                                @endforeach
                                <td>{{ $line['result_status'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    @endforeach
                </table>
            </div>
            <x-admin.pagination :paginator="$records" />
        </x-admin.panel>
        @if ($gradeSheet)
            <section id="grade-sheet" aria-label="Grade sheet preview">
                <a class="btn btn-sm btn-outline-secondary" href="{{ request()->fullUrlWithoutQuery(['grade_sheet']) }}">Close Preview</a>
                <x-marksheet-preview :school="$gradeSheet['school']['name']" :sheet="$gradeSheet" />
            </section>
        @endif
        <section id="merit">
            <x-admin.panel title="Merit List" heading-id="class-merit">
                <p class="small text-secondary mb-2">Ranks are class-wide within each comparable subject group.</p>
                <div class="table-responsive" role="region" aria-labelledby="class-merit" tabindex="0">
                    <table class="table table-sm small align-middle mb-0">
                        <thead><tr><th>Rank</th><th>Student</th><th>Subjects</th>@foreach ($metrics as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                        <tbody>
                        @forelse ($merit as $ranked)
                            @php($sealed = $ranked->document())
                            <tr>
                                <th scope="row">{{ $ranked->rank_number }}</th>
                                <td>{{ $sealed['identity']['full_name'] }}</td>
                                <td>{{ implode(', ', array_column($sealed['comparability']['subjects'] ?? [], 'code')) }}</td>
                                @foreach ($metrics as $key => $label)
                                    <td>{{ $sealed['totals'][$key] ?? 'NG' }}{{ $key === 'percentage_display' ? '%' : '' }}</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ 3 + count($metrics) }}" class="text-center">No ranked students in this roster.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <x-admin.pagination :paginator="$merit" />
            </x-admin.panel>
        </section>
    @else
        <p class="dashboard-panel text-secondary small">No verified or published results for this class and section.</p>
    @endif
</div>
@endsection
