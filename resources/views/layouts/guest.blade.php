@props(['title' => null])
<x-layouts::base :title="$title">
    <main id="main" class="flex min-h-screen flex-col items-center justify-center px-4 py-10">
        <div class="mb-6 flex flex-col items-center gap-1">
            <x-ui.wordmark class="text-2xl" />
            <p class="text-sm text-muted">{{ app(App\Modules\Organisation\Services\CompanySettings::class)->name() }}</p>
        </div>
        <div class="w-full max-w-sm rounded-card border border-line bg-surface p-6 shadow-sm">
            {{ $slot }}
        </div>
    </main>
</x-layouts::base>
