<x-admin.panel title="Marks overview" heading-id="marks-overview">
    <x-slot:count>{{ $overview->total() }} scopes</x-slot:count>
    <p class="small text-secondary mb-2">
        Confirmed rosters only. Entered counts students with a mark or an explicit absence for every applicable component. Zero is a mark.
    </p>
    <div class="table-responsive examinations-table">
        <table class="table table-sm align-middle mb-0" aria-labelledby="marks-overview">
            <thead>
                <tr>
                    <th scope="col">Examination</th>
                    <th scope="col">Class</th>
                    <th scope="col">Section</th>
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
                        <td>{{ $paper->section_label === '' ? 'Sectionless' : $paper->section_label }}</td>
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
                            <a class="btn btn-sm btn-outline-primary text-nowrap" href="{{ route('admin.marks-entry', [
                                'exam_id' => $paper->exam_id,
                                'class_id' => $paper->class_id,
                                'exam_subject_id' => $paper->exam_subject_id,
                                'section_label' => $paper->section_label,
                            ]) }}">View marks</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8">No confirmed rosters match this selection.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <x-admin.pagination :paginator="$overview" />
</x-admin.panel>
