@props(['school', 'address' => null, 'logo' => null, 'sheet' => null])
@if (($sheet['system'] ?? null) === 'GPA')
    @include('marksheets.gpa-grade-sheet')
@else
<article class="marksheet-paper" data-marksheet-sheet aria-label="{{ $sheet ? 'Published A4 marksheet' : 'Mock A4 marksheet' }}" @if(!$sheet) hidden @endif>
    <header class="marksheet-school">
        @if ($logo)<img class="marksheet-school-logo" src="{{ $logo }}" alt="{{ $school }} logo" width="56" height="56">@endif
        <h2>{{ $school }}</h2>
        @if ($address)<p>{{ $address }}</p>@endif
        <h3 data-sheet-exam>{{ $sheet['exam']??'' }}</h3><p>Academic session: <span data-sheet-session>{{ $sheet['identity']['session']??'' }}</span></p>
    </header>
    <dl class="marksheet-info">
        @foreach (['name' => 'Student name', 'symbol' => 'Symbol number', 'class' => 'Class', 'section' => 'Section', 'roll' => 'Roll No.', 'dob' => 'Date of birth (AD)'] as $key => $label)
        <div><dt>{{ $label }}</dt><dd data-sheet-{{ $key }}>{{ $sheet ? ($sheet['identity'][['name'=>'full_name','roll'=>'roll_number'][$key]??$key]??'-') : '' }}</dd></div>
        @endforeach
    </dl>
    @if ($sheet)
        <table class="table table-sm table-bordered marksheet-table">
    <thead><tr><th scope="col">Code</th><th scope="col" class="subject">Subject</th>
        @foreach ($sheet['columns'] as $label)<th scope="col">{{ $label }}</th>@endforeach
    </tr></thead>
    <tbody data-sheet-subjects>
        @foreach ($sheet['subjects'] as $subject)
            <tr>
                <td>{{ $subject['code'] }}</td><td class="subject">{{ $subject['name'] }}</td>
                @foreach ($sheet['columns'] as $field => $label)<td>{{ $subject[$field] }}</td>@endforeach
            </tr>
        @endforeach
    </tbody>
</table>
        <dl class="marksheet-summary">
            @foreach ($sheet['summary'] as $title => $value)
                <div><dt>{{ $title }}</dt><dd>{{ $value }}</dd></div>
            @endforeach
        </dl>
    @else
    <table class="table table-sm table-bordered marksheet-table"><thead><tr><th scope="col">Code</th><th scope="col">Subject</th><th scope="col">Full marks</th><th scope="col">Marks obtained</th><th scope="col">Grade</th></tr></thead><tbody data-sheet-subjects>@if($sheet)@foreach($sheet['subjects'] as $subject)<tr><td>{{ $subject['code'] }}</td><td>{{ $subject['name'] }}</td><td>{{ $subject['full_marks'] }}</td><td>{{ $subject['obtained']??'-' }}</td><td>{{ $subject['grade'] }}</td></tr>@endforeach @endif</tbody></table>
    <dl class="marksheet-summary">
        @foreach (['total' => 'Total marks', 'percentage' => 'Percentage', 'gpa' => 'GPA', 'result' => 'Result status'] as $key => $label)
        <div><dt>{{ $label }}</dt><dd data-sheet-{{ $key }}>{{ $sheet ? ($key==='total' ? $sheet['totals']['obtained_total'].' / '.$sheet['totals']['applicable_max_total'] : ($sheet['totals'][['percentage'=>'percentage_display','gpa'=>'gpa_display','result'=>'result_status'][$key]]??'N/A')) : '' }}</dd></div>
        @endforeach
    </dl>
    @endif
    <div class="marksheet-signatures"><span>Class Teacher</span><span>Principal</span></div>
    @if(!$sheet)<p class="marksheet-disclaimer">MOCK PREVIEW — NOT AN OFFICIAL MARKSHEET. Synthetic data; no grading policy, certification or publication is implied.</p>@endif
</article>

@endif
