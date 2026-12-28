@php
$teacher = $teacher ?? false;
@endphp
<div class="marks-page">
<div class="dashboard-heading"><div><h1 class="page-title">Marks Entry</h1><p class="page-subtitle">{{ $teacher?'Current assigned teaching scopes only.':'Select a confirmed examination scope.' }}</p></div></div>
@if(session('marksSaved'))<p class="small" role="status">{{ session('marksSaved') }}</p>@endif
@if($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form class="compact-filters dashboard-panel" method="GET" action="{{ route($teacher?'teacher.marks-entry':'admin.marks-entry') }}">
<div class="filter-search"><label class="form-label" for="marks-exam">Examination</label><select id="marks-exam" name="exam_id" class="form-select form-select-sm"><option value="">Select examination</option>@foreach($examOptions as $option)<option value="{{ $option->id }}" @selected(($filters['exam_id']??'')==$option->id)>{{ $option->code }} / {{ $option->name }}</option>@endforeach</select></div>
<div class="filter-status"><label class="form-label" for="marks-class">Class</label><select id="marks-class" name="class_offering_id" class="form-select form-select-sm"><option value="">Select class</option>@foreach($offeringOptions as $option)<option value="{{ $option->id }}" @selected(($filters['class_offering_id']??'')==$option->id)>{{ $option->session->label }} / {{ $option->schoolClass->name }}</option>@endforeach</select></div>
<div class="filter-status"><label class="form-label" for="marks-section">Section</label><select id="marks-section" name="cohort_id" class="form-select form-select-sm"><option value="">Select cohort</option>@foreach($cohortOptions as $option)<option value="{{ $option->id }}" @selected(($filters['cohort_id']??'')==$option->id)>{{ $option->section?->name??'Sectionless' }}</option>@endforeach</select></div>
<div class="filter-search"><label class="form-label" for="marks-subject">Subject</label><select id="marks-subject" name="exam_subject_id" class="form-select form-select-sm"><option value="">Select subject</option>@foreach($subjectOptions as $option)<option value="{{ $option->id }}" @selected(($filters['exam_subject_id']??'')==$option->id)>{{ $option->examClass->examination->code }} / {{ $option->code_snapshot }} / {{ $option->name_snapshot }}</option>@endforeach</select></div>
<button class="btn btn-sm btn-primary">Load Scope</button><a class="btn btn-sm btn-outline-secondary" href="{{ route($teacher?'teacher.marks-entry':'admin.marks-entry') }}">Reset</a></form>
@if($scope)
<p class="small text-secondary mt-2">{{ $subject->name_snapshot }} / {{ $cohort->section?->name??'Sectionless' }} / {{ $batch?->status??'Pending' }}. Blank means missing; numeric zero is a mark; absence is explicit. N/A components are not applicable.</p>
@if(!$editable)<p class="small" role="status">Read-only: examination readiness, submission locks or historical protections prevent ordinary editing.</p>@endif
<x-admin.panel title="Student marks" heading-id="marks-heading"><x-slot:count>{{ $complete }} / {{ $total }} complete</x-slot:count>
<form method="POST" action="{{ route($teacher?'teacher.marks-entry.save':'admin.marks-entry.save') }}" data-live-marks-form>@csrf<input type="hidden" name="action" value="save">@foreach($scope as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
<div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Student ID</th><th>Name</th><th>Roll No.</th><th>Section</th><th>Theory</th><th>Practical</th></tr></thead><tbody>
@forelse($rows as $index=>$row)
@php
$oldRow = collect(is_array(old('rows'))?old('rows'):[])->first(fn($r)=>is_array($r)&&($r['participant_subject_id']??null)==$row->participant_subject_id);
@endphp
<tr><td>{{ $row->student_code }}<input type="hidden" name="rows[{{ $index }}][participant_subject_id]" value="{{ $row->participant_subject_id }}"><input type="hidden" name="rows[{{ $index }}][expected_revision]" value="{{ $row->entry_revision??0 }}"></td><td>{{ $row->full_name }}</td><td>{{ $row->roll_snapshot??'Not allocated' }}</td><td>{{ $cohort->section?->name??'Sectionless' }}</td>
@foreach(['theory'=>'Theory','practical'=>'Practical'] as $part=>$label)
@php
    $field=$part.'_mark';$flag=$part.'_absent';
    $value=$oldRow && array_key_exists($field,$oldRow)?(is_scalar($oldRow[$field])?$oldRow[$field]:null):$row->$field;
    $absent=$oldRow && array_key_exists($flag,$oldRow)?(bool)$oldRow[$flag]:(bool)$row->$flag;
    $inputId='mark-'.$row->participant_subject_id.'-'.$part;
@endphp
<td>@if($subject->{$part.'_max'}!==null)<label class="visually-hidden" for="{{ $inputId }}">{{ $label }} marks for {{ $row->student_code }}</label><input id="{{ $inputId }}" class="form-control form-control-sm" type="number" min="0" max="{{ $subject->{$part.'_max'} }}" step="0.01" name="rows[{{ $index }}][{{ $field }}]" value="{{ $value }}" @readonly(!$editable||$absent)><span class="small text-secondary">Max {{ $subject->{$part.'_max'} }} / Pass {{ $subject->{$part.'_pass'} }}</span><input type="hidden" name="rows[{{ $index }}][{{ $flag }}]" value="0"><label class="small d-block"><input type="checkbox" name="rows[{{ $index }}][{{ $flag }}]" value="1" data-component-absence="{{ $inputId }}" @checked($absent) @disabled(!$editable)> Absent ({{ $label }})</label>@else N/A <input type="hidden" name="rows[{{ $index }}][{{ $field }}]" value=""><input type="hidden" name="rows[{{ $index }}][{{ $flag }}]" value="0">@endif</td>
@endforeach</tr>
@empty<tr><td colspan="6">No applicable students in the confirmed scope.</td></tr>@endforelse
</tbody></table></div>
@if($editable && $total>0)<div class="dashboard-actions mt-3"><button class="btn btn-primary" type="submit">Save Draft</button></div>@endif
</form>
<progress class="mt-2" max="{{ max(1,$total) }}" value="{{ $complete }}" aria-label="Completed marks rows"></progress><p class="small text-secondary">{{ $complete }} / {{ $total }} rows complete. Only applicable components count; completeness does not imply a passing result. XLSX previews apply only to editable drafts.</p>
<p class="small"><a href="{{ route($teacher?'teacher.exports':'admin.exports',['kind'=>'marks','exam_subject_id'=>$subject->id,'cohort_id'=>$cohort->id]) }}">Export Marks (XLSX)</a></p>
@include('components.marks-xlsx')
@include('components.marks-submission')
@include('components.marks-review')
<x-admin.pagination :paginator="$rows" /></x-admin.panel>
@else<p class="small text-secondary mt-3">Select an examination subject and cohort to load the authorized roster.</p>@endif
</div>
