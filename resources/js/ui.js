/*
 * Shared UI behaviour: toast notifications and the global loading indicator.
 * Livewire components raise toasts with $this->dispatch('toast', type: 'success', message: '…').
 */
import { Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';

let toastId = 0;

document.addEventListener('alpine:init', () => {
    Alpine.store('toasts', {
        items: [],

        push({ type = 'info', message = '', timeout = 5000 } = {}) {
            if (!message) return;
            const id = ++toastId;
            this.items.push({ id, type, message });
            if (timeout) setTimeout(() => this.remove(id), timeout);
        },

        remove(id) {
            this.items = this.items.filter((t) => t.id !== id);
        },
    });
});

// Show a thin progress bar while any Livewire request is in flight.
document.addEventListener('livewire:init', () => {
    let inflight = 0;
    const report = () => window.dispatchEvent(new CustomEvent('tex-loading', { detail: inflight }));

    window.Livewire.hook('commit', ({ succeed, fail }) => {
        inflight++;
        report();
        const done = () => { inflight = Math.max(0, inflight - 1); report(); };
        succeed(done);
        fail(done);
    });
});
