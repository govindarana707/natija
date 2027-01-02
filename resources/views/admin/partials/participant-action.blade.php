<div class="modal fade" id="participant-action" tabindex="-1" aria-labelledby="participant-action-title" aria-hidden="true"
     data-restore-action="{{ $errors->any() && in_array(old('action'), ['exclude', 'restore', 'finalize'], true) ? old('action') : '' }}">
    <div class="modal-dialog">
        <form method="POST" class="modal-content" action="{{ route('admin.examinations.roster', [$exam, $class]) }}">
            @csrf
            <input type="hidden" name="action" value="{{ is_string(old('action')) ? old('action') : '' }}">
            <input type="hidden" name="participant_id" value="{{ is_scalar(old('participant_id')) ? old('participant_id') : '' }}">
            <input type="hidden" name="expected_revision" value="{{ $exam->revision }}">
            <input type="hidden" name="roster_revision" value="{{ $class->roster_revision }}">
            <input type="hidden" name="confirmed" value="1">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="participant-action-title">Confirm participant action</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p data-participant-name></p>
                <p data-participant-help></p>
                <div data-reason-field @unless(in_array(old('action'), ['exclude', 'restore'], true)) hidden @endunless>
                    <label class="form-label" for="participant-reason">Reason</label>
                    <textarea id="participant-reason" class="form-control" name="reason" maxlength="500"
                              @if(in_array(old('action'), ['exclude', 'restore'], true)) required @else disabled @endif>{{ is_string(old('reason')) ? old('reason') : '' }}</textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" data-confirm-participant>Confirm</button>
            </div>
        </form>
    </div>
</div>
