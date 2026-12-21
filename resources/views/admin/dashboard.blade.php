@extends('layouts.admin')
@section('title', 'Dashboard')
@section('content')
    <div class="dashboard-heading">
        <div>
            <h1 class="page-title">Dashboard</h1>
            <p class="page-subtitle">{{ $preview['examinations'][$preview['activeExamination']]['name'] }} Examination ({{ $preview['year'] }}) — Marks entry in progress.</p>
        </div>
        <div class="dashboard-actions">
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#preview-notice" data-preview-title="Enter Marks"><x-icon name="pencil" />Enter Marks</button>
            <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#preview-notice" data-preview-title="Generate Result"><x-icon name="chart" />Generate Result</button>
        </div>
    </div>

    <section class="statistics-bar" aria-label="Academic year {{ $preview['year'] }} overview">
        @foreach ($preview['statistics'] as $statistic)
            <div class="statistic">
                <x-icon :name="$statistic['icon']" />
                <div><strong>{{ $statistic['value'] }}</strong><span>{{ $statistic['label'] }}</span></div>
            </div>
        @endforeach
    </section>

    <div class="dashboard-grid">
        <x-admin.panel title="Examinations" icon="calendar" heading-id="examinations-heading" class="examinations-panel">
            <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Examinations table, scroll horizontally on smaller screens">
                <table class="table align-middle mb-0">
                    <caption class="visually-hidden">Examinations and marks entry progress for academic year {{ $preview['year'] }}. Sample data.</caption>
                    <thead><tr><th scope="col">Examination</th><th scope="col">Class</th><th scope="col">Type</th><th scope="col">Marks Entry</th><th scope="col" class="text-center">Status</th></tr></thead>
                    <tbody>
                        @foreach ($preview['examinations'] as $examination)
                            <tr>
                                <th scope="row">{{ $examination['name'] }} ({{ $preview['year'] }})</th>
                                <td class="text-nowrap">{{ $examination['class'] }}</td>
                                <td>{{ $examination['type'] }}</td>
                                <td><x-admin.marks-progress :completed="$examination['completed']" :total="$examination['total']" :percentage="$examination['percentage']" :examination="$examination['name']" /></td>
                                <td class="text-center"><x-admin.status :status="$examination['status']" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-admin.panel>

        <div class="dashboard-work">
            <x-admin.panel title="Pending Work" icon="clock" heading-id="pending-heading">
                <ul class="pending-list">
                    @foreach ($preview['pendingWork'] as $task)
                        <li>
                            <span class="pending-dot" aria-hidden="true"></span>
                            <button type="button" data-bs-toggle="modal" data-bs-target="#preview-notice" data-preview-title="{{ $task['label'] }}">{{ $task['label'] }}</button>
                            <span class="work-detail">@if ($task['action'] === 'marks'){{ $preview['examinations'][$task['examination']]['completed'] }}/{{ $preview['examinations'][$task['examination']]['total'] }} subjects @else Pending @endif</span>
                        </li>
                    @endforeach
                </ul>
            </x-admin.panel>

            <x-admin.panel title="Recent Activities" icon="list" heading-id="activities-heading">
                <ol class="activity-list">
                    @foreach ($preview['activities'] as $activity)
                        <li><p>{{ $activity['text'] }}</p><span>{{ $activity['time'] }}</span></li>
                    @endforeach
                </ol>
            </x-admin.panel>
        </div>
    </div>
@endsection
