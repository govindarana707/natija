@props(['label', 'icon', 'href' => null, 'active' => false, 'menu' => null])
@if ($menu)
    <button class="nav-item-button" type="button" data-bs-toggle="collapse" data-bs-target="#{{ $menu }}" aria-expanded="false" aria-controls="{{ $menu }}">
        <x-icon :name="$icon" /><span>{{ $label }}</span><x-icon name="chevron" class="nav-chevron ms-auto" />
    </button>
    <div class="collapse nav-submenu" id="{{ $menu }}">{{ $slot }}</div>
@elseif ($href)
    <a href="{{ $href }}" @class(['nav-item-button', 'active' => $active]) @if ($active) aria-current="page" @endif>
        <x-icon :name="$icon" /><span>{{ $label }}</span>
    </a>
@else
    <button class="nav-item-button" type="button" data-bs-toggle="modal" data-bs-target="#preview-notice" data-preview-title="{{ $label }}">
        <x-icon :name="$icon" /><span>{{ $label }}</span>
    </button>
@endif
