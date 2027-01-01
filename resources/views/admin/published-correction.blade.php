@extends('layouts.admin')
@section('title', 'Edit Marks')
@section('content')
<section class="card p-3">
    <h1 class="h5">{{ $class->examination->name }} / {{ $class->schoolClass->name }} / {{ $subject->name_snapshot }}</h1>
    <p>{{ $mark->participant->identity_snapshot['full_name'] }} · {{ $mark->participant->symbol }} · Published version {{ $class->result_generation }}</p>
    @if ($errors->any())
        <div class="alert alert-danger" role="alert">@foreach ($errors->all() as $message)<div>{{ $message }}</div>@endforeach</div>
    @endif
    @isset($proposal)
        <h2 class="h6">Review class changes</h2>
        <p>{{ $proposal->review_reason }}</p>
        @foreach (['theory', 'practical'] as $part)
            @if ($subject->{$part.'_max'} !== null)
                <p class="mb-1">{{ ucfirst($part) }} · {{ $mark->{$part.'_absent'} ? 'Absent' : $mark->{$part.'_mark'} }} → {{ $proposal->{$part.'_absent'} ? 'Absent' : $proposal->{$part.'_mark'} }}</p>
            @endif
        @endforeach
        <div class="table-responsive my-3">
            <table class="table table-sm">
                <caption class="caption-top">Published → Proposed · All sections</caption>
                <thead><tr><th>Student</th><th>Grade ({{ $subject->code_snapshot }})</th><th>Total</th><th>Percentage</th><th>GPA</th><th>Result</th><th>Rank</th></tr></thead>
                <tbody>
                @foreach ($records as $id => $record)
                    @php
                        $original = $record->document();
                        $replacement = $outputs[$id]['document_snapshot'];
                    @endphp
                    <tr @class(['table-primary' => $id === $mark->participant_id])>
                        <th scope="row">{{ $original['identity']['full_name'] }} <small>{{ $original['identity']['symbol'] }}</small></th>
                        <td>{{ collect($original['subjects'])->firstWhere('exam_subject_id', $subject->id)['grade_code'] }} → {{ collect($replacement['subjects'])->firstWhere('exam_subject_id', $subject->id)['grade_code'] }}</td>
                        @foreach (['obtained_total', 'percentage_display', 'gpa_display', 'result_status', 'rank_number'] as $field)
                            <td class="text-nowrap">{{ $record->$field ?? '—' }} → {{ $outputs[$id][$field] ?? '—' }}</td>
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <form method="POST" action="{{ route('admin.correction.confirm', $mark) }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <label for="backup" class="form-label">Fresh backup reference</label>
            <input id="backup" class="form-control mb-2" required name="backup_reference" maxlength="100" pattern="[A-Za-z0-9][A-Za-z0-9._\-]{0,99}">
            <label class="d-block mb-2"><input type="checkbox" name="backup_confirmed" value="1" required> I confirm a fresh manual backup.</label>
            <label class="d-block mb-3"><input type="checkbox" name="confirmed" value="1" required> I verified the corrected marks and class rankings. Republish this class and revoke current result access grants.</label>
            <button class="btn btn-primary">Confirm and republish</button>
            <a class="btn btn-outline-secondary" href="{{ route('admin.correction.edit', $mark) }}">Revise</a>
        </form>
    @else
        <p>Preview the entire class before republication. The current marksheets stay live until you confirm.</p>
        <form method="POST" action="{{ route('admin.correction.preview', $mark) }}">
            @csrf
            <input type="hidden" name="mark_revision" value="{{ $mark->revision }}">
            <input type="hidden" name="class_revision" value="{{ $class->revision }}">
            <input type="hidden" name="exam_revision" value="{{ $class->examination->revision }}">
            <div class="row g-3">
                @foreach (['theory', 'practical'] as $part)
                    @if ($subject->{$part.'_max'} !== null)
                        <div class="col-sm-6">
                            <label class="form-label" for="{{ $part }}">{{ ucfirst($part) }} / {{ $subject->{$part.'_max'} }}</label>
                            <input type="number" step="0.01" min="0" max="{{ $subject->{$part.'_max'} }}" class="form-control"
                                name="{{ $part }}_mark" id="{{ $part }}" value="{{ old($part.'_mark', $mark->{$part.'_mark'}) }}">
                            <label><input type="checkbox" name="{{ $part }}_absent" value="1" @checked(old($part.'_absent', $mark->{$part.'_absent'}))> Absent (clear the score)</label>
                        </div>
                    @endif
                @endforeach
            </div>
            <label class="form-label mt-3" for="reason">Correction reason</label>
            <textarea class="form-control mb-3" name="reason" id="reason" maxlength="1000" required>{{ old('reason') }}</textarea>
            <button class="btn btn-primary">Preview class results</button>
            <a class="btn btn-outline-secondary" href="{{ route('admin.marks-entry', ['exam_id' => $class->exam_id]) }}">Cancel</a>
        </form>
    @endisset
</section>
@endsection
