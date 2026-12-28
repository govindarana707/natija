@extends('layouts.admin')
@section('title','Enrollment Lifecycle')
@section('preview-note','Database-backed lifecycle operations. No automatic promotion or closure.')
@section('content')
<h1 class="page-title">Enrollment Lifecycle</h1><p class="page-subtitle">Select up to 100 sources for promotion, or one source for other operations. Eligibility is revalidated on confirmation.</p>
@if(session('lifecycleSaved'))<div class="alert alert-success">{{ session('lifecycleSaved') }}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<form method="POST" action="{{ route('admin.enrollment-lifecycle.preview') }}">@csrf
<input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
<x-admin.panel title="Active enrollments" heading-id="lifecycle-sources">
<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Select</th><th>Student</th><th>Session / class / section</th><th>Roll allocation</th></tr></thead><tbody>
@forelse($entries as $entry)
<tr><td><label><input type="checkbox" data-entry-toggle> <span class="visually-hidden">{{ $entry->student->student_code }}</span></label><input data-entry-field disabled type="hidden" name="entries[{{ $entry->id }}][enrollment_id]" value="{{ $entry->id }}"><input data-entry-field disabled type="hidden" name="entries[{{ $entry->id }}][expected_revision]" value="{{ $entry->revision }}"><input data-entry-field disabled type="hidden" name="entries[{{ $entry->id }}][configuration_revision]" value="{{ $entry->classOffering->lifecycle_configuration_revision }}"></td><td>{{ $entry->student->student_code }} — {{ $entry->student->full_name }}</td><td>{{ $entry->session->label }} / {{ $entry->classOffering->schoolClass->name }} / {{ $entry->cohort->section?->name ?? 'Sectionless' }}</td><td><label class="visually-hidden" for="roll-mode-{{ $entry->id }}">Roll mode</label><select data-entry-field disabled class="form-select form-select-sm" id="roll-mode-{{ $entry->id }}" name="entries[{{ $entry->id }}][roll_mode]"><option>Automatic</option><option>Manual</option></select><label class="visually-hidden" for="roll-{{ $entry->id }}">Manual roll</label><input data-entry-field disabled id="roll-{{ $entry->id }}" class="form-control form-control-sm" name="entries[{{ $entry->id }}][roll_number]" placeholder="Manual roll only" pattern="[1-9][0-9]{0,3}"></td></tr>
@empty
<tr><td colspan="4">No Active enrollments.</td></tr>
@endforelse
</tbody></table></div><x-admin.pagination :paginator="$entries" /></x-admin.panel>
<div class="row g-2 my-2"><div class="col-md-4"><label class="form-label" for="lifecycle-operation">Operation</label><select id="lifecycle-operation" name="operation" class="form-select form-select-sm" required><option value="">Select operation</option>@foreach(['transfer','promotion','repetition','completion','graduation'] as $operation)<option value="{{ $operation }}">{{ ucfirst($operation) }}</option>@endforeach</select></div><div class="col-md-5"><label class="form-label" for="lifecycle-target">Destination (transfer / promotion / repetition)</label><select id="lifecycle-target" name="cohort_id" class="form-select form-select-sm"><option value="">No destination</option>@foreach($cohorts as $cohort)<option value="{{ $cohort->id }}">{{ $cohort->classOffering->session->label }} / {{ $cohort->classOffering->schoolClass->name }} / {{ $cohort->section?->name??'Sectionless' }}</option>@endforeach</select></div><div class="col-md-3"><label class="form-label" for="lifecycle-start">Destination start (AD)</label><input id="lifecycle-start" type="date" name="starts_on" class="form-control form-control-sm"></div></div>
<label class="form-label" for="lifecycle-reason">Mandatory reason</label><input id="lifecycle-reason" name="reason" value="{{ old('reason') }}" required maxlength="500" class="form-control form-control-sm mb-2"><button class="btn btn-sm btn-primary">Validate and Preview</button>
</form>
<script>document.querySelectorAll('[data-entry-toggle]').forEach(toggle=>toggle.addEventListener('change',()=>toggle.closest('tr').querySelectorAll('[data-entry-field]').forEach(field=>field.disabled=!toggle.checked)));</script>
@endsection
