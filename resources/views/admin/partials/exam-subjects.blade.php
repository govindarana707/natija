<div data-exam-panel="subjects" hidden>
    <div class="dashboard-actions mb-2"><button type="button" class="btn btn-sm btn-primary" data-add-exam-subject>Add Exam Subject</button></div>
    <x-admin.panel title="Exam subjects" heading-id="exam-subjects-heading">
        <p class="small text-secondary">Enter approved marks only. Component values are maximum marks; no grade, GPA or pass/fail result is calculated.</p>
        <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Exam subject configuration"><table class="table align-middle mb-0"><caption class="visually-hidden">Maximum marks and pass-mark configuration for the selected exam</caption><thead><tr><th scope="col">Subject</th><th scope="col">Full Marks</th><th scope="col">Pass Marks</th><th scope="col">Theory</th><th scope="col">Practical</th><th scope="col">Action</th></tr></thead><tbody data-exam-subject-rows></tbody></table></div>
    </x-admin.panel>
</div>
<div class="modal fade" id="exam-subject-editor" tabindex="-1" aria-labelledby="exam-subject-editor-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form data-exam-subject-form>
    <div class="modal-header"><h2 class="modal-title fs-5" id="exam-subject-editor-title">Add Exam Subject</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close exam subject form"></button></div>
    <div class="modal-body">
        <div class="mb-2"><label class="form-label" for="configured-subject">Subject</label><select class="form-select form-select-sm" id="configured-subject" required></select></div>
        <div class="row g-2">
            @foreach (['full' => 'Full Marks', 'pass' => 'Pass Marks', 'theory' => 'Theory maximum', 'practical' => 'Practical maximum'] as $key => $label)
            <div class="col-6"><label class="form-label" for="exam-marks-{{ $key }}">{{ $label }}</label><input id="exam-marks-{{ $key }}" class="form-control form-control-sm" type="number" min="{{ $key === 'full' ? '0.01' : '0' }}" step="0.01" required></div>
            @endforeach
        </div><p class="small text-danger mt-2 mb-0" role="alert" data-exam-subject-error></p>
    </div><div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save Configuration</button></div>
</form></div></div></div>
