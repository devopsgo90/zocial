import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

const mockUsePage = vi.fn();

vi.mock('@inertiajs/react', () => ({
    usePage: () => mockUsePage(),
    Link: ({ href, children, className }: { href: string; children: React.ReactNode; className?: string }) => (
        <a href={href} className={className}>
            {children}
        </a>
    ),
}));

import AdminLayout from '@/console/Pages/Admin/Layout/AdminLayout';
import AdminLogin from '@/console/Pages/Admin/Login';

const shellProps = {
    auth: { user: { id: 1, name: 'Portal Owner', email: 'owner@example.com' }, is_owner: true },
    csrfToken: 'csrf-123',
    title: 'Dashboard',
    errors: null,
    old: null,
};

describe('Admin console shell (TASK-207)', () => {
    beforeEach(() => {
        // Mirror the real Inertia page shape: current location lives on the
        // page object (`url`), NOT inside shared props (server never shares it).
        mockUsePage.mockReturnValue({ url: '/dashboard', props: shellProps });
    });

    it('renders all seven console areas with Dashboard active', () => {
        render(
            <AdminLayout>
                <div>content</div>
            </AdminLayout>,
        );

        for (const label of ['Dashboard', 'Monitoring', 'Moderation', 'Advertisements', 'Users', 'Analytics', 'Settings']) {
            expect(screen.getAllByText(label).length).toBeGreaterThan(0);
        }
        // TASK-252/253: every console area is live now — nothing is "Soon".
        expect(screen.queryByText('Soon')).not.toBeInTheDocument();
        expect(screen.getByRole('link', { name: /moderation/i })).toHaveAttribute('href', '/moderation');
        expect(screen.getByRole('link', { name: /advertisements/i })).toHaveAttribute('href', '/ads');
        expect(screen.getByRole('link', { name: /users/i })).toHaveAttribute('href', '/users');
        expect(screen.getByRole('link', { name: /analytics/i })).toHaveAttribute('href', '/analytics');
        expect(screen.getByRole('link', { name: /system activity/i })).toHaveAttribute('href', '/system-activity');
        expect(screen.getByRole('link', { name: /dashboard/i })).toHaveClass('bg-accent-soft');
        expect(screen.getByRole('link', { name: /monitoring/i })).toHaveAttribute('href', '/monitoring');
    });

    it('links Settings to the settings hub and marks it active under /settings', () => {
        const { unmount } = render(
            <AdminLayout>
                <div />
            </AdminLayout>,
        );
        const settingsLink = screen.getByRole('link', { name: /settings/i });
        expect(settingsLink).toHaveAttribute('href', '/settings');
        expect(settingsLink).not.toHaveClass('bg-accent-soft');
        unmount();

        mockUsePage.mockReturnValue({ url: '/settings/password', props: { ...shellProps, title: 'Password' } });
        render(
            <AdminLayout>
                <div />
            </AdminLayout>,
        );
        expect(screen.getByRole('link', { name: /settings/i })).toHaveClass('bg-accent-soft');
    });

    it('renders flash banners', () => {
        mockUsePage.mockReturnValue({
            props: { ...shellProps, flash: { success: 'Password updated.', info: 'Heads up.' } },
        });
        render(
            <AdminLayout>
                <div />
            </AdminLayout>,
        );
        expect(screen.getAllByRole('status')).toHaveLength(2);
        expect(screen.getByText('Password updated.')).toBeInTheDocument();
        expect(screen.getByText('Heads up.')).toBeInTheDocument();
    });

    it('renders without crashing when url is absent from props (production shape regression, TASK-238)', () => {
        // The server never shares a `url` prop; real pages only have it on the
        // Inertia page object. AdminLayout reading props.url threw a TypeError
        // and blanked every console page in production.
        mockUsePage.mockReturnValue({ url: '/ads', props: shellProps });
        expect(() =>
            render(
                <AdminLayout>
                    <div>ads</div>
                </AdminLayout>,
            ),
        ).not.toThrow();
        expect(screen.getByRole('link', { name: /advertisements/i })).toHaveClass('bg-accent-soft');
    });

    it('toggles the mobile drawer', async () => {
        render(
            <AdminLayout>
                <div />
            </AdminLayout>,
        );

        const toggle = screen.getByRole('button', { name: 'Open navigation' });
        expect(document.querySelector('aside')).toHaveClass('-translate-x-full');
        await userEvent.setup().click(toggle);
        expect(document.querySelector('aside')).toHaveClass('translate-x-0');
    });

    it('renders a logout form posting to /logout with the CSRF token', () => {
        render(
            <AdminLayout>
                <div />
            </AdminLayout>,
        );

        const form = document.querySelector('form[action="/logout"]');
        expect(form).not.toBeNull();
        expect(form?.querySelector('input[name="_token"]')?.getAttribute('value')).toBe('csrf-123');
        expect(screen.getByRole('button', { name: /sign out/i })).toBeInTheDocument();
    });

    it('top-bar theme toggle flips html.dark and persists', async () => {
        const { unmount } = render(
            <AdminLayout>
                <div />
            </AdminLayout>,
        );

        const user = userEvent.setup();
        const btn = screen.getByRole('button', { name: /switch to dark mode/i });
        expect(document.documentElement).not.toHaveClass('dark');

        await user.click(btn);

        expect(document.documentElement).toHaveClass('dark');
        expect(localStorage.getItem('zocial.admin.theme')).toBe('dark');
        expect(screen.getByRole('button', { name: /switch to light mode/i })).toBeInTheDocument();

        await user.click(screen.getByRole('button', { name: /switch to light mode/i }));
        expect(document.documentElement).not.toHaveClass('dark');
        unmount();
        localStorage.clear();
    });

    it('sidebar collapse button hides labels, keeps links, persists choice', async () => {
        const { unmount } = render(
            <AdminLayout>
                <div />
            </AdminLayout>,
        );

        const user = userEvent.setup();
        // 'Dashboard' also appears as the page title in the top bar; target
        // the sidebar label specifically.
        expect(screen.getByRole('link', { name: 'Moderation' })).toBeInTheDocument();

        await user.click(screen.getAllByRole('button', { name: /collapse menu/i })[0]!);

        // labels gone from the rail; sidebar keeps icon-only links (the Link
        // mock drops aria attrs, so assert by text absence of unique labels)
        expect(screen.queryByText('Advertisements')).not.toBeInTheDocument();
        expect(screen.queryByText('System Activity')).not.toBeInTheDocument();
        // the page title in the top bar is independent of the rail state
        expect(screen.getByText('Dashboard')).toBeInTheDocument();
        expect(localStorage.getItem('zocial.admin.sidebar')).toBe('collapsed');

        await user.click(screen.getAllByRole('button', { name: /expand menu/i })[0]!);
        // expanded: rail labels return (Dashboard appears in rail + top bar)
        expect(screen.getAllByText('Dashboard').length).toBe(2);
        expect(screen.getByText('Advertisements')).toBeInTheDocument();
        expect(localStorage.getItem('zocial.admin.sidebar')).toBe('expanded');
        unmount();
        localStorage.clear();
    });

    it('shows the owner name in the top bar', () => {
        render(
            <AdminLayout>
                <div />
            </AdminLayout>,
        );
        expect(screen.getByText('Portal Owner')).toBeInTheDocument();
    });
});

