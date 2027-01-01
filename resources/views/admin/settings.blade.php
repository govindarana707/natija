@extends('layouts.admin')
@section('title', 'Settings')
@section('preview-note', 'Single-school settings preview / Save keeps changes in this page memory only. Refresh resets all values; no uploads or database writes occur.')
@section('content')
<div data-settings-ui>
    <noscript><p>Enable JavaScript to use settings previews. No values are saved without it.</p></noscript>
    <div class="dashboard-heading"><div><h1 class="page-title">Settings</h1><p class="page-subtitle">School profile and examination presentation previews.</p></div></div>
    <nav class="d-flex flex-wrap gap-3 small mb-3" aria-label="Settings sections"><a href="#school-profile">School profile</a><a href="#examination-settings">Examination settings</a><a href="{{ route('admin.lookup-keys') }}">Result Lookup Key Maintenance</a></nav>
    <x-admin.panel title="School profile" heading-id="school-profile-heading" id="school-profile">
        <form data-school-form>
            <div class="row g-3">
                <div class="col-md-8">
                    @foreach (['name' => 'School name', 'address' => 'Address', 'contact' => 'Contact number', 'email' => 'Email', 'principal' => 'Principal name'] as $key => $label)
                    <div class="mb-2"><label class="form-label" for="school-{{ $key }}">{{ $label }}</label><input class="form-control form-control-sm" id="school-{{ $key }}" type="{{ $key === 'email' ? 'email' : ($key === 'contact' ? 'tel' : 'text') }}" maxlength="{{ $key === 'address' ? '200' : '100' }}" value="{{ ['name' => $preview['school'], 'address' => 'Sample address, Kathmandu, Nepal', 'contact' => '+977-01-0000000', 'email' => 'school@example.test', 'principal' => 'Sample Principal'][$key] }}" required></div>
                    @endforeach
                </div>
                <div class="col-md-4"><label class="form-label" for="school-logo">Logo preview</label><div class="border rounded p-2 mb-2"><img src="{{ asset('images/branding/natija-logo-compact.png') }}" alt="School logo sample preview" width="80" height="80" class="object-fit-contain" data-school-logo></div><input class="form-control form-control-sm" type="file" id="school-logo" accept="image/png,image/jpeg,image/webp" aria-describedby="school-logo-help"><p class="small text-secondary mt-2" id="school-logo-help">PNG, JPEG or WebP, up to 2 MiB. Temporary local preview only; the existing NATIJA image is a sample. Nothing is uploaded or applied to app branding.</p></div>
            </div>
            <p class="small" role="status" aria-live="polite" data-school-feedback></p>
            <div class="dashboard-actions"><button class="btn btn-primary" type="submit">Save School Preview</button><button class="btn btn-outline-secondary" type="button" data-cancel-school>Cancel School Changes</button></div>
        </form>
    </x-admin.panel>
    @include('admin.partials.exam-settings')
</div>
@endsection
