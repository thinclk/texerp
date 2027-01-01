{{-- Asked before "+ Create new …" in a dropdown leaves a form with edits (resources/js/create-link.js). --}}
<dialog id="leave-dialog" aria-labelledby="leave-dialog-title" class="m-auto w-[calc(100%-2rem)] max-w-md rounded-card border border-line bg-surface p-0 text-ink shadow-xl backdrop:bg-ink/40">
    <form method="dialog">
        <h2 id="leave-dialog-title" class="border-b border-line px-4 py-2.5 text-sm font-semibold">Leave this page?</h2>
        <p class="px-4 py-4 text-sm">You will go to the page to create a new record. Unsaved details on this page will be lost.</p>
        <footer class="flex justify-end gap-2 border-t border-line px-4 py-3">
            <x-ui.button type="submit" value="stay">Stay here</x-ui.button>
            <x-ui.button type="submit" variant="primary" value="leave">Leave and create</x-ui.button>
        </footer>
    </form>
</dialog>
