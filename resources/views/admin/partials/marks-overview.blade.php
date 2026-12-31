<form class="compact-filters dashboard-panel" method="GET" action="{{ route('admin.marks-entry') }}" data-marks-overview>
    <div class="filter-search">
        <label for="marks-exam" class="form-label">Examination</label>
        <select id="marks-exam" name="exam_id" class="form-select form-select-sm">
            @forelse ($examOptions as $option)
                <option value="{{ $option->id }}" @selected($filters['exam_id'] == $option->id)>{{ $option->code }} / {{ $option->name }}</option>
            @empty
                <option value="">No examinations</option>
            @endforelse
        </select>
    </div>
    <div class="filter-status">
        <label for="marks-class" class="form-label">Class</label>
        <select id="marks-class" name="class_id" class="form-select form-select-sm">
            <option value="">All classes</option>
            @foreach ($offeringOptions as $option)
                <option value="{{ $option->id }}" data-mode="{{ $option->section_mode }}" @selected(($filters['class_id'] ?? '') == $option->id)>
                    {{ $option->name }}
                </option>
            @endforeach
        </select>
    </div>
    <div class="filter-search">
        <label for="marks-subject" class="form-label">Subject</label>
        <select id="marks-subject" name="subject_id" class="form-select form-select-sm">
            <option value="">All subjects</option>
            @foreach ($subjectOptions->unique('subject_id') as $option)
                <option value="{{ $option->subject_id }}" @selected(($filters['subject_id'] ?? '') == $option->subject_id)>
                    {{ $option->code_snapshot }} / {{ $option->name_snapshot }}
                </option>
            @endforeach
        </select>
    </div>
    @if ($showSections)
        <div class="filter-status" data-section-filter>
            <label for="marks-section" class="form-label">Section</label>
            <select id="marks-section" name="section_label" class="form-select form-select-sm">
                <option value="">All sections</option>
                @foreach ($sectionOptions as $label)
                    <option value="{{ $label }}" @selected($sectionLabel === $label)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    @endif
    <div class="d-flex gap-2">
        <button class="btn btn-sm btn-primary">Filter</button>
        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.marks-entry') }}">Reset</a>
    </div>
</form>
<x-admin.panel title="Marks overview" heading-id="marks-overview">
    <x-slot:count>{{ $overview->total() }} scopes</x-slot:count>
    <p class="small text-secondary mb-2">
        Confirmed rosters only. Entered counts students with a mark or an explicit absence for every applicable component. Zero is a mark.
    </p>
    <div class="table-responsive marks-overview-table">
        <table class="table table-sm align-middle mb-0" aria-labelledby="marks-overview">
            <thead>
                <tr>
                    <th scope="col">Examination</th>
                    <th scope="col">Class</th>
                    @if ($showSections)
                        <th scope="col">Section</th>
                    @endif
                    <th scope="col">Subject</th>
                    <th scope="col" class="text-end">Students</th>
                    <th scope="col" class="text-end">Entered</th>
                    <th scope="col">Verification</th>
                    <th scope="col">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($overview as $paper)
                    <tr>
                        <td>
                            {{ $paper->code }} / {{ $paper->exam_name }}
                            <div class="small text-secondary">{{ $paper->exam_status }}@if ($paper->published_at) · Published @endif</div>
                        </td>
                        <td>{{ $paper->class_name }}</td>
                        @if ($showSections)
                            <td>{{ $paper->section_label === '' ? '—' : $paper->section_label }}</td>
                        @endif
                        <td>{{ $paper->name_snapshot }}</td>
                        <td class="text-end">{{ $paper->student_count }}</td>
                        <td class="text-end">{{ $paper->entered_count }} / {{ $paper->student_count }}</td>
                        <td>
                            {{ $paper->verified_count }} / {{ $paper->student_count }} verified
                            @if ($paper->returned_count)
                                <div class="small text-danger">{{ $paper->returned_count }} returned</div>
                            @endif
                            @if ($paper->submitted_count)
                                <div class="small">{{ $paper->submitted_count }} awaiting review</div>
                            @endif
                        </td>
                        <td>
                            <a class="btn btn-sm btn-outline-primary text-nowrap" data-view-marks
                                aria-haspopup="dialog" aria-controls="marks-roster" href="{{ route('admin.marks-entry', [
                                'exam_id' => $paper->exam_id,
                                'class_id' => $paper->class_id,
                                'exam_subject_id' => $paper->exam_subject_id,
                                'section_label' => $paper->section_label === '' ? null : $paper->section_label,
                            ]) }}">View Marks</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $showSections ? 8 : 7 }}">No confirmed rosters match this selection.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <x-admin.pagination :paginator="$overview" />
</x-admin.panel>
