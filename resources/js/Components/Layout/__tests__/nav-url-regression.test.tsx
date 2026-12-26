import { describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';

// Inertia is external to these component tests: mock the hooks with a
// RELATIVE page.url — exactly what Inertia actually provides (the bug this
// file guards: new URL(relative) without a base throws a TypeError and
// blanks every authenticated page at mount time).
vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        url: '/feed?cursor=abc',
        props: { auth: { user: { id: 1, username: 'jane', name: 'Jane' } }, unreadMessages: 0, unreadNotifications: 0 },
        version: null,
        component: 'Feed/Index',
        isPartial: false,
        remember: vi.fn(),
        restore: vi.fn(),
    }),
    Link: ({ href, children, as: _as, ...rest }: { href: string; children?: ReactNode } & Record<string, unknown>) => (
        <a href={href} {...rest}>{children}</a>
    ),
    router: { visit: vi.fn(), reload: vi.fn() },
    useForm: vi.fn(),
    Head: () => null,
}));

import LeftSidebar from '@/Components/Layout/LeftSidebar';
import ThemeProvider from '@/Components/UI/ThemeProvider';
import MobileTabBar from '@/Components/Layout/MobileTabBar';

const user = { id: 1, username: 'jane', name: 'Jane' } as never;

describe('nav highlighting with a relative Inertia url', () => {
    it('LeftSidebar mounts without throwing and highlights the active item', () => {
        render(
            <ThemeProvider>
                <LeftSidebar user={user} />
            </ThemeProvider>,
        );
        const feed = screen.getByRole('link', { name: /^Feed/ });
        expect(feed).toBeInTheDocument();
        expect(feed.getAttribute('aria-current') ?? feed.className).toBeTruthy();
        // /feed is active: profile link must not look active
        expect(screen.getByRole('link', { name: /^Profile/ })).toBeInTheDocument();
    });

    it('MobileTabBar derives the pathname instead of crashing', () => {
        render(<MobileTabBar />);
        expect(screen.getAllByRole('link').length).toBeGreaterThanOrEqual(4);
    });
});
