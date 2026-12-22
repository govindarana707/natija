@props(['school', 'address' => null, 'logo' => null])
<article class="marksheet-paper" data-marksheet-sheet aria-label="Mock A4 marksheet" hidden>
    <header class="marksheet-school">
        @if ($logo)<img class="marksheet-school-logo" src="{{ $logo }}" alt="{{ $school }} logo" width="56" height="56">@endif
        <h2>{{ $school }}</h2>
        @if ($address)<p>{{ $address }}</p>@endif
        <h3 data-sheet-exam></h3><p>Academic session: <span data-sheet-session></span></p>
    </header>
    <dl class="marksheet-info">
        @foreach (['name' => 'Student name', 'symbol' => 'Symbol number', 'class' => 'Class', 'section' => 'Section', 'roll' => 'Roll No.', 'dob' => 'Date of birth (AD)'] as $key => $label)
        <div><dt>{{ $label }}</dt><dd data-sheet-{{ $key }}></dd></div>
        @endforeach
    </dl>
    <table class="table table-sm table-bordered marksheet-table"><thead><tr><th scope="col">Code</th><th scope="col">Subject</th><th scope="col">Full marks</th><th scope="col">Marks obtained</th><th scope="col">Grade</th></tr></thead><tbody data-sheet-subjects></tbody></table>
    <dl class="marksheet-summary">
        @foreach (['total' => 'Total marks', 'percentage' => 'Percentage', 'gpa' => 'GPA', 'result' => 'Result status'] as $key => $label)
        <div><dt>{{ $label }}</dt><dd data-sheet-{{ $key }}></dd></div>
        @endforeach
    </dl>
    <div class="marksheet-signatures"><span>Class Teacher</span><span>Principal</span></div>
    <p class="marksheet-disclaimer">MOCK PREVIEW — NOT AN OFFICIAL MARKSHEET. Synthetic data; no grading policy, certification or publication is implied.</p>
</article>
