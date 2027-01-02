@extends('portal.home')
@section('title', 'Examination Results')
@section('portal-body-class', $sheet && ($sheet['system'] ?? null) === 'GPA' ? 'gpa-grade-sheet-print' : '')
@section('content')
<div class="portal-school-heading"><h1>{{ $preview['school'] }}</h1><p>Examination and Result Management System</p></div>
<div class="portal-results-content">
@if($error)<p class="alert alert-danger" role="alert">{{ $error }}</p>@endif
@if($sheet)
<div class="marksheet-controls marksheet-toolbar d-flex flex-wrap gap-2 mb-2"><button type="button" class="btn btn-sm btn-primary" onclick="window.print()">Print</button><a class="btn btn-sm btn-outline-secondary" href="{{ route('preview.results') }}">Search Again</a><x-marksheet-download :href="route('results.pdf')" /></div>
<x-marksheet-preview :school="$sheet['school']['name']" :address="$sheet['school']['address']??null" :sheet="$sheet" :logo="$sheet['logo']??null" />
@else
<section class="portal-form portal-lookup" aria-labelledby="lookup-heading"><h2 id="lookup-heading">View Examination Result</h2>
<form method="POST" action="{{ route('results.lookup') }}" autocomplete="off">@csrf
<div class="lookup-row"><label class="form-label" for="lookup-exam">Examination</label><select id="lookup-exam" name="examination" class="form-select form-select-sm" required><option value="">Select Examination</option>@foreach($exams as $exam)<option value="{{ $exam->code }}">{{ $exam->name }} ({{ $exam->code }})</option>@endforeach</select></div>
<div class="lookup-row"><label class="form-label" for="lookup-symbol">Symbol Number</label><input id="lookup-symbol" name="symbol" class="form-control form-control-sm" maxlength="30" required autocomplete="off"></div>
<div class="lookup-row"><label class="form-label" for="lookup-dob">Date of Birth (AD)</label><input id="lookup-dob" name="dob" class="form-control form-control-sm" type="date" required autocomplete="off"></div>
<button class="btn btn-primary lookup-submit">View Result</button>
</form>
@if($exams->isEmpty())<p class="small text-secondary">No published examinations are available.</p>@endif
</section>
<p class="portal-guidance">Enter your examination, symbol number and date of birth to view your result and marksheet. No login or account registration is required.</p>
@endif
</div>
@endsection
