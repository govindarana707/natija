@php
    $withdraw = $action === 'withdraw';
    $publication = $withdraw || $action === 'publish';
    $destination = match ($action) {
        'process' => route('admin.results.process'),
        'verify' => route('admin.results.verify', $class->result_generation),
        default => route('admin.results.publication'),
    };
@endphp
<details class="result-action" @if (! $withdraw) open @endif>
    <summary>{{ ucfirst($action) }} class results</summary>
    <form method="POST" action="{{ $destination }}" class="pt-2">
        @csrf
        @foreach ($scope as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        @if ($action === 'process')
            <input type="hidden" name="request_key" value="{{ $requestKey }}">
        @else
            @if ($publication)
                <input type="hidden" name="action" value="{{ $action }}">
                <input type="hidden" name="result_generation" value="{{ $class->result_generation }}">
                <input type="hidden" name="class_revision" value="{{ $class->revision }}">
                <input type="hidden" name="grant_epoch" value="{{ $class->grant_epoch }}">
            @endif
            @if ($withdraw)
                <p class="mb-1 text-danger">Withdrawal permanently ends public access for this class.</p>
                <label class="form-label" for="withdrawal-category">Withdrawal category</label>
                <select id="withdrawal-category" name="withdrawal_category" class="form-select form-select-sm mb-2" @required($exam->status === 'Archived')>
                    <option value="">Select category</option>
                    <option value="incorrect">Incorrect result</option>
                    <option value="unauthorized">Unauthorized exposure</option>
                    <option value="privacy">Privacy-sensitive exposure</option>
                </select>
            @endif
            <div class="row g-2 mb-2">
                <div class="col-md">
                    <label class="form-label" for="result-reason">{{ ucfirst($action) }} reason</label>
                    <input id="result-reason" class="form-control form-control-sm" name="reason" value="{{ is_string(old('reason')) ? old('reason') : '' }}" maxlength="1000" required>
                </div>
                @if ($action === 'publish')
                    <div class="col-md">
                        <label class="form-label" for="backup-reference">Backup reference (ID only)</label>
                        <input id="backup-reference" class="form-control form-control-sm" name="backup_reference" maxlength="100" pattern="[A-Za-z0-9][A-Za-z0-9._-]{0,99}" required>
                    </div>
                @endif
            </div>
        @endif
        @if ($action === 'publish')
            <label class="d-block mb-2"><input type="checkbox" name="backup_confirmed" value="1" required> I confirm a fresh backup exists for these results.</label>
        @endif
        <div class="d-flex align-items-center flex-wrap gap-2">
            <label><input type="checkbox" name="confirmed" value="1" required>
                {{ match ($action) {
                    'process' => 'Process verified marks for the entire class.',
                    'verify' => 'I reviewed the results for the entire class.',
                    'publish' => 'Make these results public for the entire class.',
                    'withdraw' => 'Withdraw results for the entire class.',
                } }}
            </label>
            <button class="btn btn-sm {{ $withdraw ? 'btn-outline-danger' : 'btn-primary' }}">{{ $action === 'verify' ? 'Verify Class Results' : ucfirst($action) }}</button>
        </div>
    </form>
</details>
