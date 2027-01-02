<section class="dashboard-panel" aria-labelledby="subject-class-heading">
    <h2 id="subject-class-heading" class="panel-heading">Select examination class</h2>
    @if($classOptions->isEmpty())
        <p class="exam-help">No examination classes are configured. Add a class from the Classes section when configuration is editable.</p>
    @else
        <form method="GET" action="{{ route('admin.examinations.show', $exam) }}" class="exam-class-selector">
            @foreach(array_diff_key(request()->query(), array_flip(['tab', 'exam_class_id', 'edit_subject', 'subjects_page'])) as $key => $value)
                @if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
            @endforeach
            <input type="hidden" name="tab" value="subjects">
            <div>
                <label for="subject-class" class="form-label">Class</label>
                <select id="subject-class" name="exam_class_id" class="form-select form-select-sm" required>
                    <option value="">Select class</option>
                    @foreach($classOptions as $option)
                        <option value="{{ $option->id }}" @selected($selectedClass?->id === $option->id)>{{ $option->schoolClass->name }}</option>
                    @endforeach
                </select>
            </div>
            <button class="btn btn-sm btn-primary">View subjects</button>
        </form>
    @endif
</section>
@if($selectedClass)
<x-admin.panel title="Class Subject Configuration" heading-id="subject-configuration-heading"><p class="exam-section-count">{{ trans_choice(':count subject|:count subjects', $subjects->total()) }}</p>
<p class="small text-secondary">{{ $selectedClass->schoolClass->name }} · component marks are explicit configuration, not calculated grading rules.</p>
@if($subjects->total() > 0)
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Subject</th><th>Requirement</th><th>Theory Max / Pass</th><th>Practical Max / Pass</th><th>Full Marks</th><th>Action</th></tr></thead><tbody>@forelse($subjects as $row)<tr><td>{{ $row->code_snapshot }} / {{ $row->name_snapshot }}</td><td>{{ $row->requirement_kind }}</td><td>{{ $row->theory_max??'—' }} / {{ $row->theory_pass??'—' }}</td><td>{{ $row->practical_max??'—' }} / {{ $row->practical_pass??'—' }}</td><td>{{ $row->full_marks }}</td><td>@if($editable)<a class="btn btn-sm btn-outline-primary exam-action" href="{{ request()->fullUrlWithQuery(['tab' => 'subjects', 'edit_subject' => $row->id]) }}#subject-editor"><x-icon name="pencil" /> Edit</a>@else Read-only @endif</td></tr>@empty<tr><td colspan="6">No subjects configured for this class.</td></tr>@endforelse</tbody></table></div><x-admin.pagination :paginator="$subjects" />
@else
<p class="exam-empty">No subjects are configured for this class. {{ $editable ? 'Add a subject using the configuration form below.' : 'Configuration is read-only.' }}</p>
@endif
@if($editable)
<details id="subject-editor" class="mt-2" @if($editingSubject || $errors->any() || $subjects->total() === 0) open @endif><summary>{{ $editingSubject?'Edit Subject':'Add Subject' }}</summary><form method="POST" action="{{ $editingSubject?route('admin.examinations.subjects.update',['exam'=>$exam,'examClass'=>$selectedClass,'subject'=>$editingSubject]):route('admin.examinations.subjects.store',['exam'=>$exam,'examClass'=>$selectedClass]) }}" class="row g-2 mt-1">@csrf<input type="hidden" name="expected_revision" value="{{ $exam->revision }}">
@if($editingSubject)@method('PATCH')<input type="hidden" name="subject_revision" value="{{ $editingSubject->revision }}"><p class="col-12 mb-0">{{ $editingSubject->code_snapshot }} / {{ $editingSubject->name_snapshot }}</p>@else<div class="col-sm-4"><label class="form-label" for="exam-credit">Credit hours</label><input id="exam-credit" name="credit_hours" class="form-control form-control-sm" type="number" min="0.01" max="9999.99" step="0.01" required value="{{ old('credit_hours') }}"></div><div class="col-sm-8"><label class="form-label" for="exam-subject">Subject</label><select id="exam-subject" name="subject_id" required class="form-select form-select-sm"><option value="">Select subject</option>@foreach($subjectChoices as $choice)<option value="{{ $choice->id }}" @selected(old('subject_id')==$choice->id)>{{ $choice->code }} / {{ $choice->name }} (Compulsory)</option>@endforeach</select></div>@endif
<div class="col-sm-4"><label class="form-label" for="component-mode">Components</label><select id="component-mode" name="mode" class="form-select form-select-sm">@foreach(['Theory','Practical','Both'] as $mode)<option @selected(old('mode',$editingSubject?($editingSubject->theory_max!==null?($editingSubject->practical_max!==null?'Both':'Theory'):'Practical'):'Theory')===$mode)>{{ $mode }}</option>@endforeach</select></div>
@foreach(['theory_max'=>'Theory maximum','theory_pass'=>'Theory pass marks','practical_max'=>'Practical maximum','practical_pass'=>'Practical pass marks'] as $field=>$label)<div class="col-sm-3"><label class="form-label" for="{{ $field }}">{{ $label }}</label><input id="{{ $field }}" name="{{ $field }}" type="number" min="0" max="999999.99" step="0.01" class="form-control form-control-sm" value="{{ is_scalar(old($field,$editingSubject?->$field))?old($field,$editingSubject?->$field):'' }}"></div>@endforeach
<p class="small text-secondary col-12 mb-0">Leave unused components blank. Applicable maxima must be positive; pass marks range from zero to the component maximum, with at most two decimal places. Full marks are derived by the database. Subject requirement and credits come from the curriculum offering.</p><div><button class="btn btn-sm btn-primary">Save Configuration</button>@if($editingSubject)<a class="btn btn-sm btn-outline-secondary" href="{{ request()->fullUrlWithoutQuery(['edit_subject']) }}">Cancel</a>@endif</div></form></details>
@endif
</x-admin.panel>
@endif
