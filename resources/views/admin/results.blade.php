@extends('layouts.admin')
@section('title', 'Results Management')
@section('preview-note', 'Mock results only / Changes reset on refresh. No grading, ranking calculations, official verification or actual publication.')
@section('content')
<div data-results-ui class="results-page">
    <div class="dashboard-heading"><div><h1 class="page-title">Results Management</h1><p class="page-subtitle">Review explicit mock result snapshots and marks completeness.</p></div></div>
    <div class="compact-filters dashboard-panel">
        @foreach (['exam' => 'Examination', 'class' => 'Class', 'section' => 'Section'] as $key => $label)
        <div class="{{ $key === 'exam' ? 'filter-search' : 'filter-status' }}"><label class="form-label" for="results-{{ $key }}">{{ $label }}</label><select id="results-{{ $key }}" class="form-select form-select-sm"></select></div>
        @endforeach
    </div>
    <p class="small text-secondary" data-results-context></p>
    <p class="small text-secondary">Scores are fixed sample values. Marks completion uses a separate mock snapshot; draft edits on Marks Entry are not shared across pages.</p>
    <div class="dashboard-actions mb-2"><button type="button" class="btn btn-outline-primary" data-process-preview>Load Processing Preview</button></div>
    <p class="small" role="status" aria-live="polite" data-results-feedback></p>
    <x-admin.panel title="Student results (mock)" heading-id="results-heading"><x-slot:count><span data-result-count aria-live="polite"></span></x-slot:count>
        <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Mock student results"><table class="table align-middle mb-0"><caption class="visually-hidden">Mock student results; no formulas are implemented</caption><thead><tr><th scope="col">Student ID</th><th scope="col">Name</th><th scope="col">Roll No.</th><th scope="col">Section</th><th scope="col">Marks completion</th><th scope="col">Mock score</th><th scope="col">Preview status</th></tr></thead><tbody data-result-rows></tbody></table></div>
        <noscript><p>Enable JavaScript to view the results preview.</p></noscript>
    </x-admin.panel>
    <x-admin.panel title="Merit list (mock ranks)" heading-id="merit-heading" class="mt-3" id="merit">
        <x-slot:count><span data-merit-count aria-live="polite"></span></x-slot:count>
        <p class="small text-secondary">Ranks and display order are fixed mock data. No ranking algorithm, eligibility or tie policy is implemented. Section filters retain the original exam/class mock ranks.</p>
        <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Mock merit list"><table class="table align-middle mb-0"><caption class="visually-hidden">Explicit preassigned mock ranks, not calculated rankings</caption><thead><tr><th scope="col">Mock rank</th><th scope="col">Student ID</th><th scope="col">Name</th><th scope="col">Roll No.</th><th scope="col">Section</th><th scope="col">Mock score</th></tr></thead><tbody data-merit-rows></tbody></table></div>
    </x-admin.panel>
    <x-admin.panel title="Verification & Publication (preview only)" heading-id="review-heading" class="mt-3" id="review">
        <p class="small mb-1" data-review-status aria-live="polite"></p>
        <p class="small text-secondary" data-review-hint></p>
        <div class="dashboard-actions"><button type="button" class="btn btn-outline-primary" data-verify-preview>Verify Preview</button><button type="button" class="btn btn-primary" data-publish-preview>Publish Preview</button></div>
        <p class="small text-secondary mt-2 mb-0">Confirmation changes only this page's mock display status. It does not verify academic records, publish results, create PDFs, or enable public access. Refresh restores the original fixtures.</p>
    </x-admin.panel>
    <div class="modal fade" id="result-confirmation" tabindex="-1" aria-labelledby="result-confirmation-title" aria-describedby="result-confirmation-description" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <div class="modal-header"><h2 class="modal-title fs-5" id="result-confirmation-title">Confirm result preview</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close result confirmation"></button></div>
        <div class="modal-body" id="result-confirmation-description"></div>
        <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="button" class="btn btn-primary" data-confirm-result-preview>Confirm Preview</button></div>
    </div></div></div>
</div>
@endsection
