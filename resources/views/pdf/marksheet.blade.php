@if ($sheet['system'] === 'GPA')
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Grade Sheet</title>
    <style>
        @page { size: A4 portrait; margin: 16mm 18mm; }
        body { margin: 0; font-family: "DejaVu Sans", sans-serif; }
        {!! file_get_contents(resource_path('css/gpa-grade-sheet.css')) !!}
        .gpa-grade-sheet { width: 100%; max-width: none; min-height: 0; margin: 0; padding: 0; border: 0; }
        .gpa-grade-sheet .grade-table-scroll { overflow: visible; }
    </style>
</head>
<body>
    @include('marksheets.gpa-grade-sheet')
</body>
</html>
@else
<!doctype html><html><head><meta charset="utf-8"><title>NATIJA Marksheet</title><style>
@page { size:A4 portrait; margin:18mm; } body { font-family:"DejaVu Sans",sans-serif;font-size:10pt;color:#182431;line-height:1.35; } h1 {font-size:16pt;margin:0 0 4px;color:#365D85;} h2 {font-size:12pt;margin:8px 0 4px;} p {margin:3px 0;} header {text-align:center;margin-bottom:16px;} .logo {height:44px;max-width:100px;} table {width:100%;border-collapse:collapse;margin:10px 0;} th,td {border:0.5pt solid #aeb6bf;padding:5px 6px;vertical-align:middle;text-align:center;} th {background:#F5F6F8;font-weight:bold;} .subject {text-align:left;width:38%;} .info td {border:0;text-align:left;width:50%;padding:3px 0;} .summary td {text-align:left;width:50%;} .signatures {margin-top:65px;} .signatures td {border:0;border-top:0.5pt solid #929aa2;width:45%;} footer {font-size:8pt;color:#526171;text-align:center;margin-top:20px;}
</style></head><body>
<header>@if($sheet['logo']??null)<img class="logo" src="{{ $sheet['logo'] }}" alt="School logo">@endif<h1>{{ $sheet['school']['name'] }}</h1><p>{{ $sheet['school']['address']??'' }}</p><h2>{{ $sheet['exam'] }}</h2><p>Academic session: {{ $sheet['identity']['session']??'N/A' }}</p><p>Statement of Marks</p></header>
<table class="info">
@foreach(array_chunk(['full_name'=>'Student name','symbol'=>'Symbol number','class'=>'Class','section'=>'Section','roll_number'=>'Roll No.','dob'=>'Date of birth (AD)'],2,true) as $pair)<tr>@foreach($pair as $field=>$label)<td><strong>{{ $label }} :</strong> {{ $sheet['identity'][$field]??'N/A' }}</td>@endforeach</tr>@endforeach
</table>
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
<table class="summary">
    @foreach (array_chunk($sheet['summary'], 2, true) as $pair)
        <tr>@foreach ($pair as $title => $value)<td><strong>{{ $title }} :</strong> {{ $value }}</td>@endforeach</tr>
    @endforeach
</table>
<table class="signatures"><tr><td>Class Teacher</td><td>Principal</td></tr></table><footer>{{ $sheet['label'] }}<br>Powered by NATIJA</footer>
</body></html>

@endif
