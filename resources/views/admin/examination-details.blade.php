@extends('layouts.admin')
@section('title', 'Examination Configuration')
@section('preview-note', 'Database-backed examination management. Operations require authorized scope and current revisions.')
@section('content')
<div class="examination-configuration-page">
    <header class="exam-page-header">
        <div>
            <p class="exam-context">Examination configuration</p>
            <h1 class="page-title">{{ $exam->name }}</h1>
            <div class="exam-heading-meta">
                <span>Code <strong>{{ $exam->code }}</strong></span>
                <span>Revision <strong>{{ $exam->revision }}</strong></span>
                <span class="exam-state-badge">{{ $exam->status }}</span>
            </div>
        </div>
        <a class="btn btn-sm btn-outline-primary exam-action" href="{{ route('admin.examinations') }}">
            <x-icon name="list" /> Back to examinations
        </a>
    </header>

    @if(session('examSaved'))<div class="alert alert-success" role="status">{{ session('examSaved') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    <nav class="exam-tab-nav" aria-label="Examination configuration sections">
        <ul class="nav nav-tabs">
            @foreach(['overview' => 'Overview', 'classes' => 'Classes', 'subjects' => 'Subjects', 'marks' => 'Marks Entry', 'settings' => 'Settings'] as $key => $label)
                <li class="nav-item">
                    <a class="nav-link {{ $activeTab === $key ? 'active' : '' }}" href="{{ request()->fullUrlWithQuery(['tab' => $key]) }}" @if($activeTab === $key) aria-current="page" @endif>{{ $label }}</a>
                </li>
            @endforeach
        </ul>
    </nav>

    <div class="exam-tab-content">
        @switch($activeTab)
            @case('overview')
                @include('admin.partials.examination-overview')
                @include('admin.partials.examination-lifecycle')
                @break
            @case('classes')
                @include('admin.partials.examination-classes')
                @break
            @case('subjects')
                @include('admin.partials.examination-subjects')
                @break
            @case('marks')
                @include('admin.partials.examination-availability')
                @break
            @case('settings')
                @include('admin.partials.examination-configuration')
                @break
        @endswitch
    </div>
</div>
@endsection
