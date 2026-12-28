{{-- One workspace link: icon, label and optional description. --}}
@props(['item'])
<a href="{{ route($item->route) }}" class="group flex items-start gap-3 rounded border border-line bg-surface px-3 py-2.5 hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-brand">
    <x-ui.icon :name="$item->icon" class="mt-0.5 size-5 shrink-0 text-brand" />
    <span class="min-w-0">
        <span class="block text-sm font-medium group-hover:underline underline-offset-2">{{ $item->label }}</span>
        @if ($item->description)<span class="block text-xs text-muted">{{ $item->description }}</span>@endif
    </span>
</a>
