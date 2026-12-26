import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { visit: vi.fn() },
    };
});

vi.mock('@/Components/Layout/AppLayout', () => ({
    default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));

vi.mock('@/Components/Feed/PostCard', () => ({
    default: ({ post }: { post: import('@/Types').Post }) => <div data-testid="post-card">{post.content}</div>,
}));

vi.mock('@/Components/Social/PersonActions', () => ({ default: () => null }));

vi.mock('@/Components/UI/Icon', () => ({
    EmptyState: ({ title, description }: { title: string; description?: string }) => (
        <div>
            <p>{title}</p>
            {description ? <p>{description}</p> : null}
        </div>
    ),
}));

import ProfileShow from '@/Pages/Profile/Show';
import type { Post, ProfileActivity, ProfileComment } from '@/Types';
import type { ProfileUser } from '@/Pages/Profile/Show';

const author = { id: 2, name: 'Other Person', username: 'other', email: 'other@example.com', avatar_url: null };

const profileUser: ProfileUser = {
    id: 1,
    name: 'Profile User',
    username: 'profile',
    bio: null,
    location: null,
    website: null,
    avatar_url: null,
    cover_url: null,
    joined_at: null,
    posts_count: 3,
    friends_count: 0,
    followers_count: 0,
    is_self: true,
    is_friend: false,
    is_following: false,
    friend_status: 'self',
    friendship_id: null,
    mutual_friends_count: 0,
    mutual_friends: [],
    blocked_either_way: false,
};

const post: Post = {
    id: 10,
    author,
    type: 'text',
    content: 'Post body one',
    visibility: 'public',
    likes_count: 0,
    comments_count: 0,
    shares_count: 0,
    liked_by_me: false,
    is_own: true,
    created_at: '2026-12-26T00:00:00Z',
    updated_at: '2026-12-26T00:00:00Z',
    edited_at: null,
    media: [],
};

const comment: ProfileComment = {
    id: 20,
    content: 'Comment body',
    author,
    parent_id: null,
    created_at: '2026-12-26T01:00:00Z',
    edited_at: null,
    likes_count: 0,
    liked_by_me: false,
    is_own: false,
    post: {
        id: 11,
        content: 'Parent post body',
        author,
        group: null,
        media: [],
        created_at: '2026-12-26T00:30:00Z',
        permalink: '/posts/11',
    },
};

const share: Post = {
    id: 30,
    author,
    type: 'text',
    content: 'Share body',
    visibility: 'public',
    likes_count: 0,
    comments_count: 0,
    shares_count: 0,
    liked_by_me: false,
    is_own: false,
    created_at: '2026-12-26T02:00:00Z',
    updated_at: '2026-12-26T02:00:00Z',
    edited_at: null,
    media: [],
};

const activity: ProfileActivity = {
    posts: { data: [post], next_cursor: null },
    comments: { data: [comment], next_cursor: null },
    shares: { data: [share], next_cursor: null },
};

describe('Profile/Show activity tabs', () => {
    it('shows posts, then the full comment with its parent post, then shares', async () => {
        const user = userEvent.setup();
        render(<ProfileShow profileUser={profileUser} activity={activity} />);

        expect(screen.getByText('Post body one')).toBeTruthy();

        await user.click(screen.getByRole('tab', { name: 'Comments' }));
        expect(screen.getByText('Comment body')).toBeTruthy();
        expect(screen.getByText('Parent post body')).toBeTruthy();

        await user.click(screen.getByRole('tab', { name: 'Shares' }));
        expect(screen.getByText('Share body')).toBeTruthy();

        await user.click(screen.getByRole('tab', { name: 'Posts' }));
        expect(screen.getByText('Post body one')).toBeTruthy();
        expect(screen.queryByText('Comment body')).toBeNull();
    });
});