<div class="modal-header py-2" data-teacher-code="{{ $detail->teacher_code }}">
    <div class="text-break">
        <h2 class="modal-title fs-6" id="teacher-details-title">Teacher details</h2>
        <strong>{{ $detail->full_name }}</strong>
        <span class="small text-secondary ms-1">{{ $detail->teacher_code }}</span>
    </div>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
</div>
<div class="modal-body">
    <div data-teacher-profile>
        @if (session('assignmentSaved'))
            <div role="status" class="alert alert-success py-2 small mb-2">{{ session('assignmentSaved') }}</div>
        @endif
        <div class="row g-2">
            @foreach ([
                'Personal details' => ['gender' => 'Gender', 'dob' => 'Date of birth (AD)', 'phone' => 'Contact', 'email' => 'Profile email', 'address' => 'Address'],
                'Professional details' => ['designation' => 'Designation', 'qualification' => 'Qualification', 'joining_date' => 'Joining date (AD)', 'employment_status' => 'Employment status'],
            ] as $title => $fields)
                <section class="col-md-6">
                    <div class="teacher-info">
                        <h3>{{ $title }}</h3>
                        <dl>
                            @foreach ($fields as $key => $label)
                                <dt>{{ $label }}</dt>
                                <dd>{{ $detail->$key instanceof \DateTimeInterface ? $detail->$key->format('Y-m-d') : ($detail->$key ?? 'Not provided') }}</dd>
                            @endforeach
                            @if ($loop->last)
                                <dt>Staff account</dt>
                                <dd>{{ $account ? $account['role'].' / '.$account['status'] : 'No linked staff account' }}</dd>
                            @endif
                        </dl>
                    </div>
                </section>
            @endforeach
        </div>

        @if ($appointments !== null)
            <section class="teacher-duties" aria-labelledby="current-responsibilities">
                <div class="d-flex align-items-center flex-wrap justify-content-between gap-2">
                    <h3 id="current-responsibilities">Class Teacher responsibilities</h3>
                    @if ($appointments['eligible'])
                        <button type="button" class="btn btn-sm btn-primary" data-open-duty>Appoint as Class Teacher</button>
                    @endif
                </div>
                @forelse ($appointments['current'] as $duty)
                    <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                        <strong>{{ $duty->schoolClass->name }}@if (filled($duty->section_label)) · {{ $duty->section_label }}@endif</strong>
                        <span class="text-secondary">{{ $duty->schoolClass->session->label }}</span>
                        <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" data-open-duty data-duty="manage-{{ $duty->id }}">Manage</button>
                    </div>
                @empty
                    <p class="text-secondary mt-1 mb-0">No current class responsibility.</p>
                @endforelse
            </section>
        @endif

        <section aria-labelledby="teacher-assignment-history">
            <h3 id="teacher-assignment-history" class="mb-2">Subject assignments and responsibility history</h3>
            <div class="table-responsive" tabindex="0" role="region" aria-labelledby="teacher-assignment-history">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr><th scope="col">Session</th><th scope="col">Class / Section</th><th scope="col">Responsibility</th><th scope="col">Status</th><th scope="col">Effective interval (UTC)</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($assignments as $assignment)
                            <tr>
                                <td>{{ $assignment->schoolClass->session->label }}</td>
                                <td>{{ $assignment->schoolClass->name }} · {{ $assignment->section_label ?: 'Sectionless' }}</td>
                                <th scope="row">
                                    @if ($assignment->subject_id === null)
                                        Class Teacher
                                    @else
                                        {{ $assignment->subject->name }} <small class="text-secondary fw-normal">{{ $assignment->subject->code }}</small>
                                    @endif
                                </th>
                                <td>{{ $assignment->status }}</td>
                                <td>
                                    <span class="text-nowrap">{{ $assignment->starts_at->format('Y-m-d H:i') }}</span>
                                    <span class="text-secondary text-nowrap"> / {{ $assignment->ends_at?->format('Y-m-d H:i') ?? 'Open' }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-secondary">No assignments recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-admin.pagination :paginator="$assignments" />
        </section>
    </div>
    @if ($appointments !== null && ($appointments['eligible'] || $appointments['current']->isNotEmpty()))
        @include('admin.partials.teacher-appointment', $appointments)
    @endif
</div>
<div class="modal-footer py-2" data-profile-footer>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
</div>
