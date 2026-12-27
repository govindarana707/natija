@extends('layouts.admin')
@section('title', 'My Profile')
@section('preview-note', 'Official profile / Read-only. Password changes apply to your signed-in account.')
@section('sidebar')<x-teacher.sidebar />@endsection
@section('staff-header')<x-admin.header :school="$preview['school']" :year="$preview['year']" role="Teacher" :dashboard="route('teacher.dashboard')" />@endsection
@section('content')
<div>
    <div class="dashboard-heading"><div><h1 class="page-title">My Profile</h1><p class="page-subtitle">Official profile information is read-only.</p></div></div>
    <div class="row g-3 mb-3">
        @foreach(['personal'=>['title'=>'Personal information','values'=>['Name'=>$profile->full_name,'Gender'=>$profile->gender,'Date of birth (AD)'=>$profile->dob->format('Y-m-d'),'Contact'=>$profile->phone,'Profile email'=>$profile->email ?? 'Not recorded','Address'=>$profile->address]],'professional'=>['title'=>'Professional information','values'=>['Teacher ID'=>$profile->teacher_code,'Qualification'=>$profile->qualification,'Designation'=>$profile->designation,'Joining date (AD)'=>$profile->joining_date->format('Y-m-d'),'Status'=>$profile->employment_status]],'account'=>['title'=>'Account details','values'=>['Username'=>$account->username,'Registered email'=>$account->email ?? 'Not registered','Role'=>$account->role,'Account status'=>$account->status]]] as $group=>$section)
        <div class="col-lg-4"><x-admin.panel :title="$section['title']" :heading-id="'profile-'.$group"><dl class="row small mb-0">@foreach($section['values'] as $label=>$value)<dt class="col-sm-4 fw-semibold">{{ $label }}</dt><dd class="col-sm-8 text-break">{{ $value }}</dd>@endforeach</dl></x-admin.panel></div>
        @endforeach
    </div>
    <x-admin.panel title="Change Password" heading-id="change-password-heading">
        <p class="small text-secondary">This form changes the signed-in account password. Official profile corrections require an Administrator.</p>
        <x-staff.password-form />
    </x-admin.panel>
</div>
@endsection
