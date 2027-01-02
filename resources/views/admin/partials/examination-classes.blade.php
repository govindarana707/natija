    <x-admin.panel title="Examination Classes" heading-id="exam-classes-heading" class="exam-section">
        <p class="exam-section-count">{{ trans_choice(':count class|:count classes', $classes->total()) }}</p>
        <div class="table-responsive" tabindex="0" role="region" aria-label="Examination classes table">
            <table class="table align-middle exam-data-table">
                <thead><tr><th scope="col">Class</th><th scope="col">Grading policy</th><th scope="col" class="exam-number">Subjects</th><th scope="col">Actions</th></tr></thead>
                <tbody>
                @forelse($classes as $row)
                    <tr>
                        <th scope="row">{{ $row->schoolClass->name }}</th>
                        <td>{{ $row->grading_version }}</td>
                        <td class="exam-number">{{ $row->exam_subjects_count }}</td>
                        <td><div class="exam-actions">
                            <a class="btn btn-sm btn-outline-primary exam-action" href="{{ route('admin.examinations.show', ['exam' => $exam] + array_merge(array_diff_key(request()->query(), array_flip(['edit_subject', 'subjects_page'])), ['tab' => 'subjects', 'exam_class_id' => $row->id])) }}">
                                <x-icon name="book" /> Subject Configuration
                            </a>
                            <a class="btn btn-sm btn-outline-secondary exam-action" href="{{ route('admin.examinations.workflow', [$exam, $row]) }}">
                                <x-icon name="calendar-check" /> Participants &amp; Schedule
                            </a>
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="exam-empty">No examination classes.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <x-admin.pagination :paginator="$classes" />
    </x-admin.panel>


    <section class="dashboard-panel" aria-labelledby="add-class-heading">
        <h2 id="add-class-heading" class="panel-heading">Add examination class</h2>
        @if(!$editable)
            <p class="exam-help">Configuration is read-only. Marking, roster or historical workflow locks cannot be overridden here.</p>
        @else
            <form method="POST" action="{{ route('admin.examinations.classes.store', $exam) }}" class="row g-2">
                @csrf
                <input type="hidden" name="expected_revision" value="{{ $exam->revision }}">
                <div class="col-md-5">
                    <label class="form-label" for="add-exam-class">Class</label>
                    <select id="add-exam-class" name="class_id" required class="form-select form-select-sm">
                        <option value="">Select class</option>
                        @foreach($offerings->where('session_id', $exam->session_id)->where('status', 'Active') as $offering)
                            <option value="{{ $offering->id }}" @selected(old('class_id') == $offering->id)>{{ $offering->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label" for="add-class-policy">Approved grading version</label>
                    <input id="add-class-policy" class="form-control form-control-sm" name="grading_version" value="{{ \App\Services\Results\GradingRegistry::VERSION }}" readonly>
                </div>
                <div class="col-md-2 align-self-end"><button class="btn btn-sm btn-primary">Add Class</button></div>
            </form>
        @endif
    </section>
