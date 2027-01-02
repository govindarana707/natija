<div id="teacher-appointment" hidden @if ($errors->any() && old('from_teacher') === $detail->teacher_code) data-reopen @endif>
    <h3 id="teacher-appointment-title" class="fs-6 mb-1" tabindex="-1">Class Teacher appointment</h3>
    @if ($classes->isEmpty())
        <p class="text-secondary small">No active classes are available for appointment.</p>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-duty-back>Back to details</button>
    @else
    <form method="post" action="{{ route('admin.assignments.class-teacher') }}" class="pt-2">
        @csrf
        <input type="hidden" name="from_teacher" value="{{ $detail->teacher_code }}">
        <input type="hidden" name="teacher_user_id" value="{{ $detail->id }}">
        <input type="hidden" name="session_id" value="{{ $classes->first()->session_id }}">
        <input type="hidden" name="class_id" disabled>
        <input type="hidden" name="expected_updated_at" disabled>
        <div class="small">
            @if ($errors->any() && old('from_teacher') === $detail->teacher_code)
                <p role="alert" class="text-danger mb-2">{{ $errors->first() }}</p>
            @endif
            <label class="form-label" for="duty-scope">Class / section · {{ $classes->first()->session->label }}</label>
            <select class="form-select form-select-sm mb-2" id="duty-scope" required>
                <option value="">Select responsibility</option>
                @foreach ($classes as $offering)
                    @php($sectioned = $offering->section_mode === 'Sectioned')
                    @if ($eligible && ($sectioned || $offering->teacherAssignments->isEmpty()))
                        <option value="new-{{ $offering->id }}" data-class="{{ $offering->id }}"
                                @if ($sectioned) data-sectioned @endif>
                            {{ $offering->name }} · {{ $sectioned ? 'New section' : 'Unassigned' }}
                        </option>
                    @endif
                    @foreach ($offering->teacherAssignments as $row)
                        @php($mine = $row->teacher_user_id === $detail->id)
                        @if ($eligible || $mine)
                            <option value="{{ $mine ? 'manage' : 'take' }}-{{ $row->id }}"
                                    data-route="{{ route('admin.assignments.lifecycle', $row->id) }}"
                                    data-version="{{ $row->updated_at->format('Y-m-d H:i:s.u') }}">
                                {{ $offering->name }}@if (filled($row->section_label)) · {{ $row->section_label }}@endif
                                · {{ $mine ? 'Currently assigned' : 'Reassign from '.$row->teacher?->full_name }}
                            </option>
                        @endif
                    @endforeach
                @endforeach
            </select>
            <div data-duty-field hidden>
                <label for="duty-section" class="form-label">Section</label>
                <input id="duty-section" name="section_label" class="form-control form-control-sm mb-2" disabled maxlength="40">
            </div>
            <div data-duty-field hidden>
                <label class="form-label" for="duty-action">Change responsibility</label>
                <select id="duty-action" name="action" class="form-select form-select-sm mb-2" disabled required>
                    <option value="">Choose action</option>
                    <option value="reassign">Reassign to another teacher</option>
                    <option value="end">Remove Class Teacher</option>
                </select>
            </div>
            <div data-duty-field hidden>
                <label class="form-label" for="duty-next">Replacement teacher</label>
                <select id="duty-next" name="replacement_teacher_user_id" class="form-select form-select-sm mb-2" disabled required>
                    <option value="">Select teacher</option>
                    <option value="{{ $detail->id }}" hidden>{{ $detail->full_name }}</option>
                    @foreach ($replacements as $teacher)
                        <option value="{{ $teacher->id }}">{{ $teacher->teacher_code }} · {{ $teacher->full_name }}</option>
                    @endforeach
                </select>
            </div>
            <label class="form-label" for="duty-reason">Reason</label>
            <input id="duty-reason" class="form-control form-control-sm mb-2" name="reason" maxlength="500" required>
            <label><input type="checkbox" name="confirmed" value="1" required> Confirm this change takes effect immediately.</label>
        </div>
        <div class="d-flex justify-content-end gap-2 mt-3">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-duty-back>Cancel</button>
            <button class="btn btn-sm btn-primary" type="submit" disabled>Appoint</button>
        </div>
    </form>
    @endif
</div>