describe('Admin login page (TASK-207)', () => {
    beforeEach(() => {
        mockUsePage.mockReturnValue({ props: shellProps });
    });

    it('renders a plain POST form with CSRF and restores old input', () => {
        mockUsePage.mockReturnValue({ props: { ...shellProps, old: { email: "owner@example.com" } } });
        render(<AdminLogin />);

        const form = document.querySelector('form[action="/login"]');
        expect(form).not.toBeNull();
        expect(form?.querySelector('input[name="_token"]')?.getAttribute('value')).toBe('csrf-123');
        expect(screen.getByLabelText(/email/i)).toHaveValue('owner@example.com');
        expect(screen.getByLabelText(/password/i)).toHaveValue('');
    });

    it('surfaces credential errors and field errors from props', () => {
        mockUsePage.mockReturnValue({
            props: {
                ...shellProps,
                errors: { email: 'This email is invalid.', credentials: 'Too many login attempts.' },
            },
        });
        render(<AdminLogin />);

        expect(screen.getByRole('alert')).toHaveTextContent('Too many login attempts.');
        expect(screen.getByText('This email is invalid.')).toBeInTheDocument();
    });

    it('shows the flashed success banner (e.g. after a 2FA reset)', () => {
        mockUsePage.mockReturnValue({
            props: { ...shellProps, flash: { success: 'Two-factor authentication has been reset. Sign in to set it up again.' } },
        });
        render(<AdminLogin />);

        expect(screen.getByRole('status')).toHaveTextContent('Two-factor authentication has been reset.');
    });
});
