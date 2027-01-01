@extends('layouts.admin')
@section('title', 'Dashboard')
@section('preview-note', 'Database-backed academic overview')
@section('staff-header')<x-admin.header :school="$preview['school']" :year="$preview['year']" :identity="auth()->user()->name" />@endsection
@section('content')
    <div class="admin-overview">
        <div class="dashboard-heading">
            <h1 class="page-title">Dashboard</h1>
            <div class="dashboard-actions">
                @if ($showMarksAction)<a class="btn btn-sm btn-primary" href="{{ route('admin.marks-entry') }}">Review marks</a>@endif
                @if ($showResultsAction)<a class="btn btn-sm btn-outline-primary" href="{{ route('admin.results') }}">Review results</a>@endif
            </div>
        </div>
        @if ($statusMessage)<p class="page-subtitle mb-2">{{ $statusMessage }}</p>@endif

        <section class="overview-counts" aria-label="Active session {{ $preview['year'] }}">
            @foreach ($statistics as $statistic)
                <div class="dashboard-panel">
                    <span>{{ $statistic['label'] }}</span>
                    <strong>{{ number_format($statistic['value']) }}</strong>
                </div>
            @endforeach
        </section>

        <div class="dashboard-grid">
            <div class="dashboard-work">
                <x-admin.panel title="Latest published result" heading-id="published-heading" class="overview-result">
                    @if ($latestResult)
                        <div class="result-brief">
                            <div>
                                <a class="fw-semibold" href="{{ route('admin.results', ['exam_id' => $latestResult->id]) }}">{{ $latestResult->name }}</a>
                                <div class="small text-secondary">{{ $latestResult->classes }} published {{ Str::plural('class', $latestResult->classes) }} · {{ $latestResult->published }} NPT</div>
                            </div>
                            <dl class="result-totals">
                                <div><dt>Students</dt><dd>{{ $latestResult->total }}</dd></div>
                                <div><dt>Pass</dt><dd>{{ $latestResult->passed }}</dd></div>
                                <div><dt>NG</dt><dd>{{ $latestResult->ng }}</dd></div>
                                <div><dt>Pass rate</dt><dd>{{ $latestResult->percent }}%</dd></div>
                            </dl>
                        </div>
                    @else
                        <p class="small text-secondary mt-2 mb-0">No published results for this session.</p>
                    @endif
                </x-admin.panel>

                <x-admin.panel title="Examinations" heading-id="examinations-heading" class="exam-overview">
                    @forelse ($examGroups as $group)
                        @php($exam = $group['exam'])
                        <details class="exam-group">
                            <summary>
                                <span>
                                    <strong>{{ $exam->name }}</strong>
                                    <small>{{ $exam->starts_on->format('j M Y') }} · {{ $exam->type_code }} · {{ $exam->examClasses->count() }} {{ Str::plural('class', $exam->examClasses->count()) }}</small>
                                </span>
                                <span>
                                    @if ($group['blocked']) Recovery approval required
                                    @elseif ($group['published']) {{ $group['published'] }}/{{ $exam->examClasses->count() }} published
                                    @elseif ($group['total']) {{ $group['verified'] }}/{{ $group['total'] }} verified
                                    @else {{ $exam->examClasses->isEmpty() ? 'Classes not configured' : 'Preparation' }}
                                    @endif
                                </span>
                                <span class="exam-phase">{{ $group['upcoming'] ? 'Upcoming · ' : '' }}{{ $exam->status }}</span>
                            </summary>
                            @if ($exam->examClasses->isNotEmpty())
                                <div class="table-responsive" tabindex="0" role="region" aria-label="Class progress">
                                    <table class="table table-sm align-middle mb-0">
                                        <thead><tr><th scope="col">Class</th><th scope="col">Verification</th><th scope="col">Marks</th><th scope="col">Publication</th></tr></thead>
                                        <tbody>
                                        @foreach ($group['classes'] as $row)
                                            <tr>
                                                <th scope="row">{{ $row['class'] }}</th>
                                                <td>
                                                    @if ($row['progress'])
                                                        {{ $row['progress'] }}
                                                    @else
                                                        <x-admin.marks-progress :completed="$row['verified']" :total="$row['total']" :percentage="$row['percent']" :examination="$row['class']" unit="subject sections verified" />
                                                        <small>{{ $row['submitted'] }}/{{ $row['total'] }} submitted</small>
                                                    @endif
                                                </td>
                                                <td>{{ $row['marksStatus'] }}</td>
                                                <td>{{ $row['publicationStatus'] }}</td>
                                            </tr>
                                        @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                            <a class="btn btn-sm btn-outline-secondary my-2" href="{{ route('admin.examinations.show', $exam) }}">Open examination</a>
                        </details>
                    @empty
                        <p class="small text-secondary mt-2 mb-0">No examinations on this page.</p>
                    @endforelse
                    <x-admin.pagination :paginator="$pagination" />
                </x-admin.panel>
            </div>

            <div class="dashboard-work">
                <x-admin.panel title="Pending work" heading-id="pending-heading">
                    @forelse (collect($pendingWork)->groupBy('id') as $tasks)
                        <h3 class="pending-exam">{{ $tasks->first()['exam'] }}</h3>
                        <ul class="pending-list">
                            @foreach ($tasks as $task)
                                <li><a href="{{ $task['url'] }}">{{ $task['task'] }}</a></li>
                            @endforeach
                        </ul>
                    @empty
                        <p class="small text-secondary mt-2 mb-0">No currently actionable pending work.</p>
                    @endforelse
                </x-admin.panel>

                <x-admin.panel title="Recent activities" heading-id="activities-heading">
                    <ol class="activity-list">
                        @forelse ($activities as $activity)
                            <li>
                                <p>{{ $activity['description'] }}<span class="text-secondary"> · {{ $activity['actor'] }}</span></p>
                                <time datetime="{{ $activity['iso'] }}" title="{{ $activity['fullTime'] }}">{{ $activity['time'] }}</time>
                            </li>
                        @empty
                            <li class="text-secondary small">No recent academic activities.</li>
                        @endforelse
                    </ol>
                </x-admin.panel>
            </div>
        </div>
    </div>
@endsection
