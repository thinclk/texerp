@props(['title' => 'Nothing to show', 'description' => null, 'icon' => 'inbox'])
<div {{ $attributes->class(['flex flex-col items-center gap-2 px-4 py-10 text-center']) }}>
    <x-ui.icon :name="$icon" class="size-8 text-muted" />
    <p class="text-sm font-medium">{{ $title }}</p>
    @if ($description)<p class="max-w-sm text-sm text-muted">{{ $description }}</p>@endif
    @if (trim((string) $slot) !== '')<div class="mt-2">{{ $slot }}</div>@endif
</div>
