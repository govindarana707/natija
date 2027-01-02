@if ($lifecycle)
    @if (isset($lifecycle['blocker']))
        <p class="exam-help mb-0" role="status">{{ $lifecycle['blocker'] }}</p>
    @else
        <form method="POST" action="{{ route('admin.examinations.transition', $exam) }}" class="mt-3">
            @csrf
            <input type="hidden" name="expected_revision" value="{{ $exam->revision }}">
            <input type="hidden" name="target" value="{{ $lifecycle['target'] }}">
            @if ($lifecycle['target'] === 'Archived')
                <label for="archive-backup" class="form-label">Successful backup checkpoint reference</label>
                <input id="archive-backup" name="backup_reference" required maxlength="100"
                       pattern="[A-Za-z0-9][A-Za-z0-9._-]{0,99}" class="form-control form-control-sm mb-2 w-auto"
                       aria-describedby="archive-attestation" value="{{ is_string(old('backup_reference')) ? old('backup_reference') : '' }}">
                <p class="exam-help" id="archive-attestation">Archiving confirms that this backup succeeded.</p>
            @endif
            <button type="submit" class="btn btn-sm btn-primary"
                    @if ($lifecycle['target'] === 'Archived') name="backup_confirmed" value="1" @endif>{{ $lifecycle['label'] }}</button>
        </form>
    @endif
@endif
