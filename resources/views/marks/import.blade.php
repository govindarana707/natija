@extends('layouts.admin')
@section('title', 'Marks Import Preview')
@if(auth()->user()->role==='Teacher')
@section('sidebar')<x-teacher.sidebar />@endsection
@section('staff-header')<x-admin.header :school="$preview['school']" :year="$preview['year']" role="Teacher" :dashboard="route('teacher.dashboard')" />@endsection
@endif
@section('content')
<div class="dashboard-heading"><div><h1 class="page-title">Marks Import Preview</h1><p class="page-subtitle">{{ $record->source_name }} / {{ $record->status }}</p></div><a class="btn btn-sm btn-outline-secondary" href="{{ route(auth()->user()->role==='Admin'?'admin.marks-entry':'teacher.marks-entry',array_intersect_key($record->metadata_snapshot['apply_scope'],array_flip(['exam_id','class_id','section_label','exam_subject_id']))) }}">Back to Marks Entry</a></div>
@if(session('importSaved'))<p role="status">{{ session('importSaved') }}</p>@endif
@if($errors->any())<p class="alert alert-danger">{{ $errors->first() }}</p>@endif
<x-admin.panel title="Validation" heading-id="import-validation"><p class="small">{{ $record->row_count }} supplied rows / {{ $record->outcome['missing_rows']??0 }} missing roster rows. Missing rows and blank cells preserve existing marks. Apply revalidates permissions, locks and revisions.</p>
@foreach($record->outcome['errors']??[] as $error)<p class="small text-danger">Row {{ $error['row'] }}: {{ $error['message'] }}</p>@endforeach
@if($previewRows)<div class="table-responsive"><table class="table table-sm"><thead><tr>@foreach($previewRows['headers'] as $header)<th>{{ $header }}</th>@endforeach</tr></thead><tbody>@foreach($previewRows['rows'] as $row)<tr>@foreach($row as $value)<td>{{ is_bool($value)?($value?'TRUE':'FALSE'):($value??'Preserve') }}</td>@endforeach</tr>@endforeach</tbody></table></div>@endif
@if(in_array($record->status,['Rejected','Validated']))
<form method="POST" action="{{ route('marks.import.apply',$record->id) }}" class="my-2">@csrf<label class="small"><input type="checkbox" name="confirmed" value="1" required> Confirm atomic draft changes; do not submit marks.</label><button class="btn btn-sm btn-primary" @disabled($record->status!=='Validated')>Apply Marks</button></form>
<form method="POST" action="{{ route('marks.import.cancel',$record->id) }}">@csrf<label class="form-label" for="cancel-reason">Cancellation reason (optional)</label><input id="cancel-reason" class="form-control form-control-sm" name="reason" maxlength="500"><label class="small my-2"><input type="checkbox" name="confirmed" value="1" required> Confirm cancellation.</label><button class="btn btn-sm btn-outline-secondary">Cancel Import</button></form>
@endif
</x-admin.panel>
@endsection
