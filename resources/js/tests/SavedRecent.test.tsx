import userEvent from '@testing-library/user-event';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const mockUsePage = vi.fn();
const fetchMock = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        usePage: () => mockUsePage(),
        router: { get: vi.fn(), visit: vi.fn(), reload: vi.fn() },
        Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
            <a href={href} {...rest}>
                {children}
            </a>
        ),
        useForm: (initial: Record<string, unknown>) => {
            const [data, setData] = React.useState(initial);

            return {
                data,
                setData: (k: string, v: unknown) => setData((prev: Record<string, unknown>) => ({ ...prev, [k]: v })),
                patch: vi.fn(),
                post: vi.fn(),
                processing: false,
                errors: {},
            };
        },
    };
});

vi.mock('@/Components/Feed/MediaGallery', () => ({ default: () => null }));
vi.mock('@/Components/Layout/AppLayout', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/Components/UI/Icon', () => ({
    EmptyState: ({ title, description }: { title: string; description?: string }) => (
        <div>
            {title}
            {description ? <p>{description}</p> : null}
        </div>
    ),
}));
vi.mock('@/Components/Feed/ModerationBadge', () => ({ default: () => null }));
vi.mock('@/Components/UI/Dropdown', () => ({
    default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
    DropdownItem: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
    DropdownDivider: () => null,
}));
vi.mock('@/Components/UI/Modal', () => ({ default: () => null }));
vi.mock('@/Components/UI/Select', () => ({ default: () => null }));
vi.mock('@/Components/UI/Input', () => ({ Textarea: () => null }));
vi.mock('@/Components/UI/Button', () => ({ default: ({ children }: { children: React.ReactNode }) => <button>{children}</button> }));

import PostCard from '@/Components/Feed/PostCard';
import LeftSidebar from '@/Components/Layout/LeftSidebar';
import ThemeProvider from '@/Components/UI/ThemeProvider';
import RecentIndex from '@/Pages/Recent/Index';
import SavedIndex from '@/Pages/Saved/Index';
import type { Post } from '@/Types';

function makePost(overrides: Partial<Post> = {}): Post {
    return {
        id: 7,
        author: { id: 2, name: 'Authored Person', username: 'author1', email: 'a@example.com', avatar_url: null },
        type: 'text',
        content: 'a saved-capable post',
        visibility: 'public',
        likes_count: 1,
        comments_count: 0,
        shares_count: 0,
        liked_by_me: false,
        saved_by_me: false,
        is_own: false,
        created_at: '2026-12-26T05:00:00+00:00',
        updated_at: '2026-12-26T05:00:00+00:00',
        edited_at: null,
        media: [],
        ...overrides,
    };
}

beforeEach(() => {
    mockUsePage.mockReturnValue({ props: { auth: { user: null }, url: '/' } });
    vi.stubGlobal(
        'fetch',
        fetchMock.mockImplementation(async () => ({ ok: true, json: async () => ({ saved: true, savers_count: 1 }) })),
    );
    document.head.innerHTML = '<meta name="csrf-token" content="tok" />';
});

describe('PostCard save button (TASK-271)', () => {
    it('renders Save and flips optimistically to Saved on click', async () => {
        render(<PostCard post={makePost({ saved_by_me: false })} />);

        const btn = screen.getByRole('button', { name: /save post/i });
        expect(btn).toHaveAttribute('aria-pressed', 'false');

        fireEvent.click(btn);

        // optimistic: label flips immediately
        expect(screen.getByRole('button', { name: /remove from saved/i })).toBeInTheDocument();
        await waitFor(() => expect(fetchMock).toHaveBeenCalledWith('/posts/7/save', expect.anything()));
        expect(screen.getByRole('button', { name: /remove from saved/i })).toHaveAttribute('aria-pressed', 'true');
    });

    it('renders already-saved state and unsaves', async () => {
        fetchMock.mockImplementation(async () => ({ ok: true, json: async () => ({ saved: false, savers_count: 0 }) }));

        render(<PostCard post={makePost({ saved_by_me: true })} />);

        const btn = screen.getByRole('button', { name: /remove from saved/i });
        expect(btn).toHaveAttribute('aria-pressed', 'true');

        fireEvent.click(btn);
        await waitFor(() => expect(screen.getByRole('button', { name: /save post/i })).toBeInTheDocument());
    });

    it('rolls back on request failure', async () => {
        fetchMock.mockImplementation(async () => ({ ok: false, json: async () => ({}) }));

        render(<PostCard post={makePost({ saved_by_me: false })} />);
        fireEvent.click(screen.getByRole('button', { name: /save post/i }));

        await waitFor(() => expect(screen.getByRole('button', { name: /save post/i })).toBeInTheDocument());
    });
});

