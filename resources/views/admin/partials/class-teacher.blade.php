<details id="class-teacher" class="dashboard-panel mb-2" @if (isset($filters['class_id']) || $errors->any()) open @endif>
    <summary class="fw-semibold small text-primary">Assign Class Teacher</summary>
    @if ($classOptions->isEmpty() || $eligibleTeachers->isEmpty())
        <p class="small text-secondary mt-2 mb-0">An active session, class and teacher are required.</p>
    @else
        <form method="post" action="{{ route('admin.assignments.class-teacher') }}" class="mt-2">
            @csrf
            <input type="hidden" name="session_id" value="{{ $classOptions->first()->session_id }}">
            <div class="row g-2">
                <div class="col-md-3">
                    <label for="homeroom-class" class="form-label">Current class</label>
                    <select id="homeroom-class" class="form-select form-select-sm" name="class_id" required>
                        <option value="">Select class</option>
                        @foreach ($classOptions as $offering)
                            <option value="{{ $offering->id }}" @selected(old('class_id', $filters['class_id'] ?? null) == $offering->id)>{{ $offering->name }} · {{ $offering->section_mode }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($classOptions->contains('section_mode', 'Sectioned'))
                    <div class="col-md-2">
                        <label for="homeroom-section" class="form-label">Section if applicable</label>
                        <input id="homeroom-section" class="form-control form-control-sm" name="section_label" maxlength="40" value="{{ old('section_label') }}">
                    </div>
                @endif
                <div class="col-md">
                    <label for="homeroom-teacher" class="form-label">Class Teacher</label>
                    <select id="homeroom-teacher" class="form-select form-select-sm" name="teacher_user_id" required>
                        <option value="">Select teacher</option>
                        @foreach ($eligibleTeachers as $teacher)
                            <option value="{{ $teacher->id }}" @selected(old('teacher_user_id') == $teacher->id)>{{ $teacher->teacher_code }} · {{ $teacher->full_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md">
                    <label for="homeroom-reason" class="form-label">Reason</label>
                    <input class="form-control form-control-sm" id="homeroom-reason" name="reason" maxlength="500" required value="{{ old('reason') }}">
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2 align-items-center mt-2 small">
                <label><input type="checkbox" name="confirmed" value="1" required> Confirm immediate class responsibility</label>
                <button class="btn btn-sm btn-primary">Assign Class Teacher</button>
            </div>
        </form>
    @endif
</details>
