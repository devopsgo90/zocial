import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const mockUsePage = vi.fn();
const useFormPost = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        usePage: () => mockUsePage(),
        router: { get: vi.fn(), post: vi.fn(), reload: vi.fn() },
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        useForm: (initial: Record<string, string>) => {
            const [data, setLocal] = useState(initial);

            return {
                data,
                setData: (key: string, value: string) => setLocal((prev: Record<string, string>) => ({ ...prev, [key]: value })),
                post: (...args: unknown[]) => useFormPost(...args),
                processing: false,
                errors: {},
                recentlySuccessful: false,
            };
        },
    };
});

vi.mock('@/console/Components/TimeSeriesChart', () => ({
    default: ({ data }: { data: unknown[] }) => <div data-testid="chart" data-points={data.length} />,
}));

import AdminAnalytics from '@/console/Pages/Admin/Analytics';
import AdminSystemActivity from '@/console/Pages/Admin/SystemActivity';
import AdminSettingsGeneral from '@/console/Pages/Admin/Settings/General';

const shell = (url: string) => ({
    props: {
        auth: { user: { id: 1, name: 'Portal Owner', username: 'owner', email: 'owner@example.com' }, is_owner: true },
        url,
        csrfToken: 'csrf-1',
        errors: {},
        flash: {},
    },
    url,
    version: null,
});

const block = (offsetMin: number, value: number) => ({
    points: [
        { bucket: new Date(Date.UTC(2026, 11, 25, 10, offsetMin)).toISOString(), value },
        { bucket: new Date(Date.UTC(2026, 11, 25, 11, offsetMin)).toISOString(), value: value * 2 },
    ],
    total: value + value * 2,
    previous_total: value,
    bucket_interval: '15 minutes',
});

const analyticsPayload = {
    range: { label: '24h', from: '2026-12-24T12:00:00+00:00', to: '2026-12-25T12:00:00+00:00' },
    generated_at: '2026-12-25T12:00:05+00:00',
    blocks: {
        registrations: block(5, 3),
        posts: block(10, 7),
        likes: block(15, 11),
    },
    engagement: {
        points: [{ bucket: '2026-12-25T10:00:00+00:00', likes: 11, comments: 4, shares: 2, value: 17 }],
        total: 51,
        previous_total: 17,
    },
};

const healthPayload = {
    generated_at: '2026-12-25T12:00:00+00:00',
    checks: { database: true, redis: true },
    queue: { pending: 3, failed_last_24h: 1, failed_total: 4 },
    disk: { total_bytes: 50 * 1024 ** 3, free_bytes: 20 * 1024 ** 3, used_percent: 60.0 },
    presence: { online: 5, online_timeout_seconds: 90 },
};

beforeEach(() => {
    mockUsePage.mockReturnValue(shell('/analytics'));
    useFormPost.mockReset();
    vi.stubGlobal('fetch', vi.fn(async (input: string) => {
        if (String(input).startsWith('/api/analytics')) {
            return { ok: true, json: async () => analyticsPayload } as Response;
        }

        return { ok: true, json: async () => healthPayload } as Response;
    }));
});

afterEach(() => {
    vi.unstubAllGlobals();
});

describe('Analytics page (TASK-252)', () => {
    it('renders the four charts with data from /api/analytics', async () => {
        render(<AdminAnalytics poll={60} />);

        await waitFor(() => expect(screen.getAllByTestId('chart')).toHaveLength(4));
        expect(screen.getAllByTestId('chart')[0]).toHaveAttribute('data-points', '2');
        expect((await screen.findAllByText('Registrations')).length).toBeGreaterThanOrEqual(1);
        expect(screen.getByText('Engagement (likes + comments + shares)')).toBeInTheDocument();
    });

    it('shows totals and the previous-period comparison badge', async () => {
        render(<AdminAnalytics poll={60} />);

        // registrations total 9, previous 3 → +200%
        expect(await screen.findByText('9')).toBeInTheDocument();
        // every block grew 3x vs its previous window
        await waitFor(() => expect(screen.getAllByText('↑ 200% vs previous').length).toBe(4));
    });
});

describe('System Activity page (TASK-253)', () => {
    const pagination = { current_page: 1, last_page: 2, total: 42, from: 1, to: 2, prev: null, next: '/system-activity?page=2' };

    it('renders the audit table and polls the health panel', async () => {
        render(
            <AdminSystemActivity
                logs={[
                    { id: 1, action: 'users.suspended', owner: 'Portal Owner', target: 'User 9', metadata: { reason: 'abuse' }, ip: '203.0.113.4', created_at: '2026-12-25T10:00:00+00:00' },
                ]}
                pagination={pagination}
                filters={{ action: '', target: '', from: '', to: '' }}
                actions={['ads.created', 'users.suspended']}
                poll={30}
            />,
        );

        expect(screen.getByText('users.suspended')).toBeInTheDocument();
        expect(screen.getByText(/abuse/)).toBeInTheDocument();
        expect(screen.getByText('Showing 1–2 of 42')).toBeInTheDocument();
        expect(fetch).toHaveBeenCalledWith('/api/system-health', expect.anything());

        expect(await screen.findByText('60% used')).toBeInTheDocument();
        expect(screen.getByText(/20.0 GB free of 50.0 GB/)).toBeInTheDocument();
        expect(screen.getAllByText('ok').length).toBe(2);
    });
});

describe('Settings hub (TASK-254)', () => {
    const settings = {
        poll: { online: 10, activity: 15, charts: 60 },
        online_timeout: 90,
        ads: { banner_max_bytes: 5 * 1024 * 1024, video_max_bytes: 50 * 1024 * 1024, video_max_seconds: 60, total_quota_bytes: 5 * 1024 ** 3, impression_dedupe_seconds: 1800, feed_every_n_posts: 8 },
        ip_allowlist: ['198.51.100.7'],
        defaults: {},
    };

    const routes = { password: '/settings/password', twoFactor: '/2fa/enroll', recoveryCodes: '/2fa/recovery-codes', moderation: '/moderation/settings' };

    it('renders current values and links to password/2FA management', () => {
        render(<AdminSettingsGeneral settings={settings} routes={routes} />);

        expect(screen.getByLabelText(/online timeout/i)).toHaveValue('90');
        expect(screen.getByLabelText(/banner max/i)).toHaveValue('5.00');
        expect(screen.getByDisplayValue('198.51.100.7')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /change password/i })).toHaveAttribute('href', '/settings/password');
        expect(screen.getByRole('link', { name: /manage 2fa/i })).toHaveAttribute('href', '/2fa/enroll');
    });

    it('blocks submission on non-numeric values and posts when valid', () => {
        render(<AdminSettingsGeneral settings={settings} routes={routes} />);

        fireEvent.change(screen.getByLabelText(/online timeout/i), { target: { value: 'abc' } });
        fireEvent.click(screen.getByRole('button', { name: /save settings/i }));
        expect(screen.getByText(/must be a positive number/i)).toBeInTheDocument();
        expect(useFormPost).not.toHaveBeenCalled();

        fireEvent.change(screen.getByLabelText(/online timeout/i), { target: { value: '120' } });
        fireEvent.click(screen.getByRole('button', { name: /save settings/i }));
        expect(useFormPost).toHaveBeenCalledWith('/settings', expect.anything());
    });
});

