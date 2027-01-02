<div class="exam-schedule-content">
    <p class="exam-section-count">{{ trans_choice(':count subject|:count subjects', $subjects->total()) }} · Nepal Standard Time (NPT)</p>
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
                            <button type="button" class="btn btn-sm btn-outline-primary exam-action"
                                    data-bs-toggle="modal" data-bs-target="#schedule-editor"
                                    data-subject-id="{{ $subject->id }}" data-subject-name="{{ $subject->name_snapshot }}"
                                    data-revision="{{ $subject->schedule_revision ?? 0 }}"
                                    data-start-date="{{ $start?->format('Y-m-d') }}" data-end-date="{{ $end?->format('Y-m-d') }}"
                                    data-start-time="{{ $start?->format('H:i:s') }}" data-end-time="{{ $end?->format('H:i:s') }}"
                                    data-location="{{ $subject->location }}">
                                <x-icon name="calendar" /> {{ $start ? 'Edit' : 'Set' }} Schedule
                            </button>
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
    @unless($scheduleMessage)
        @include('admin.partials.schedule-editor')
    @endunless
</div>
