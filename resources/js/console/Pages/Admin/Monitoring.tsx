import { useEffect, useState } from 'react';
import { CalendarRange, RefreshCw } from 'lucide-react';
import Card from '@/Components/UI/Card';
import TimeSeriesChart, { type ChartDatum, type ChartSeries } from '@/console/Components/TimeSeriesChart';
import AdminLayout from './Layout/AdminLayout';

type Poll = { online: number; activity: number; charts: number };

type RangePreset = '1h' | '6h' | '24h' | '7d' | '30d' | '90d';

type Point = { bucket: string; value: number | null };

type SeriesResponse = {
    range: string;
    from: string;
    to: string;
    metric: string;
    bucket_interval: string;
    source_resolution: string;
    points: Point[];
    totals: Record<string, number>;
    peak: { value: number; bucket: string } | null;
    lowest: { value: number; bucket: string } | null;
    online_peak: { value: number; bucket: string } | null;
    online_lowest: { value: number; bucket: string } | null;
    generated_at: string;
};

type Datum = ChartDatum;

type Totals = {
    registrations: number;
    posts: number;
    likes: number;
    comments: number;
    shares: number;
    onlinePeak: number | null;
    onlineLowest: number | null;
    bucketInterval: string;
};

const PRESETS: RangePreset[] = ['1h', '6h', '24h', '7d', '30d', '90d'];

const NUMBER = new Intl.NumberFormat('en-US');

const ONLINE_SERIES: ChartSeries[] = [{ key: 'online', label: 'Online', color: '#7c3aed', area: true }];
const REGISTRATION_SERIES: ChartSeries[] = [{ key: 'registrations', label: 'Registrations', color: '#7c3aed' }];
const POST_SERIES: ChartSeries[] = [{ key: 'posts', label: 'Posts', color: '#4f46e5' }];
const LIKE_SERIES: ChartSeries[] = [{ key: 'likes', label: 'Likes', color: '#db2777' }];
const COMMENT_SHARE_SERIES: ChartSeries[] = [
    { key: 'comments', label: 'Comments', color: '#0891b2' },
    { key: 'shares', label: 'Shares', color: '#d97706' },
];

const CHARTS: Array<{ key: string; title: string; subtitle: string; series: ChartSeries[] }> = [
    { key: 'online', title: 'Online users', subtitle: 'Distinct users whose heartbeat is inside the 120s window.', series: ONLINE_SERIES },
    { key: 'registrations', title: 'Registrations', subtitle: 'New accounts created per bucket.', series: REGISTRATION_SERIES },
    { key: 'posts', title: 'Posts', subtitle: 'Posts published per bucket.', series: POST_SERIES },
    { key: 'likes', title: 'Likes', subtitle: 'Like events per bucket. Removals are not counted.', series: LIKE_SERIES },
    { key: 'comments-shares', title: 'Comments & shares', subtitle: 'Comments and share events per bucket.', series: COMMENT_SHARE_SERIES },
];

function formatBucket(bucket: string, interval: string): string {
    const date = new Date(bucket);

    if (Number.isNaN(date.getTime())) {
        return bucket;
    }

    if (interval === '1 day' || interval === '7 days') {
        return date.toLocaleDateString('en-GB', { day: '2-digit', month: 'short' });
    }

    if (interval === '1 hour') {
        return date.toLocaleString('en-GB', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
    }

    return date.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });
}

function toData(points: Point[], key: string, interval: string): Datum[] {
    return points.map((point) => ({
        bucket: formatBucket(point.bucket, interval),
        [key]: point.value,
    }));
}

function mergeCommentsShares(comments: SeriesResponse, shares: SeriesResponse): Datum[] {
    const merged = new Map<string, Datum>();

    for (const point of comments.points) {
        merged.set(point.bucket, {
            bucket: formatBucket(point.bucket, comments.bucket_interval),
            comments: point.value,
        });
    }

    for (const point of shares.points) {
        const existing = merged.get(point.bucket);

        if (existing) {
            existing.shares = point.value;
        } else {
            merged.set(point.bucket, {
                bucket: formatBucket(point.bucket, shares.bucket_interval),
                shares: point.value,
            });
        }
    }

    return [...merged.values()].sort((left, right) => left.bucket.localeCompare(right.bucket));
}

