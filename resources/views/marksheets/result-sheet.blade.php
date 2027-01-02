<article class="marksheet-paper result-sheet {{ $sheet['system'] === 'GPA' ? 'gpa-result-sheet' : '' }} {{ ! empty($singlePageLayout) ? 'single-page-layout' : '' }}" data-marksheet-sheet aria-label="Academic result sheet">
    @if ($sheet['system'] === 'GPA')
        <span class="online-copy-label">{{ ($sheet['label'] ?? 'Published') === 'UNPUBLISHED' ? 'UNPUBLISHED' : 'ONLINE COPY' }}</span>
    @endif
    <header class="grade-sheet-header">
        @if ($sheet['system'] === 'GPA' && filled($sheet['logo'] ?? null))
            <img class="grade-school-logo" src="{{ $sheet['logo'] }}" alt="{{ $sheet['school']['name'] }} logo">
        @endif
        <h2 class="grade-sheet-school">{{ $sheet['system'] === 'GPA' ? mb_strtoupper($sheet['school']['name'], 'UTF-8') : $sheet['school']['name'] }}</h2>
        @if (filled($sheet['school']['address'] ?? null))
            <p class="grade-sheet-address">{{ $sheet['school']['address'] }}</p>
        @endif
        <h3 class="grade-sheet-title">{{ $sheet['system'] === 'GPA' ? 'GRADE SHEET' : 'MARK SHEET' }}</h3>
        <p class="grade-sheet-exam">{{ $sheet['exam'] }}</p>
        <p>Academic session: {{ $sheet['identity']['session'] ?? 'N/A' }}</p>
    </header>

    @php
        $fields = $sheet['system'] === 'GPA'
            ? ['full_name' => 'Name', 'symbol' => 'Symbol No.', 'class' => 'Class', 'roll_number' => 'Roll No.', 'dob' => 'Date of Birth (AD)']
            : ['full_name' => 'Student Name', 'symbol' => 'Symbol Number', 'class' => 'Class'];
        if ($sheet['system'] === 'GPA' && filled($sheet['identity']['section'] ?? null)) {
            $fields['section'] = 'Section';
        } elseif ($sheet['system'] !== 'GPA') {
            if (filled($sheet['identity']['section'] ?? null)) {
                $fields['section'] = 'Section';
            }
            $fields += ['roll_number' => 'Roll Number', 'dob' => 'Date of Birth'];
        }
    @endphp
    <table class="grade-sheet-info" aria-label="Student information">
        <tbody>
        @foreach (array_chunk($fields, 2, true) as $pair)
            <tr>
                @foreach ($pair as $field => $label)
                    @if ($sheet['system'] === 'GPA')
                        <td>
                            <table class="grade-info-pair"><tbody><tr>
                                <th scope="row">{{ $label }}</th><td class="info-colon">:</td>
                                <td class="info-value">{{ $sheet['identity'][$field] ?? 'N/A' }}</td>
                            </tr></tbody></table>
                        </td>
                    @else
                        <td><strong>{{ $label }}</strong><span>{{ $sheet['identity'][$field] ?? 'N/A' }}</span></td>
                    @endif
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
                        <th scope="col" class="grade-credit">Credit Hour</th>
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
                        <td class="grade-credit">{{ $subject['credit'] }}</td>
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

    @if ($sheet['system'] === 'GPA' && $sheet['missing_credit_hours'] > 0)
        <p class="credit-configuration-note">Credit hours are unavailable for one or more subjects.</p>
    @endif
    <table class="grade-sheet-summary" aria-label="Result summary">
        <tbody><tr>
            @foreach ($sheet['summary'] as $label => $value)
                @if ($sheet['system'] === 'GPA')
                    <td><strong>{{ $label === 'GPA' ? 'Grade Point Average (GPA)' : $label }}:</strong> <span>{{ $value }}</span></td>
                @else
                    <td><strong>{{ $label }}</strong><span>{{ $value }}</span></td>
                @endif
            @endforeach
        </tr></tbody>
    </table>
    @if ($sheet['system'] === 'GPA')
        <div class="grade-sheet-closing">
            <div class="grade-sheet-signatures">
                <div><span>Class Teacher</span></div>
                <div class="school-seal-space"><span>School Seal</span></div>
                <div><span>Principal</span></div>
            </div>
            <section class="grade-sheet-notice">
                <strong>IMPORTANT NOTICE</strong>
                <p>This is a computer-generated grade sheet issued for informational purposes only. It is not a substitute for the original academic document. Please obtain the original, duly signed and sealed grade sheet from the school administration.</p>
            </section>
            <table class="grade-sheet-footer"><tbody><tr>
                <td>Electronically generated document</td><td>Powered by NATIJA</td>
            </tr></tbody></table>
            </div>
    @else
        <div class="grade-sheet-signatures">
            <div><span>Class Teacher</span></div>
            <div><span>Principal</span></div>
        </div>
    @endif
</article>
