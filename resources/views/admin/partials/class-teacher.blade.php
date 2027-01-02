<div class="modal fade" id="assignment-change" tabindex="-1" aria-labelledby="change-heading" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
        <form class="modal-content" method="post">
            @csrf
            <div class="modal-header py-2">
                <h2 class="modal-title fs-6" id="change-heading"></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body small">
                <p class="fw-semibold text-break mb-2" data-context></p>
                <fieldset disabled data-appointment>
                    <input type="hidden" name="session_id">
                    <input type="hidden" name="class_id">
                    <div class="mb-2">
                        <label for="appointment-section" class="form-label">Section</label>
                        <input class="form-control form-control-sm" id="appointment-section" name="section_label" maxlength="40">
                    </div>
                </fieldset>
                <fieldset disabled data-lifecycle>
                    <input type="hidden" name="action">
                    <input type="hidden" name="expected_updated_at">
                </fieldset>
                <div class="mb-2" data-staff>
                    <label for="assignment-candidate" class="form-label">Teacher</label>
                    <select class="form-select form-select-sm" id="assignment-candidate" required disabled>
                        <option value="">Select teacher</option>
                        @foreach ($teachers as $candidate)
                            @if ($candidate->employment_status === 'Active')
                                <option value="{{ $candidate->id }}" data-active="{{ (int) ($candidate->status === 'Active') }}">{{ $candidate->full_name }} · {{ $candidate->teacher_code }}</option>
                            @endif
                        @endforeach
                    </select>
                </div>
                <label class="form-label" for="change-reason">Reason</label>
                <textarea id="change-reason" class="form-control form-control-sm mb-2" name="reason" rows="2" maxlength="500" required></textarea>
                <label class="form-check">
                    <input class="form-check-input" type="checkbox" name="confirmed" value="1" required>
                    <span class="form-check-label">I confirm this change takes effect immediately.</span>
                </label>
            </div>
            <div class="modal-footer py-2">
                <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-sm btn-primary" type="submit" disabled></button>
            </div>
        </form>
    </div>
</div>
