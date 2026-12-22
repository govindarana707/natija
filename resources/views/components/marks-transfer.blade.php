<div class="d-flex flex-wrap gap-2 mb-2"><button type="button" class="btn btn-sm btn-outline-primary" data-export-sample>Export Sample</button><button type="button" class="btn btn-sm btn-outline-primary" data-import-marks>Import Marks</button></div>
<p class="small text-secondary">Simulated Excel preview only. No XLSX generation, file parsing, uploads or server-side validation. Applying a fixture updates editable marks only.</p>
<dialog class="border rounded p-3 marks-transfer-dialog" data-export-dialog aria-labelledby="export-heading">
    <h2 class="fs-6" id="export-heading">Export Sample — simulated template</h2>
    <p class="small">Prefilled identity fields and blank applicable marks fields. No Excel file is generated or downloaded.</p>
    <p class="small" data-export-scope></p>
    <div class="table-responsive"><table class="table table-sm align-middle"><thead data-export-columns></thead><tbody data-export-rows></tbody></table></div>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-close-export>Close</button>
</dialog>
<dialog class="border rounded p-3 marks-transfer-dialog" data-import-dialog aria-labelledby="import-heading">
    <h2 class="fs-6" id="import-heading">Import Marks — simulated Excel</h2>
    <p class="small">Select a sample filename and validation scenario. File contents are never read or uploaded; validation uses synthetic fixture rows. Existing marks are replaced only after Apply Marks. Marks are not submitted.</p>
    <label class="form-label small" for="marks-import-file">Excel file (filename only)</label><input class="form-control form-control-sm mb-2" type="file" id="marks-import-file" accept=".xlsx,.xls" aria-describedby="import-file-help"><p id="import-file-help" class="small text-secondary">Choose an .xlsx or .xls filename. Actual format inspection and parsing are deferred.</p>
    <label class="form-label small" for="marks-import-scenario">Synthetic validation scenario</label><select class="form-select form-select-sm mb-2" id="marks-import-scenario">
        @foreach (['valid' => 'Valid marks', 'absent' => 'Explicit absence', 'duplicate' => 'Duplicate Student ID', 'unknown' => 'Unknown Student ID', 'mismatch' => 'Mismatched template', 'invalid' => 'Invalid marks', 'maximum' => 'Maximum exceeded', 'missing' => 'Missing student'] as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
    </select>
    <button type="button" class="btn btn-sm btn-outline-primary mb-2" data-validate-import>Validate Preview</button>
    <p class="small" role="status" aria-live="polite" data-import-feedback></p>
    <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th scope="col">Row</th><th scope="col">Student ID</th><th scope="col">Student Name</th><th scope="col">Theory</th><th scope="col">Practical</th><th scope="col">Absent</th><th scope="col">Validation</th></tr></thead><tbody data-import-rows></tbody></table></div>
    <div class="d-flex gap-2"><button type="button" class="btn btn-sm btn-outline-secondary" data-close-import>Cancel</button><button type="button" class="btn btn-sm btn-primary" data-apply-import disabled>Apply Marks</button></div>
</dialog>
