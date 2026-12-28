<div x-data="{ busy: 0 }" x-on:tex-loading.window="busy = $event.detail" x-show="busy > 0" x-cloak
     class="fixed inset-x-0 top-0 z-[70] h-0.5 overflow-hidden bg-brand/20" role="progressbar" aria-label="Loading">
    <div class="h-full w-1/3 animate-[tex-slide_1s_ease-in-out_infinite] bg-brand"></div>
</div>
