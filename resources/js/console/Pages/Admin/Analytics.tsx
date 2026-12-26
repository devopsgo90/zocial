import { useEffect, useMemo, useState } from 'react';
import Badge from '@/Components/UI/Badge';
import Card, { CardHeader, CardTitle } from '@/Components/UI/Card';
import TimeSeriesChart, { type ChartDatum, type ChartSeries } from '@/console/Components/TimeSeriesChart';
import AdminLayout from './Layout/AdminLayout';

type Point = { bucket: string; value: number | null };
type Block = { points: Point[]; total: number; previous_total: number; bucket_interval: string };
type EngagementPoint = { bucket: string; likes: number; comments: number; shares: number; value: number };

type Payload = {
    range: { label: string; from: string; to: string };
    generated_at: string;
    blocks: Record<string, Block>;
    engagement: { points: EngagementPoint[]; total: number; previous_total: number };
};

const PRESETS = ['24h', '7d', '30d', '90d'];

const CHARTS: Array<{ key: string; title: string; series: ChartSeries[] }> = [
    { key: 'registrations', title: 'Registrations', series: [{ key: 'value', label: 'Registrations', color: '#7c3aed', area: true }] },
    { key: 'posts', title: 'Daily posts', series: [{ key: 'value', label: 'Posts', color: '#4f46e5' }] },
    { key: 'engagement', title: 'Engagement (likes + comments + shares)', series: [
        { key: 'likes', label: 'Likes', color: '#db2777' },
        { key: 'comments', label: 'Comments', color: '#0ea5e9' },
        { key: 'shares', label: 'Shares', color: '#f59e0b' },
    ] },
    { key: 'likes', title: 'Daily likes', series: [{ key: 'value', label: 'Likes', color: '#db2777', area: true }] },
];

