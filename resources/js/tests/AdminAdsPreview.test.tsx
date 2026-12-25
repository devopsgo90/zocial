import { describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        errors: {},
        processing: false,
        setData: vi.fn(),
        transform: vi.fn(),
        post: vi.fn(),
    }),
    usePage: () => ({
        url: '/ads/1/edit',
        props: {
            auth: { user: { id: 1, name: 'Portal Owner', email: 'owner@example.com' } },
            csrfToken: 'csrf-123',
            title: 'Edit',
            flash: null,
            errors: null,
        },
    }),
    Link: ({ href, children, className }: { href: string; children: React.ReactNode; className?: string }) => (
        <a href={href} className={className}>
            {children}
        </a>
    ),
}));

import AdPreview from '@/console/Pages/Admin/Ads/AdPreview';
import AdForm from '@/console/Pages/Admin/Ads/Form';
import type { AdValues } from '@/console/Pages/Admin/Ads/Form';

const editAd: AdValues = {
    id: 1,
    title: 'Old creative',
    description: null,
    format: 'banner',
    placement: 'explore_banner',
    destination_url: 'https://example.com/go',
    starts_at: new Date().toISOString(),
    ends_at: null,
    is_active: false,
    media_url: '/ads/1/media',
    mime_type: 'image/webp',
};

describe('Ad placement preview (TASK-239)', () => {
    it('frames a banner image with the sidebar aspect box', () => {
        render(<AdPreview format="banner" placement="sidebar_banner" src="/ads/1/media" title="Sidebar deal" />);

        const img = screen.getByRole('img', { name: 'Preview of Sidebar deal' });
        expect(img).toHaveAttribute('src', '/ads/1/media');
        expect(screen.getByText('Sidebar banner')).toBeInTheDocument();
        expect(img.parentElement?.className).toContain('aspect-[6/5]');
    });

    it('renders a video player for video media', () => {
        const { container } = render(<AdPreview format="video" placement="feed_video" src="/ads/2/media" title="Clip" />);

        const video = container.querySelector('video');
        expect(video).not.toBeNull();
        expect(video?.getAttribute('src')).toBe('/ads/2/media');
        expect(screen.getByText('Feed video')).toBeInTheDocument();
        expect(container.querySelector('img')).toBeNull();
    });

    it('shows an upload hint when there is no media yet', () => {
        render(<AdPreview format="banner" placement="feed_banner" src={null} title="" />);

        expect(screen.getByText(/Upload media/)).toBeInTheDocument();
        expect(screen.queryByRole('img')).toBeNull();
    });

    it('falls back to the sidebar frame for an unknown placement', () => {
        render(<AdPreview format="banner" placement="weird_place" src="/ads/3/media" title="X" />);

        expect(screen.getByText('Sidebar banner')).toBeInTheDocument();
    });

    it('edit form previews saved media through the owner media route in the ad placement frame', () => {
        render(<AdForm ad={editAd} mode="edit" />);

        const img = screen.getByRole('img', { name: 'Preview of Old creative' });
        expect(img).toHaveAttribute('src', '/ads/1/media');
        expect(screen.getAllByText('Explore banner').length).toBeGreaterThan(0);
        // The old unframed "Current media:" block is gone.
        expect(screen.queryByText('Current media:')).toBeNull();
    });

    it('create form without media yet shows the empty-frame hint', () => {
        render(<AdForm ad={null} mode="create" />);

        expect(screen.getByText(/Upload media/)).toBeInTheDocument();
        expect(screen.getAllByText('Sidebar banner').length).toBeGreaterThan(0);
    });
});
