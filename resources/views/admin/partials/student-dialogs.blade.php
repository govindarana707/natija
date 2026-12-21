<div class="modal fade" id="student-editor" tabindex="-1" aria-labelledby="student-editor-title" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
<form data-student-form>
    <div class="modal-header"><h2 class="modal-title fs-5" id="student-editor-title">Add Student</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close student form"></button></div>
    <div class="modal-body">
        <p class="small text-secondary">Identity changes apply across mock enrollments. Academic changes affect only the selected enrollment. Dates of birth use AD.</p>
        <fieldset class="mb-3"><legend class="fs-6">Student identity</legend><div class="row g-2">
            @foreach (['name' => 'Full name', 'dob' => 'Date of birth (AD)', 'guardian' => 'Guardian name', 'contact' => 'Guardian contact'] as $key => $label)
                <div class="col-sm-6"><label class="form-label" for="student-{{ $key }}">{{ $label }}</label><input class="form-control form-control-sm" id="student-{{ $key }}" type="{{ $key === 'dob' ? 'date' : 'text' }}" maxlength="100" required></div>
            @endforeach
            <div class="col-sm-6"><label class="form-label" for="student-gender">Gender</label><select class="form-select form-select-sm" id="student-gender" required><option value="">Select gender</option><option>Female</option><option>Male</option><option>Other</option><option>Prefer not to say</option></select></div>
            <div class="col-sm-6"><label class="form-label" for="student-address">Address</label><input class="form-control form-control-sm" id="student-address" maxlength="200" required></div>
        </div></fieldset>
        <fieldset><legend class="fs-6">Academic enrollment</legend><div class="row g-2">
            <div class="col-sm-6"><label class="form-label" for="student-form-session">Academic session</label><select class="form-select form-select-sm" id="student-form-session" required><option>2083</option><option>2082</option><option>2084</option></select></div>
            <div class="col-sm-6"><label class="form-label" for="student-form-class">Class</label><select class="form-select form-select-sm" id="student-form-class" required></select></div>
            <div class="col-sm-4"><label class="form-label" for="student-form-section">Section</label><select class="form-select form-select-sm" id="student-form-section" required><option>A</option><option>B</option></select></div>
            <div class="col-sm-4"><label class="form-label" for="student-roll">Roll No.</label><input class="form-control form-control-sm" id="student-roll" required pattern="[0-9]{1,6}" maxlength="6" inputmode="numeric" aria-describedby="student-roll-help"><small id="student-roll-help" class="text-secondary">1-6 digits; unique in this mock class/section/session.</small></div>
            <div class="col-sm-4"><label class="form-label" for="student-form-status">Enrollment status</label><select class="form-select form-select-sm" id="student-form-status" required><option>Active</option><option>Inactive</option></select></div>
        </div></fieldset>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save Student</button></div>
</form>
</div></div></div>
<div class="modal fade" id="student-details" tabindex="-1" aria-labelledby="student-details-title" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h2 class="modal-title fs-5" id="student-details-title">Student details</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close student details"></button></div>
    <div class="modal-body"><h3 class="fs-6">Student identity</h3><dl class="row small" data-student-identity></dl><h3 class="fs-6">Academic enrollments</h3><div class="table-responsive examinations-table"><table class="table mb-0"><caption class="visually-hidden">Mock academic enrollment history for this student</caption><thead><tr><th scope="col">Session</th><th scope="col">Class</th><th scope="col">Section</th><th scope="col">Roll No.</th><th scope="col">Status</th></tr></thead><tbody data-student-history></tbody></table></div></div>
    <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
</div></div></div>
