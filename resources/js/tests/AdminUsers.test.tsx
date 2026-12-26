import { fireEvent, render, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const routerPost = vi.fn();
const mockUsePage = vi.fn();

vi.mock('@inertiajs/react', () => ({
    usePage: () => mockUsePage(),
    router: { post: (...args: unknown[]) => routerPost(...args), get: vi.fn(), reload: vi.fn() },
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
}));

import AdminUsersIndex from '@/console/Pages/Admin/Users/Index';
import AdminUserShow from '@/console/Pages/Admin/Users/Show';

const page = (url: string) => ({
    props: {
        auth: { user: { id: 1, name: 'Portal Owner', username: 'owner', email: 'owner@example.com' }, is_owner: true },
        url,
        csrfToken: 'csrf-123',
        errors: {},
        flash: {},
    },
    url,
    version: null,
});

const pagination = {
    current_page: 1,
    last_page: 1,
    total: 1,
    from: 1,
    to: 1,
    first: '/users?page=1',
    prev: null,
    next: null,
    last: '/users?page=1',
};

const row = {
    id: 9,
    name: 'Alice Wonder',
    username: 'alice',
    email: 'alice@example.com',
    avatar_url: null,
    registered_at: '2026-01-02T00:00:00+00:00',
    last_seen_at: '2026-12-25T00:00:00+00:00',
    status: 'active' as const,
    posts_count: 4,
    comments_count: 7,
    friends_count: 2,
};

const detail = { ...row, bio: 'hi', location: null, website: null, is_active: true, email_verified_at: null, suspended_at: null, suspension_reason: null, deleted_at: null, moderation_cases: 1 };

beforeEach(() => {
    routerPost.mockReset();
});

describe('Admin users list (TASK-249)', () => {
    it('renders the required columns and no delete action', () => {
        mockUsePage.mockReturnValue(page('/users'));

        render(<AdminUsersIndex users={[row]} pagination={pagination} filters={{ q: '', status: 'all', sort: 'registered', direction: 'desc' }} counts={{ all: 1, active: 1, suspended: 0, deactivated: 0 }} />);

        const header = screen.getAllByRole('row')[0] as HTMLElement;

        for (const label of ['Registered', 'Last seen', 'Status', 'Posts', 'Comments', 'Friends']) {
            expect(within(header).getByText(new RegExp(label))).toBeInTheDocument();
        }

        expect(screen.getByText('active')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /^delete$/i })).not.toBeInTheDocument();
        expect(screen.queryByText('Delete')).not.toBeInTheDocument();
    });
});

describe('Admin user detail (TASK-250/251)', () => {
    it('shows profile facts, moderation statuses, and offers no delete', () => {
        mockUsePage.mockReturnValue(page('/users/9'));

        render(
            <AdminUserShow
                user={detail}
                posts={[{ id: 3, excerpt: 'bad blood', moderation_status: 'flagged', visibility: 'public', created_at: null, removed: false, moderation: null }]}
                comments={[]}
                actions={[]}
            />,
        );

        expect(screen.getByText('Alice Wonder')).toBeInTheDocument();
        expect(screen.getByText('flagged')).toBeInTheDocument();
        expect(screen.getByText(/no delete/i)).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /delete/i })).not.toBeInTheDocument();
    });

    it('requires a reason, then confirmation, then posts with confirm=1', () => {
        mockUsePage.mockReturnValue(page('/users/9'));
        const confirmSpy = vi.spyOn(window, 'confirm').mockReturnValue(false);

        render(
            <AdminUserShow
                user={detail}
                posts={[]}
                comments={[]}
                actions={[]}
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: /suspend account/i }));
        expect(screen.getByText(/reason of at least 3 characters/i)).toBeInTheDocument();
        expect(routerPost).not.toHaveBeenCalled();

        fireEvent.change(screen.getByLabelText(/suspension reason/i), { target: { value: 'spam' } });
        fireEvent.click(screen.getByRole('button', { name: /suspend account/i }));
        expect(confirmSpy).toHaveBeenCalled();
        expect(routerPost).not.toHaveBeenCalled();

        confirmSpy.mockReturnValue(true);
        fireEvent.click(screen.getByRole('button', { name: /suspend account/i }));
        expect(routerPost).toHaveBeenCalledWith('/users/9/suspend', { reason: 'spam', confirm: 1 }, expect.anything());

        confirmSpy.mockRestore();
    });
});
