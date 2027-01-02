<div class="modal fade" id="schedule-editor" tabindex="-1" aria-labelledby="schedule-editor-title" aria-hidden="true"
     data-restore="{{ $errors->any() && old('exam_subject_id') ? 'true' : 'false' }}"
     data-default-date="{{ $exam->starts_on->format('Y-m-d') }}">
    <div class="modal-dialog">
        <form method="POST" class="modal-content" action="{{ route('admin.examinations.schedule', [$exam, $class]) }}">
            @csrf
            <input type="hidden" name="expected_revision" value="{{ $exam->revision }}">
            <input type="hidden" name="exam_subject_id" value="{{ is_scalar(old('exam_subject_id')) ? old('exam_subject_id') : '' }}">
            <input type="hidden" name="schedule_revision" value="{{ is_scalar(old('schedule_revision')) ? old('schedule_revision') : 0 }}">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="schedule-editor-title">Schedule</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="text-secondary" data-schedule-subject></p>
                @if($errors->any() && old('exam_subject_id'))
                    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
                @endif
                <div class="row g-2">
                    @foreach(['exam_date' => ['Examination date', 'date'], 'start_time' => ['Start time (NPT)', 'time'], 'end_date' => ['End date', 'date'], 'end_time' => ['End time (NPT)', 'time']] as $field => [$label, $type])
                        <div class="col-6">
                            <label class="form-label" for="schedule-{{ $field }}">{{ $label }}</label>
                            <input class="form-control form-control-sm" id="schedule-{{ $field }}" name="{{ $field }}" type="{{ $type }}"
                                   @if($type === 'time') step="1" @endif required value="{{ is_scalar(old($field)) ? old($field) : '' }}">
                        </div>
                    @endforeach
                    <div class="col-12">
                        <label class="form-label" for="schedule-location">Location (optional)</label>
                        <input class="form-control form-control-sm" id="schedule-location" name="location" maxlength="150"
                               value="{{ is_string(old('location')) ? old('location') : '' }}">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Schedule</button>
            </div>
        </form>
    </div>
</div>