describe('Saved page (TASK-272)', () => {
    const posts = {
        data: [makePost({ id: 11 }), makePost({ id: 12, content: 'older save' })],
        next_cursor: null,
        per_page: 10,
        current_page: 1,
        last_page: 1,
        total: 2,
    };

    it('lists saved posts newest first with a count', () => {
        render(<SavedIndex posts={posts} />);

        expect(screen.getByText('Saved')).toBeInTheDocument();
        expect(screen.getByText('2 saved')).toBeInTheDocument();
        expect(screen.getByText('a saved-capable post')).toBeInTheDocument();
        expect(screen.getByText('older save')).toBeInTheDocument();
    });

    it('shows the private-bookmarks empty state', () => {
        render(<SavedIndex posts={{ ...posts, data: [], total: 0 }} />);

        expect(screen.getByText('Nothing saved yet')).toBeInTheDocument();
    });
});

describe('Recent page (TASK-273)', () => {
    it('renders viewed stamps under each card', () => {
        render(
            <RecentIndex
                posts={{
                    data: [
                        makePost({ id: 21, viewed_at: '2026-12-26T05:30:00+00:00' }),
                        makePost({ id: 22, content: 'second watched', viewed_at: '2026-12-25T05:30:00+00:00' }),
                    ],
                }}
            />,
        );

        expect(screen.getByText('Recently viewed')).toBeInTheDocument();
        expect(screen.getAllByText(/Viewed /).length).toBe(2);
    });

    it('empty state points at browsing', () => {
        render(<RecentIndex posts={{ data: [] }} />);
        expect(screen.getByText('No history yet')).toBeInTheDocument();
    });
});

describe('Sidebar shortcuts (TASK-274)', () => {
    it('links Saved + Recent live with active state (Events returned in S2)', () => {
        mockUsePage.mockReturnValue({
            props: { auth: { user: { id: 1, name: 'Me', username: 'me', email: 'm@e.com', avatar_url: null } } },
            url: '/saved',
        });

        render(
            <ThemeProvider>
                <LeftSidebar
                    user={{ id: 1, name: 'Me', username: 'me', email: 'm@e.com', avatar_url: null } as never}
                />
            </ThemeProvider>,
        );

        expect(screen.getByRole('link', { name: /saved/i })).toHaveAttribute('href', '/saved');
        expect(screen.getByRole('link', { name: /recent/i })).toHaveAttribute('href', '/recent');
        // S2: Events is a real page again.
        expect(screen.getByRole('link', { name: /events/i })).toHaveAttribute('href', '/events');
        expect(screen.getByRole('link', { name: /saved/i })).toHaveAttribute('aria-current', 'page');
    });

    it('carries the dark mode switch (moved from the profile header)', async () => {
        mockUsePage.mockReturnValue({
            props: { auth: { user: { id: 1, name: 'Me', username: 'me', email: 'm@e.com', avatar_url: null } } },
            url: '/',
        });
        const user = userEvent.setup();

        render(
            <ThemeProvider>
                <LeftSidebar
                    user={{ id: 1, name: 'Me', username: 'me', email: 'm@e.com', avatar_url: null } as never}
                />
            </ThemeProvider>,
        );

        const toggle = screen.getByRole('button', { name: /switch to (dark|light) mode/i });
        expect(toggle).toBeInTheDocument();
        const wasDark = document.documentElement.classList.contains('dark');

        await user.click(toggle);
        expect(document.documentElement.classList.contains('dark')).toBe(!wasDark);

        await user.click(screen.getByRole('button', { name: /switch to (dark|light) mode/i }));
        expect(document.documentElement.classList.contains('dark')).toBe(wasDark);
    });
});
