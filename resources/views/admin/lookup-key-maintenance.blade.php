@extends('layouts.admin')
@section('title','Result Lookup Keys')
@section('preview-note','Admin-only lookup maintenance. Secret material is never displayed.')
@section('content')
<h1 class="page-title">Result Lookup Keys</h1>
@if(session('lookupSaved'))<div class="alert alert-success">{{ session('lookupSaved') }}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<p class="small">Configured version labels: {{ implode(', ', $versions) }}. Active: {{ $active }}. Secrets are managed privately in environment configuration, not this form.</p>
<p class="small text-secondary">Add a new version alongside the old key, stage its indexes, verify complete coverage, then change the active version consistently. Retire the old configuration only after verification and prune its indexes. Changed indexes invalidate existing result grants. Never replace a secret under an existing version label.</p>
<form method="POST" action="{{ route('admin.lookup-keys.apply') }}">@csrf<input type="hidden" name="active_version" value="{{ $active }}">
@foreach($versions as $version)<input type="hidden" name="key_versions[]" value="{{ $version }}">@endforeach
<label for="key-mode" class="form-label">Operation</label><select name="mode" id="key-mode" class="form-select form-select-sm" required><option value="stage">Stage missing versioned indexes</option><option value="verify">Verify current publication coverage</option><option value="prune">Prune retired version indexes</option></select>
<label for="key-reason" class="form-label mt-2">Reason</label><input id="key-reason" name="reason" required maxlength="500" class="form-control form-control-sm" value="{{ old('reason') }}"><label class="d-block small my-2"><input type="checkbox" name="confirmed" value="1" required> Confirm this security maintenance operation.</label><button class="btn btn-sm btn-primary">Apply</button></form>
@endsection
