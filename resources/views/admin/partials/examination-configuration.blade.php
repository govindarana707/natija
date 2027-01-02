<section class="dashboard-panel" aria-labelledby="exam-settings-heading">
    <h2 id="exam-settings-heading" class="panel-heading">Examination settings</h2>
    <div class="my-2 small">
    @if ($exam->canSelectResultSystem() && in_array($exam->session->status, ['Planned','Active'], true))
        <form method="POST" action="{{ route('admin.examinations.result-system', $exam) }}" class="d-flex gap-2 align-items-center flex-wrap">
            @csrf
            @method('PATCH')
            <input type="hidden" name="expected_revision" value="{{ $exam->revision }}">
            <label for="exam-system" class="form-label mb-0">Result system</label>
            <select id="exam-system" name="result_system" class="form-select form-select-sm w-auto" required>
                @if ($exam->result_system === 'Legacy')
                    <option selected disabled value="">Legacy (grades and marks)</option>
                @endif
                @foreach (\App\Models\Examination::RESULT_SYSTEMS as $system)
                    <option @selected($exam->result_system === $system)>{{ $system }}</option>
                @endforeach
            </select>
            <button class="btn btn-sm btn-primary">Save format</button>
            <span class="text-secondary">Locks at the first marks entry.</span>
        </form>
    @else
        <strong>Result system</strong> · {{ $exam->result_system === 'Legacy' ? 'Legacy (grades and marks)' : $exam->result_system }} · Locked
    @endif
</div>

    <h3 class="exam-subheading">Configuration lock</h3>
    <p class="exam-help">{{ $editable ? 'Academic configuration is editable.' : 'Configuration is read-only. Marking, roster or historical workflow locks cannot be overridden here.' }}</p>
</section>
