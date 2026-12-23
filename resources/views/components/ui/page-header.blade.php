@props(['title', 'subtitle' => null, 'breadcrumbs' => []])
<div class="mb-4 flex flex-wrap items-start justify-between gap-3">
    <div class="min-w-0">
        <x-ui.breadcrumbs :items="$breadcrumbs" />
        <h1 class="truncate text-lg font-semibold leading-tight">{{ $title }}</h1>
        @if ($subtitle)<p class="mt-0.5 text-sm text-muted">{{ $subtitle }}</p>@endif
    </div>
    @isset($actions)
        <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</div>
