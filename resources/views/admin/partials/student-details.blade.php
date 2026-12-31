<div class="modal-header" data-student-id="{{ $detail->id }}">
    <h2 class="modal-title fs-5" id="student-detail">Student details</h2>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close student details"></button>
</div>
<div class="modal-body">
    @if (session('studentRegistered'))
        <div class="alert alert-success" role="status">{{ session('studentRegistered') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <h3 class="fs-6 mb-0">Student identity</h3>
        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.students.correct', [$detail->id] + $listFilters) }}">Correct Identity</a>
    </div>
    <dl class="row row-cols-1 row-cols-sm-2 g-2 small">
        @foreach (['student_code'=>'Student ID','full_name'=>'Full name','dob'=>'Date of birth (AD)','gender'=>'Gender','admission_date'=>'Admission date (AD)','guardian_name'=>'Guardian name','guardian_contact'=>'Guardian contact','student_contact'=>'Student contact','address'=>'Address','email'=>'Email','status'=>'Identity status'] as $field => $label)
            <div class="text-break">
                <dt class="text-secondary fw-normal">{{ $label }}</dt>
                <dd class="mb-0 fw-semibold">
                    {{ $detail->$field instanceof \DateTimeInterface ? $detail->$field->format('Y-m-d') : ($detail->$field ?? 'Not provided') }}
                </dd>
            </div>
        @endforeach
    </dl>

    <h3 class="fs-6 border-top pt-3">Academic enrollment/history</h3>
    <p class="small text-secondary mb-2">Session enrollment and roll numbers are separate from the permanent Student ID. Lifecycle changes require explicit preview, confirmation and readiness checks.</p>
    @include('admin.partials.student-enrollment')
    <div class="table-responsive">
        <table class="table table-sm align-middle small mb-0" aria-label="Academic enrollment history">
            <thead>
                <tr>
                    <th scope="col">Session</th>
                    <th scope="col">Class</th>
                    <th scope="col">Section</th>
                    <th scope="col">Roll No.</th>
                    <th scope="col">Status</th>
                    <th scope="col">Start (AD)</th>
                    <th scope="col">End (AD)</th>
                    <th scope="col">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($history as $entry)
                    <tr>
                        <td>{{ $entry->session->label }}</td>
                        <td>{{ $entry->schoolClass->name }}</td>
                        <td>{{ $entry->section_label ?: 'Sectionless' }}</td><td>{{ $entry->roll_number }}</td>
                        <td>{{ $entry->status }}</td>
                        <td class="text-nowrap">{{ $entry->starts_on->format('Y-m-d') }}</td>
                        <td class="text-nowrap">{{ $entry->ends_on?->format('Y-m-d') ?? 'Open' }}</td>
                        <td>
                            @if ($entry->status === 'Pending')
                                <form method="POST" action="{{ route('admin.students.enrollment.activate', [$detail->id, $entry->id]) }}">
                                    @csrf
                                    <label><input type="checkbox" name="confirmation" value="1" required> Confirm activation</label>
                                    <button class="btn btn-sm btn-outline-primary">Activate</button>
                                </form>
                            @elseif ($entry->status === 'Active')
                                <details>
                                    <summary>Withdraw</summary>
                                    <form method="POST" action="{{ route('admin.students.enrollment.withdraw', [$detail->id, $entry->id]) }}">
                                        @csrf
                                        <input type="hidden" name="expected_revision" value="{{ $entry->revision }}">
                                        <label for="withdraw-reason-{{ $entry->id }}">Withdrawal reason</label>
                                        <input id="withdraw-reason-{{ $entry->id }}" name="reason" class="form-control form-control-sm" required maxlength="500">
                                        <label><input type="checkbox" name="confirmation" value="1" required> Confirm withdrawal today (Kathmandu)</label>
                                        <button class="btn btn-sm btn-outline-secondary">Withdraw</button>
                                    </form>
                                </details>
                            @else
                                Read-only
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8">No academic enrollments recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <x-admin.pagination :paginator="$history" />
</div>
<div class="modal-footer py-2">
    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
</div>
