<x-admin.panel title="Class Subject Configuration" heading-id="subject-configuration-heading" class="exam-subject-panel">
    <div class="exam-subject-toolbar">
        @if($classOptions->isEmpty())
            <p class="exam-help">No examination classes are configured. Add a class in the Classes tab when configuration is editable.</p>
        @else
            <form method="GET" action="{{ route('admin.examinations.show', $exam) }}" class="exam-class-selector">
                @foreach(array_diff_key(request()->query(), array_flip(['tab', 'exam_class_id', 'edit_subject', 'subjects_page'])) as $key => $value)
                    @if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
                @endforeach
                <input type="hidden" name="tab" value="subjects">
                <div>
                    <label for="subject-class" class="form-label">Examination class</label>
                    <select id="subject-class" name="exam_class_id" class="form-select form-select-sm" required>
                        <option value="">Select class</option>
                        @foreach($classOptions as $option)
                            <option value="{{ $option->id }}" @selected($selectedClass?->id === $option->id)>{{ $option->schoolClass->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn btn-sm btn-outline-primary">View subjects</button>
            </form>
        @endif
        @if($selectedClass)
            <div class="exam-subject-context">
                <strong>{{ $selectedClass->schoolClass->name }}</strong>
                <span class="exam-cell-detail">{{ trans_choice(':count configured subject|:count configured subjects', $subjects->total()) }}</span>
            </div>
            @if($editable)
                <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#add-exam-subject">+ Add Subject</button>
            @endif
        @endif
    </div>

    @if($selectedClass)
        @if($subjects->total() > 0)
            <div class="table-responsive" tabindex="0" role="region" aria-label="Configured subjects">
                <table class="table align-middle exam-data-table">
                    <thead><tr>
                        <th scope="col">Subject</th><th scope="col">Requirement</th><th scope="col">Theory Max / Pass</th>
                        <th scope="col">Practical Max / Pass</th><th scope="col" class="exam-number">Full Marks</th><th scope="col">Action</th>
                    </tr></thead>
                    <tbody>
                    @foreach($subjects as $row)
                        <tr>
                            <th scope="row">{{ $row->name_snapshot }}<span class="exam-cell-detail">{{ $row->code_snapshot }}</span></th>
                            <td>{{ $row->requirement_kind }}</td>
                            <td>{{ $row->theory_max ?? '—' }} / {{ $row->theory_pass ?? '—' }}</td>
                            <td>{{ $row->practical_max ?? '—' }} / {{ $row->practical_pass ?? '—' }}</td>
                            <td class="exam-number">{{ $row->full_marks }}</td>
                            <td>
                                @if($editable)
                                    <a class="btn btn-sm btn-outline-primary exam-action" href="{{ request()->fullUrlWithQuery(['tab' => 'subjects', 'edit_subject' => $row->id]) }}#subject-configuration-heading">
                                        <x-icon name="pencil" /> Edit
                                    </a>
                                @else
                                    <span class="exam-cell-detail">Read-only</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <x-admin.pagination :paginator="$subjects" />
        @else
            <p class="exam-empty">No subjects are configured for this class. {{ $editable ? 'Use Add Subject to get started.' : 'Configuration is read-only.' }}</p>
        @endif

        @if($editable)
            @include('admin.partials.examination-subject-form', ['subject' => null, 'modalId' => 'add-exam-subject', 'restoreOld' => ! $editingSubject])
            @if($editingSubject)
                @include('admin.partials.examination-subject-form', ['subject' => $editingSubject, 'modalId' => 'edit-exam-subject', 'restoreOld' => true])
            @endif
        @endif
    @endif
</x-admin.panel>
