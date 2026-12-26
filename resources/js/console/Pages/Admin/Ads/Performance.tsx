import { useState } from 'react';
import Badge from '@/Components/UI/Badge';
import Card, { CardHeader, CardTitle } from '@/Components/UI/Card';
import TimeSeriesChart, { type ChartDatum, type ChartSeries } from '@/console/Components/TimeSeriesChart';
import AdminLayout from '../Layout/AdminLayout';

type Ad = {
    id: number;
    title: string;
    description: string | null;
    placement: string;
    state: string;
    state_label: string;
    starts_at: string | null;
    ends_at: string | null;
    destination_url: string;
};

type Totals = {
    impressions: number;
    clicks: number;
    /** Percentage 0-100, null when nothing impressed yet. */
    ctr: number | null;
};

type Point = {
    bucket: string;
    impressions: number;
    clicks: number;
    ctr: number | null;
};

type Props = {
    ad: Ad;
    totals: Totals;
    series: Point[];
};

const STATE_TONES: Record<string, 'success' | 'warning' | 'danger' | 'neutral'> = {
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

const SERIES: ChartSeries[] = [
    { key: 'impressions', label: 'Impressions', color: '#4f46e5', area: true },
    { key: 'clicks', label: 'Clicks', color: '#db2777' },
];

function formatNumber(value: number): string {
    return value.toLocaleString('en-GB');
}

function formatCtr(value: number | null): string {
    return value === null ? '—' : `${value.toFixed(2)} %`;
}

function formatDate(bucket: string): string {
    const date = new Date(`${bucket}T00:00:00`);

    return Number.isNaN(date.getTime()) ? bucket : date.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

function chartData(series: Point[]): ChartDatum[] {
    return series.map((point) => ({
        bucket: formatDate(point.bucket),
        impressions: point.impressions,
        clicks: point.clicks,
    }));
}

export default function AdminAdPerformance({ ad, totals, series }: Props) {
    const [reverse, setReverse] = useState(true);

    const rows = reverse ? [...series].reverse() : series;

    return (
        <AdminLayout>
            <div className="mx-auto max-w-6xl space-y-6">
            <div className="mb-4 flex items-start justify-between gap-4">
                <div>
                    <a href="/ads" className="text-sm font-medium text-primary-deep hover:underline">
                        ← Back to advertisements
                    </a>
                    <h1 className="mt-1 text-xl font-bold text-ink">{ad.title}</h1>
                    <p className="mt-0.5 text-sm text-ink-soft">
                        {PLACEMENTS[ad.placement] ?? ad.placement} · {ad.destination_url}
                    </p>
                </div>
                <Badge tone={STATE_TONES[ad.state] ?? 'neutral'}>{ad.state_label}</Badge>
            </div>

            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div className="rounded-card border border-line/70 bg-card p-4 shadow-card">
                    <p className="text-xs font-semibold uppercase text-ink-soft">Impressions</p>
                    <p className="mt-1 text-2xl font-bold text-ink tabular-nums">{formatNumber(totals.impressions)}</p>
                </div>
                <div className="rounded-card border border-line/70 bg-card p-4 shadow-card">
                    <p className="text-xs font-semibold uppercase text-ink-soft">Clicks</p>
                    <p className="mt-1 text-2xl font-bold text-ink tabular-nums">{formatNumber(totals.clicks)}</p>
                </div>
                <div className="rounded-card border border-line/70 bg-card p-4 shadow-card">
                    <p className="text-xs font-semibold uppercase text-ink-soft">CTR</p>
                    <p className="mt-1 text-2xl font-bold text-ink tabular-nums">{formatCtr(totals.ctr)}</p>
                </div>
                <div className="rounded-card border border-line/70 bg-card p-4 shadow-card">
                    <p className="text-xs font-semibold uppercase text-ink-soft">Status</p>
                    <p className="mt-1 text-2xl font-bold text-ink">{ad.state_label}</p>
                </div>
            </div>

            <Card className="mb-4" padded={false}>
                <CardHeader className="px-5 pt-4">
                    <CardTitle>By date</CardTitle>
                    <span className="text-xs text-ink-soft">
                        Impressions (deduplicated per viewer per 30 min) — not unique users. Clicks counted on every click-through.
                    </span>
                </CardHeader>
                <div className="px-5 pb-5">
                    <TimeSeriesChart data={chartData(series)} series={SERIES} ariaLabel={`Impressions and clicks per day for ${ad.title}`} />
                </div>
            </Card>

            <Card padded={false}>
                <CardHeader className="flex items-center justify-between px-5 pt-4">
                    <CardTitle>Daily detail</CardTitle>
                    <button
                        type="button"
                        onClick={() => setReverse((value) => !value)}
                        className="rounded-input border border-line px-3 py-1 text-xs font-medium text-ink hover:bg-surface"
                    >
                        {reverse ? 'Oldest first' : 'Newest first'}
                    </button>
                </CardHeader>
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="border-t border-line/70 text-xs uppercase text-ink-soft">
                            <th className="px-5 py-2 font-semibold">Date</th>
                            <th className="px-5 py-2 text-right font-semibold">Impressions</th>
                            <th className="px-5 py-2 text-right font-semibold">Clicks</th>
                            <th className="px-5 py-2 text-right font-semibold">CTR</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((point) => (
                            <tr key={point.bucket} className="border-t border-line/50">
                                <td className="px-5 py-2 text-ink">{formatDate(point.bucket)}</td>
                                <td className="px-5 py-2 text-right tabular-nums">{formatNumber(point.impressions)}</td>
                                <td className="px-5 py-2 text-right tabular-nums">{formatNumber(point.clicks)}</td>
                                <td className="px-5 py-2 text-right tabular-nums">{formatCtr(point.ctr)}</td>
                            </tr>
                        ))}
                        {rows.length === 0 && (
                            <tr>
                                <td colSpan={4} className="px-5 py-6 text-center text-ink-soft">
                                    No impressions or clicks recorded for this advertisement yet.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </Card>
            </div>
        </AdminLayout>
    );
}
