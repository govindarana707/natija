<article class="marksheet-paper result-sheet" data-marksheet-sheet aria-label="Academic result sheet">
    <header class="grade-sheet-header">
        <h2 class="grade-sheet-school">{{ $sheet['school']['name'] }}</h2>
        @if (filled($sheet['school']['address'] ?? null))
            <p class="grade-sheet-address">{{ $sheet['school']['address'] }}</p>
        @endif
        <h3 class="grade-sheet-title">{{ $sheet['system'] === 'GPA' ? 'GRADE SHEET' : 'MARK SHEET' }}</h3>
        <p class="grade-sheet-exam">{{ $sheet['exam'] }}</p>
        <p>Academic session: {{ $sheet['identity']['session'] ?? 'N/A' }}</p>
    </header>

    @php
        $fields = ['full_name' => 'Student Name', 'symbol' => 'Symbol Number', 'class' => 'Class'];
        if (filled($sheet['identity']['section'] ?? null)) {
            $fields['section'] = 'Section';
        }
        $fields += ['roll_number' => 'Roll Number', 'dob' => 'Date of Birth'];
    @endphp
    <table class="grade-sheet-info" aria-label="Student information">
        <tbody>
        @foreach (array_chunk($fields, 2, true) as $pair)
            <tr>
                @foreach ($pair as $field => $label)
                    <td><strong>{{ $label }}</strong><span>{{ $sheet['identity'][$field] ?? 'N/A' }}</span></td>
                @endforeach
                @if (count($pair) === 1)<td></td>@endif
            </tr>
        @endforeach
        </tbody>
    </table>

    <div class="grade-table-scroll">
        <table class="grade-subject-table">
            <thead>
                <tr>
                    <th scope="col" class="grade-number">S.N.</th>
                    <th scope="col" class="grade-code">Subject Code</th>
                    <th scope="col" class="grade-name">Subject Name</th>
                    @if ($sheet['system'] === 'GPA')
                        <th scope="col" class="grade-value">Grade</th>
                        <th scope="col" class="grade-point">Grade Point</th>
                    @else
                        <th scope="col" class="grade-value">Full Marks</th>
                        <th scope="col" class="grade-point">Marks Obtained</th>
                    @endif
                </tr>
            </thead>
            <tbody>
            @foreach ($sheet['subjects'] as $subject)
                <tr>
                    <td class="grade-number">{{ $loop->iteration }}</td>
                    <td class="grade-code">{{ $subject['code'] }}</td>
                    <td class="grade-name">{{ $subject['name'] }}</td>
                    @if ($sheet['system'] === 'GPA')
                        <td class="grade-value">{{ $subject['grade'] }}</td>
                        <td class="grade-point">{{ $subject['point'] }}</td>
                    @else
                        <td class="grade-value">{{ $subject['full_marks'] }}</td>
                        <td class="grade-point">{{ $subject['obtained'] }}</td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <table class="grade-sheet-summary" aria-label="Result summary">
        <tbody><tr>
            @foreach ($sheet['summary'] as $label => $value)
                <td><strong>{{ $label }}</strong><span>{{ $value }}</span></td>
            @endforeach
        </tr></tbody>
    </table>
    <div class="grade-sheet-signatures">
        <div><span>Class Teacher</span></div>
        <div><span>Principal</span></div>
    </div>
</article>
