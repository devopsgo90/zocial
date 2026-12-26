import { router } from '@inertiajs/react';
import Badge from '@/Components/UI/Badge';
import Card from '@/Components/UI/Card';
import AdminLayout from '../Layout/AdminLayout';

type Ad = {
    id: number;
    title: string;
    description: string | null;
    format: string;
    placement: string;
    state: string;
    state_label: string;
    is_active: boolean;
    starts_at: string | null;
    ends_at: string | null;
    destination_url: string;
    media_url: string;
    mime_type: string | null;
};

type Pagination = {
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    first: string;
    prev: string | null;
    next: string | null;
    last: string;
};

type Props = {
    ads: Ad[];
    pagination: Pagination;
    filters: { state: string; placement: string };
    counts: Record<string, number>;
};

const STATES = ['all', 'running', 'scheduled', 'expired', 'paused'];

const LABELS: Record<string, string> = {
    all: 'All',
    running: 'Running',
    scheduled: 'Scheduled',
    expired: 'Expired',
    paused: 'Paused',
};

const TONES: Record<string, 'success' | 'warning' | 'danger' | 'neutral'> = {
    running: 'success',
    scheduled: 'warning',
    expired: 'danger',
    paused: 'neutral',
};

const PLACEMENTS: Record<string, string> = {
    feed_banner: 'Feed banner',
    feed_video: 'Feed video',
    sidebar_banner: 'Sidebar banner',
    explore_banner: 'Explore banner',
};

const formatDate = (iso: string | null): string => (iso ? new Date(iso).toLocaleString() : '—');

export default function AdIndex({ ads, pagination, filters, counts }: Props) {
    const visitState = (state: string) =>
        router.get('/ads', { state, placement: filters.placement }, { preserveState: true, preserveScroll: true });

    const visitPlacement = (placement: string) =>
        router.get('/ads', { state: filters.state, placement }, { preserveState: true, preserveScroll: true });

    const toggle = (ad: Ad) =>
        router.post(`/ads/${ad.id}/status`, { is_active: ad.is_active ? '0' : '1' }, { preserveScroll: true });

    const remove = (ad: Ad) => {
        if (window.confirm(`Delete "${ad.title}"? This cannot be undone.`)) {
            router.post(`/ads/${ad.id}/delete`, { preserveScroll: true });
        }
    };

    return (
        <AdminLayout>
            <div className="mx-auto max-w-6xl p-4 sm:p-6">
                <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-bold text-ink">Advertisements</h1>
                        <p className="text-sm text-ink-soft">
                            Create, schedule and review ads. State is derived from the schedule; nothing is stored as a status.
                        </p>
                    </div>
                    <a href="/ads/create" className="rounded-input bg-accent px-4 py-2 text-sm font-semibold text-white">
                        New advertisement
                    </a>
                </div>

                <div className="mb-4 flex flex-wrap items-center gap-2">
                    {STATES.map((state) => (
                        <button
                            key={state}
                            type="button"
                            onClick={() => visitState(state)}
                            className={`rounded-full px-3 py-1 text-sm font-medium ${
                                filters.state === state ? 'bg-accent text-white' : 'bg-surface text-ink-soft'
                            }`}
                        >
                            {LABELS[state]} ({counts[state] ?? 0})
                        </button>
                    ))}
                    <select
                        value={filters.placement}
                        onChange={(event) => visitPlacement(event.target.value)}
                        className="ml-auto rounded-input border border-line bg-white px-3 py-1 text-sm text-ink"
                    >
                        <option value="all">All placements</option>
                        {Object.entries(PLACEMENTS).map(([value, label]) => (
                            <option key={value} value={value}>{label}</option>
                        ))}
                    </select>
                </div>

                <Card padded={false}>
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="bg-surface text-xs uppercase tracking-wide text-ink-soft">
                                <tr>
                                    <th className="px-4 py-3">Ad</th>
                                    <th className="px-4 py-3">Format / placement</th>
                                    <th className="px-4 py-3">State</th>
                                    <th className="px-4 py-3">Schedule</th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="px-4 py-3">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {ads.map((ad) => (
                                    <tr key={ad.id} className="border-t border-line/70 align-middle">
                                        <td className="px-4 py-3">
                                            <div className="flex items-center gap-3">
                                                {ad.mime_type?.startsWith('video/') ? (
                                                    <video src={ad.media_url} muted playsInline className="h-14 w-20 rounded border border-line object-cover" />
                                                ) : (
                                                    <img src={ad.media_url} alt="" className="h-14 w-20 rounded border border-line object-cover" />
                                                )}
                                                <div>
                                                    <a href={`/ads/${ad.id}/edit`} className="font-semibold text-ink hover:underline">
                                                        {ad.title}
                                                    </a>
                                                    <p className="text-xs text-ink-soft">{ad.destination_url}</p>
                                                </div>
                                            </div>
                                        </td>
                                        <td className="px-4 py-3">
                                            <div>{ad.format === 'video' ? 'Video' : 'Banner'}</div>
                                            <div className="text-xs text-ink-soft">{PLACEMENTS[ad.placement] ?? ad.placement}</div>
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge tone={TONES[ad.state] ?? 'neutral'}>{ad.state_label}</Badge>
                                        </td>
                                        <td className="px-4 py-3 text-xs text-ink-soft">
                                            <div>{formatDate(ad.starts_at)}</div>
                                            <div>{ad.ends_at ? `→ ${formatDate(ad.ends_at)}` : '→ no end'}</div>
                                        </td>
                                        <td className="px-4 py-3">
                                            {ad.is_active ? <Badge tone="success">Active</Badge> : <Badge tone="neutral">Paused</Badge>}
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <a href={`/ads/${ad.id}/edit`} className="text-sm font-medium text-primary-deep hover:underline">
                                                    Edit
                                                </a>
                                                {/* TASK-242: performance report (impressions, clicks, CTR). */}
                                                <a href={`/ads/${ad.id}/performance`} className="text-sm font-medium text-primary-deep hover:underline">
                                                    Performance
                                                </a>
                                                <button type="button" onClick={() => toggle(ad)} className="text-sm text-ink-soft hover:underline">
                                                    {ad.is_active ? 'Deactivate' : 'Activate'}
                                                </button>
                                                <button type="button" onClick={() => remove(ad)} className="text-sm font-medium text-red-600 hover:underline">
                                                    Delete
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                                {ads.length === 0 && (
                                    <tr>
                                        <td colSpan={6} className="px-4 py-8 text-center text-sm text-ink-soft">
                                            No advertisements in this view.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </Card>

                <div className="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm text-ink-soft">
                    <span>
                        Showing {pagination.from ?? 0}–{pagination.to ?? 0} of {pagination.total}
                    </span>
                    <div className="flex items-center gap-3">
                        {pagination.prev ? <a href={pagination.prev}>Previous</a> : <span />}
                        <span>
                            Page {pagination.current_page} of {pagination.last_page}
                        </span>
                        {pagination.next ? <a href={pagination.next}>Next</a> : <span />}
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}