function formatBucket(bucket: string, interval: string): string {
    const date = new Date(bucket);

    if (Number.isNaN(date.getTime())) return bucket;

    return interval === '1 day'
        ? date.toLocaleDateString('en-GB', { day: '2-digit', month: 'short' })
        : date.toLocaleString('en-GB', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
}

function delta(current: number, previous: number): { label: string; tone: 'success' | 'danger' | 'neutral' } {
    if (previous <= 0) {
        return current > 0 ? { label: 'new', tone: 'success' } : { label: '—', tone: 'neutral' };
    }

    const pct = Math.round(((current - previous) / previous) * 100);

    if (pct > 0) return { label: `↑ ${pct}% vs previous`, tone: 'success' };
    if (pct < 0) return { label: `↓ ${Math.abs(pct)}% vs previous`, tone: 'danger' };

    return { label: '± 0% vs previous', tone: 'neutral' };
}

export default function AdminAnalytics({ poll = 60 }: { poll?: number }) {
    const [preset, setPreset] = useState('30d');
    const [customMode, setCustomMode] = useState(false);
    const [from, setFrom] = useState('');
    const [to, setTo] = useState('');
    const [data, setData] = useState<Payload | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        const controller = new AbortController();

        setLoading(true);
        setError(null);

        const params = new URLSearchParams({ range: customMode ? 'custom' : preset });

        if (customMode) {
            params.set('from', from);
            params.set('to', to);
        }

        fetch(`/api/analytics?${params.toString()}`, { credentials: 'same-origin', signal: controller.signal })
            .then(async (res) => {
                if (!res.ok) {
                    const body = (await res.json().catch(() => null)) as { message?: string } | null;

                    throw new Error(body?.message ?? `HTTP ${res.status}`);
                }

                return res.json() as Promise<Payload>;
            })
            .then((payload) => {
                setData(payload);
                setLoading(false);
            })
            .catch((err: Error) => {
                if (err.name !== 'AbortError') {
                    setError(err.message);
                    setLoading(false);
                }
            });

        return () => controller.abort();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [preset, customMode, from, to]);

    const chartData = useMemo(() => {
        if (!data) return {};

        const out: Record<string, ChartDatum[]> = {};

        for (const chart of CHARTS) {
            if (chart.key === 'engagement') {
                out[chart.key] = data.engagement.points.map((p) => ({
                    bucket: formatBucket(p.bucket, '1 day'),
                    likes: p.likes,
                    comments: p.comments,
                    shares: p.shares,
                }));
            } else {
                const block = data.blocks[chart.key];

                out[chart.key] = (block?.points ?? []).map((p) => ({
                    bucket: formatBucket(p.bucket, block?.bucket_interval ?? '1 day'),
                    value: p.value,
                }));
            }
        }

        return out;
    }, [data]);

    return (
        <AdminLayout>
            <div className="mx-auto max-w-6xl space-y-6">
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-xl font-bold text-ink">Analytics</h1>
                    <p className="text-sm text-ink-soft">
                        Aggregated activity with a previous-period comparison. Values come from the metrics pipeline.
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    {PRESETS.map((p) => (
                        <button
                            key={p}
                            type="button"
                            onClick={() => {
                                setPreset(p);
                                setCustomMode(false);
                            }}
                            className={`rounded-full px-3 py-1 text-xs font-semibold ${
                                !customMode && preset === p ? 'bg-accent text-white' : 'border border-line bg-card text-ink-soft hover:bg-surface'
                            }`}
                        >
                            {p}
                        </button>
                    ))}
                    {!customMode ? (
                        <button
                            type="button"
                            onClick={() => setCustomMode(true)}
                            className="rounded-full border border-line bg-card px-3 py-1 text-xs font-semibold text-ink-soft hover:bg-surface"
                        >
                            Custom…
                        </button>
                    ) : (
                        <div className="flex items-center gap-1.5">
                            <input type="date" value={from} onChange={(e) => setFrom(e.target.value)} className="rounded-input border border-line bg-card px-2 py-1 text-xs text-ink" />
                            <span className="text-xs text-ink-soft">→</span>
                            <input type="date" value={to} onChange={(e) => setTo(e.target.value)} className="rounded-input border border-line bg-card px-2 py-1 text-xs text-ink" />
                        </div>
                    )}
                </div>
            </div>

            {error && <div className="mb-4 rounded-card border border-red-200 bg-red-50 p-3 text-sm text-red-700">{error}</div>}

            {data && (
                <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                    {[
                        { label: 'Registrations', block: data.blocks.registrations },
                        { label: 'Posts', block: data.blocks.posts },
                        { label: 'Likes', block: data.blocks.likes },
                        { label: 'Engagement', block: { total: data.engagement.total, previous_total: data.engagement.previous_total } },
                    ].map((card) => (
                        <div key={card.label} className="rounded-card border border-line/70 bg-card p-4 shadow-card">
                            <p className="text-xs font-semibold uppercase text-ink-soft">{card.label}</p>
                            <p className="mt-1 text-2xl font-bold text-ink tabular-nums">
                                {loading && !data.blocks ? '…' : (card.block?.total ?? 0).toLocaleString('en-GB')}
                            </p>
                            <Badge tone={delta(card.block?.total ?? 0, card.block?.previous_total ?? 0).tone}>
                                {delta(card.block?.total ?? 0, card.block?.previous_total ?? 0).label}
                            </Badge>
                        </div>
                    ))}
                </div>
            )}

            <div className="grid gap-4 xl:grid-cols-2">
                {CHARTS.map((chart) => (
                    <Card key={chart.key} padded={false}>
                        <CardHeader className="px-5 pt-4">
                            <CardTitle>{chart.title}</CardTitle>
                            {data && chart.key !== 'engagement' && (
                                <span className="text-xs text-ink-soft">{data.blocks[chart.key]?.bucket_interval} buckets</span>
                            )}
                        </CardHeader>
                        <div className="px-5 pb-5">
                            {loading && !data ? (
                                <div className="h-56 animate-pulse rounded-lg bg-surface" />
                            ) : (
                                <TimeSeriesChart data={chartData[chart.key] ?? []} series={chart.series} ariaLabel={chart.title} />
                            )}
                        </div>
                    </Card>
                ))}
            </div>

            {data && (
                <p className="mt-3 text-xs text-ink-soft">
                    Window {new Date(data.range.from).toLocaleString('en-GB')} → {new Date(data.range.to).toLocaleString('en-GB')} · generated{' '}
                    {new Date(data.generated_at).toLocaleTimeString('en-GB')} · refresh cadence {poll}s
                </p>
            )}
            </div>
        </AdminLayout>
    );
}
