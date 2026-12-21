@props(['name'])
@php
    $paths = [
        'cap' => ['M2 8 12 4l10 4-10 4L2 8Z', 'M6 10v6c4 3 8 3 12 0v-6M3 9v9'],
        'home' => ['m3 11 9-8 9 8M5 10v11h5v-7h4v7h5V10'],
        'people' => ['M16 21v-3a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v3h14ZM9 10a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM17 3a4 4 0 0 1 0 8M19 14a4 4 0 0 1 3 4v3'],
        'user' => ['M20 21v-3a6 6 0 0 0-6-6h-4a6 6 0 0 0-6 6v3h16ZM12 9a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z'],
        'layers' => ['m12 3 10 5-10 5L2 8l10-5ZM2 12l10 5 10-5M2 16l10 5 10-5'],
        'calendar' => ['M5 5h14a2 2 0 0 1 2 2v13H3V7a2 2 0 0 1 2-2ZM7 2v6M17 2v6M3 10h18'],
        'calendar-check' => ['M5 5h14a2 2 0 0 1 2 2v13H3V7a2 2 0 0 1 2-2ZM7 2v6M17 2v6M3 10h18m-13 5 3 3 5-5'],
        'pencil' => ['m15 4 5 5M3 21l2-7L16 3a2 2 0 0 1 3 0l2 2a2 2 0 0 1 0 3L10 19l-7 2ZM5 14l5 5'],
        'chart' => ['M4 21V11h3v10M11 21V4h3v17M18 21V8h3v13'],
        'report' => ['M14 2H4v20h16V8l-6-6ZM14 2v6h6M8 13h8M8 17h8'],
        'settings' => ['m9 3-1 3-3 1-2-1-2 4 2 2v3l-2 2 2 4 3-1 3 1 1 3h5l1-3 3-1 3 1 2-4-2-2v-3l2-2-2-4-3 1-3-1-1-3H9ZM12 9a4 4 0 1 0 0 8 4 4 0 0 0 0-8Z'],
        'clock' => ['M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18ZM12 7v5l4 2'],
        'list' => ['M8 5h13M8 12h13M8 19h13M3 5h.01M3 12h.01M3 19h.01'],
        'book' => ['M12 5v16M12 5C9 2 5 2 2 4v16c3-2 7-2 10 1 3-3 7-3 10-1V4c-3-2-7-2-10 1Z'],
        'chevron' => ['m6 9 6 6 6-6'],
        'menu' => ['M3 6h18M3 12h18M3 18h18'],
        'bell' => ['M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9ZM10 21h4'],
    ];
@endphp
<svg {{ $attributes->class(['icon']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @foreach ($paths[$name] ?? [] as $path)
        <path d="{{ $path }}" />
    @endforeach
</svg>
