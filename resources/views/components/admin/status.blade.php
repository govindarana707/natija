@props(['status'])
@php
    $labels = [
        'published' => 'Published',
        'marks-pending' => 'Marks Entry Pending',
        'verification-pending' => 'Awaiting Verification',
    ];
@endphp
<span {{ $attributes->class(['exam-status', 'status-'.$status]) }}>{{ $labels[$status] ?? 'Unknown' }}</span>
