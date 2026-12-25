import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';

let pageProps: Record<string, unknown> = {};

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        url: '/moderation?tab=flagged',
        props: {
            auth: { user: { id: 1, name: 'Portal Owner', email: 'o@e.com' }, is_owner: true },
            csrfToken: 'csrf-123',
            errors: null,
            old: null,
            flash: { success: null, error: null },
            name: 'Zocial',
            ...pageProps,
        },
    }),
    Link: ({ href, children, className }: any) => <a href={href} className={className}>{children}</a>,
    router: { visit: vi.fn(), reload: vi.fn() },
}));

import Show from '@/console/Pages/Admin/Moderation/Show';
import Index from '@/console/Pages/Admin/Moderation/Index';
import History from '@/console/Pages/Admin/Moderation/History';
import Settings from '@/console/Pages/Admin/Moderation/Settings';
import postProps from './fixtures/post.json';
import commentProps from './fixtures/comment.json';
import indexProps from './fixtures/index.json';
import historyProps from './fixtures/history.json';
import settingsProps from './fixtures/settings.json';

describe('Moderation pages mount with real server props', () => {
    beforeEach(() => {
        pageProps = {};
    });

    it('mounts the Index tab with a flagged post + comment', () => {
        pageProps = indexProps as any;
        const { container } = render(<Index />);
        expect(container.textContent).toContain('media pending review');
        expect(container.textContent).toContain('bodoh anjing');
    });

    it('mounts Show for a post payload', () => {
        pageProps = postProps as any;
        const { container } = render(<Show />);
        expect(container.textContent).toContain('media pending review');
        expect(screen.getAllByRole('button').length).toBeGreaterThan(2);
    });

    it('mounts Show for a comment payload', () => {
        pageProps = commentProps as any;
        const { container } = render(<Show />);
        expect(container.textContent).toContain('bodoh anjing');
    });

    it('mounts History', () => {
        pageProps = historyProps as any;
        const { container } = render(<History />);
        expect(container.textContent).toContain('Submitted');
    });

    it('mounts Settings', () => {
        pageProps = settingsProps as any;
        const { container } = render(<Settings />);
        expect(container.textContent).not.toBe('');
    });
});
