import { reactive } from 'vue';

const STORAGE_KEY = 'invoicing.theme';
const systemPrefersDark = window.matchMedia('(prefers-color-scheme: dark)');

/**
 * Le tre scelte possibili, nell'ordine in cui il pulsante le fa girare.
 * "system" segue l'impostazione del sistema operativo ed è il default.
 */
export const THEMES = {
    light: 'Tema chiaro',
    dark: 'Tema scuro',
    system: 'Tema di sistema',
};

export const theme = reactive({
    preference: localStorage.getItem(STORAGE_KEY) ?? 'system',
});

/**
 * Mette o toglie la classe .dark su <html>: tutte le classi "dark:" di Tailwind dipendono da lì.
 * Lo stesso calcolo è fatto anche in app.blade.php, prima che Vue parta.
 */
export function applyTheme() {
    const isDark = theme.preference === 'dark' || (theme.preference === 'system' && systemPrefersDark.matches);

    document.documentElement.classList.toggle('dark', isDark);
}

export function setTheme(preference) {
    theme.preference = preference;

    if (preference === 'system') {
        localStorage.removeItem(STORAGE_KEY);
    } else {
        localStorage.setItem(STORAGE_KEY, preference);
    }

    applyTheme();
}

/** Passa al tema successivo: chiaro → scuro → sistema → chiaro… */
export function cycleTheme() {
    const preferences = Object.keys(THEMES);

    setTheme(preferences[(preferences.indexOf(theme.preference) + 1) % preferences.length]);
}

/** Con "system", se l'utente cambia tema al sistema operativo l'app lo segue subito. */
systemPrefersDark.addEventListener('change', applyTheme);
