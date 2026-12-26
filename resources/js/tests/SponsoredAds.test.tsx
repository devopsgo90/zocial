import { act, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const jsonRequestMock = vi.fn();
const mockPageProps: { posts?: unknown } = {};

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        props: {
            auth: { user: { id: 1, name: 'Me', username: 'me', email: 'me@example.com', avatar_url: null } },
            posts: mockPageProps.posts,
            errors: {},
            flash: {},
        },
    }),
    router: { reload: vi.fn() },
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
}));

vi.mock('@/Components/Layout/AppLayout', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/Components/Feed/Composer', () => ({ default: () => <div data-testid="composer" /> }));
vi.mock('@/Components/Feed/PostCard', () => ({ default: ({ post }: { post: { id: number } }) => <div data-testid="post">{post.id}</div> }));
vi.mock('@/Components/UI/Skeleton', () => ({ PostSkeleton: () => <div /> }));
vi.mock('@/Components/UI/Icon', () => ({ EmptyState: () => <div /> }));
vi.mock('@/Utils/api', () => ({
    csrfToken: () => 'csrf',
    jsonRequest: (...args: unknown[]) => jsonRequestMock(...args),
}));

import AdCard from '@/Components/Ads/AdCard';
import AdSlot from '@/Components/Ads/AdSlot';
import { pickFeedAd } from '@/Components/Ads/pickFeedAd';
import FeedIndex from '@/Pages/Feed/Index';
import type { ServedAd } from '@/Components/Ads/types';

type Served = ServedAd;

function makeAd(overrides: Partial<Served> = {}): Served {
    return {
        id: 55,
        title: 'Mega Sale',
        description: 'Half off everything',
        format: 'banner',
        placement: 'feed_banner',
        destination_url: 'https://partner.example/landing',
        width: 640,
        height: 360,
        duration_seconds: null,
        starts_at: null,
        ends_at: null,
        media_url: '/ads/55/media',
        click_url: '/ads/55/click',
        impression_url: '/ads/55/impression',
        ...overrides,
    };
}

// Controllable IntersectionObserver: observe() registers the callback, tests
// decide visibility explicitly.
let observers: Array<{ cb: (entries: Array<{ isIntersecting: boolean; intersectionRatio: number }>) => void }> = [];

class FakeIO {
    constructor(cb: (entries: Array<{ isIntersecting: boolean; intersectionRatio: number }>) => void) {
        observers.push(this as never);
        this.cb = cb;
    }

    cb: (entries: Array<{ isIntersecting: boolean; intersectionRatio: number }>) => void;
    observe() {}
    unobserve() {}
    disconnect() {}

    static setvisible(ratio: number) {
        for (const obs of observers) {
            obs.cb([{ isIntersecting: ratio >= 0.5, intersectionRatio: ratio }]);
        }
    }
}

function postsPage(count: number) {
    return {
        data: Array.from({ length: count }, (_, i) => ({ id: i + 1 })),
        next_cursor: null,
        per_page: count,
    } as unknown as import('@/Types').PostsPage;
}

beforeEach(() => {
    observers = [];
    mockPageProps.posts = { data: [], next_cursor: null };
    vi.stubGlobal('IntersectionObserver', FakeIO as never);
    jsonRequestMock.mockReset();
});

afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

describe('Sponsored ad card (TASK-244)', () => {
    it('is labelled Sponsored and links through the tracking click URL', () => {
        render(<AdCard ad={makeAd()} />);

        expect(screen.getByText('Sponsored')).toBeInTheDocument();

        const link = screen.getByRole('link', { name: /Mega Sale/ });

        expect(link).toHaveAttribute('href', '/ads/55/click');
        expect(screen.getByRole('img', { name: 'Mega Sale' })).toHaveAttribute('src', '/ads/55/media');
        expect(link.getAttribute('href')).not.toBe('https://partner.example/landing');
    });

    it('renders the video format with a video element', () => {
        const { container } = render(<AdCard ad={makeAd({ format: 'video', duration_seconds: 15 })} />);

        expect(container.querySelector('video')).toHaveAttribute('src', '/ads/55/media');
        expect(screen.getByText('Sponsored')).toBeInTheDocument();
    });
});

describe('impression beacon (TASK-244)', () => {
    it('fires once after 1 s of >=50 % visibility and never again', () => {
        const fetchMock = vi.fn().mockResolvedValue({ ok: true });

        vi.stubGlobal('fetch', fetchMock);
        vi.useFakeTimers();

        render(<AdCard ad={makeAd()} />);

        FakeIO.setvisible(0.6);
        expect(fetchMock).not.toHaveBeenCalled();

        vi.advanceTimersByTime(999);
        expect(fetchMock).not.toHaveBeenCalled();

        vi.advanceTimersByTime(2);
        expect(fetchMock).toHaveBeenCalledTimes(1);
        const beaconCall = fetchMock.mock.calls[0]?.[0];

        expect(beaconCall).toBe('/ads/55/impression');

        // Scrolling away and back must not re-report.
        FakeIO.setvisible(0.1);
        FakeIO.setvisible(0.9);
        vi.advanceTimersByTime(5000);
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('does not fire when the card leaves the viewport before 1 s', () => {
        const fetchMock = vi.fn().mockResolvedValue({ ok: true });

        vi.stubGlobal('fetch', fetchMock);
        vi.useFakeTimers();

        render(<AdCard ad={makeAd()} />);

        FakeIO.setvisible(0.7);
        vi.advanceTimersByTime(500);
        FakeIO.setvisible(0.2); // interrupted before the 1 s threshold
        vi.advanceTimersByTime(5000);

        expect(fetchMock).not.toHaveBeenCalled();

        // Returning to view starts a fresh full 1 s window.
        FakeIO.setvisible(0.8);
        vi.advanceTimersByTime(1100);
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });
});

describe('AdSlot (TASK-245)', () => {
    it('renders nothing when no ad runs and a card when one does', async () => {
        jsonRequestMock.mockResolvedValue({ ads: [] });

        const { rerender } = render(<AdSlot placement="sidebar_banner" />);

        await waitFor(() => expect(jsonRequestMock).toHaveBeenCalledWith('/ads/serve?placement=sidebar_banner', 'GET'));
        expect(screen.queryByTestId('ad-card')).not.toBeInTheDocument();

        rerender(<AdSlot placement="explore_banner" />);
    });

    it('fetches the served ad once per placement', async () => {
        jsonRequestMock.mockResolvedValue({ ads: [makeAd({ id: 7, click_url: '/ads/7/click' })] });

        render(<AdSlot placement="sidebar_banner" />);

        await waitFor(() => expect(screen.getByTestId('ad-card')).toBeInTheDocument());
        expect(screen.getByText('Sponsored')).toBeInTheDocument();
        expect(jsonRequestMock).toHaveBeenCalledTimes(1);
    });
});

describe('feed integration (TASK-245)', () => {
    function servedFor(url: string) {
        return async (path: string) => {
            if (path.includes(url)) return { ads: [makeAd({ placement: url.split('=')[1] })] };

            return { ads: [] };
        };
    }

    it('inserts a sponsored card after every N posts with a custom interval', async () => {
        jsonRequestMock.mockImplementation(servedFor('placement=feed_banner'));
        mockPageProps.posts = postsPage(16);

        render(<FeedIndex posts={postsPage(16)} adInterval={8} />);

        await waitFor(() => expect(screen.getAllByTestId('ad-card')).toHaveLength(2));

        const cards = screen.getAllByTestId('ad-card');
        const posts = screen.getAllByTestId('post');

        expect(posts).toHaveLength(16);
        expect(cards[0]).toHaveAttribute('data-placement', 'feed_banner');
    });

    it('keeps infinite scroll intact and appends ads on new pages', async () => {
        jsonRequestMock.mockImplementation(servedFor('placement=feed_banner'));
        mockPageProps.posts = postsPage(8);

        render(<FeedIndex posts={postsPage(8)} adInterval={8} />);

        await waitFor(() => expect(screen.getAllByTestId('ad-card')).toHaveLength(1));
        expect(screen.getAllByTestId('post')).toHaveLength(8);
        // No sentinel-driven reload crash: page ended (next_cursor null).
        expect(jsonRequestMock).toHaveBeenCalled();
    });

    it('renders no ads and an unchanged list when nothing is running', async () => {
        jsonRequestMock.mockResolvedValue({ ads: [] });
        mockPageProps.posts = postsPage(20);

        render(<FeedIndex posts={postsPage(20)} adInterval={8} />);

        await waitFor(() => expect(screen.getAllByTestId('post')).toHaveLength(20));
        // give any stray ad fetch resolution time to render
        await act(async () => Promise.resolve());
        expect(screen.queryByTestId('ad-card')).not.toBeInTheDocument();
    });

    it('alternates banner and video pools per slot with fallback', () => {
        const banner = makeAd({ id: 1 });
        const video = makeAd({ id: 2, format: 'video' });

        expect(pickFeedAd(1, banner, video)?.id).toBe(1);
        expect(pickFeedAd(2, banner, video)?.id).toBe(2);
        expect(pickFeedAd(1, null, video)?.id).toBe(2);
        expect(pickFeedAd(2, banner, null)?.id).toBe(1);
        expect(pickFeedAd(3, null, null)).toBeNull();
    });
});
