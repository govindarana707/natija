@php
    $isEdit = $subject !== null;
    $value = static function ($field, $default = '') use ($restoreOld) {
        $value = $restoreOld ? old($field, $default) : $default;

        return is_scalar($value) ? $value : '';
    };
    $initialMode = $isEdit
        ? ($subject->theory_max !== null ? ($subject->practical_max !== null ? 'Both' : 'Theory') : 'Practical')
        : 'Theory';
    $mode = $value('mode', $initialMode);
@endphp
<div class="modal fade exam-subject-modal" id="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}-title" aria-hidden="true"
     data-open-on-load="{{ ($isEdit || ($restoreOld && $errors->any())) ? 'true' : 'false' }}">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="POST" class="modal-content" data-subject-form
              action="{{ $isEdit ? route('admin.examinations.subjects.update', ['exam' => $exam, 'examClass' => $selectedClass, 'subject' => $subject]) : route('admin.examinations.subjects.store', ['exam' => $exam, 'examClass' => $selectedClass]) }}">
            @csrf
            @if($isEdit)
                @method('PATCH')
                <input type="hidden" name="subject_revision" value="{{ $subject->revision }}">
            @endif
            <input type="hidden" name="expected_revision" value="{{ $exam->revision }}">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="{{ $modalId }}-title">{{ $isEdit ? 'Edit Subject' : 'Add Subject' }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                @if($restoreOld && $errors->any())
                    <div class="alert alert-danger" role="alert">
                        <strong>Check the subject configuration.</strong>
                        <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif
                <div class="exam-subject-fields">
                    <div class="exam-subject-field">
                        <label class="form-label" for="{{ $modalId }}-subject">Subject</label>
                        @if($isEdit)
                            <input id="{{ $modalId }}-subject" class="form-control form-control-sm" value="{{ $subject->code_snapshot }} / {{ $subject->name_snapshot }}" readonly>
                        @else
                            <select id="{{ $modalId }}-subject" name="subject_id" class="form-select form-select-sm" required>
                                <option value="">Select subject</option>
                                @foreach($subjectChoices as $choice)
                                    <option value="{{ $choice->id }}" @selected((string) $value('subject_id') === (string) $choice->id)>{{ $choice->code }} / {{ $choice->name }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>
                    <div class="exam-subject-field">
                        <label class="form-label" for="{{ $modalId }}-credit">Credit Hours</label>
                        @if($isEdit)
                            <input id="{{ $modalId }}-credit" class="form-control form-control-sm" value="{{ $subject->credit_hours }}" readonly>
                            <p class="exam-help">Stored credit hours cannot be changed here.</p>
                        @else
                            <input id="{{ $modalId }}-credit" name="credit_hours" type="number" min="0.01" max="9999.99" step="0.01" required class="form-control form-control-sm" value="{{ $value('credit_hours') }}">
                            <p class="exam-help">Enter the approved credit hours for this subject.</p>
                        @endif
                    </div>
                    <div class="exam-subject-field">
                        <label class="form-label" for="{{ $modalId }}-mode">Assessment Components</label>
                        <select id="{{ $modalId }}-mode" name="mode" class="form-select form-select-sm" required>
                            @foreach(['Theory' => 'Theory Only', 'Practical' => 'Practical Only', 'Both' => 'Theory + Practical'] as $key => $label)
                                <option value="{{ $key }}" @selected($mode === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    @foreach(['theory' => 'Theory', 'practical' => 'Practical'] as $component => $label)
                        @php $applies = $mode === 'Both' || $mode === $label; @endphp
                        <fieldset class="exam-assessment" data-assessment="{{ $label }}" @unless($applies) hidden @endunless>
                            <legend>{{ $label }} Assessment</legend>
                            <div class="row g-2">
                                @foreach(['max' => 'Maximum marks', 'pass' => 'Pass marks'] as $part => $caption)
                                    @php $field = $component.'_'.$part; @endphp
                                    <div class="col-sm-6">
                                        <label class="form-label" for="{{ $modalId }}-{{ $field }}">{{ $caption }}</label>
                                        <input id="{{ $modalId }}-{{ $field }}" name="{{ $field }}" type="number" step="0.01"
                                               min="{{ $part === 'max' ? '0.01' : '0' }}" max="999999.99"
                                               class="form-control form-control-sm" value="{{ $value($field, $subject?->$field ?? '') }}"
                                               @if($applies) required @else disabled @endif>
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                    <div class="exam-marks-preview">
                        <span>Calculated Full Marks Preview</span>
                        <output data-full-marks aria-live="polite">—</output>
                        <p class="exam-help">Each applicable component must meet its own pass marks.</p>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">{{ $isEdit ? 'Save Configuration' : 'Add Subject' }}</button>
            </div>
        </form>
    </div>
</div>
