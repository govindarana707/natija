@props(['teacher' => false])
<div data-marks-ui @if($teacher) data-teacher-marks @endif class="marks-page">
    <div class="dashboard-heading"><div><h1 class="page-title">Marks Entry</h1><p class="page-subtitle">{{ $teacher ? 'Assigned teaching scope only / Synthetic preview' : 'Select an examination scope and enter participant marks.' }}</p></div></div>
    <div class="compact-filters dashboard-panel">
        @foreach (['exam' => 'Examination', 'class' => 'Class', 'section' => 'Section', 'subject' => 'Subject'] as $key => $label)
        <div class="{{ $key === 'exam' || $key === 'subject' ? 'filter-search' : 'filter-status' }}"><label class="form-label" for="marks-{{ $key }}">{{ $label }}</label><select id="marks-{{ $key }}" class="form-select form-select-sm"></select></div>
        @endforeach
    </div>
    <p class="small text-secondary" data-marks-context></p>
    <p class="small text-secondary">Blank is missing, not zero. Marking a student absent clears their marks. Components with a zero maximum are not applicable. Edits remain in memory across scope changes; refresh clears them.</p>
    @if ($teacher)
    <x-marks-transfer />
    <dialog data-marks-confirm class="border rounded p-3" aria-labelledby="marks-confirm-heading">
        <h2 id="marks-confirm-heading" class="fs-6">Submit Marks preview?</h2>
        <p class="small">Confirm to make this selected assignment's marks read-only until refresh. No official submission or database write occurs.</p>
        <div class="d-flex gap-2"><button type="button" class="btn btn-sm btn-outline-secondary" data-cancel-submit>Cancel</button><button type="button" class="btn btn-sm btn-primary" data-confirm-submit>Confirm Submit</button></div>
    </dialog>
    @endif
    <x-admin.panel title="Student marks" heading-id="marks-heading"><x-slot:count><span data-marks-count aria-live="polite"></span></x-slot:count>
        <form data-marks-form novalidate>
            <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Student marks-entry table"><table class="table align-middle mb-0"><caption class="visually-hidden">Explicit mock examination participants in the selected academic scope. No totals or grades are calculated.</caption><thead><tr><th scope="col">Student ID</th><th scope="col">Name</th><th scope="col">Roll No.</th><th scope="col">Section</th><th scope="col">Theory</th><th scope="col">Practical</th><th scope="col">Absent</th><th scope="col">Entry status</th></tr></thead><tbody data-marks-rows></tbody></table></div>
            <div class="marks-progress mt-3"><label for="marks-progress-bar" class="small" data-marks-progress aria-live="polite"></label><progress id="marks-progress-bar" max="1" value="0"></progress></div>
            <p class="small text-secondary mt-2 mb-1" data-marks-save-state></p>
            <p class="small text-danger mb-2" role="alert" data-marks-error></p>
            <div class="dashboard-actions"><button type="button" class="btn btn-outline-primary" data-save-marks>Save Draft</button><button type="button" class="btn btn-primary" data-submit-marks>{{ $teacher ? 'Submit Marks' : 'Submit Preview' }}</button></div>
            <p class="small text-secondary mt-2 mb-0">Actions apply only to the selected exam, subject and section. Complete includes explicit absence; {{ $teacher ? 'confirmed submission locks this scope in page memory only. Refresh resets it.' : 'submission preview does not submit or lock records.' }}</p>
            <p class="small mt-2 mb-0" role="status" aria-live="polite" data-marks-feedback></p>
        </form>
        <noscript><p>Enable JavaScript to view the marks-entry preview.</p></noscript>
    </x-admin.panel>
</div>
