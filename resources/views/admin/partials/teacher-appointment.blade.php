<section class="border-bottom pb-2 mb-3" aria-labelledby="current-responsibilities">
    @if (session('assignmentSaved'))
        <div role="status" class="alert alert-success py-2 small mb-2">{{ session('assignmentSaved') }}</div>
    @endif
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h3 id="current-responsibilities" class="fs-6 mb-0">Class Teacher responsibilities</h3>
        @if ($eligible)
            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#teacher-appointment">
                Appoint as Class Teacher
            </button>
        @endif
    </div>
    @forelse ($current as $duty)
        <div class="d-flex align-items-center flex-wrap gap-2 mt-2 small">
            <span class="fw-semibold">{{ $duty->schoolClass->name }}@if (filled($duty->section_label)) · {{ $duty->section_label }}@endif</span>
            <span class="text-secondary">{{ $duty->schoolClass->session->label }}</span>
            <button type="button" data-bs-toggle="modal" data-bs-target="#teacher-appointment" data-duty="manage-{{ $duty->id }}"
                    class="btn btn-sm btn-outline-secondary ms-auto">Manage</button>
        </div>
    @empty
        <p class="small text-secondary mt-2 mb-0">No current class responsibility.</p>
    @endforelse
</section>
@if ($eligible || $current->isNotEmpty())
    <div class="modal fade" id="teacher-appointment" tabindex="-1" aria-labelledby="teacher-appointment-title" aria-hidden="true"
        @if ($errors->any() && old('from_teacher') === $detail->teacher_code) data-reopen @endif>
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h2 class="modal-title fs-6" id="teacher-appointment-title">Class Teacher · {{ $detail->full_name }}</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                @if ($classes->isEmpty())
                    <p class="modal-body mb-0">No active classes are available for appointment.</p>
                @else
                    <form method="post" action="{{ route('admin.assignments.class-teacher') }}" class="d-flex flex-column overflow-auto">
                        @csrf
                        <input type="hidden" name="from_teacher" value="{{ $detail->teacher_code }}">
                        <input type="hidden" name="teacher_user_id" value="{{ $detail->id }}">
                        <input type="hidden" name="session_id" value="{{ $classes->first()->session_id }}">
                        <input type="hidden" name="class_id" disabled>
                        <input type="hidden" name="expected_updated_at" disabled>
                        <div class="modal-body py-2 small">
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
                        <div class="modal-footer py-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button class="btn btn-sm btn-primary" type="submit" disabled>Appoint</button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    </div>
@endif
