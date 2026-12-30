@extends('layouts.admin')
@section('title', 'Dashboard')
@section('preview-note', 'Database-backed academic overview')
@section('staff-header')<x-admin.header :school="$preview['school']" :year="$preview['year']" :identity="auth()->user()->name" />@endsection
@section('content')
    <div class="dashboard-heading">
        <div>
            <h1 class="page-title">Dashboard</h1>
            <p class="page-subtitle">{{ $statusMessage }}</p>
        </div>
        <div class="dashboard-actions">
            @if($showMarksAction)<a class="btn btn-primary" href="{{ route('admin.marks-entry') }}">Enter Marks</a>@endif
            @if($showResultsAction)<a class="btn btn-outline-primary" href="{{ route('admin.results') }}">Generate Result</a>@endif
        </div>
    </div>

    <section class="statistics-bar" aria-label="School totals and examinations in Active session {{ $preview['year'] }}">
        @foreach ($statistics as $statistic)
            <div class="statistic">
                <div><strong>{{ $statistic['value'] }}</strong><span>{{ $statistic['label'] }}</span></div>
            </div>
        @endforeach
    </section>

    <div class="dashboard-grid">
        <x-admin.panel title="Examinations" heading-id="examinations-heading" class="examinations-panel">
            <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Examinations table, scroll horizontally on smaller screens">
                <table class="table align-middle mb-0">
                    <caption class="visually-hidden">Examinations and marks entry progress for academic year {{ $preview['year'] }}.</caption>
                    <thead><tr><th scope="col">Examination</th><th scope="col">Class</th><th scope="col">Type</th><th scope="col">Marks Entry</th><th scope="col" class="text-center">Status</th></tr></thead>
                    <tbody>
                        @forelse ($examinations as $examination)
                            <tr>
                                <th scope="row"><a href="{{ $examination['url'] }}">{{ $examination['name'] }}</a></th>
                                <td class="text-nowrap">{{ $examination['class'] }}</td>
                                <td>{{ $examination['type'] }}</td>
                                <td>
                                    @if($examination['progress'])<span class="small text-secondary">{{ $examination['progress'] }}</span>
                                    @else<x-admin.marks-progress :completed="$examination['verified']" :total="$examination['total']" :percentage="$examination['percent']" :examination="$examination['name']" unit="subject sections verified" /><span class="small">{{ $examination['submitted'] }}/{{ $examination['total'] }} submitted; {{ $examination['verified'] }}/{{ $examination['total'] }} verified</span>@endif
                                </td>
                                <td class="text-center">{{ $examination['status'] }}@if($examination['status']!==$examination['lifecycle'])<span class="d-block small text-secondary">{{ $examination['lifecycle'] }}</span>@endif<span class="d-block small text-secondary">{{ $examination['marksStatus'] }} · {{ $examination['publicationStatus'] }}</span></td>
                            </tr>
                        @empty<tr><td colspan="5" class="text-center text-secondary">No examinations for the Active session.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-admin.pagination :paginator="$pagination" />
        </x-admin.panel>

        <div class="dashboard-work">
            <x-admin.panel title="Pending Work" heading-id="pending-heading">
                <ul class="pending-list">
                    @forelse ($pendingWork as $task)
                        <li><a href="{{ $task['url'] }}">{{ $task['label'] }}</a></li>
                    @empty<li class="text-secondary">No currently actionable pending work.</li>
                    @endforelse
                </ul>
            </x-admin.panel>

            <x-admin.panel title="Recent Activities" heading-id="activities-heading">
                <ol class="activity-list">
                    @forelse ($activities as $activity)
                        <li><p>{{ $activity['description'] }} — {{ $activity['actor'] }}</p><span>{{ $activity['time'] }}</span></li>
                    @empty<li class="text-secondary">No recent academic activities.</li>
                    @endforelse
                </ol>
            </x-admin.panel>
        </div>
    </div>
@endsection
