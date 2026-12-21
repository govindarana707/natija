@props(['title', 'icon', 'headingId'])
<section {{ $attributes->class(['dashboard-panel']) }} aria-labelledby="{{ $headingId }}">
    <h2 id="{{ $headingId }}" class="panel-heading"><x-icon :name="$icon" />{{ $title }}</h2>
    {{ $slot }}
</section>
