<x-layouts::app>
    <main class="mx-auto flex min-h-screen max-w-xl flex-col justify-center px-4 py-10">
        <div class="mb-3 flex justify-end">
            <button type="button"
                    x-data
                    x-on:click="$store.theme.toggle()"
                    class="rounded-md border border-line bg-surface px-2.5 py-1 text-xs text-muted hover:text-ink focus:outline-2 focus:outline-brand"
                    aria-label="Toggle light/dark theme">
                <span x-text="$store.theme.isDark ? 'Light mode' : 'Dark mode'">Dark mode</span>
            </button>
        </div>

        <section class="rounded-card border border-line bg-surface p-6 shadow-sm">
            <h1 class="text-3xl font-semibold tracking-tight text-brand">{{ $appName }}</h1>
            <p class="mt-1 text-base text-muted">{{ $companyName }}</p>

            <dl class="mt-6 divide-y divide-line border-y border-line text-sm">
                <div class="flex justify-between py-2">
                    <dt class="text-muted">Version</dt>
                    <dd class="font-mono">{{ $version }}</dd>
                </div>
                <div class="flex justify-between py-2">
                    <dt class="text-muted">Environment</dt>
                    <dd class="flex items-center gap-2">
                        <span class="inline-block size-2 rounded-full bg-success" aria-hidden="true"></span>
                        <span>{{ $environment }}</span>
                    </dd>
                </div>
                @foreach ($diagnostics ?? [] as $label => $value)
                    <div class="flex justify-between py-2">
                        <dt class="text-muted">{{ $label }}</dt>
                        <dd class="font-mono">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>

            <p class="mt-4 text-xs text-muted">Foundation phase 01.01 — no business screens yet.</p>
        </section>
    </main>
</x-layouts::app>
