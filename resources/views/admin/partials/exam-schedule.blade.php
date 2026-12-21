<div data-exam-panel="schedule" hidden>
    <div class="dashboard-actions mb-2"><button type="button" class="btn btn-sm btn-primary" data-add-schedule>Add Schedule</button></div>
    <x-admin.panel title="Exam schedule" heading-id="schedule-heading">
        <p class="small text-secondary">Dates use AD and must fall within the selected examination range. This preview uses one slot per configured subject.</p>
        <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Exam schedule table"><table class="table align-middle mb-0"><caption class="visually-hidden">Sample examination schedule</caption><thead><tr><th scope="col">Subject</th><th scope="col">Date (AD)</th><th scope="col">Start</th><th scope="col">End</th><th scope="col">Room</th><th scope="col">Action</th></tr></thead><tbody data-schedule-rows></tbody></table></div>
    </x-admin.panel>
    <x-admin.panel title="Student symbol preview" heading-id="symbols-heading" class="mt-3">
        <p class="small text-secondary">Manual preview for an explicit synthetic participant roster. Blank means unassigned. Values are checked only within this preview exam; official numbering and eligibility rules remain pending.</p>
        <form data-symbol-form>
            <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Student symbol preview table"><table class="table align-middle mb-0"><caption class="visually-hidden">Synthetic examination participants and manually entered symbol previews</caption><thead><tr><th scope="col">Student ID</th><th scope="col">Name</th><th scope="col">Class / Section</th><th scope="col">Roll No.</th><th scope="col">Symbol number</th></tr></thead><tbody data-symbol-rows></tbody></table></div>
            <p class="small text-danger mt-2 mb-0" role="alert" data-symbol-error></p>
            <div class="dashboard-actions mt-2"><button type="submit" class="btn btn-sm btn-outline-primary" data-apply-symbols>Apply Symbol Preview</button></div>
        </form>
    </x-admin.panel>
</div>
<div class="modal fade" id="schedule-editor" tabindex="-1" aria-labelledby="schedule-editor-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form data-schedule-form>
    <div class="modal-header"><h2 class="modal-title fs-5" id="schedule-editor-title">Add Schedule</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close schedule form"></button></div>
    <div class="modal-body">
        <div class="mb-2"><label class="form-label" for="schedule-subject">Configured subject</label><select id="schedule-subject" class="form-select form-select-sm" required></select></div>
        <div class="mb-2"><label class="form-label" for="schedule-date">Date (AD)</label><input id="schedule-date" class="form-control form-control-sm" type="date" required></div>
        <div class="row g-2 mb-2"><div class="col-6"><label class="form-label" for="schedule-start">Start time</label><input id="schedule-start" class="form-control form-control-sm" type="time" required></div><div class="col-6"><label class="form-label" for="schedule-end">End time</label><input id="schedule-end" class="form-control form-control-sm" type="time" required></div></div>
        <label class="form-label" for="schedule-room">Room</label><input id="schedule-room" class="form-control form-control-sm" maxlength="60" required>
        <p class="small text-danger mt-2 mb-0" role="alert" data-schedule-error></p>
    </div><div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save Schedule</button></div>
</form></div></div></div>
