import { Link, router, usePage } from '@inertiajs/react';
import { Clock, ShieldAlert } from 'lucide-react';
import Card from '@/Components/UI/Card';
import { EmptyState } from '@/Components/UI/Icon';
import timeAgo from '@/Utils/timeAgo';
import AdminLayout from '../Layout/AdminLayout';

type EventRow = {
    id: number;
    event: string;
    created_at: string;
    payload: Record<string, unknown>;
    moderation_id: number;
    moderation_status: string | null;
    content_type: string | null;
    content_id: number | null;
    author: { name: string; username: string } | null;
    excerpt: string;
    categories: string[];
    risk_score: number;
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
    title?: string;
    events: EventRow[];
    pagination: Pagination;
};

const EVENT_LABEL: Record<string, string> = {
    submitted: 'Submitted',
    auto_safe: 'Auto-approved',
    auto_flagged: 'Auto-flagged',
    error: 'Error (flagged)',
    approved: 'Approved by owner',
    rejected: 'Rejected by owner',
    removed: 'Removed by owner',
    rescan_hit: 'Rescan hit',
};

export default function ModerationHistory() {
    const { events, pagination } = usePage<Props>().props;

    return (
        <AdminLayout>
            <div className="mx-auto max-w-6xl space-y-4">
                <header className="flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h1 className="flex items-center gap-2 text-xl font-extrabold text-ink">
                            <Clock size={22} className="text-primary" /> Moderation history
                        </h1>
                        <p className="mt-1 text-sm text-ink-soft">
                            Every submission and decision, newest first. This log is append-only.
                        </p>
                    </div>
                    <Link
                        href="/moderation"
                        className="text-sm font-semibold text-primary-deep hover:underline"
                    >
                        Back to queue
                    </Link>
                </header>

                {events.length === 0 ? (
                    <Card>
                        <EmptyState
                            icon={ShieldAlert}
                            title="No events yet"
                            description="Submissions and owner decisions will appear here."
                        />
                    </Card>
                ) : (
                    <div className="space-y-3">
                        {events.map((event) => (
                            <Card key={event.id} padded={false}>
                                <div className="flex flex-wrap items-start gap-3 px-4 py-3">
                                    <div className="min-w-0 flex-1">
                                        <div className="flex flex-wrap items-center gap-2 text-sm">
                                            <span className="font-semibold text-ink">
                                                {EVENT_LABEL[event.event] ?? event.event}
                                            </span>
                                            {event.moderation_status && (
                                                <span className="rounded-full bg-surface px-2 py-0.5 text-xs font-semibold text-ink-soft">
                                                    {event.moderation_status}
                                                </span>
                                            )}
                                            <span className="text-ink-soft">· {timeAgo(event.created_at)}</span>
                                            <span className="text-ink-soft">· event #{event.id}</span>
                                        </div>
                                        <p className="mt-1 text-sm text-ink">
                                            {event.author?.name ?? 'Unknown'}
                                            {event.author?.username && ` @${event.author.username}`}
                                            {event.excerpt && <span className="text-ink-soft"> — {event.excerpt}</span>}
                                        </p>
                                        <div className="mt-1 flex flex-wrap items-center gap-2 text-xs text-ink-soft">
                                            {event.categories.map((category) => (
                                                <span key={category} className="rounded bg-surface px-1.5 py-0.5">
                                                    {category}
                                                </span>
                                            ))}
                                            {event.risk_score > 0 && <span>risk {event.risk_score.toFixed(2)}</span>}
                                            {event.moderation_id && (
                                                <button
                                                    type="button"
                                                    onClick={() => router.visit(`/moderation/${event.moderation_id}`)}
                                                    className="font-semibold text-primary-deep hover:underline"
                                                >
                                                    Open item
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                </div>
                            </Card>
                        ))}
                    </div>
                )}

                <div className="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3 text-sm text-ink-soft">
                    <span>
                        Page {pagination.current_page} of {pagination.last_page}
                        {pagination.total > 0 && ` · ${pagination.total} total`}
                    </span>
                    <div className="flex gap-2">
                        <button
                            type="button"
                            disabled={!pagination.prev}
                            onClick={() => pagination.prev && router.visit(pagination.prev, { preserveScroll: true })}
                            className="rounded-lg border border-line px-3 py-1.5 font-medium text-ink disabled:opacity-40"
                        >
                            Previous
                        </button>
                        <button
                            type="button"
                            disabled={!pagination.next}
                            onClick={() => pagination.next && router.visit(pagination.next, { preserveScroll: true })}
                            className="rounded-lg border border-line px-3 py-1.5 font-medium text-ink disabled:opacity-40"
                        >
                            Next
                        </button>
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}