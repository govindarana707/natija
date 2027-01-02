@php
    $selectedClasses = is_array(old('class_ids')) ? array_map('strval', array_filter(old('class_ids'), 'is_scalar')) : [];
@endphp
<div class="modal fade" id="create-examination" tabindex="-1" aria-labelledby="create-examination-title" aria-hidden="true"
     data-open-on-load="{{ $errors->any() && session()->hasOldInput() ? 'true' : 'false' }}">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="POST" action="{{ route('admin.examinations.store') }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="create-examination-title">Add Examination</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                @if($errors->any())
                    <div class="alert alert-danger" role="alert">
                        <strong>Check the examination details.</strong>
                        <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif
                <fieldset class="exam-create-section">
                    <legend>Basic Information</legend>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="exam-name">Examination name</label>
                            <input id="exam-name" name="name" class="form-control form-control-sm @error('name') is-invalid @enderror" required maxlength="150" value="{{ is_string(old('name')) ? old('name') : '' }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="create-session">Academic session</label>
                            <select id="create-session" name="session_id" required class="form-select form-select-sm @error('session_id') is-invalid @enderror">
                                <option value="">Select session</option>
                                @foreach($sessions->whereIn('status', ['Planned', 'Active']) as $session)
                                    <option value="{{ $session->id }}" @selected(old('session_id') == $session->id)>{{ $session->label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="create-type">Examination type</label>
                            <select id="create-type" name="type_code" required class="form-select form-select-sm @error('type_code') is-invalid @enderror">
                                <option value="">Select type</option>
                                @foreach($types as $type)<option value="{{ $type }}" @selected(old('type_code') == $type)>{{ $type }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="create-system" class="form-label">Result system</label>
                            <select id="create-system" name="result_system" required class="form-select form-select-sm @error('result_system') is-invalid @enderror">
                                @foreach(\App\Models\Examination::RESULT_SYSTEMS as $system)<option @selected(old('result_system', 'GPA') === $system)>{{ $system }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                </fieldset>
                <fieldset class="exam-create-section">
                    <legend>Examination Schedule</legend>
                    <div class="row g-3">
                        @foreach(['starts_on' => 'Start date (AD)', 'ends_on' => 'End date (AD)'] as $field => $label)
                            <div class="col-md-4">
                                <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                                <input id="{{ $field }}" name="{{ $field }}" type="date" required class="form-control form-control-sm @error($field) is-invalid @enderror" value="{{ is_string(old($field)) ? old($field) : '' }}">
                            </div>
                        @endforeach
                        <div class="col-md-4">
                            <label for="bs-year" class="form-label">Confirmed BS examination year</label>
                            <input id="bs-year" name="symbol_bs_year" type="number" min="1000" max="9999" required class="form-control form-control-sm @error('symbol_bs_year') is-invalid @enderror" value="{{ is_scalar(old('symbol_bs_year')) ? old('symbol_bs_year') : '' }}">
                        </div>
                    </div>
                </fieldset>
                <fieldset class="exam-create-section">
                    <legend>Academic Configuration</legend>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="create-policy" class="form-label">Approved grading version</label>
                            <input id="create-policy" name="grading_version" class="form-control form-control-sm" value="{{ \App\Services\Results\GradingRegistry::VERSION }}" readonly>
                        </div>
                        <div class="col-md-8">
                            <label for="create-classes" class="form-label">Applicable classes</label>
                            <select id="create-classes" name="class_ids[]" multiple size="5" required aria-describedby="class-help" class="form-select form-select-sm {{ $errors->has('class_ids') || $errors->has('class_ids.*') ? 'is-invalid' : '' }}">
                                @foreach($offerings->where('status', 'Active') as $offering)
                                    <option value="{{ $offering->id }}" data-session="{{ $offering->session_id }}" @selected(in_array((string) $offering->id, $selectedClasses, true))>{{ $offering->session->label }} / {{ $offering->name }}</option>
                                @endforeach
                            </select>
                            <p id="class-help" class="exam-help">Select one or more classes from the chosen session, up to 100.</p>
                        </div>
                    </div>
                </fieldset>
                <p class="exam-help">Creates a Draft examination. No grading values are generated.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Create Draft</button>
            </div>
        </form>
    </div>
</div>
