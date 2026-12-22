@extends('layouts.admin')
@section('title', 'Teacher Dashboard')
@section('preview-note', 'Teacher frontend preview only / Synthetic data, no authenticated session or authorization. Logout returns to Staff Login.')
@section('sidebar')<x-teacher.sidebar />@endsection
@section('staff-header')<x-admin.header :school="$preview['school']" :year="$preview['year']" role="Teacher" :dashboard="route('teacher.dashboard')" />@endsection
@section('content')
<div data-teacher-dashboard data-marks-url="{{ route('teacher.marks-entry') }}">
    <div class="dashboard-heading"><div><h1 class="page-title">Teacher Dashboard</h1><p class="page-subtitle" data-teacher-name>Loading synthetic teacher assignments…</p></div></div>
    <section class="statistics-bar" aria-label="Teacher mock work overview">
        @foreach (['assignments' => 'Assigned classes / subjects', 'pending' => 'Pending entries', 'drafts' => 'Drafts', 'submitted' => 'Submitted entries'] as $key => $label)
        <div class="statistic"><div><strong data-teacher-count="{{ $key }}">—</strong><span>{{ $label }}</span></div></div>
        @endforeach
    </section>
    <x-admin.panel title="My Classes & Subjects" heading-id="teacher-assignments-heading">
        <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th scope="col">Class</th><th scope="col">Section</th><th scope="col">Subject</th><th scope="col">Session</th></tr></thead><tbody data-teacher-assignments></tbody></table></div>
        <p class="small text-secondary" data-teacher-empty hidden>No assignments for this academic session.</p>
    </x-admin.panel>
    <x-admin.panel title="Marks entry work" heading-id="teacher-work-heading" class="mt-3">
        <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th scope="col">Examination</th><th scope="col">Class / Section</th><th scope="col">Subject</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead><tbody data-teacher-work></tbody></table></div>
        <p class="small text-secondary mt-2 mb-0">Counts describe assignment/examination entries. Draft and submission previews have no stored records.</p>
    </x-admin.panel>
    <x-admin.panel title="Preview limitations" heading-id="teacher-pending-heading" class="mt-3">
        <p class="small mb-0">Profile information is read-only and password changes are simulated. No administrative access or marks writes are provided. Submitted Marks contains separate alternative mock snapshots, not saved records from this dashboard or Marks Entry.</p>
    </x-admin.panel>
    <noscript><p>Enable JavaScript to display existing synthetic assignment fixtures.</p></noscript>
</div>
@endsection
