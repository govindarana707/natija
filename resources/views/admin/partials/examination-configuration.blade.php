<div class="dashboard-panel mt-3"><h2 class="panel-title">Configuration</h2>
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
@if(!$editable)<p role="status">Configuration is read-only. Marking, roster or historical workflow locks cannot be overridden here.</p>@else
<details><summary>Add Class</summary><form method="POST" action="{{ route('admin.examinations.classes.store',$exam) }}" class="row g-2 mt-1">@csrf<input type="hidden" name="expected_revision" value="{{ $exam->revision }}"><div class="col-sm-6"><label class="form-label" for="add-exam-class">Class</label><select id="add-exam-class" name="class_id" required class="form-select form-select-sm"><option value="">Select class</option>@foreach($offerings->where('session_id',$exam->session_id)->where('status','Active') as $offering)<option value="{{ $offering->id }}">{{ $offering->name }}</option>@endforeach</select></div><div class="col-sm-6"><label for="add-class-policy" class="form-label">Approved grading version</label><input id="add-class-policy" class="form-control" name="grading_version" value="{{ \App\Services\Results\GradingRegistry::VERSION }}" readonly></div><div><button class="btn btn-sm btn-primary">Add Class</button></div></form></details>
@endif
</div>
@if($selectedClass)
<x-admin.panel title="Class Subject Configuration" heading-id="subject-configuration-heading"><p class="exam-section-count">{{ $subjects->total() }} subjects</p>
<p class="small text-secondary">{{ $selectedClass->schoolClass->name }} · component marks are explicit configuration, not calculated grading rules.</p>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Subject</th><th>Requirement</th><th>Theory Max / Pass</th><th>Practical Max / Pass</th><th>Full Marks</th><th>Action</th></tr></thead><tbody>@forelse($subjects as $row)<tr><td>{{ $row->code_snapshot }} / {{ $row->name_snapshot }}</td><td>{{ $row->requirement_kind }}</td><td>{{ $row->theory_max??'—' }} / {{ $row->theory_pass??'—' }}</td><td>{{ $row->practical_max??'—' }} / {{ $row->practical_pass??'—' }}</td><td>{{ $row->full_marks }}</td><td>@if($editable)<a class="btn btn-sm btn-outline-primary exam-action" href="{{ route('admin.examinations.show',['exam'=>$exam,'exam_class_id'=>$selectedClass->id,'edit_subject'=>$row->id]) }}#subject-editor"><x-icon name="pencil" /> Edit</a>@else Read-only @endif</td></tr>@empty<tr><td colspan="6">No subjects configured for this class.</td></tr>@endforelse</tbody></table></div><x-admin.pagination :paginator="$subjects" />
@if($editable)
<details id="subject-editor" class="mt-2" @if($editingSubject||$errors->any()) open @endif><summary>{{ $editingSubject?'Edit Subject':'Add Subject' }}</summary><form method="POST" action="{{ $editingSubject?route('admin.examinations.subjects.update',['exam'=>$exam,'examClass'=>$selectedClass,'subject'=>$editingSubject]):route('admin.examinations.subjects.store',['exam'=>$exam,'examClass'=>$selectedClass]) }}" class="row g-2 mt-1">@csrf<input type="hidden" name="expected_revision" value="{{ $exam->revision }}">
@if($editingSubject)@method('PATCH')<input type="hidden" name="subject_revision" value="{{ $editingSubject->revision }}"><p class="col-12 mb-0">{{ $editingSubject->code_snapshot }} / {{ $editingSubject->name_snapshot }}</p>@else<div class="col-sm-4"><label class="form-label" for="exam-credit">Credit hours</label><input id="exam-credit" name="credit_hours" class="form-control form-control-sm" type="number" min="0.01" max="9999.99" step="0.01" required value="{{ old('credit_hours') }}"></div><div class="col-sm-8"><label class="form-label" for="exam-subject">Subject</label><select id="exam-subject" name="subject_id" required class="form-select form-select-sm"><option value="">Select subject</option>@foreach($subjectChoices as $choice)<option value="{{ $choice->id }}" @selected(old('subject_id')==$choice->id)>{{ $choice->code }} / {{ $choice->name }} (Compulsory)</option>@endforeach</select></div>@endif
<div class="col-sm-4"><label class="form-label" for="component-mode">Components</label><select id="component-mode" name="mode" class="form-select form-select-sm">@foreach(['Theory','Practical','Both'] as $mode)<option @selected(old('mode',$editingSubject?($editingSubject->theory_max!==null?($editingSubject->practical_max!==null?'Both':'Theory'):'Practical'):'Theory')===$mode)>{{ $mode }}</option>@endforeach</select></div>
@foreach(['theory_max'=>'Theory maximum','theory_pass'=>'Theory pass marks','practical_max'=>'Practical maximum','practical_pass'=>'Practical pass marks'] as $field=>$label)<div class="col-sm-3"><label class="form-label" for="{{ $field }}">{{ $label }}</label><input id="{{ $field }}" name="{{ $field }}" type="number" min="0" max="999999.99" step="0.01" class="form-control form-control-sm" value="{{ is_scalar(old($field,$editingSubject?->$field))?old($field,$editingSubject?->$field):'' }}"></div>@endforeach
<p class="small text-secondary col-12 mb-0">Leave unused components blank. Applicable maxima must be positive; pass marks range from zero to the component maximum, with at most two decimal places. Full marks are derived by the database. Subject requirement and credits come from the curriculum offering.</p><div><button class="btn btn-sm btn-primary">Save Configuration</button>@if($editingSubject)<a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.examinations.show',['exam'=>$exam,'exam_class_id'=>$selectedClass]) }}">Cancel</a>@endif</div></form></details>
@endif
</x-admin.panel>
@endif
