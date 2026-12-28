@extends('layouts.admin')
@section('title', 'Academic Lifecycle Configuration')
@section('preview-note', 'Database-backed configuration. Versions require explicit Admin approval.')
@section('content')
<div class="dashboard-heading"><div><h1 class="page-title">Academic Lifecycle Configuration</h1><p class="page-subtitle">Explicit versioned rules. Approval never changes student records.</p></div><a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.classes') }}">Classes &amp; Sections</a></div>

@if(session('configurationSaved'))<div class="alert alert-success">{{ session('configurationSaved') }}</div>
@endif

@if($errors->any())<div class="alert alert-danger"><ul class="mb-0">
@foreach($errors->all() as $error)<li>{{ $error }}</li>
@endforeach</ul></div>
@endif
<x-admin.panel title="Class offerings" heading-id="lifecycle-offerings"><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Session</th><th>Class</th><th>Progression version</th><th>Required-exam version</th><th>Action</th></tr></thead><tbody>

@forelse($offerings as $row)<tr><td>{{ $row->session->label }}</td><td>{{ $row->schoolClass->name }}</td><td>{{ $row->progression_policy_id ?? 'Not configured' }}</td><td>{{ $row->year_end_plan_id ?? 'Not configured' }}</td><td><a href="{{ route('admin.lifecycle-configuration',['offering_id'=>$row->id]) }}">Configure</a></td></tr>
@empty<tr><td colspan="5">No class offerings.</td></tr>
@endforelse
</tbody></table></div><x-admin.pagination :paginator="$offerings" /></x-admin.panel>

@if($offering)
<h2 class="h6 mt-3">{{ $offering->session->label }} — {{ $offering->schoolClass->name }}</h2>
<p class="small text-secondary">Revision {{ $offering->lifecycle_configuration_revision }}. Approved versions are immutable. Changing a referenced lifecycle configuration is blocked.</p>
<x-admin.panel title="Approve progression version" heading-id="progression-approval"><form method="POST" action="{{ route('admin.lifecycle-configuration.store') }}">@csrf
<input type="hidden" name="kind" value="progression"><input type="hidden" name="offering_id" value="{{ $offering->id }}"><input type="hidden" name="expected_revision" value="{{ $offering->lifecycle_configuration_revision }}">
<p class="small">Select every source and successor class in the graph. Explicitly mark each terminal class as final. Nothing is inferred from class order.</p>
<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Include class</th><th>Next class</th><th>Final class</th></tr></thead><tbody>

@foreach($classes as $c)<tr><td><label><input type="checkbox" data-rule-toggle> {{ $c->name }}</label><input data-rule-field disabled type="hidden" name="rules[{{ $c->id }}][class_id]" value="{{ $c->id }}"></td><td><label class="visually-hidden" for="next-{{ $c->id }}">Next class for {{ $c->name }}</label><select data-rule-field disabled id="next-{{ $c->id }}" name="rules[{{ $c->id }}][next_class_id]" class="form-select form-select-sm"><option value="">No successor (must explicitly mark final)</option>
@foreach($classes as $next)
@if($next->id!==$c->id)<option value="{{ $next->id }}">{{ $next->name }}</option>
@endif
@endforeach</select></td><td><input data-rule-field disabled type="hidden" name="rules[{{ $c->id }}][is_final_class]" value="0"><label><input data-rule-field disabled type="checkbox" name="rules[{{ $c->id }}][is_final_class]" value="1"> Final</label></td></tr>
@endforeach
</tbody></table></div>
<label class="form-label" for="progression-reason">Approval reason</label><input required maxlength="500" class="form-control form-control-sm" name="reason" id="progression-reason" value="{{ old('kind')==='progression' ? old('reason') : '' }}"><label class="d-block small my-2"><input type="checkbox" name="confirmed" value="1" required> I confirm these explicit progression rules.</label><button class="btn btn-sm btn-primary">Approve new version</button></form></x-admin.panel>
<x-admin.panel title="Approve required examinations" heading-id="plan-approval"><form method="POST" action="{{ route('admin.lifecycle-configuration.store') }}">@csrf
<input type="hidden" name="kind" value="year_end"><input type="hidden" name="offering_id" value="{{ $offering->id }}"><input type="hidden" name="expected_revision" value="{{ $offering->lifecycle_configuration_revision }}">
<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Required examination</th><th>Designated final</th></tr></thead><tbody>
@forelse($offering->examClasses as $ec)<tr><td><label><input type="checkbox" name="exam_class_ids[]" value="{{ $ec->id }}"> {{ $ec->examination->name }} ({{ $ec->examination->code }})</label></td><td><label><input type="radio" name="final_exam_class_id" value="{{ $ec->id }}" required> Final</label></td></tr>
@empty<tr><td colspan="2">Configure examinations for this offering first.</td></tr>
@endforelse</tbody></table></div>
<label class="form-label" for="plan-reason">Approval reason</label><input required maxlength="500" class="form-control form-control-sm" name="reason" id="plan-reason" value="{{ old('kind')==='year_end' ? old('reason') : '' }}"><label class="d-block small my-2"><input type="checkbox" name="confirmed" value="1" required> I confirm this required set and its single final examination.</label><button class="btn btn-sm btn-primary" @disabled($offering->examClasses->isEmpty())>Approve new version</button></form></x-admin.panel>

@endif

<script>document.querySelectorAll('[data-rule-toggle]').forEach(toggle=>toggle.addEventListener('change',()=>toggle.closest('tr').querySelectorAll('[data-rule-field]').forEach(field=>field.disabled=!toggle.checked)));</script>


@endsection
