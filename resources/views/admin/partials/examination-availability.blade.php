@php
    $availabilityRows = collect($subjectReadiness ?? [])->map(function ($item) {
        $item['progress_status'] = $item['student_count'] > 0 && $item['verified_count'] === $item['student_count']
            ? 'Verified'
            : ($item['submitted_count'] > 0 ? 'Submitted' : ($item['returned_count'] > 0 ? 'Returned' : 'Pending'));

        return $item;
    });
    $filterClass = is_string(request()->query('availability_class')) ? request()->query('availability_class') : '';
    $filterSubject = is_string(request()->query('availability_subject')) ? request()->query('availability_subject') : '';
    $filterStatus = is_string(request()->query('availability_status')) ? request()->query('availability_status') : '';
    $visibleRows = $availabilityRows->filter(fn ($item) =>
        ($filterClass === '' || (string) $item['exam_class']->class_id === $filterClass)
        && ($filterSubject === '' || (string) $item['subject']->subject_id === $filterSubject)
        && ($filterStatus === '' || $item['progress_status'] === $filterStatus));
@endphp
<x-admin.panel title="Subject-wise Marks Entry Availability" heading-id="subject-marks-entry-heading" class="exam-section">
    <p class="exam-section-count">{{ $visibleRows->count() }} of {{ trans_choice(':count subject cohort|:count subject cohorts', $availabilityRows->count()) }}</p>
    @if($availabilityRows->isEmpty())
        <p class="exam-empty">No subject cohorts are available for marks entry.</p>
        <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.examinations.show', ['exam' => $exam, 'tab' => 'subjects'] + ($selectedClass ? ['exam_class_id' => $selectedClass->id] : [])) }}">Subject configuration</a>
    @else
    <form method="GET" class="exam-filters" action="{{ route('admin.examinations.show', $exam) }}#subject-marks-entry-heading">
        <input type="hidden" name="tab" value="marks">
        @if($selectedClass)<input type="hidden" name="exam_class_id" value="{{ $selectedClass->id }}">@endif
        <div>
            <label for="availability-class" class="form-label">Class</label>
            <select id="availability-class" name="availability_class" class="form-select form-select-sm">
                <option value="">All classes</option>
                @foreach($availabilityRows->unique(fn ($row) => $row['exam_class']->class_id) as $row)
                    <option value="{{ $row['exam_class']->class_id }}" @selected($filterClass === (string) $row['exam_class']->class_id)>{{ $row['class_name'] }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="availability-subject" class="form-label">Subject</label>
            <select id="availability-subject" name="availability_subject" class="form-select form-select-sm">
                <option value="">All subjects</option>
                @foreach($availabilityRows->unique(fn ($row) => $row['subject']->subject_id) as $row)
                    <option value="{{ $row['subject']->subject_id }}" @selected($filterSubject === (string) $row['subject']->subject_id)>{{ $row['subject']->name_snapshot }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="availability-status" class="form-label">Progress status</label>
            <select id="availability-status" name="availability_status" class="form-select form-select-sm">
                <option value="">All statuses</option>
                @foreach(['Pending', 'Returned', 'Submitted', 'Verified'] as $status)
                    <option @selected($filterStatus === $status)>{{ $status }}</option>
                @endforeach
            </select>
        </div>
        <div class="exam-actions">
            <button class="btn btn-sm btn-primary" type="submit">Filter</button>
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.examinations.show', ['exam' => $exam, 'tab' => 'marks'] + ($selectedClass ? ['exam_class_id' => $selectedClass->id] : [])) }}#subject-marks-entry-heading">Clear</a>
        </div>
    </form>
    <div class="table-responsive" tabindex="0" role="region" aria-label="Marks entry availability table">
        <table class="table align-middle exam-data-table exam-availability-table">
            <thead><tr>
                <th scope="col">Class / Section</th><th scope="col">Subject</th><th scope="col">Assigned teacher</th>
                <th scope="col">Scheduled end (NPT)</th><th scope="col">Marks entry</th>
                <th scope="col">Progress</th><th scope="col">Status</th><th scope="col">Action</th>
            </tr></thead>
            <tbody>
            @forelse($visibleRows as $item)
                @php
                    $elig = $item['eligibility'] ?? null;
                    $canEnable = $elig && $exam->status === 'In Progress' && $elig['subject_finished'] && $item['exam_class']->published_at === null && $item['exam_class']->roster_confirmed_at !== null;
                    $percent = $item['student_count'] > 0 ? round(100 * $item['entered_count'] / $item['student_count']) : 0;
                @endphp
                <tr>
                    <th scope="row">{{ $item['class_name'] }}@if($item['section_label'] !== '')<span class="exam-cell-detail">{{ $item['section_label'] }}</span>@endif</th>
                    <td>{{ $item['subject']->name_snapshot }}<span class="exam-cell-detail">{{ $item['subject']->code_snapshot }}</span></td>
                    <td>{{ $item['teacher'] }}</td>
                    <td class="exam-date">{{ $item['has_schedule'] ? $item['ends_at_ktm'] : 'Not scheduled' }}</td>
                    <td>
                        @if($elig)
                            <span class="exam-entry-state">{{ $elig['allowed'] ? 'Open' : 'Unavailable' }}</span>
                            @unless($elig['allowed'])<span class="exam-cell-detail">{{ $elig['message'] }}</span>@endunless
                        @else
                            <span class="exam-cell-detail">Marks entry follows the examination lifecycle. Current phase: {{ $exam->status }}.</span>
                        @endif
                    </td>
                    <td>
                        <div class="exam-progress">
                            <span>{{ $item['entered_count'] }} / {{ $item['student_count'] }}</span>
                            <progress max="100" value="{{ $percent }}" aria-label="Marks entered for {{ $item['subject']->name_snapshot }}">{{ $percent }}%</progress>
                        </div>
                    </td>
                    <td><span class="exam-state-badge" data-progress="{{ $item['progress_status'] }}">{{ $item['progress_status'] }}</span></td>
                    <td>
                        @if($elig && $exam->status === 'In Progress' && $elig['admin_enabled'])
                            <form method="POST" action="{{ route('admin.examinations.subjects.marks-entry', [$exam->id, $item['exam_class']->id, $item['subject']->id]) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="enabled" value="0">
                                <button type="submit" class="btn btn-sm btn-outline-secondary">Disable</button>
                            </form>
                        @elseif($canEnable)
                            <form method="POST" action="{{ route('admin.examinations.subjects.marks-entry', [$exam->id, $item['exam_class']->id, $item['subject']->id]) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="enabled" value="1">
                                <button type="submit" class="btn btn-sm btn-outline-primary">Enable Marks Entry</button>
                            </form>
                        @elseif(!$elig)
                            <a class="btn btn-sm btn-outline-primary exam-action" href="{{ route('admin.marks-entry', ['exam_id' => $exam->id, 'class_id' => $item['exam_class']->class_id, 'exam_subject_id' => $item['subject']->id]) }}">
                                <x-icon name="pencil" /> View marks
                            </a>
                        @else
                            <span class="exam-cell-detail">No action</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="exam-empty">{{ $availabilityRows->isEmpty() ? 'No subjects configured.' : 'No cohorts match these filters.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @endif
</x-admin.panel>
