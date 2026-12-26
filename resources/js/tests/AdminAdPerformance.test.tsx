import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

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

import AdminAdPerformance from '@/console/Pages/Admin/Ads/Performance';

mockUsePage.mockReturnValue({
    props: {
        auth: { user: { id: 1, name: 'Portal Owner', username: 'owner', email: 'owner@example.com' }, is_owner: true },
        url: '/ads/7/performance',
        csrfToken: 'csrf-123',
        title: 'Ad performance',
        errors: {},
        old: {},
    },
    url: '/ads/7/performance',
    version: null,
});

const ad = {
    id: 7,
    title: 'Launch promo',
    description: null,
    placement: 'feed_banner',
    state: 'running',
    state_label: 'Running',
    starts_at: '2026-12-23T00:00:00+00:00',
    ends_at: null,
    destination_url: 'https://partner.example/landing',
};

const props = {
    ad,
    totals: { impressions: 200, clicks: 10, ctr: 5 },
    series: [
        { bucket: '2026-12-24', impressions: 150, clicks: 5, ctr: 3.33 },
        { bucket: '2026-12-25', impressions: 50, clicks: 5, ctr: 10 },
    ],
};

describe('Admin ad performance report (TASK-242)', () => {
    it('labels the counters Impressions/Clicks/CTR/Status — never unique users', () => {
        render(<AdminAdPerformance {...props} />);

        expect(screen.getAllByText('Impressions').length).toBeGreaterThanOrEqual(1);
        expect(screen.getAllByText('Clicks').length).toBeGreaterThanOrEqual(1);
        expect(screen.getAllByText('CTR').length).toBeGreaterThanOrEqual(1);
        expect(screen.getByText('Status')).toBeInTheDocument();
        expect(screen.getByText('200')).toBeInTheDocument();
        expect(screen.getByText('10')).toBeInTheDocument();
        expect(screen.getByText('5.00 %')).toBeInTheDocument();
        expect(screen.getAllByText('Running').length).toBeGreaterThanOrEqual(1);

        const note = screen.getByText(/not unique users/);

        expect(note.textContent).toContain('Impressions');
        expect(note.textContent).not.toMatch(/unique visitors/i);
    });

    it('renders one chart point per date row', () => {
        render(<AdminAdPerformance {...props} />);

        expect(screen.getByTestId('chart')).toHaveAttribute('data-points', '2');
    });

    it('shows an empty state when nothing has been counted', () => {
        render(
            <AdminAdPerformance
                {...props}
                totals={{ impressions: 0, clicks: 0, ctr: null }}
                series={[]}
            />,
        );

        expect(screen.getByText('—')).toBeInTheDocument();
        expect(screen.getByText(/No impressions or clicks recorded/)).toBeInTheDocument();
    });
});
