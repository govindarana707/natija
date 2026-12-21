@props(['title', 'headingId'])
<section {{ $attributes->class(['dashboard-panel']) }} aria-labelledby="{{ $headingId }}">
    <h2 id="{{ $headingId }}" class="panel-heading">{{ $title }}@isset($count)<span class="panel-count">{{ $count }}</span>@endisset</h2>
    {{ $slot }}
</section>
