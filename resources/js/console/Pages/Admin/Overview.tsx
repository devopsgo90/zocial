import { useCallback, useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import {
    Activity,
    FileText,
    MessageCircle,
    Radio,
    ThumbsUp,
    Users,
} from 'lucide-react';
import Card from '@/Components/UI/Card';
import AdminLayout from './Layout/AdminLayout';
import type { SharedProps } from '@/Types';

type Poll = { online: number; activity: number; charts: number };

type Counts = Record<string, number>;

type Summary = {
    users: Counts;
    posts: Counts;
    comments: Counts;
    likes: Counts;
    shares: Counts;
};

type ActivityItem = {
    type: string;
    label: string;
    actor: string | null;
    target_type: string;
    target_id: number | null;
    excerpt: string | null;
    created_at: string;
};

type Live = {
    online: number;
    activity: ActivityItem[];
};

type PageProps = SharedProps & {
    title?: string;
    poll: Poll;
};

const NUMBER = new Intl.NumberFormat('en-US');

function usePolling(refresh: () => Promise<void>, intervalMs: number): void {
    const refreshRef = useRef(refresh);
    refreshRef.current = refresh;

    useEffect(() => {
        let active = true;

        const tick = async (): Promise<void> => {
            if (!active || document.hidden) {
                return;
            }

            try {
                await refreshRef.current();
            } catch {
                // Keep the last good data; the stale badge in the page
                // explains that the numbers are older than the cadence.
            }
        };

        void tick();
        const timer = window.setInterval(() => void tick(), intervalMs);
        const onVisibility = (): void => {
            if (!document.hidden) {
                void tick();
            }
        };

        document.addEventListener('visibilitychange', onVisibility);

        return () => {
            active = false;
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', onVisibility);
        };
    }, [intervalMs]);
}

function time(value: string | number): string {
    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? '—' : date.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
}

function relative(value: string): string {
    const then = new Date(value).getTime();
    if (Number.isNaN(then)) {
        return '';
    }

    const seconds = Math.round((Date.now() - then) / 1000);

    if (seconds < 45) {
        return 'just now';
    }

    const minutes = Math.round(seconds / 60);
    if (minutes < 60) {
        return `${minutes}m ago`;
    }

    return `${Math.round(minutes / 60)}h ago`;
}

function ActivityIcon({ type }: { type: string }) {
    const className = 'h-4 w-4 shrink-0 text-ink-soft';

    switch (type) {
        case 'registration':
            return <Users size={16} className={className} />;
        case 'post':
            return <FileText size={16} className={className} />;
        case 'comment':
            return <MessageCircle size={16} className={className} />;
        case 'like':
            return <ThumbsUp size={16} className={className} />;
        case 'share':
            return <Activity size={16} className={className} />;
        default:
            return <Radio size={16} className={className} />;
    }
}

export default function AdminOverview() {
    const { poll } = usePage<PageProps>().props;

    const [summary, setSummary] = useState<Summary | null>(null);
    const [live, setLive] = useState<Live | null>(null);
    const [summaryAt, setSummaryAt] = useState<number | null>(null);
    const [liveAt, setLiveAt] = useState<number | null>(null);
    const [error, setError] = useState<string | null>(null);

    const loadSummary = useCallback(async (): Promise<void> => {
        const response = await fetch('/api/summary', { credentials: 'same-origin' });

        if (!response.ok) {
            throw new Error(`summary HTTP ${response.status}`);
        }

        const payload = (await response.json()) as { data: Summary; generated_at: string };
        setSummary(payload.data);
        setSummaryAt(Date.now());
        setError(null);
    }, []);

    const loadLive = useCallback(async (): Promise<void> => {
        const response = await fetch('/api/live?limit=10', { credentials: 'same-origin' });

        if (!response.ok) {
            throw new Error(`live HTTP ${response.status}`);
        }

        const payload = (await response.json()) as { data: Live; generated_at: string };
        setLive(payload.data);
        setLiveAt(Date.now());
    }, []);

    usePolling(loadSummary, Math.max(5, poll.online) * 1000);
    usePolling(loadLive, Math.max(5, poll.activity) * 1000);

    const summaryStale = summaryAt !== null && Date.now() - summaryAt > Math.max(5, poll.online) * 3 * 1000;
    const liveStale = liveAt !== null && Date.now() - liveAt > Math.max(5, poll.activity) * 3 * 1000;

    return (
        <AdminLayout>
            <div className="mx-auto max-w-6xl space-y-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold text-ink">Live overview</h1>
                        <p className="mt-1 text-sm text-ink-soft">
                            All-time totals plus the current minute counts. Polling every {poll.online}s / {poll.activity}s;
                            pauses while this tab is hidden.
                        </p>
                    </div>
                    <div className="flex items-center gap-3 text-sm">
                        <span className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 ${summaryStale || liveStale ? 'bg-amber-50 text-amber-800' : 'bg-accent-soft text-primary-deep'}`}>
                            <span className={`h-1.5 w-1.5 rounded-full ${summaryStale || liveStale ? 'bg-amber-500' : 'bg-primary'}`} aria-hidden="true" />
                            {summaryStale || liveStale ? 'Stale' : 'Live'}
                        </span>
                        <span className="text-ink-soft">
                            Updated {summaryAt ? time(new Date(summaryAt).toISOString()) : '—'}
                        </span>
                    </div>
                </div>

                {error && (
                    <Card padded={false} className="border-red-200 bg-red-50 text-sm text-red-800">
                        Could not refresh metrics: {error}. Showing the last successful data.
                    </Card>
                )}

                <div className="grid gap-4 lg:grid-cols-3">
                    <Card>
                        <div className="flex items-center gap-2">
                            <Users size={18} className="text-primary" />
                            <h2 className="text-base font-bold text-ink">Users</h2>
                        </div>
                        <p className="mt-3 text-3xl font-bold text-ink">{NUMBER.format(summary?.users.total ?? 0)}</p>
                        <dl className="mt-3 space-y-1.5 text-sm">
                            <Row label="New today" value={summary?.users.new_today ?? 0} />
                            <Row label="New this week" value={summary?.users.new_week ?? 0} />
                            <Row label="New this month" value={summary?.users.new_month ?? 0} />
                            <Row label="Active 24h" value={summary?.users.active_24h ?? 0} />
                            <Row label="Online now" value={summary?.users.online ?? live?.online ?? 0} accent />
                        </dl>
                        <p className="mt-3 text-xs text-ink-soft">
                            Online is the presence ZSET (last heartbeat {120}s); active uses last_seen_at.
                        </p>
                    </Card>

                    <Card>
                        <div className="flex items-center gap-2">
                            <FileText size={18} className="text-primary" />
                            <h2 className="text-base font-bold text-ink">Posts</h2>
                        </div>
                        <p className="mt-3 text-3xl font-bold text-ink">{NUMBER.format(summary?.posts.total ?? 0)}</p>
                        <dl className="mt-3 space-y-1.5 text-sm">
                            <Row label="Created today" value={summary?.posts.today ?? 0} />
                            <Row label="Pending review" value={summary?.posts.pending ?? 0} />
                            <Row label="Rejected" value={summary?.posts.rejected ?? 0} />
                        </dl>
                        <p className="mt-3 text-xs text-ink-soft">Pending/rejected come from moderation_status once the moderation engine lands.</p>
                    </Card>

                    <Card>
                        <div className="flex items-center gap-2">
                            <MessageCircle size={18} className="text-primary" />
                            <h2 className="text-base font-bold text-ink">Engagement</h2>
                        </div>
                        <dl className="mt-3 space-y-1.5 text-sm">
                            <Row label="Comments total" value={summary?.comments.total ?? 0} />
                            <Row label="Comments today" value={summary?.comments.today ?? 0} />
                            <Row label="Likes total" value={summary?.likes.total ?? 0} />
                            <Row label="Shares total" value={summary?.shares.total ?? 0} />
                        </dl>
                        <p className="mt-3 text-xs text-ink-soft">
                            Like rows are deleted on unlike, so the total is current likes, not lifetime events.
                        </p>
                    </Card>
                </div>

                <Card>
                    <div className="flex items-center justify-between gap-3">
                        <div>
                            <h2 className="text-base font-bold text-ink">Live activity</h2>
                            <p className="mt-1 text-sm text-ink-soft">Latest registrations, posts, comments, likes and shares.</p>
                        </div>
                        <span className="inline-flex items-center gap-1.5 text-xs text-ink-soft">
                            <Radio size={14} />
                            {liveStale ? 'stale' : 'live'}
                        </span>
                    </div>
                    <ul className="mt-3 divide-y divide-line">
                        {live?.activity.length ? live.activity.map((item, index) => (
                            <li key={`${item.type}-${item.target_id ?? 'n'}-${item.created_at}-${index}`} className="flex items-start gap-3 py-2.5">
                                <ActivityIcon type={item.type} />
                                <div className="min-w-0 flex-1">
                                    <p className="text-sm text-ink">
                                        <span className="font-medium">{item.actor ?? 'unknown'}</span> {item.label}
                                        {item.excerpt ? <span className="text-ink-soft"> — “{item.excerpt}”</span> : null}
                                    </p>
                                </div>
                                <time dateTime={item.created_at} className="shrink-0 text-xs text-ink-soft" title={item.created_at}>
                                    {relative(item.created_at)}
                                </time>
                            </li>
                        )) : (
                            <li className="py-4 text-sm text-ink-soft">No recent activity.</li>
                        )}
                    </ul>
                </Card>
            </div>
        </AdminLayout>
    );
}

function Row({ label, value, accent = false }: { label: string; value: number; accent?: boolean }) {
    return (
        <div className="flex items-baseline justify-between gap-3">
            <dt className="text-ink-soft">{label}</dt>
            <dd className={`font-semibold tabular-nums ${accent ? 'text-primary-deep' : 'text-ink'}`}>{NUMBER.format(value)}</dd>
        </div>
    );
}