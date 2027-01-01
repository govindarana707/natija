@php
    $exam = $subject->examClass->examination;
    $verified = $states->get('Verified', 0);
@endphp
<div class="modal-content" data-roster-subject="{{ $subject->id }}">
    <div class="modal-header align-items-start">
        <div class="flex-grow-1">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <h2 class="modal-title fs-5" id="marks-roster-title">Student marks</h2>
                @if (! $editable)
                    <span class="badge text-primary bg-primary-subtle border fw-semibold" role="status">
                        Read-only: {{ $subject->examClass->published_at ? 'Published' : ($reviewable ? 'Entry locked' : $exam->status) }}
                    </span>
                @endif
            </div>
            <p class="small text-secondary mb-0 text-break" id="marks-roster-context">
                {{ $exam->code }} · {{ $exam->name }} · {{ $subject->schoolClass->name }}
                @if ($sectionLabel !== '') / {{ $sectionLabel }} @endif
                · <strong>{{ $subject->name_snapshot }}</strong>
            </p>
            <div class="d-flex flex-wrap gap-3 mt-2 small" aria-label="Roster counts">
                <span>Students <strong>{{ $total }}</strong></span>
                <span>Entered <strong>{{ $complete }}</strong></span>
                <span>Verified <strong>{{ $verified }}</strong></span>
            </div>
            <progress class="roster-progress w-100 mt-1" max="{{ max(1, $total) }}" value="{{ $complete }}"
                aria-label="Completed marks rows" aria-valuetext="{{ $complete }} / {{ $total }} complete"></progress>
        </div>
        <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close marks"></button>
    </div>
    <div class="modal-body">
        @include('components.marks-roster')
    </div>
    <div class="modal-footer gap-2">
        <a class="btn btn-sm btn-outline-primary" title="Export Marks (XLSX)" href="{{ route('admin.exports',['kind'=>'marks','exam_subject_id'=>$subject->id,'section_label'=>$sectionLabel]) }}">Export Excel</a>
        @if ($editable && $total > 0)
            <button class="btn btn-sm btn-primary" type="submit" form="live-marks-form">Save Draft</button>
        @endif
        <button type="button" data-bs-dismiss="modal" class="btn btn-sm btn-outline-secondary">Close</button>
    </div>
</div>
