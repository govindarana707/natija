@extends('layouts.admin')
@section('title','Confirm Enrollment Lifecycle')
@section('preview-note','Read-only preview. Confirmation revalidates the selected enrollment atomically.')
@section('content')
<h1 class="page-title">Confirm Enrollment Lifecycle</h1>
<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Source enrollment</th><th>Disposition</th><th>Source end (AD)</th><th>Destination section / start</th></tr></thead><tbody>
@foreach($outcome as $row)
<tr><td>{{ $row['enrollment_id'] }}</td><td>{{ $row['operation'] }}</td><td>{{ 'Academic period end' }}</td><td>{{ $row['destination']['section_label']??'None' }} / {{ $row['destination']['starts_on']??'Not applicable' }}</td></tr>
@endforeach
</tbody></table></div><p class="small text-secondary">Preview expires in 15 minutes. No enrollment or roll reservation changes have been made by this preview.</p>
<form method="POST" action="{{ route('admin.enrollment-lifecycle.apply') }}">@csrf<input type="hidden" name="preview_token" value="{{ $token }}"><label class="d-block small my-2"><input type="checkbox" name="confirmed" value="1" required> I confirm the complete operation and mandatory reason.</label><button class="btn btn-sm btn-primary">Confirm operation</button><a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.enrollment-lifecycle') }}">Cancel</a></form>
@endsection
