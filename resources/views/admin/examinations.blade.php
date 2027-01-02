@extends('layouts.admin')
@section('title','Examinations')
@section('preview-note','Database-backed examination configuration. Roster confirmation, scheduling and symbol allocation are deferred.')
@section('content')

<div class="dashboard-heading"><div><h1 class="page-title">Examinations</h1><p class="page-subtitle">Manage examination setup and academic scope.</p></div></div>
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<form method="GET" class="compact-filters dashboard-panel">
<div><label for="exam-search" class="form-label">Search</label><input id="exam-search" class="form-control form-control-sm" name="search" value="{{ $filters['search']??'' }}" maxlength="150"></div>
<div><label for="exam-session" class="form-label">Session</label><select id="exam-session" class="form-select form-select-sm" name="session_id"><option value="">All sessions</option>@foreach($sessions as $session)<option value="{{ $session->id }}" @selected(($filters['session_id']??'')==$session->id)>{{ $session->label }}</option>@endforeach</select></div>
<div><label for="exam-class-filter" class="form-label">Class</label><select id="exam-class-filter" class="form-select form-select-sm" name="class_id"><option value="">All classes</option>@foreach($offerings->unique('class_id') as $offering)<option value="{{ $offering->class_id }}" @selected(($filters['class_id']??'')==$offering->class_id)>{{ $offering->name }}</option>@endforeach</select></div>
<div><label for="type-filter" class="form-label">Type</label><select id="type-filter" class="form-select form-select-sm" name="type_code"><option value="">All types</option>@foreach($types as $type)<option value="{{ $type }}" @selected(($filters['type_code']??'')==$type)>{{ $type }}</option>@endforeach</select></div>
<div><label for="status-filter" class="form-label">Status</label><select id="status-filter" name="status" class="form-select form-select-sm"><option value="">All statuses</option>@foreach($statuses as $status)<option @selected(($filters['status']??'')===$status)>{{ $status }}</option>@endforeach</select></div><button class="btn btn-sm btn-primary">Filter</button><a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.examinations') }}">Reset</a></form>
<x-admin.panel title="Examinations" heading-id="exams-heading"><x-slot:count>{{ $exams->total() }} matching / {{ $total }} examinations</x-slot:count><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Code / Examination</th><th>Session</th><th>Classes</th><th>Type</th><th>Dates (AD)</th><th>Status</th><th>Action</th></tr></thead><tbody>@forelse($exams as $exam)<tr><td>{{ $exam->code }}<br>{{ $exam->name }}</td><td>{{ $exam->session->label }}</td><td>{{ $exam->exam_classes_count }}</td><td>{{ $exam->type_code }}</td><td>{{ $exam->starts_on->format('Y-m-d') }} – {{ $exam->ends_on->format('Y-m-d') }}</td><td>{{ $exam->status }}</td><td><a href="{{ route('admin.examinations.show',$exam) }}">View / Configure</a></td></tr>@empty<tr><td colspan="7">No examinations match.</td></tr>@endforelse</tbody></table></div><x-admin.pagination :paginator="$exams" /></x-admin.panel>
<details class="dashboard-panel mt-3" @if($errors->any()) open @endif><summary>Add Examination</summary>
<p class="small text-secondary mt-2">Creates a Draft. Select one or more classes and an existing approved grading policy. BS year must be confirmed explicitly. No academic grading values are generated.</p>

<form method="POST" action="{{ route('admin.examinations.store') }}" class="row g-2">@csrf
<div class="col-sm-6"><label class="form-label" for="exam-name">Examination name</label><input id="exam-name" name="name" class="form-control form-control-sm" required maxlength="150" value="{{ is_string(old('name'))?old('name'):'' }}"></div>
<div class="col-sm-3"><label for="create-session" class="form-label">Session</label><select id="create-session" name="session_id" required class="form-select form-select-sm"><option value="">Select session</option>@foreach($sessions->whereIn('status',['Planned','Active']) as $session)<option value="{{ $session->id }}" @selected(old('session_id')==$session->id)>{{ $session->label }}</option>@endforeach</select></div>
<div class="col-sm-3"><label for="create-type" class="form-label">Type</label><select id="create-type" name="type_code" required class="form-select form-select-sm"><option value="">Select type</option>@foreach($types as $type)<option value="{{ $type }}" @selected(old('type_code')==$type)>{{ $type }}</option>@endforeach</select></div>
<div class="col-sm-3">
    <label for="create-system" class="form-label">Result system</label>
    <select id="create-system" class="form-select form-select-sm" name="result_system" required>
        @foreach (\App\Models\Examination::RESULT_SYSTEMS as $system)
            <option @selected(old('result_system', 'GPA') === $system)>{{ $system }}</option>
        @endforeach
    </select>
</div>
@foreach(['starts_on'=>'Start date (AD)','ends_on'=>'End date (AD)'] as $field=>$label)<div class="col-sm-3"><label class="form-label" for="{{ $field }}">{{ $label }}</label><input id="{{ $field }}" name="{{ $field }}" type="date" required class="form-control form-control-sm" value="{{ is_string(old($field))?old($field):'' }}"></div>@endforeach
<div class="col-sm-3"><label for="bs-year" class="form-label">Confirmed BS examination year</label><input id="bs-year" name="symbol_bs_year" type="number" min="1000" max="9999" required class="form-control form-control-sm" value="{{ is_scalar(old('symbol_bs_year'))?old('symbol_bs_year'):'' }}"></div>
<div class="col-sm-3"><label for="create-policy" class="form-label">Approved grading version</label><input id="create-policy" class="form-control" name="grading_version" value="{{ \App\Services\Results\GradingRegistry::VERSION }}" readonly></div>
<div class="col-12"><label for="create-classes" class="form-label">Classes (select one or more)</label><select id="create-classes" name="class_ids[]" multiple size="4" required class="form-select form-select-sm">@foreach($offerings->where('status','Active') as $offering)<option value="{{ $offering->id }}" @selected(in_array($offering->id,is_array(old('class_ids'))?old('class_ids'):[]))>{{ $offering->session->label }} / {{ $offering->name }}</option>@endforeach</select><p class="small text-secondary">All selected classes must belong to the chosen session. Up to 100 classes per request.</p></div><div><button class="btn btn-sm btn-primary" >Create Draft</button></div></form></details>
@endsection
