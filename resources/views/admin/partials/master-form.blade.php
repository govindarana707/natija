@php
    $editing = isset($editingKind) && $editingKind === $kind;
    $record = $editing ? $editingMaster : null;
    $bag = $errors->getBag($kind.'Master');
@endphp
<div class="modal fade" id="{{ $kind }}-master-editor" tabindex="-1" aria-labelledby="{{ $kind }}-master-title" aria-hidden="true" @if ($editing || $bag->any()) data-open-academic-form @endif>
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form method="POST" action="{{ $editing ? route('admin.masters.update', [$kind, $record->id]) : route('admin.masters.store', $kind) }}">
            @csrf @if ($editing) @method('PATCH') @endif
            <div class="modal-header"><h2 class="modal-title fs-5" id="{{ $kind }}-master-title">{{ $editing ? 'Edit' : 'Add' }} {{ ucfirst($kind) }}</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                @if ($bag->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($bag->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
                @if ($kind === 'subject')<label class="form-label" for="subject-code">Subject code</label><input id="subject-code" name="code" class="form-control form-control-sm mb-3" required maxlength="30" value="{{ is_string(old('code', $record?->code ?? '')) ? old('code', $record?->code ?? '') : '' }}">@endif
                <label class="form-label" for="{{ $kind }}-name">{{ ucfirst($kind) }} name</label>
                <input id="{{ $kind }}-name" name="name" class="form-control form-control-sm mb-3" required maxlength="{{ $kind === 'class' ? 60 : ($kind === 'subject' ? 150 : 40) }}" value="{{ is_string(old('name', $record?->name ?? '')) ? old('name', $record?->name ?? '') : '' }}">
                @if ($kind === 'class')<label class="form-label" for="class-display-order">Display order</label><input id="class-display-order" name="display_order" class="form-control form-control-sm" type="number" required min="0" max="65535" value="{{ is_scalar(old('display_order', $record?->display_order ?? 0)) ? old('display_order', $record?->display_order ?? 0) : 0 }}">@endif
                <p class="small text-secondary mt-2 mb-0">Reusable master. Referenced or archived records are read-only; no records are deleted.</p>
            </div>
            <div class="modal-footer"><button class="btn btn-sm btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save {{ ucfirst($kind) }}</button></div>
        </form>
    </div></div>
</div>
