<x-admin.panel title="Examination settings (preview only)" heading-id="exam-settings-heading" class="mt-3" id="examination-settings">
    <p class="small text-secondary">No official grading policy is configured. Grade labels come from existing mock marksheets; boundaries and GPA values start unset. This percentage-based form is illustrative only. Endpoint inclusivity, full coverage and the official GPA scale remain undecided.</p>
    <form data-exam-settings-form>
        <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Grading scale preview"><table class="table align-middle mb-0"><caption class="visually-hidden">Editable grading scale presentation sample, not a grading engine</caption><thead><tr><th scope="col">Grade label</th><th scope="col">Lower boundary (%)</th><th scope="col">Upper boundary (%)</th><th scope="col">GPA value</th><th scope="col">Preview state</th></tr></thead><tbody data-grade-bands></tbody></table></div>
        <p class="small text-secondary mt-2">A row may remain unconfigured. If any numeric field is entered, fill all three. Preview ranges must increase and not overlap internally; shared endpoints do not define official inclusivity. GPA values must be nonnegative; no maximum or conversion formula is assumed.</p>
        <fieldset class="my-3"><legend class="fs-6">Marksheet display preferences</legend>
            @foreach (['showLogo' => 'Show school logo', 'showDob' => 'Show date of birth', 'showGrades' => 'Show grades and GPA', 'showSnapshot' => 'Show snapshot status'] as $key => $label)
            <div class="form-check"><input id="preference-{{ $key }}" class="form-check-input" type="checkbox" data-display-preference="{{ $key }}"><label class="form-check-label small" for="preference-{{ $key }}">{{ $label }}</label></div>
            @endforeach
        </fieldset>
        <section class="border rounded p-3 mb-3" aria-labelledby="preference-preview-heading"><h3 class="fs-6" id="preference-preview-heading">Mock marksheet display sample</h3><img src="{{ asset('images/branding/natija-logo-compact.png') }}" alt="Sample school logo" width="40" height="40" class="object-fit-contain mb-2" data-preference-logo hidden><p class="small mb-1" data-preference-school>{{ $preview['school'] }}</p><p class="small mb-1" data-preference-student></p><p class="small mb-1" data-preference-dob></p><p class="small mb-1" data-preference-grades></p><p class="small mb-0" data-preference-snapshot></p></section>
        <p class="small text-secondary">Preferences affect this sample only. Existing mock grades/GPA do not change when boundaries are edited. Nothing is applied to other marksheets or result previews.</p>
        <p class="small text-danger" role="alert" data-exam-settings-error></p>
        <p class="small" role="status" aria-live="polite" data-exam-settings-feedback></p>
        <div class="dashboard-actions"><button type="submit" class="btn btn-primary">Save Examination Preview</button><button type="button" class="btn btn-outline-secondary" data-cancel-exam-settings>Cancel Examination Changes</button></div>
    </form>
</x-admin.panel>
