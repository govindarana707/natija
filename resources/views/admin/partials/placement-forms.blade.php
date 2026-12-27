<div class="modal fade" id="offering-editor" tabindex="-1" aria-labelledby="offering-title" aria-hidden="true" @if ($errors->offering->any()) data-open-academic-form @endif>
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="POST" action="{{ route('admin.offerings.store') }}">@csrf
        <div class="modal-header"><h2 id="offering-title" class="modal-title fs-5">Add Class Offering</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
            @if ($errors->offering->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($errors->offering->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            <label for="offering-session" class="form-label">Academic session</label><select id="offering-session" name="session_id" class="form-select form-select-sm mb-3" required><option value="">Select session</option>@foreach ($sessions as $session)@if (in_array($session->status, ['Planned', 'Active'], true))<option value="{{ $session->id }}" @selected(old('session_id', $filters['session_id'] ?? '') == $session->id)>{{ $session->label }}</option>@endif @endforeach</select>
            <label for="offering-class" class="form-label">Class master</label><select id="offering-class" name="class_id" class="form-select form-select-sm mb-3" required><option value="">Select class</option>@foreach ($classChoices as $class)@if ($class->is_active)<option value="{{ $class->id }}" @selected(old('class_id') == $class->id)>{{ $class->name }}</option>@endif @endforeach</select>
            <label for="offering-mode" class="form-label">Cohort mode</label><select id="offering-mode" name="section_mode" class="form-select form-select-sm" required><option value="">Select mode</option><option @selected(old('section_mode') === 'Sectionless')>Sectionless</option><option @selected(old('section_mode') === 'Sectioned')>Sectioned</option></select>
            <p class="small text-secondary mt-2 mb-0">Sectionless explicitly creates one cohort with no section. Sectioned cohorts are added separately. Choose from up to 100 matching active masters; use the page search to narrow choices. Mode conversions are unavailable.</p>
        </div>
        <div class="modal-footer"><button class="btn btn-sm btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save Offering</button></div>
    </form></div></div>
</div>
@foreach ($offerings as $offering)
<div class="modal fade" id="cohort-editor-{{ $offering->id }}" tabindex="-1" aria-labelledby="cohort-title-{{ $offering->id }}" aria-hidden="true" @if ($errors->cohort->any() && session('cohortEditor') == $offering->id) data-open-academic-form @endif>
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="POST" action="{{ route('admin.cohorts.store', $offering->id) }}">@csrf<input type="hidden" name="session_id" value="{{ $offering->session_id }}">
        <div class="modal-header"><h2 id="cohort-title-{{ $offering->id }}" class="modal-title fs-5">Add Cohort</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body"><p>{{ $offering->schoolClass->name }} / {{ $offering->session->label }} / {{ $offering->section_mode }}</p>
            @if ($errors->cohort->any() && session('cohortEditor') == $offering->id)<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($errors->cohort->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            <label class="form-label" for="cohort-section-{{ $offering->id }}">Section master</label><select id="cohort-section-{{ $offering->id }}" name="section_id" class="form-select form-select-sm"><option value="">No section (sectionless only)</option>@foreach ($sectionChoices as $section)@if ($section->is_active)<option value="{{ $section->id }}" @selected(old('section_id') == $section->id)>{{ $section->name }}</option>@endif @endforeach</select>
            <p class="small text-secondary mt-2 mb-0">Choose from up to 100 matching active section masters; use the page search to narrow choices. The existing offering mode is enforced on the server; historical cohorts cannot be replaced.</p>
        </div>
        <div class="modal-footer"><button class="btn btn-sm btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save Cohort</button></div>
    </form></div></div>
</div>
@endforeach
