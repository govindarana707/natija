@props(['title', 'headingId'])
<section {{ $attributes->class(['dashboard-panel']) }} aria-labelledby="{{ $headingId }}">
    <h2 id="{{ $headingId }}" class="panel-heading">{{ $title }}</h2>
    {{ $slot }}
</section>