function toLocalInput(date: Date): string {
    return new Date(date.getTime() - date.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
}

export default function AdminMonitoring({ poll }: { poll: Poll }) {
    const [preset, setPreset] = useState<RangePreset>('24h');
    const [customMode, setCustomMode] = useState(false);
    const [draftFrom, setDraftFrom] = useState('');
    const [draftTo, setDraftTo] = useState('');
    const [customRange, setCustomRange] = useState<{ from: string; to: string } | null>(null);
    const [formError, setFormError] = useState<string | null>(null);

    const [charts, setCharts] = useState<Record<string, Datum[]>>({});
    const [totals, setTotals] = useState<Totals | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);
    const [updatedAt, setUpdatedAt] = useState<number | null>(null);
    const [now, setNow] = useState(() => Date.now());

    useEffect(() => {
        const timer = window.setInterval(() => setNow(Date.now()), 30_000);
        return () => window.clearInterval(timer);
    }, []);

    const apiRange = customMode && customRange ? 'custom' : preset;
    const fromIso = customMode ? customRange?.from : undefined;
    const toIso = customMode ? customRange?.to : undefined;
    const requestKey = `${apiRange}|${fromIso ?? ''}|${toIso ?? ''}`;

    useEffect(() => {
        const controller = new AbortController();
        setLoading(true);

        const fetchMetric = async (metric: string): Promise<SeriesResponse> => {
            const params = new URLSearchParams({ range: apiRange, metric });

            if (apiRange === 'custom') {
                params.set('from', fromIso ?? '');
                params.set('to', toIso ?? '');
            }

            const response = await fetch(`/api/series?${params.toString()}`, {
                credentials: 'same-origin',
                signal: controller.signal,
            });

            if (!response.ok) {
                const body = (await response.json().catch(() => null)) as { message?: string } | null;
                throw new Error(body?.message ?? `HTTP ${response.status}`);
            }

            return (await response.json()).data;
        };

        (async () => {
            try {
                const [online, registrations, posts, likes, comments, shares] = await Promise.all([
                    fetchMetric('online'),
                    fetchMetric('registrations'),
                    fetchMetric('posts'),
                    fetchMetric('likes'),
                    fetchMetric('comments'),
                    fetchMetric('shares'),
                ]);

                setCharts({
                    online: toData(online.points, 'online', online.bucket_interval),
                    registrations: toData(registrations.points, 'registrations', registrations.bucket_interval),
                    posts: toData(posts.points, 'posts', posts.bucket_interval),
                    likes: toData(likes.points, 'likes', likes.bucket_interval),
                    'comments-shares': mergeCommentsShares(comments, shares),
                });

                setTotals({
                    registrations: registrations.totals.registrations ?? 0,
                    posts: posts.totals.posts ?? 0,
                    likes: likes.totals.likes ?? 0,
                    comments: comments.totals.comments ?? 0,
                    shares: shares.totals.shares ?? 0,
                    onlinePeak: online.online_peak?.value ?? null,
                    onlineLowest: online.online_lowest?.value ?? null,
                    bucketInterval: online.bucket_interval,
                });

                setError(null);
                setUpdatedAt(Date.now());
            } catch (err) {
                if (!controller.signal.aborted) {
                    setError(err instanceof Error ? err.message : 'Request failed');
                }
            } finally {
                if (!controller.signal.aborted) {
                    setLoading(false);
                }
            }
        })();

        return () => controller.abort();
    }, [requestKey, poll.charts]);

    const selectPreset = (next: RangePreset): void => {
        setCustomMode(false);
        setCustomRange(null);
        setFormError(null);
        setPreset(next);
    };

    const enterCustom = (): void => {
        if (!customMode) {
            const end = new Date();
            const start = new Date(end.getTime() - 24 * 60 * 60 * 1000);
            setDraftFrom(toLocalInput(start));
            setDraftTo(toLocalInput(end));
        }

        setCustomMode((value) => !value);
        setFormError(null);
    };

    const applyCustom = (): void => {
        const from = new Date(draftFrom);
        const to = new Date(draftTo);

        if (!draftFrom || !draftTo || Number.isNaN(from.getTime()) || Number.isNaN(to.getTime())) {
            setFormError('Choose a valid start and end.');
            return;
        }

        if (from >= to) {
            setFormError('Start must be before end.');
            return;
        }

        setCustomRange({ from: from.toISOString(), to: to.toISOString() });
        setCustomMode(true);
        setFormError(null);
    };

    const stale = updatedAt !== null && now - updatedAt > poll.charts * 3 * 1000;

    return (
        <AdminLayout>
            <div className="mx-auto max-w-6xl space-y-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold text-ink">Monitoring</h1>
                        <p className="mt-1 text-sm text-ink-soft">
                            Period totals for the selected range — the overview shows all-time totals. Missing buckets are gaps,
                            not zeros.
                        </p>
                    </div>
                    <span className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs ${stale ? 'bg-amber-50 text-amber-800' : 'bg-accent-soft text-primary-deep'}`}>
                        <span className={`h-1.5 w-1.5 rounded-full ${stale ? 'bg-amber-500' : 'bg-primary'}`} aria-hidden="true" />
                        {stale ? 'Stale' : 'Live'}
                        <span className="text-ink-soft">· updated {updatedAt ? new Date(updatedAt).toLocaleTimeString('en-GB') : '—'}</span>
                    </span>
                </div>

                <Card padded={false} className="flex flex-wrap items-center gap-2">
                    <span className="mr-1 inline-flex items-center gap-1.5 text-sm font-medium text-ink-soft">
                        <CalendarRange size={16} /> Range
                    </span>
                    {PRESETS.map((item) => (
                        <button
                            key={item}
                            type="button"
                            onClick={() => selectPreset(item)}
                            className={`rounded-lg px-3 py-1.5 text-sm font-medium transition-colors ${
                                !customMode && preset === item
                                    ? 'bg-primary text-white'
                                    : 'bg-surface text-ink hover:bg-line/40'
                            }`}
                        >
                            {item}
                        </button>
                    ))}
                    <button
                        type="button"
                        onClick={enterCustom}
                        aria-pressed={customMode}
                        className={`rounded-lg px-3 py-1.5 text-sm font-medium transition-colors ${
                            customMode ? 'bg-primary text-white' : 'bg-surface text-ink hover:bg-line/40'
                        }`}
                    >
                        Custom
                    </button>
                    <span className="ml-auto inline-flex items-center gap-1.5 text-xs text-ink-soft">
                        <RefreshCw size={14} /> every {poll.charts}s
                    </span>
                </Card>

                {customMode && (
                    <Card padded={false} className="flex flex-wrap items-end gap-3">
                        <label className="text-sm">
                            <span className="mb-1 block text-xs font-medium text-ink-soft">From</span>
                            <input
                                type="datetime-local"
                                value={draftFrom}
                                onChange={(event) => setDraftFrom(event.target.value)}
                                className="rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink"
                            />
                        </label>
                        <label className="text-sm">
                            <span className="mb-1 block text-xs font-medium text-ink-soft">To</span>
                            <input
                                type="datetime-local"
                                value={draftTo}
                                onChange={(event) => setDraftTo(event.target.value)}
                                className="rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink"
                            />
                        </label>
                        <button type="button" onClick={applyCustom} className="rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white">
                            Apply range
                        </button>
                        {formError && <span className="text-sm text-red-700">{formError}</span>}
                    </Card>
                )}

                {error && (
                    <Card padded={false} className="border-red-200 bg-red-50 text-sm text-red-800">
                        Could not load metrics: {error}. Showing the last successful data.
                    </Card>
                )}

                {totals && (
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <Stat label="Registrations in range" value={NUMBER.format(totals.registrations)} />
                        <Stat label="Posts in range" value={NUMBER.format(totals.posts)} />
                        <Stat label="Likes in range" value={NUMBER.format(totals.likes)} />
                        <Stat label="Comments in range" value={NUMBER.format(totals.comments)} />
                        <Stat label="Shares in range" value={NUMBER.format(totals.shares)} />
                        <Stat label="Online peak" value={totals.onlinePeak === null ? '—' : NUMBER.format(totals.onlinePeak)} />
                        <Stat label="Online low" value={totals.onlineLowest === null ? '—' : NUMBER.format(totals.onlineLowest)} />
                        <Stat label="Bucket" value={totals.bucketInterval} />
                    </div>
                )}

                {loading && Object.keys(charts).length === 0 && (
                    <Card>Loading charts…</Card>
                )}

                {CHARTS.map((chart) => (
                    <Card key={chart.key}>
                        <div className="mb-3">
                            <h2 className="text-base font-bold text-ink">{chart.title}</h2>
                            <p className="mt-1 text-sm text-ink-soft">{chart.subtitle}</p>
                        </div>
                        <TimeSeriesChart
                            data={charts[chart.key] ?? []}
                            series={chart.series}
                            responsive
                            ariaLabel={`${chart.title} chart`}
                        />
                    </Card>
                ))}

                <p className="text-xs text-ink-soft">
                    Sums cover the selected range. Online peak/low come from the same buckets; for archived 1h rows the value
                    is the hourly peak and the low is the hourly average. Likes count events at sample time — removals inside
                    a minute can be missed.
                </p>
            </div>
        </AdminLayout>
    );
}

function Stat({ label, value }: { label: string; value: string }) {
    return (
        <Card padded={false} className="p-4">
            <p className="text-xs font-medium uppercase tracking-wide text-ink-soft">{label}</p>
            <p className="mt-2 text-2xl font-bold tabular-nums text-ink">{value}</p>
        </Card>
    );
}