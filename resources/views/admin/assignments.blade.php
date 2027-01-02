@extends('layouts.admin')
@section('title', 'Teacher Assignments')
@section('preview-note', '')
@section('content')
<div class="subjects-page assignment-directory">
    <div class="dashboard-heading">
        <h1 class="page-title">Teacher Assignments</h1>
        @if ($tab === 'subjects')
            <a class="btn btn-sm btn-primary" href="{{ route('admin.assignments.create') }}">Add Assignment</a>
        @endif
    </div>
    @if (session('assignmentSaved'))
        <div class="alert alert-success small py-2" role="status">{{ session('assignmentSaved') }}</div>
    @endif
    @if ($errors->any() && !isset($creating))
        <div class="alert alert-danger small py-2" role="alert">{{ $errors->first() }}</div>
    @endif
    <nav class="nav nav-tabs mb-2 small" aria-label="Assignment views">
        @foreach (['subjects' => 'Subject Teachers', 'classes' => 'Class Teachers', 'history' => 'History'] as $key => $label)
            <a @class(['nav-link', 'active' => $key === $tab]) @if ($key === $tab) aria-current="page" @endif
               href="{{ route('admin.assignments', ['tab' => $key] + Arr::only($filters, ['session_id','class_id','teacher_user_id','search'])) }}">{{ $label }}</a>
        @endforeach
    </nav>
    <form method="get" action="{{ route('admin.assignments') }}" class="compact-filters dashboard-panel">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div class="filter-search">
            <label class="form-label" for="assignment-search">Search</label>
            <input class="form-control form-control-sm" id="assignment-search" name="search" maxlength="150" value="{{ $filters['search'] ?? '' }}" placeholder="Teacher or subject">
        </div>
        @foreach (['session_id' => ['Session', $sessions], 'class_id' => ['Class', $classes], 'teacher_user_id' => ['Teacher', $teachers], 'subject_id' => ['Subject', $subjects]] as $field => [$label, $options])
            @continue($field === 'subject_id' && $tab === 'classes')
            <div class="{{ $field === 'teacher_user_id' ? 'filter-search' : 'filter-status' }}">
                <label class="form-label" for="filter-{{ $field }}">{{ $label }}</label>
                <select class="form-select form-select-sm" id="filter-{{ $field }}" name="{{ $field }}">
                    <option value="">All {{ strtolower($label) }}{{ $field === 'class_id' ? 'es' : 's' }}</option>
                    @foreach ($options as $option)
                        <option value="{{ $option->id }}" @selected(($filters[$field] ?? '') == $option->id)>
                            @switch($field)
                                @case('session_id') {{ $option->label }} @break
                                @case('class_id') {{ $option->name }} · {{ $option->session->label }} @break
                                @case('teacher_user_id') {{ $option->full_name }} · {{ $option->teacher_code }} @break
                                @default {{ $option->name }} · {{ $option->code }}
                            @endswitch
                        </option>
                    @endforeach
                </select>
            </div>
        @endforeach
        <div class="filter-status">
            <label class="form-label" for="assignment-status">Status</label>
            <select id="assignment-status" name="status" class="form-select form-select-sm">
                <option value="">All statuses</option>
                @foreach ($statuses as $status)
                    <option @selected(($filters['status'] ?? '') === $status)>{{ $status }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn btn-sm btn-primary">Filter</button>
        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.assignments', ['tab' => $tab]) }}">Reset</a>
    </form>
    <x-admin.panel :title="['subjects'=>'Subject Teachers','classes'=>'Class Teachers','history'=>'History'][$tab]" heading-id="assignments-heading">
        <x-slot:count>
            @if ($tab === 'classes')
                {{ $counts->assigned }} assigned · {{ $counts->unassigned }} unassigned
            @else
                {{ $assignments->total() }} matching / {{ $total }} assignments
            @endif
        </x-slot:count>
        <table class="table table-sm align-middle mb-0">
            <thead><tr>
                <th>Class / Section</th><th>Teacher</th>
                @if ($tab !== 'classes')<th>Subject</th>@endif
                <th>Effective dates (Nepal time)</th><th>Status</th>
                @if ($tab !== 'history')<th>Actions</th>@endif
            </tr></thead>
            <tbody>
            @php $previousClass = null; @endphp
            @forelse ($assignments as $row)
                @php
                    $classDuty = $tab === 'classes';
                    $name = $classDuty ? $row->name : $row->schoolClass->name;
                    $session = $classDuty ? $row->label : $row->schoolClass->session->label;
                    $teacher = $classDuty ? $row->full_name : $row->teacher->full_name;
                    $code = $classDuty ? $row->teacher_code : $row->teacher->teacher_code;
                    $subject = $classDuty ? null : $row->subject;
                    $section = $classDuty && $row->section_mode === 'Sectionless' ? '' : $row->section_label;
                    $newSection = $classDuty && filled($section) && $row->class_id !== $previousClass;
                    $context = $session.' · '.$name.($section !== '' && $section !== null ? ' / '.$section : '').' · '.($subject?->name ?? 'Class Teacher');
                    $status = $classDuty ? ($row->id ? 'Assigned' : 'Unassigned') : $row->status;
                @endphp
                <tr>
                    <td data-label="Class / Section">{{ $name }}
                        <small>{{ $session }} · {{ $section === null ? 'No sections yet' : ($section === '' ? 'Sectionless' : 'Section '.$section) }}</small>
                    </td>
                    <td data-label="Teacher">{{ $teacher ?? 'Not assigned' }}<small>{{ $code }}</small></td>
                    @if (!$classDuty)
                        <td data-label="Subject">{{ $subject?->name ?? 'Class Teacher' }}<small>{{ $subject?->code }}</small></td>
                    @endif
                    <td data-label="Nepal time">
                        @if ($row->starts_at)
                            {{ \Carbon\CarbonImmutable::parse($row->starts_at, 'UTC')->setTimezone('Asia/Kathmandu')->format('d M Y, H:i') }}
                            @if ($row->ends_at)
                                <small>to {{ \Carbon\CarbonImmutable::parse($row->ends_at, 'UTC')->setTimezone('Asia/Kathmandu')->format('d M Y, H:i') }}</small>
                            @endif
                        @else
                            —
                        @endif
                    </td>
                    <td data-label="Status">{{ $status }}</td>
                    @if ($tab !== 'history')
                        <td data-label="Actions">
                            <div class="d-flex flex-wrap gap-1">
                                @if ($classDuty)
                                    @foreach (['Appoint' => !$row->id, 'New section' => $newSection] as $caption => $visible)
                                        @continue(!$visible)
                                        <button class="btn btn-sm {{ $caption === 'Appoint' ? 'btn-primary' : 'btn-outline-secondary' }}"
                                            data-bs-toggle="modal" data-bs-target="#assignment-change" data-class-duty="1" data-operation="appoint"
                                            data-url="{{ route('admin.assignments.class-teacher') }}" data-session="{{ $row->session_id }}" data-class="{{ $row->class_id }}"
                                            data-section="{{ $caption === 'Appoint' ? $section : '' }}" data-custom="{{ $caption === 'New section' || $section === null ? 1 : 0 }}"
                                            data-context="{{ $caption === 'Appoint' ? $context : $session.' · '.$name }}">{{ $caption }}</button>
                                    @endforeach
                                @endif
                                @if ($row->id)
                                    @foreach ($status === 'Planned' ? ['activate'=>'Activate','cancel'=>'Cancel Planned'] : ['reassign'=>'Reassign','end'=>'End'] as $action => $label)
                                        <button class="btn btn-sm {{ $loop->first ? 'btn-outline-primary' : 'btn-outline-secondary' }}"
                                            data-bs-toggle="modal" data-bs-target="#assignment-change" data-class-duty="{{ (int) $classDuty }}" data-operation="{{ $action }}"
                                            data-url="{{ route('admin.assignments.lifecycle', $row->id) }}"
                                            data-context="{{ $context.' · '.$teacher }}" data-current="{{ $row->teacher_user_id }}"
                                            data-version="{{ \Carbon\CarbonImmutable::parse($row->updated_at, 'UTC')->format('Y-m-d H:i:s.u') }}">{{ $label }}</button>
                                    @endforeach
                                @endif
                            </div>
                        </td>
                    @endif
                </tr>
                @php $previousClass = $row->class_id; @endphp
            @empty
                <tr><td colspan="{{ $tab === 'subjects' ? 6 : 5 }}" class="text-secondary">No assignments match this selection.</td></tr>
            @endforelse
            </tbody>
        </table>
        <x-admin.pagination :paginator="$assignments" />
    </x-admin.panel>
    @if ($tab !== 'history' && $assignments->isNotEmpty())
        @include('admin.partials.class-teacher')
    @endif
    @if (isset($creating))
        <div data-academic-structure>@include('admin.partials.assignment-creation')</div>
    @endif
</div>
@endsection
