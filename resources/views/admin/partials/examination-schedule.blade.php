<x-admin.panel title="Examination Schedule" heading-id="exam-subject-schedule">
    <p class="exam-section-count">{{ $subjects->total() }} subjects · Nepal Standard Time (NPT)</p>
    @if($scheduleMessage)
        <p class="exam-help">{{ $scheduleMessage }}</p>
    @endif
    <div class="table-responsive" tabindex="0" role="region" aria-label="Examination schedule table">
        <table class="table align-middle exam-data-table exam-schedule-table">
            <thead><tr>
                <th scope="col">Subject</th><th scope="col">Examination date</th><th scope="col">Time (NPT)</th>
                <th scope="col">Location</th><th scope="col">Action</th>
            </tr></thead>
            <tbody>
            @forelse($subjects as $subject)
                @php
                    $start = $subject->starts_at?->setTimezone('Asia/Kathmandu');
                    $end = $subject->ends_at?->setTimezone('Asia/Kathmandu');
                @endphp
                <tr>
                    <th scope="row">{{ $subject->name_snapshot }}<span class="exam-cell-detail">{{ $subject->code_snapshot }}</span></th>
                    <td>{{ $start?->format('D, d M Y') ?? 'Not scheduled' }}</td>
                    <td class="exam-date">
                        @if($start && $end)
                            {{ $start->format('g:i A') }} &ndash; {{ $end->format('g:i A') }}
                            @if($start->toDateString() !== $end->toDateString())<span class="exam-cell-detail">Ends {{ $end->format('d M Y') }}</span>@endif
                        @else
                            &mdash;
                        @endif
                    </td>
                    <td>{{ $subject->location ?? '—' }}</td>
                    <td>
                        @unless($scheduleMessage)
                            <details class="exam-schedule-editor">
                                <summary class="btn btn-sm btn-outline-primary exam-action"><x-icon name="calendar" /> {{ $start ? 'Edit' : 'Set' }} schedule</summary>
                                <form method="POST" action="{{ route('admin.examinations.schedule', [$exam, $class]) }}">
                                    @csrf
                                    <input type="hidden" name="expected_revision" value="{{ $exam->revision }}">
                                    <input type="hidden" name="exam_subject_id" value="{{ $subject->id }}">
                                    <input type="hidden" name="schedule_revision" value="{{ $subject->schedule_revision ?? 0 }}">
                                    @foreach(['starts_at' => 'Start (NPT)', 'ends_at' => 'End (NPT)'] as $field => $label)
                                        <label class="form-label" for="slot-{{ $subject->id }}-{{ $field }}">{{ $label }}</label>
                                        <input class="form-control form-control-sm" id="slot-{{ $subject->id }}-{{ $field }}" name="{{ $field }}" type="datetime-local" step="1" required value="{{ $subject->$field?->setTimezone('Asia/Kathmandu')->format('Y-m-d\TH:i:s') }}">
                                    @endforeach
                                    <label class="form-label" for="slot-{{ $subject->id }}-location">Location (optional)</label>
                                    <input class="form-control form-control-sm" id="slot-{{ $subject->id }}-location" name="location" maxlength="150" value="{{ $subject->location }}">
                                    <label class="form-label" for="slot-{{ $subject->id }}-reason">Reason</label>
                                    <input class="form-control form-control-sm" id="slot-{{ $subject->id }}-reason" name="reason" maxlength="500" required>
                                    <label class="small"><input type="checkbox" name="confirmed" value="1" required> Confirm schedule.</label>
                                    <button class="btn btn-sm btn-primary">Save Schedule</button>
                                </form>
                            </details>
                        @endunless
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="exam-empty">No configured subjects.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <x-admin.pagination :paginator="$subjects" />
</x-admin.panel>
