@props(['title', 'subtitle' => null, 'breadcrumbs' => []])
<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div class="min-w-0">
        <x-ui.breadcrumbs :items="$breadcrumbs" />
        <div class="flex items-center gap-2"><h1 class="truncate text-2xl font-semibold leading-tight">{{ $title }}</h1>@isset($badge){{ $badge }}@endisset</div>
        @if ($subtitle)<p class="mt-0.5 text-sm text-muted">{{ $subtitle }}</p>@endif
    </div>
    @isset($actions)
        <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</div>
