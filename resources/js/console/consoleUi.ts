/**
 * Console UI preferences (owner request 2026-12-26): dark mode toggle in the
 * top bar and a collapsible sidebar.
 *
 * Storage lives in localStorage on the ADMIN host (the portal is a separate
 * origin, so the public site's zocial.theme never crosses over). applyTheme
 * mirrors exactly what the blade pre-paint script does — keeping both in one
 * module's vocabulary prevents a hydration mismatch / theme flash.
 */

export type ConsoleTheme = 'light' | 'dark';

const THEME_KEY = 'zocial.admin.theme';
const SIDEBAR_KEY = 'zocial.admin.sidebar';

export function storedTheme(): ConsoleTheme {
    try {
        const v = localStorage.getItem(THEME_KEY);
        if (v === 'light' || v === 'dark') return v;
    } catch {
        /* private mode */
    }

    if (typeof window.matchMedia === 'function' && window.matchMedia('(prefers-color-scheme: dark)').matches) {
        return 'dark';
    }

    return 'light';
}

export function applyTheme(theme: ConsoleTheme): void {
    const root = document.documentElement;

    root.classList.toggle('dark', theme === 'dark');
    root.style.colorScheme = theme;
}

export function saveTheme(theme: ConsoleTheme): void {
    try {
        localStorage.setItem(THEME_KEY, theme);
    } catch {
        /* ignore */
    }
}

/** true = folded to the icon rail (desktop only). */
export function sidebarCollapsed(): boolean {
    try {
        return localStorage.getItem(SIDEBAR_KEY) === 'collapsed';
    } catch {
        return false;
    }
}

export function saveSidebar(collapsed: boolean): void {
    try {
        localStorage.setItem(SIDEBAR_KEY, collapsed ? 'collapsed' : 'expanded');
    } catch {
        /* ignore */
    }
}
