@php
$teacher = $teacher ?? false;
@endphp
<div class="marks-page">
<div class="dashboard-heading"><div><h1 class="page-title">Marks Entry</h1><p class="page-subtitle">{{ $teacher?'Current assigned teaching scopes only.':'Review entry and verification progress or open a subject to view marks.' }}</p></div></div>
@if(session('marksSaved'))<p class="small" role="status">{{ session('marksSaved') }}</p>@endif
@if($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form data-marks-scope class="compact-filters dashboard-panel" method="GET" action="{{ route($teacher?'teacher.marks-entry':'admin.marks-entry') }}">
<div class="filter-search"><label class="form-label" for="marks-exam">Examination</label><select id="marks-exam" name="exam_id" class="form-select form-select-sm"><option value="">Select examination</option>@foreach($examOptions as $option)<option value="{{ $option->id }}" @selected(($filters['exam_id']??'')==$option->id)>{{ $option->code }} / {{ $option->name }}</option>@endforeach</select></div>
<div class="filter-status">
    <label class="form-label" for="marks-class">Class</label>
    <select id="marks-class" name="class_id" class="form-select form-select-sm">
        <option value="">Select class</option>
        @foreach ($offeringOptions as $option)
            <option value="{{ $option->id }}" data-mode="{{ $option->section_mode }}" @selected(($filters['class_id'] ?? '') == $option->id)>
                {{ $option->session->label }} / {{ $option->name }}
            </option>
        @endforeach
    </select>
</div>
<div class="filter-search">
    <label class="form-label" for="marks-subject">Subject</label>
    <select id="marks-subject" name="exam_subject_id" class="form-select form-select-sm">
        <option value="">Select subject</option>
        @foreach ($subjectOptions as $option)
            <option value="{{ $option->id }}" data-exam="{{ $option->examClass->exam_id }}" data-class="{{ $option->class_id }}"
                data-mode="{{ $option->schoolClass->section_mode }}" @selected(($filters['exam_subject_id'] ?? '') == $option->id)>
                {{ $option->examClass->examination->code }} / {{ $option->schoolClass->name }} / {{ $option->code_snapshot }} / {{ $option->name_snapshot }}
            </option>
        @endforeach
    </select>
</div>
<div class="filter-status">
    <label class="form-label" for="marks-section">Section</label>
    <select id="marks-section" name="section_label" class="form-select form-select-sm"
        @disabled(!$subject || $subject->schoolClass->section_mode === 'Sectionless')>
        @if ($subject?->schoolClass->section_mode === 'Sectionless')
            <option value="">Sectionless</option>
        @else
            <option value="">Select section</option>
            @foreach ($sectionOptions as $label)
                <option value="{{ $label }}" @selected($sectionLabel === $label)>{{ $label }}</option>
            @endforeach
        @endif
    </select>
</div>
<button class="btn btn-sm btn-primary">Load Scope</button><a class="btn btn-sm btn-outline-secondary" href="{{ route($teacher?'teacher.marks-entry':'admin.marks-entry') }}">Reset</a></form>
@if($scope)
@if (! $teacher)
    <p class="small mt-2 mb-1">
        <a href="{{ route('admin.marks-entry', ['exam_id' => $scope['exam_id'], 'class_id' => $scope['class_id']]) }}">Class overview</a>
        · {{ $subject->examClass->examination->code }} / {{ $subject->examClass->examination->status }} / {{ $subject->schoolClass->name }}
    </p>
@endif
<p class="small text-secondary mt-2">{{ $subject->name_snapshot }} / {{ $sectionLabel?:'Sectionless' }} / {{ $states->map(fn($count,$state)=>$count.' '.$state)->implode(' / ') }}. Blank means missing; numeric zero is a mark; absence is explicit. N/A components are not applicable.</p>
@if(!$editable)<p class="small" role="status">Read-only: examination readiness, submission locks or historical protections prevent ordinary editing.</p>@endif
<x-admin.panel title="Student marks" heading-id="marks-heading"><x-slot:count>{{ $complete }} / {{ $total }} complete</x-slot:count>
@if ($editable)
<form method="POST" action="{{ route($teacher?'teacher.marks-entry.save':'admin.marks-entry.save') }}" data-live-marks-form>@csrf<input type="hidden" name="action" value="save">@foreach($scope as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
@endif
<div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Student ID</th><th>Name</th><th>Roll No.</th><th>Section</th><th>Review</th><th>Theory</th><th>Practical</th></tr></thead><tbody>
@forelse($rows as $index=>$row)
@php
$oldRow = collect(is_array(old('rows'))?old('rows'):[])->first(fn($r)=>is_array($r)&&($r['mark_id']??null)==$row->mark_id);
@endphp
@php
    $canEdit=$editable && in_array($row->status,['Pending','Draft','Returned'],true) && ($subject->examClass->examination->status==='Marks Entry'||$row->correction_authorized_at);
@endphp
<tr><td>{{ $row->student_code }}
@if($canEdit)<input type="hidden" name="rows[{{ $index }}][mark_id]" value="{{ $row->mark_id }}"><input type="hidden" name="rows[{{ $index }}][expected_revision]" value="{{ $row->revision }}">@endif</td><td>{{ $row->full_name }}</td><td>{{ $row->roll_snapshot??'Not allocated' }}</td><td>{{ $sectionLabel?:'Sectionless' }}</td>
<td>{{ $row->status }}
@if($row->review_reason)<div class="small">{{ $row->review_reason }}</div>@endif
@if($row->correction_authorized_at)<div class="small">Correction authorized</div>@endif
</td>
@foreach(['theory'=>'Theory','practical'=>'Practical'] as $part=>$label)
@php
    $field=$part.'_mark';$flag=$part.'_absent';
    $value=$row->$field;
    $absent=(bool)$row->$flag;
    if ($canEdit && $oldRow) {
        $value = array_key_exists($field, $oldRow) && is_scalar($oldRow[$field]) ? $oldRow[$field] : $value;
        $absent = (bool) ($oldRow[$flag] ?? $absent);
    }
    $inputId='mark-'.$row->mark_id.'-'.$part;
@endphp
<td>
@if (! $canEdit)
    @if ($subject->{$part.'_max'} === null)
        N/A
    @elseif ($absent)
        Absent
    @elseif ($value === null)
        <span class="text-secondary">Not entered</span>
    @else
        {{ $value }} / {{ $subject->{$part.'_max'} }}
    @endif
@elseif($subject->{$part.'_max'}!==null)<label class="visually-hidden" for="{{ $inputId }}">{{ $label }} marks for {{ $row->student_code }}</label><input id="{{ $inputId }}" class="form-control form-control-sm" type="number" min="0" max="{{ $subject->{$part.'_max'} }}" step="0.01" @if($canEdit) name="rows[{{ $index }}][{{ $field }}]" @endif value="{{ $value }}" @readonly(!$canEdit||$absent)><span class="small text-secondary">Max {{ $subject->{$part.'_max'} }} / Pass {{ $subject->{$part.'_pass'} }}</span><input type="hidden" @if($canEdit) name="rows[{{ $index }}][{{ $flag }}]" @endif value="0"><label class="small d-block"><input type="checkbox" @if($canEdit) name="rows[{{ $index }}][{{ $flag }}]" @endif value="1" data-component-absence="{{ $inputId }}" @checked($absent) @disabled(!$canEdit)> Absent ({{ $label }})</label>@else N/A <input type="hidden" @if($canEdit) name="rows[{{ $index }}][{{ $field }}]" @endif value=""><input type="hidden" @if($canEdit) name="rows[{{ $index }}][{{ $flag }}]" @endif value="0">@endif</td>
@endforeach</tr>
@empty<tr><td colspan="7">No applicable students in the confirmed scope.</td></tr>@endforelse
</tbody></table></div>
@if ($editable)
    @if ($total > 0)
        <div class="dashboard-actions mt-3"><button class="btn btn-primary" type="submit">Save Draft</button></div>
    @endif
</form>
@endif
<progress class="mt-2" max="{{ max(1,$total) }}" value="{{ $complete }}" aria-label="Completed marks rows"></progress><p class="small text-secondary">{{ $complete }} / {{ $total }} rows complete. Only applicable components count; completeness does not imply a passing result. XLSX previews apply only to editable drafts.</p>
<p class="small"><a href="{{ route($teacher?'teacher.exports':'admin.exports',['kind'=>'marks','exam_subject_id'=>$subject->id,'section_label'=>$sectionLabel]) }}">Export Marks (XLSX)</a></p>
@include('components.marks-xlsx')
@foreach(['Draft'=>['submit'=>'Confirm Submit Marks'],'Submitted'=>['verify'=>'Verify Marks','return'=>'Return for Correction'],'Verified'=>['correct'=>'Authorize Correction']] as $state=>$actions)
@php($eligible=$rows->getCollection()->where('status',$state)->filter(fn($row)=>$state==='Verified'||$subject->examClass->examination->status==='Marks Entry'||$row->correction_authorized_at))
@if($eligible->isNotEmpty() && ($state==='Draft'?$editable:$reviewable))
<details class="dashboard-panel mt-3">
<summary>{{ implode(' / ',$actions) }}</summary>
<form method="POST" action="{{ route($teacher?'teacher.marks-entry.save':'admin.marks-entry.save') }}">
@csrf
@foreach($scope as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
@foreach($eligible as $index=>$row)
<label class="d-block small"><input type="checkbox" name="selected[]" value="{{ $row->mark_id }}"> {{ $row->student_code }} / {{ $row->full_name }} / {{ $state }}</label>
<input type="hidden" name="versions[{{ $row->mark_id }}]" value="{{ $row->revision }}">
@endforeach
@if($state!=='Draft')
<label class="form-label mt-2" for="review-{{ $state }}">Reason</label>
<textarea class="form-control form-control-sm" required maxlength="1000" id="review-{{ $state }}" name="reason"></textarea>
@endif
<label class="small d-block my-2"><input type="checkbox" name="confirmed" value="1" required>
@if($state==='Verified') I authorize the selected corrections and invalidate all unpublished class results and ranks.
@else I confirm this action for the selected saved rows. @endif</label>
@foreach($actions as $action=>$label)
<button class="btn btn-sm btn-outline-primary" name="action" value="{{ $action }}">{{ $label }}</button>
@endforeach
</form></details>
@endif
@endforeach
<x-admin.pagination :paginator="$rows" /></x-admin.panel>
@elseif ($overview)
    @include('admin.partials.marks-overview')
@else
    <p class="small text-secondary mt-3">Select an examination subject and cohort to load the authorized roster.</p>
@endif
</div>
