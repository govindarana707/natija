<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $sheet['system'] === 'GPA' ? 'Grade Sheet' : 'Mark Sheet' }}</title>
    <style>
        @if ($sheet['system'] === 'GPA')
            @page { size: A4 portrait; margin: 10mm 12mm; }
        @else
            @page { size: A4 portrait; margin: 16mm 18mm; }
        @endif
        body { margin: 0; font-family: "DejaVu Sans", sans-serif; }
        {!! file_get_contents(resource_path('css/result-sheet.css')) !!}
        .result-sheet { width: 100%; max-width: none; min-height: 0; margin: 0; padding: 0; border: 0; }
        .result-sheet .grade-table-scroll { overflow: visible; }
        @if ($sheet['system'] === 'GPA')
            .result-sheet.gpa-result-sheet { border: 3px double #222; padding: 8mm; }
        @endif
    </style>
</head>
<body>
    @include('marksheets.result-sheet')
</body>
</html>
