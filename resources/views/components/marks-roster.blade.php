@if(session('marksSaved'))<p class="small" role="status">{{ session('marksSaved') }}</p>@endif
@if($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@if ($teacher)
<p class="small text-secondary mt-2">{{ $subject->name_snapshot }}@if ($sectionLabel !== '') / {{ $sectionLabel }} @endif / {{ $states->map(fn($count,$state)=>$count.' '.$state)->implode(' / ') }}. Blank means missing; numeric zero is a mark; absence is explicit. N/A components are not applicable.</p>
@if(!$editable)<p class="small" role="status">Read-only: examination readiness, submission locks or historical protections prevent ordinary editing.</p>@endif
@elseif ($editable)
    <p class="small text-secondary my-2">Blank means missing. Enter 0 for a zero mark or select Absent.</p>
@endif
@if ($editable)
<form method="POST" action="{{ route($teacher?'teacher.marks-entry.save':'admin.marks-entry.save') }}" id="live-marks-form" data-live-marks-form>@csrf<input type="hidden" name="action" value="save">@foreach($scope as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
@endif
@php
    $parts = ['theory' => 'Theory', 'practical' => 'Practical'];
    $components = array_filter($parts, fn ($part) => $subject->{$part.'_max'} !== null, ARRAY_FILTER_USE_KEY);
    $unusedParts = array_diff_key($parts, $components);
@endphp
<div class="table-responsive" role="region" aria-label="Marks by student" tabindex="0">
<table class="table table-sm align-middle mb-0 roster-table">
    <thead>
        <tr>
            <th scope="col">Student</th>
            <th scope="col">Roll No.</th>
            @if ($sectionLabel !== '')<th scope="col">Section</th>@endif
            <th scope="col">Review</th>
            @foreach ($components as $part => $label)
                <th scope="col" class="text-end" data-marks-component="{{ $part }}">
                    {{ $label }}
                    <span class="d-block small fw-normal text-secondary">
                        Max {{ $subject->{$part.'_max'} }} / Pass {{ $subject->{$part.'_pass'} }}
                    </span>
                </th>
            @endforeach
        </tr>
    </thead>
    <tbody>
@forelse($rows as $index=>$row)
@php
$oldRow = collect(is_array(old('rows'))?old('rows'):[])->first(fn($r)=>is_array($r)&&($r['mark_id']??null)==$row->mark_id);
@endphp
@php
    $canEdit=$editable && in_array($row->status,['Pending','Draft','Returned'],true) && ($subject->examClass->examination->status==='Marks Entry'||$row->correction_authorized_at);
@endphp
<tr>
    <th scope="row" class="roster-student">
        <span class="d-block text-break">{{ $row->full_name }}</span>
        <span class="small fw-normal text-secondary">{{ $row->student_code }}</span>
        @if (! $teacher && $subject->examClass->allowsPublishedCorrection())
            <a class="small" href="{{ route('admin.correction.edit', $row->mark_id) }}">Edit Marks<span class="visually-hidden"> for {{ $row->student_code }}</span></a>
        @endif
        @if ($canEdit)
            <input type="hidden" name="rows[{{ $index }}][mark_id]" value="{{ $row->mark_id }}">
            <input type="hidden" name="rows[{{ $index }}][expected_revision]" value="{{ $row->revision }}">
            {{-- Save requests require both component keys, including inapplicable components. --}}
            @foreach ($unusedParts as $unused => $unusedLabel)
                <input type="hidden" name="rows[{{ $index }}][{{ $unused }}_mark]" value="">
                <input type="hidden" name="rows[{{ $index }}][{{ $unused }}_absent]" value="0">
            @endforeach
        @endif
    </th>
    <td>{{ $row->roll_snapshot ?? 'Not allocated' }}</td>
    @if ($sectionLabel !== '')<td>{{ $sectionLabel }}</td>@endif
    <td>
        @if (filled($row->review_reason))
            <details class="roster-review">
                <summary>{{ $row->status }}<span class="visually-hidden"> · Review remarks for {{ $row->student_code }}</span></summary>
                <div class="small mt-1 text-break">{{ $row->review_reason }}</div>
            </details>
        @else
            {{ $row->status }}
        @endif
        @if ($row->correction_authorized_at)
            <div class="small">Correction authorized</div>
        @endif
    </td>
    @foreach ($components as $part => $label)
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
    <td class="text-end roster-score">
        @if ($canEdit)
            <div class="d-flex align-items-center justify-content-end gap-2">
                <label class="visually-hidden" for="{{ $inputId }}">{{ $label }} marks for {{ $row->student_code }}</label>
                <input id="{{ $inputId }}" type="number" class="form-control form-control-sm text-end"
                    name="rows[{{ $index }}][{{ $field }}]" min="0" max="{{ $subject->{$part.'_max'} }}"
                    step="0.01" value="{{ $value }}" @readonly($absent)>
                <input type="hidden" name="rows[{{ $index }}][{{ $flag }}]" value="0">
                <label class="small text-nowrap">
                    <input type="checkbox" name="rows[{{ $index }}][{{ $flag }}]" value="1"
                        data-component-absence="{{ $inputId }}" @checked($absent)>
                    @if ($teacher)
                        Absent ({{ $label }})
                    @else
                        Absent<span class="visually-hidden"> ({{ $label }}) for {{ $row->student_code }}</span>
                    @endif
                </label>
            </div>
        @elseif ($absent)
            Absent
        @elseif ($value === null)
            <span class="text-secondary">Not entered</span>
        @else
            {{ $value }}
        @endif
    </td>
    @endforeach
</tr>
@empty<tr><td colspan="{{ 3 + count($components) + (int) ($sectionLabel !== '') }}">No applicable students in the confirmed scope.</td></tr>@endforelse
</tbody></table></div>
@if ($editable)
    @if ($teacher && $total > 0)
        <div class="dashboard-actions mt-3"><button class="btn btn-primary" type="submit">Save Draft</button></div>
    @endif
</form>
@endif
@if ($teacher)
<progress class="mt-2" max="{{ max(1,$total) }}" value="{{ $complete }}" aria-label="Completed marks rows"></progress><p class="small text-secondary">{{ $complete }} / {{ $total }} rows complete. Only applicable components count; completeness does not imply a passing result. XLSX previews apply only to editable drafts.</p>
<p class="small"><a href="{{ route($teacher?'teacher.exports':'admin.exports',['kind'=>'marks','exam_subject_id'=>$subject->id,'section_label'=>$sectionLabel]) }}">Export Marks (XLSX)</a></p>
@endif
@include('components.marks-xlsx')
@foreach(['Draft'=>['submit'=>'Confirm Submit Marks'],'Submitted'=>['verify'=>'Verify Marks','return'=>'Return for Correction'],'Verified'=>['correct'=>'Authorize Correction']] as $state=>$actions)
@php($eligible=$rows->getCollection()->where('status',$state)->filter(fn($row)=>$state==='Verified'||$subject->examClass->examination->status==='Marks Entry'||$row->correction_authorized_at))
@if($eligible->isNotEmpty() && ($state==='Draft'?$editable:$reviewable))
<details class="{{ $teacher ? 'dashboard-panel mt-3' : 'border-top pt-2 mt-2' }}">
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
<x-admin.pagination :paginator="$rows" />
