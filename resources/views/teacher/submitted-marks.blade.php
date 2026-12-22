@extends('layouts.admin')
@section('title', 'Submitted Marks')
@section('preview-note', 'Synthetic submitted marks snapshots / Read-only, no authorization, verification or submission processing. Changes in Marks Entry are a separate page-memory sandbox.')
@section('sidebar')<x-teacher.sidebar />@endsection
@section('staff-header')<x-admin.header :school="$preview['school']" :year="$preview['year']" role="Teacher" :dashboard="route('teacher.dashboard')" />@endsection
@section('content')
<div data-teacher-submissions data-correction-url="{{ route('teacher.marks-entry') }}">
    <div class="dashboard-heading"><div><h1 class="page-title">Submitted Marks</h1><p class="page-subtitle">Assigned teaching scope / Read-only mock snapshots</p></div></div>
    <details class="small mb-3"><summary>Synthetic preview options</summary><label class="form-label mt-2" for="submission-example">Alternative snapshot</label><select class="form-select form-select-sm" id="submission-example"><option value="submitted">Submitted example</option><option value="verified">Verified example</option><option value="returned">Returned example</option><option value="empty">No submissions example</option></select><p class="text-secondary mt-2 mb-0">Examples are alternative states of one synthetic submission, not a transition history or saved Marks Entry submissions.</p></details>
    <div class="compact-filters dashboard-panel mb-3">
        @foreach (['exam' => 'Examination', 'class' => 'Class', 'subject' => 'Subject', 'status' => 'Status'] as $key => $label)
        <div class="{{ $key === 'exam' || $key === 'subject' ? 'filter-search' : 'filter-status' }}"><label class="form-label" for="submission-{{ $key }}">{{ $label }}</label><select class="form-select form-select-sm" id="submission-{{ $key }}"></select></div>
        @endforeach
    </div>
    <x-admin.panel title="Submitted entries" heading-id="submissions-heading"><x-slot:count><span data-submission-count aria-live="polite"></span></x-slot:count>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th scope="col">Examination</th><th scope="col">Class</th><th scope="col">Section</th><th scope="col">Subject</th><th scope="col">Students</th><th scope="col">Submission date</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead><tbody data-submission-rows></tbody></table></div>
    </x-admin.panel>
    <dialog class="border rounded p-3 marks-transfer-dialog" data-submission-dialog aria-labelledby="submission-detail-heading">
        <h2 class="fs-6" id="submission-detail-heading">Submitted student marks — read-only preview</h2>
        <p class="small" data-submission-context></p>
        <p class="small" data-submission-remarks hidden></p>
        <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th scope="col">Student ID</th><th scope="col">Roll No.</th><th scope="col">Name</th><th scope="col">Theory</th><th scope="col">Practical</th><th scope="col">Absent</th></tr></thead><tbody data-submission-students></tbody></table></div>
        <div class="d-flex gap-2"><button type="button" class="btn btn-sm btn-outline-secondary" data-close-submission>Close</button><a class="btn btn-sm btn-primary" data-correct-marks hidden>Correct Marks</a></div>
    </dialog>
    <noscript><p>Enable JavaScript to view synthetic submitted marks and use filters.</p></noscript>
</div>
@endsection
