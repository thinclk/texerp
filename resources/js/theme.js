/*
 * Light/dark theme support.
 *
 * The preference ('light' | 'dark' | 'system') is stored in localStorage under 'tex-theme'.
 * An inline script in the layout <head> applies the class before first paint to avoid a flash;
 * this module exposes the same logic as an Alpine store for toggle controls.
 */
const STORAGE_KEY = 'tex-theme';
const media = window.matchMedia('(prefers-color-scheme: dark)');

function resolve(preference) {
    return preference === 'dark' || (preference === 'system' && media.matches);
}

function apply(preference) {
    document.documentElement.classList.toggle('dark', resolve(preference));
}

/** Save the choice on the user's account (signed-in pages only; fire-and-forget). */
function persist(preference) {
    const url = document.querySelector('meta[name="theme-url"]')?.content;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    if (!url) return;
    fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ theme: preference }),
        credentials: 'same-origin',
    }).catch(() => {});
}

document.addEventListener('alpine:init', () => {
    window.Alpine.store('theme', {
        preference: localStorage.getItem(STORAGE_KEY) || 'system',

        set(preference) {
            this.preference = preference;
            localStorage.setItem(STORAGE_KEY, preference);
            apply(preference);
            persist(preference);
        },

        get isDark() {
            return resolve(this.preference);
        },

        toggle() {
            this.set(this.isDark ? 'light' : 'dark');
        },
    });
});

media.addEventListener('change', () => {
    if ((localStorage.getItem(STORAGE_KEY) || 'system') === 'system') {
        apply('system');
    }
});

// Livewire (Account > Appearance) saved a new theme: apply it here without re-posting.
window.addEventListener('theme-applied', (event) => {
    const preference = event.detail?.theme ?? event.detail?.[0]?.theme;
    if (!preference) return;
    localStorage.setItem(STORAGE_KEY, preference);
    apply(preference);
    if (window.Alpine?.store('theme')) window.Alpine.store('theme').preference = preference;
});
