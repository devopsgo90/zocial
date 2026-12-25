import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const mockUsePage = vi.fn();

vi.mock('@inertiajs/react', () => ({
    usePage: () => mockUsePage(),
    Link: ({ href, children, className }: { href: string; children: React.ReactNode; className?: string }) => (
        <a href={href} className={className}>
            {children}
        </a>
    ),
}));

vi.mock('@/console/Components/TimeSeriesChart', () => ({
    default: ({ data }: { data: unknown[] }) => <div data-testid="chart" data-points={data.length} />,
}));

import AdminMonitoring from '@/console/Pages/Admin/Monitoring';

const pageProps = {
    auth: { user: { id: 1, name: 'Portal Owner', username: 'owner', email: 'owner@example.com' }, is_owner: true },
    url: '/monitoring',
    csrfToken: 'csrf-123',
    title: 'Monitoring',
    errors: {},
    old: {},
};

const point = (index: number, value: number | null) => ({
    bucket: new Date(Date.UTC(2026, 11, 25, 10, index, 0)).toISOString(),
    value,
});

function series(metric: string) {
    return {
        range: '24h',
        from: '2026-12-25T00:00:00+00:00',
        to: '2026-12-25T23:59:59+00:00',
        metric,
        bucket_interval: '15 minutes',
        source_resolution: '1m',
        points: [point(0, 1), point(1, 2), point(2, null)],
        totals: {
            registrations: metric === 'registrations' ? 3 : 0,
            posts: metric === 'posts' ? 4 : 0,
            likes: metric === 'likes' ? 5 : 0,
            comments: metric === 'comments' ? 6 : 0,
            shares: metric === 'shares' ? 7 : 0,
        },
        peak: null,
        lowest: null,
        online_peak: metric === 'online' ? { value: 9, bucket: point(0, 9).bucket } : null,
        online_lowest: metric === 'online' ? { value: 2, bucket: point(1, 2).bucket } : null,
        generated_at: new Date().toISOString(),
    };
}

const fetchMock = vi.fn();

beforeEach(() => {
    mockUsePage.mockReturnValue({ props: pageProps });
    fetchMock.mockImplementation(async (input) => {
        const url = String(input);
        const metric = new URL(url, 'http://localhost').searchParams.get('metric') ?? 'online';

        return {
            ok: true,
            status: 200,
            json: async () => ({ data: series(metric) }),
        };
    });

    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    vi.unstubAllGlobals();
    fetchMock.mockClear();
});

const urls = () => fetchMock.mock.calls.map(([input]) => String(input));

describe('AdminMonitoring page (TASK-218)', () => {
    it('loads all six series for the 24h preset', async () => {
        render(<AdminMonitoring poll={{ online: 10, activity: 15, charts: 60 }} />);

        await waitFor(() => {
            const ranges = urls().filter((url) => url.includes('range=24h'));
            expect(new Set(ranges.map((url) => new URL(url, 'http://localhost').searchParams.get('metric'))).size).toBe(6);
        });

        expect(await screen.findAllByTestId('chart')).toHaveLength(5);
    });

    it('refetches every metric when the range changes', async () => {
        const user = userEvent.setup();
        render(<AdminMonitoring poll={{ online: 10, activity: 15, charts: 60 }} />);

        await waitFor(() => expect(urls().some((url) => url.includes('range=24h'))).toBe(true));

        fetchMock.mockClear();
        await user.click(screen.getByRole('button', { name: '6h' }));

        await waitFor(() => {
            const ranges = urls().filter((url) => url.includes('range=6h'));
            expect(new Set(ranges.map((url) => new URL(url, 'http://localhost').searchParams.get('metric'))).size).toBe(6);
        });
    });

    it('sends custom from/to when Apply range is used', async () => {
        const user = userEvent.setup();
        render(<AdminMonitoring poll={{ online: 10, activity: 15, charts: 60 }} />);

        await waitFor(() => expect(urls().some((url) => url.includes('range=24h'))).toBe(true));

        await user.click(screen.getByRole('button', { name: 'Custom' }));
        fireEvent.change(screen.getByLabelText(/^From/), { target: { value: '2026-12-25T10:00' } });
        fireEvent.change(screen.getByLabelText(/^To/), { target: { value: '2026-12-25T12:00' } });
        await user.click(screen.getByRole('button', { name: 'Apply range' }));

        await waitFor(() => {
            const custom = urls().find((url) => url.includes('range=custom'));
            expect(custom).toBeDefined();
            const params = new URL(custom!, 'http://localhost').searchParams;
            expect(params.get('metric')).toBe('online');
            expect(params.get('from')).toBe(new Date('2026-12-25T10:00').toISOString());
            expect(params.get('to')).toBe(new Date('2026-12-25T12:00').toISOString());
        });
    });

    it('rejects an inverted custom range without calling the API', async () => {
        const user = userEvent.setup();
        render(<AdminMonitoring poll={{ online: 10, activity: 15, charts: 60 }} />);

        await waitFor(() => expect(urls().some((url) => url.includes('range=24h'))).toBe(true));

        await user.click(screen.getByRole('button', { name: 'Custom' }));
        fireEvent.change(screen.getByLabelText(/^From/), { target: { value: '2026-12-25T12:00' } });
        fireEvent.change(screen.getByLabelText(/^To/), { target: { value: '2026-12-25T10:00' } });
        await user.click(screen.getByRole('button', { name: 'Apply range' }));

        expect(await screen.findByText(/start must be before end/i)).toBeInTheDocument();
        expect(urls().some((url) => url.includes('range=custom'))).toBe(false);
    });
});