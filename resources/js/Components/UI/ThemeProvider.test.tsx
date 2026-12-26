import { describe, expect, it, beforeEach } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import ThemeProvider, { useTheme } from '@/Components/UI/ThemeProvider';
import ThemeToggle from '@/Components/UI/ThemeToggle';

function ThemeProbe() {
    const { theme } = useTheme();
    return <output>{theme}</output>;
}

describe('ThemeProvider', () => {
    beforeEach(() => {
        localStorage.clear();
        document.documentElement.classList.remove('dark');
        document.documentElement.style.colorScheme = '';
    });

    it('starts in light mode and toggles dark mode, persisting the choice', async () => {
        const user = userEvent.setup();
        render(
            <ThemeProvider>
                <ThemeProbe />
                <ThemeToggle />
            </ThemeProvider>,
        );

        expect(screen.getByRole('status')).toHaveTextContent('light');
        expect(document.documentElement).not.toHaveClass('dark');

        await user.click(screen.getByRole('button', { name: 'Switch to dark mode' }));

        expect(screen.getByRole('status')).toHaveTextContent('dark');
        expect(document.documentElement).toHaveClass('dark');
        expect(document.documentElement.style.colorScheme).toBe('dark');
        expect(localStorage.getItem('zocial.theme')).toBe('dark');
    });

    it('switches back to light when toggled again', async () => {
        localStorage.setItem('zocial.theme', 'dark');
        document.documentElement.classList.add('dark');

        const user = userEvent.setup();
        render(
            <ThemeProvider>
                <ThemeProbe />
                <ThemeToggle />
            </ThemeProvider>,
        );

        expect(screen.getByRole('status')).toHaveTextContent('dark');

        await user.click(screen.getByRole('button', { name: 'Switch to light mode' }));

        expect(screen.getByRole('status')).toHaveTextContent('light');
        expect(document.documentElement).not.toHaveClass('dark');
        expect(localStorage.getItem('zocial.theme')).toBe('light');
    });

    it('restores a stored theme on mount', () => {
        localStorage.setItem('zocial.theme', 'dark');

        render(
            <ThemeProvider>
                <ThemeProbe />
            </ThemeProvider>,
        );

        expect(screen.getByRole('status')).toHaveTextContent('dark');
        expect(document.documentElement).toHaveClass('dark');
    });
});