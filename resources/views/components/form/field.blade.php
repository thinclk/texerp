{{-- Label + control (slot) + hint + validation error. `name` is the error key (and the control id). --}}
@props(['label', 'name', 'required' => false, 'hint' => null])
<div {{ $attributes }}>
    <x-form.label :for="$name" :required="$required">{{ $label }}</x-form.label>
    {{ $slot }}
    @if ($hint)<p class="mt-1 text-xs text-muted">{{ $hint }}</p>@endif
    <x-form.error :name="$name" />
</div>
