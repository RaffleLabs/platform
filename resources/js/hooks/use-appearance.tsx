import { useState } from 'react';

export type Appearance = 'light' | 'dark' | 'system';

const prefersDark = () => window.matchMedia('(prefers-color-scheme: dark)').matches;

const applyTheme = (appearance: Appearance) => {
    const isDark = appearance === 'dark' || (appearance === 'system' && prefersDark());

    document.documentElement.classList.toggle('dark', isDark);
};

const mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');

// Dark is the house style: anyone who hasn't picked an appearance gets dark, whatever their computer is set to.
const saved = (): Appearance => {
    const a = localStorage.getItem('appearance');
    return a === 'light' || a === 'dark' || a === 'system' ? a : 'dark';
};

const handleSystemThemeChange = () => applyTheme(saved());

export function initializeTheme() {
    applyTheme(saved());

    // Add the event listener for system theme changes...
    mediaQuery.addEventListener('change', handleSystemThemeChange);
}

export function useAppearance() {
    const [appearance, setAppearance] = useState<Appearance>(saved);

    const updateAppearance = (mode: Appearance) => {
        setAppearance(mode);
        localStorage.setItem('appearance', mode);
        applyTheme(mode);
    };

    return { appearance, updateAppearance };
}
