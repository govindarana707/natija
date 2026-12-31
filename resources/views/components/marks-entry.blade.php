@php
$teacher = $teacher ?? false;
@endphp
<div class="marks-page">
<div class="dashboard-heading"><div><h1 class="page-title">Marks Entry</h1><p class="page-subtitle">{{ $teacher?'Current assigned teaching scopes only.':'Review entry and verification progress or open a subject to view marks.' }}</p></div></div>
@if ($teacher)
@if(session('marksSaved'))<p class="small" role="status">{{ session('marksSaved') }}</p>@endif
@if($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form data-marks-scope class="compact-filters dashboard-panel" method="GET" action="{{ route($teacher?'teacher.marks-entry':'admin.marks-entry') }}">
<div class="filter-search"><label class="form-label" for="marks-exam">Examination</label><select id="marks-exam" name="exam_id" class="form-select form-select-sm"><option value="">Select examination</option>@foreach($examOptions as $option)<option value="{{ $option->id }}" @selected(($filters['exam_id']??'')==$option->id)>{{ $option->code }} / {{ $option->name }}</option>@endforeach</select></div>
<div class="filter-status">
    <label class="form-label" for="marks-class">Class</label>
    <select id="marks-class" name="class_id" class="form-select form-select-sm">
        <option value="">Select class</option>
        @foreach ($offeringOptions as $option)
            <option value="{{ $option->id }}" data-mode="{{ $option->section_mode }}" @selected(($filters['class_id'] ?? '') == $option->id)>
                {{ $option->session->label }} / {{ $option->name }}
            </option>
        @endforeach
    </select>
</div>
<div class="filter-search">
    <label class="form-label" for="marks-subject">Subject</label>
    <select id="marks-subject" name="exam_subject_id" class="form-select form-select-sm">
        <option value="">Select subject</option>
        @foreach ($subjectOptions as $option)
            <option value="{{ $option->id }}" data-exam="{{ $option->examClass->exam_id }}" data-class="{{ $option->class_id }}"
                data-mode="{{ $option->schoolClass->section_mode }}" @selected(($filters['exam_subject_id'] ?? '') == $option->id)>
                {{ $option->examClass->examination->code }} / {{ $option->schoolClass->name }} / {{ $option->code_snapshot }} / {{ $option->name_snapshot }}
            </option>
        @endforeach
    </select>
</div>
<div class="filter-status" @if ($subject?->schoolClass->section_mode === 'Sectionless') hidden @endif>
    <label class="form-label" for="marks-section">Section</label>
    <select id="marks-section" name="section_label" class="form-select form-select-sm"
        @disabled(!$subject || $subject->schoolClass->section_mode === 'Sectionless')>
        @if ($subject?->schoolClass->section_mode === 'Sectionless')
            <option value="">Sectionless</option>
        @else
            <option value="">Select section</option>
            @foreach ($sectionOptions as $label)
                <option value="{{ $label }}" @selected($sectionLabel === $label)>{{ $label }}</option>
            @endforeach
        @endif
    </select>
</div>
<button class="btn btn-sm btn-primary">Load Scope</button><a class="btn btn-sm btn-outline-secondary" href="{{ route($teacher?'teacher.marks-entry':'admin.marks-entry') }}">Reset</a></form>
    @if ($scope)
        @include('components.marks-roster')
    @else
        <p class="small text-secondary mt-3">Select an examination subject and cohort to load the authorized roster.</p>
    @endif
@else
    @include('admin.partials.marks-overview')
    <div class="modal fade" id="marks-roster" tabindex="-1" aria-hidden="true" aria-labelledby="marks-roster-title"
        data-overview-url="{{ $overview->url($overview->currentPage()) }}" @if($scope) data-open-roster @endif>
        <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered modal-fullscreen-md-down">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="marks-roster-title">Student marks</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close marks"></button>
                </div>
                <div class="modal-body">
                    @if ($scope)
                        @include('admin.partials.marks-roster')
                    @endif
                </div>
                <div class="modal-footer py-2">
                    <button type="button" data-bs-dismiss="modal" class="btn btn-sm btn-outline-secondary">Close</button>
                </div>
            </div>
        </div>
    </div>
@endif
</div>
