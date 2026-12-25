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
    url: '/dashboard',
    csrfToken: 'csrf-123',
    title: 'Dashboard',
    errors: null,
    old: null,
};

describe('Admin console shell (TASK-207)', () => {
    beforeEach(() => {
        mockUsePage.mockReturnValue({ props: shellProps });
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
        // Six areas are not built yet — labelled "Soon", not navigable.
        expect(screen.getAllByText('Soon')).toHaveLength(6);
        expect(screen.getByRole('link', { name: /dashboard/i })).toHaveClass('bg-accent-soft');
        expect(screen.queryByRole('link', { name: /monitoring/i })).toBeNull();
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
});
