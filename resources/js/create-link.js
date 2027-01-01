/*
 * "+ Create new …" in a dropdown (x-form.select): opens the create page instead of selecting a value.
 * Listens in the capture phase so the placeholder value never reaches wire:model.
 */
let edited = false;

document.addEventListener('focusin', (event) => {
    if (event.target instanceof HTMLSelectElement) event.target.dataset.previous = event.target.value;
});
document.addEventListener('livewire:navigated', () => (edited = false));

/** Go to the create page, asking first (in the app's own popup) if the form has edits. */
function leaveFor(url) {
    const dialog = document.getElementById('leave-dialog');
    if (!edited || !dialog) {
        window.location.assign(url);
        return;
    }
    dialog.returnValue = '';
    dialog.addEventListener('close', () => dialog.returnValue === 'leave' && window.location.assign(url), { once: true });
    dialog.showModal();
}

['input', 'change'].forEach((type) =>
    document.addEventListener(
        type,
        (event) => {
            const select = event.target;
            const url = select instanceof HTMLSelectElement ? select.selectedOptions[0]?.dataset.createUrl : null;
            if (!url) {
                edited = true;
                return;
            }
            event.stopImmediatePropagation();
            if (type !== 'change') return;
            select.value = select.dataset.previous ?? '';
            leaveFor(url);
        },
        true,
    ),
);
