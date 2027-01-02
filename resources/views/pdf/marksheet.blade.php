<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $sheet['system'] === 'GPA' ? 'Grade Sheet' : 'Mark Sheet' }}</title>
    <style>
        @page { size: A4 portrait; margin: 16mm 18mm; }
        body { margin: 0; font-family: "DejaVu Sans", sans-serif; }
        {!! file_get_contents(resource_path('css/result-sheet.css')) !!}
        .result-sheet { width: 100%; max-width: none; min-height: 0; margin: 0; padding: 0; border: 0; }
        .result-sheet .grade-table-scroll { overflow: visible; }
    </style>
</head>
<body>
    @include('marksheets.result-sheet')
</body>
</html>
