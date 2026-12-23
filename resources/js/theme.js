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

document.addEventListener('alpine:init', () => {
    window.Alpine.store('theme', {
        preference: localStorage.getItem(STORAGE_KEY) || 'system',

        set(preference) {
            this.preference = preference;
            localStorage.setItem(STORAGE_KEY, preference);
            apply(preference);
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
