@props(['label', 'href' => null, 'active' => false, 'menu' => null])
@php($expanded = ($menu === 'academic-menu' && request()->routeIs('admin.academic-sessions', 'admin.classes', 'admin.subjects')) || ($menu === 'teachers-menu' && request()->routeIs('admin.teachers', 'admin.assignments')) || ($menu === 'results-menu' && request()->routeIs('admin.results')))
@if ($menu)
    <button class="nav-item-button" type="button" data-bs-toggle="collapse" data-bs-target="#{{ $menu }}" aria-expanded="{{ $expanded ? 'true' : 'false' }}" aria-controls="{{ $menu }}">
        <span>{{ $label }}</span><x-icon name="chevron" class="nav-chevron ms-auto" />
    </button>
    <div @class(['collapse nav-submenu', 'show' => $expanded]) id="{{ $menu }}">{{ $slot }}</div>
@elseif ($href)
    <a href="{{ $href }}" @class(['nav-item-button', 'active' => $active]) @if ($active) aria-current="page" @endif>
        <span>{{ $label }}</span>
    </a>
@else
    <button class="nav-item-button" type="button" data-bs-toggle="modal" data-bs-target="#preview-notice" data-preview-title="{{ $label }}">
        <span>{{ $label }}</span>
    </button>
@endif
