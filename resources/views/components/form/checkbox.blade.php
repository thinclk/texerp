@props(['label' => null, 'name' => null])
<label class="inline-flex cursor-pointer items-center gap-2 text-sm">
    <input type="checkbox" @if ($name) name="{{ $name }}" @endif {{ $attributes->class(['size-4 rounded border-line accent-[var(--tx-brand)] focus-visible:outline-2 focus-visible:outline-brand']) }}>
    @if ($label)<span>{{ $label }}</span>@endif{{ $slot }}
</label>
