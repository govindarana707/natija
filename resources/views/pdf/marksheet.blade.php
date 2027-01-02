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
            .result-sheet.gpa-result-sheet {
                display: block;
                width: auto;
                min-height: 0;
                border: 3px double #222;
                padding: 8mm;
                font-family: "Times New Roman", "DejaVu Serif", serif;
                line-height: 1.15;
                font-size: 10.5pt;
            }
            .gpa-result-sheet .grade-sheet-header { padding-top: 1mm; padding-bottom: 2mm; margin-bottom: 2mm; }
            .gpa-result-sheet .grade-sheet-title { margin-top: 1.5mm; }
            .gpa-result-sheet .grade-sheet-header p { margin-top: 0.5mm; }
            .gpa-result-sheet .grade-info-pair th { width: 45%; }
            .gpa-result-sheet .grade-info-pair .info-value { width: 52%; }
            .gpa-result-sheet .grade-sheet-info > tbody > tr > td { padding-top: 0.5mm; padding-bottom: 0.5mm; }
            .gpa-result-sheet .grade-subject-table th,
            .gpa-result-sheet .grade-subject-table td { padding: 1.6mm 1mm; }
            .gpa-result-sheet .grade-sheet-notice { line-height: 1.2; }
            .result-sheet.gpa-result-sheet.single-page-layout {
                min-height: 0;
                padding-bottom: 72mm;
            }
            .single-page-layout .grade-sheet-closing {
                position: absolute;
                bottom: 8mm;
                left: 8mm;
                right: 8mm;
                margin: 0;
                padding-top: 0;
            }
        @endif
    </style>
</head>
<body>
    @include('marksheets.result-sheet')
</body>
</html>
