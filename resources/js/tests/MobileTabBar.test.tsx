import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import MobileTabBar from '@/Components/Layout/MobileTabBar';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...props }: any) => <a href={href} {...props}>{children}</a>,
    usePage: () => ({ url: '/u/alexk', props: { unreadMessages: 0, unreadNotifications: 0 } }),
}));

describe('MobileTabBar', () => {
    it('points the create action at the create post page', () => {
        render(<MobileTabBar />);

        expect(screen.getByLabelText('Create post')).toHaveAttribute('href', '/posts/create');
    });
});