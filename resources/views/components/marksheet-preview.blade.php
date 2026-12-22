@props(['school'])
    <article class="marksheet-paper" data-marksheet-sheet aria-label="Mock A4 marksheet" hidden>
        <header class="marksheet-school"><h2>{{ $school }}</h2><p>Kathmandu, Nepal (sample address) / School code: DEMO-SCHOOL</p><h3>MARKSHEET PREVIEW — MOCK</h3><p>NOT AN OFFICIAL MARKSHEET</p></header>
        <dl class="marksheet-info">
            @foreach (['exam' => 'Examination', 'session' => 'Academic session', 'name' => 'Student name', 'id' => 'Student ID', 'class' => 'Class / Section', 'roll' => 'Roll No.', 'dob' => 'Date of birth (AD)', 'publication' => 'Snapshot status'] as $key => $label)
            <div><dt>{{ $label }}</dt><dd data-sheet-{{ $key }}></dd></div>
            @endforeach
        </dl>
        <table class="table table-sm marksheet-table"><caption>Authored sample subject marks and grades; no grading policy is implied.</caption><thead><tr><th scope="col">Code</th><th scope="col">Subject</th><th scope="col">Full marks</th><th scope="col">Mock marks</th><th scope="col">Mock grade</th></tr></thead><tbody data-sheet-subjects></tbody></table>
        <dl class="marksheet-summary"><div><dt>Mock total</dt><dd data-sheet-total></dd></div><div><dt>GPA (mock)</dt><dd data-sheet-gpa></dd></div><div><dt>Result status (mock)</dt><dd data-sheet-result></dd></div></dl>
        <p class="marksheet-disclaimer">Grades, GPA and result status are explicit display fixtures, not calculated values or an approved school grading policy.</p>
        <footer class="marksheet-disclaimer">Snapshot: <span data-sheet-revision></span> / Synthetic student data. Presentation sample only; no signature, certification or official publication.</footer>
    </article>
