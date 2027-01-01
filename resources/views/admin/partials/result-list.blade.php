<x-admin.panel :title="$ranking ? 'Merit List' : 'Student Results'" :heading-id="$ranking ? 'merit-heading' : 'result-students'" class="result-list">
    <x-slot:count>{{ $rows->total() }} students</x-slot:count>
    <div class="table-responsive" role="region" aria-labelledby="{{ $ranking ? 'merit-heading' : 'result-students' }}" tabindex="0">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr>
                    @if ($ranking)<th scope="col">Rank</th>@endif
                    <th scope="col">Student</th>
                    @if ($sectionLabels)<th scope="col">Section</th>@endif
                    <th scope="col">{{ $ranking ? 'Subjects' : 'Marks' }}</th>
                    <th scope="col">Percentage</th>
                    <th scope="col">GPA</th>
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
                    <td>
                        @if ($ranking)
                            {{ implode(', ', array_column($document['comparability']['subjects'] ?? [], 'code')) }}
                        @else
                            {{ $record->obtained_total }} / {{ $record->applicable_max_total }}
                        @endif
                    </td>
                    <td>{{ $record->percentage_display }}%</td>
                    <td>{{ $record->gpa_display ?? '—' }}</td>
                    @unless ($ranking)
                        <td>{{ $record->result_status }}</td>
                        <td>
                            <details>
                                <summary>Subjects</summary>
                                <a class="d-inline-block my-2" href="{{ route('admin.marksheets.pdf', $record) }}">Download PDF</a>
                                <table class="table table-sm table-bordered">
                                    <thead><tr><th>Subject</th><th>Theory</th><th>Practical</th><th>Total</th><th>Components passed</th><th>Grade</th><th>Point</th></tr></thead>
                                    <tbody>
                                    @foreach ($document['subjects'] as $subject)
                                        <tr>
                                            <td>{{ $subject['configuration']['code_snapshot'] }} · {{ $subject['configuration']['name_snapshot'] }}</td>
                                            @foreach (['theory', 'practical'] as $part)
                                                <td>{{ $subject['marks'][$part.'_absent'] ? 'Absent' : ($subject['marks'][$part.'_mark'] ?? '—') }}</td>
                                            @endforeach
                                            <td>{{ $subject['subject_obtained'] }} / {{ $subject['subject_max'] }}</td>
                                            <td>{{ $subject['component_passed'] ? 'Yes' : 'No' }}</td>
                                            <td>{{ $subject['grade_code'] }}</td>
                                            <td>{{ $subject['grade_point'] ?? '—' }}</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </details>
                        </td>
                    @endunless
                </tr>
            @empty
                <tr><td colspan="{{ ($ranking ? 5 : 6) + (int) (bool) $sectionLabels }}" class="text-center text-secondary">
                    {{ $ranking ? 'No students in this selection qualified for the merit list.' : 'No results match this selection.' }}
                </td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <x-admin.pagination :paginator="$rows" />
</x-admin.panel>
