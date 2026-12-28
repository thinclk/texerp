<div x-data x-on:toast.window="$store.toasts.push($event.detail)" class="pointer-events-none fixed bottom-4 right-4 z-[60] flex w-80 max-w-[calc(100vw-2rem)] flex-col gap-2" aria-live="polite" aria-atomic="false">
    <template x-for="t in $store.toasts.items" :key="t.id">
        <div class="pointer-events-auto flex items-start gap-2 rounded border bg-surface px-3 py-2 text-sm shadow-lg"
             :class="{ 'border-success': t.type === 'success', 'border-danger': t.type === 'error', 'border-warning': t.type === 'warning', 'border-line': t.type === 'info' }"
             x-transition.opacity role="status">
            <span class="flex-1 whitespace-pre-line" x-text="t.message"></span>
            <button type="button" class="text-muted hover:text-ink" x-on:click="$store.toasts.remove(t.id)" aria-label="Dismiss"><x-ui.icon name="x" class="size-4" /></button>
        </div>
    </template>
</div>
