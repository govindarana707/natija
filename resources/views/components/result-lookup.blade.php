@props(['school'])
<div class="portal-results-content" data-student-portal>
    <section class="portal-form portal-lookup" aria-labelledby="lookup-heading">
        <h2 id="lookup-heading">View Examination Result</h2><p class="small text-secondary">Local mock preview. Use synthetic example inputs only; no real student records are queried.</p>
        <form data-lookup-form novalidate autocomplete="off">
            <div class="lookup-row"><label class="form-label" for="lookup-exam">Examination</label><select id="lookup-exam" class="form-select form-select-sm" required aria-describedby="lookup-exam-error"><option value="">Select Examination</option></select><p class="small text-danger mt-1 mb-0" id="lookup-exam-error"></p></div>
            <div class="lookup-row"><label class="form-label" for="lookup-symbol">Symbol Number</label><input id="lookup-symbol" class="form-control form-control-sm" required maxlength="40" autocomplete="off" aria-describedby="lookup-symbol-error"><p class="small text-danger mt-1 mb-0" id="lookup-symbol-error"></p></div>
            <div class="lookup-row"><label class="form-label" for="lookup-dob">Date of Birth (AD)</label><input id="lookup-dob" class="form-control form-control-sm" type="date" required autocomplete="off" aria-describedby="lookup-dob-error"><p class="small text-danger mt-1 mb-0" id="lookup-dob-error"></p></div>
            <button type="submit" class="btn btn-primary lookup-submit">View Result</button>
        </form>

    </section>
    @if (app()->environment(['local', 'testing']))
    <details class="portal-samples small"><summary>Use synthetic sample inputs</summary><label class="form-label mt-2" for="lookup-example">Mock example</label><select id="lookup-example" class="form-select form-select-sm"><option value="published">Published result</option><option value="invalid">Invalid credentials</option><option value="unpublished">Unpublished examination</option><option value="empty">No result snapshot</option></select><button type="button" class="btn btn-sm btn-outline-secondary mt-2" data-load-lookup-example>Load Example</button><p class="text-secondary mt-2 mb-0">Demo symbol values are not officially allocated examination identifiers.</p></details>
    @endif
    <p class="small portal-feedback" role="status" aria-live="polite" data-lookup-feedback>Select an examination and enter synthetic details to preview a lookup.</p>
    <section class="dashboard-panel" data-portal-result aria-labelledby="portal-result-heading" hidden>
        <h2 class="panel-heading" id="portal-result-heading">Published result (mock)</h2>
        <dl class="row small"><dt class="col-sm-4">Student</dt><dd class="col-sm-8" data-portal-student></dd><dt class="col-sm-4">Mock total</dt><dd class="col-sm-8" data-portal-total></dd><dt class="col-sm-4">GPA (mock)</dt><dd class="col-sm-8" data-portal-gpa></dd><dt class="col-sm-4">Result status</dt><dd class="col-sm-8" data-portal-status></dd></dl>
        <button type="button" class="btn btn-sm btn-outline-primary" data-view-portal-marksheet>View Marksheet Preview</button>
    </section>
    <div data-portal-marksheet hidden><x-marksheet-preview :school="$school" /></div>
    <noscript><p>Enable JavaScript to use synthetic lookup examples. No lookup is submitted without it.</p></noscript>
</div>
