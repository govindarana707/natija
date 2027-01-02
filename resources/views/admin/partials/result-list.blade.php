@php
    $system = $exam->result_system;
    $metrics = \App\Services\Results\ResultSystem::metrics($system);
    $columns = \App\Services\Results\ResultSystem::columns($system);
@endphp
<x-admin.panel :title="$ranking ? 'Merit List' : 'Student Results'" :heading-id="$ranking ? 'merit-heading' : 'result-students'" class="result-list">
    <x-slot:count>{{ $rows->total() }} students</x-slot:count>
    <div class="table-responsive" role="region" aria-labelledby="{{ $ranking ? 'merit-heading' : 'result-students' }}" tabindex="0">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr>
                    @if ($ranking)<th scope="col">Rank</th>@endif
                    <th scope="col">Student</th>
                    @if ($sectionLabels)<th scope="col">Section</th>@endif
                    <th scope="col">Subjects</th>
                    @foreach ($metrics as $label)<th scope="col">{{ $label }}</th>@endforeach
                    @unless ($ranking)<th scope="col">Result</th><th scope="col">Details</th>@endunless
                </tr>
            </thead>
            <tbody>
            @forelse ($rows as $record)
                @php($document = $record->document())
                <tr>
                    @if ($ranking)<td class="fw-semibold">{{ $record->rank_number }}</td>@endif
                    <th scope="row">
                        {{ $document['identity']['full_name'] }}
                        <small class="text-secondary fw-normal">{{ $document['identity']['student_code'] }}</small>
                    </th>
                    @if ($sectionLabels)<td>{{ $document['identity']['section'] }}</td>@endif
                    <td>{{ implode(', ', array_column($document['comparability']['subjects'] ?? [], 'code')) }}</td>
                    @foreach ($metrics as $key => $label)
                        <td>{{ $document['totals'][$key] ?? '—' }}{{ $key === 'percentage_display' ? '%' : '' }}</td>
                    @endforeach
                    @unless ($ranking)
                        <td>{{ $record->result_status }}</td>
                        <td>
                            <details>
                                <summary>Subjects</summary>
                                <a class="d-inline-block my-2" href="{{ route('admin.marksheets.pdf', $record) }}">Download PDF</a>
                                @if (in_array($system, ['GPA', 'Percentage', 'Legacy'], true))
                                    <a class="d-inline-block my-2" href="{{ request()->fullUrlWithQuery(['grade_sheet' => $record->id]) }}#grade-sheet">{{ $system === 'Percentage' ? 'Mark Sheet Preview' : 'Grade Sheet Preview' }}</a>
                                @endif
                                <table class="table table-sm table-bordered">
                                    <thead><tr><th>Subject</th>@foreach ($columns as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                                    <tbody>
                                    @foreach ($document['subjects'] as $subject)
                                        @php($values = \App\Services\Results\ResultSystem::subject($subject, $system))
                                        <tr>
                                            <td>{{ $values['code'] }} · {{ $values['name'] }}</td>
                                            @foreach ($columns as $key => $label)<td>{{ $values[$key] }}</td>@endforeach
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </details>
                        </td>
                    @endunless
                </tr>
            @empty
                <tr><td colspan="{{ 2 + count($metrics) + ($ranking ? 1 : 2) + (int) (bool) $sectionLabels }}" class="text-center text-secondary">
                    {{ $ranking ? 'No students in this selection qualified for the merit list.' : 'No results match this selection.' }}
                </td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <x-admin.pagination :paginator="$rows" />
</x-admin.panel>
