import { router, usePage } from '@inertiajs/react';
import { Image as ImageIcon, ShieldAlert } from 'lucide-react';
import Badge from '@/Components/UI/Badge';
import Card from '@/Components/UI/Card';
import { EmptyState } from '@/Components/UI/Icon';
import Select from '@/Components/UI/Select';
import Tabs from '@/Components/UI/Tabs';
import timeAgo from '@/Utils/timeAgo';
import AdminLayout from '../Layout/AdminLayout';

type Author = {
    id: number;
    name: string;
    username: string;
    avatar_url: string | null;
};

type Media = {
    id: number;
    type: string;
    url: string;
    thumb_url: string | null;
};

type Item = {
    id: number;
    kind: 'post' | 'comment' | 'event' | 'deleted';
    status: string;
    categories: string[];
    category_labels: string[];
    risk_score: number;
    decided_by_owner: boolean;
    decision_note: string | null;
    provider: string | null;
    content: string | null;
    created_at: string;
    author: Author | null;
    excerpt: string;
    has_media: boolean;
    media: Media[];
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
    tab: string;
    type: string | null;
    counts: Record<string, number>;
    items: Item[];
    pagination: Pagination;
};

const TABS = [
    { id: 'pending', label: 'Pending Review' },
    { id: 'flagged', label: 'Flagged' },
    { id: 'approved', label: 'Approved' },
    { id: 'rejected', label: 'Rejected' },
    { id: 'history', label: 'History' },
];

const KIND_LABELS: Record<string, string> = {
    post: 'Post',
    comment: 'Comment',
    event: 'Event',
    deleted: 'Deleted',
};

export default function ModerationIndex() {
    const { tab, type, counts, items, pagination } = usePage<Props>().props;

    const navigate = (next: string, nextType: string | null) => {
        router.get('/moderation', { tab: next, type: nextType ?? undefined }, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const changeType = (value: string) => navigate(tab, value === 'all' ? null : value);

    return (
        <AdminLayout>
            <div className="mx-auto max-w-6xl space-y-4">
                <header className="flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h1 className="flex items-center gap-2 text-xl font-extrabold text-ink">
                            <ShieldAlert size={22} className="text-primary" /> Moderation
                        </h1>
                        <p className="mt-1 text-sm text-ink-soft">
                            Flagged and pending content is invisible to everyone but its author until you decide.
                        </p>
                    </div>
                    <Badge tone="warning">Fail closed</Badge>
                </header>

                <Tabs
                    tabs={TABS.map((tab) => ({
                        ...tab,
                        count: tab.id === 'history' ? undefined : counts[tab.id],
                    }))}
                    active={tab}
                    onChange={(next) => navigate(next, type)}
                />

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-sm text-ink-soft">
                        {pagination.total > 0
                            ? `${pagination.from}–${pagination.to} of ${pagination.total}`
                            : 'No items'}
                        {type && <span className="ml-2">in {type === 'post' ? 'posts' : type === 'event' ? 'events' : 'comments'}</span>}
                    </p>
                    <Select
                        label="Content type"
                        value={type ?? 'all'}
                        options={[
                            { value: 'all', label: 'All types' },
                            { value: 'post', label: 'Posts' },
                            { value: 'comment', label: 'Comments' },
                            { value: 'event', label: 'Events' },
                        ]}
                        onChange={(event) => changeType(event.target.value)}
                        className="w-44"
                    />
                </div>

                {items.length === 0 ? (
                    <Card>
                        <EmptyState
                            icon={ShieldAlert}
                            title="Nothing here"
                            description={tab === 'pending'
                                ? 'New posts and comments are reviewed automatically. Media is held for a human when no classifier is available.'
                                : 'No items in this view.'}
                        />
                    </Card>
                ) : (
                    <div className="space-y-3">
                        {items.map((item) => (
                            <Card key={item.id} padded={false} className="overflow-hidden">
                                <div className="divide-y divide-line/70">
                                    <div className="flex flex-wrap items-start gap-3 px-4 py-3">
                                        <div className="min-w-0 flex-1">
                                            <div className="flex flex-wrap items-center gap-2 text-sm">
                                                <Badge tone="neutral">{KIND_LABELS[item.kind] ?? item.kind}</Badge>
                                                {item.decided_by_owner && <Badge tone="primary">Owner decision</Badge>}
                                                <span className="text-ink-soft">
                                                    {item.author?.name ?? 'Unknown author'}
                                                    {item.author?.username && ` @${item.author.username}`}
                                                </span>
                                                <span className="text-ink-soft">· {timeAgo(item.created_at)}</span>
                                                <span className="text-ink-soft">· #{item.id}</span>
                                            </div>
                                            <p className="mt-1 line-clamp-2 text-sm text-ink">{item.excerpt || '(empty content)'}</p>
                                            <div className="mt-2 flex flex-wrap items-center gap-2">
                                                {(item.category_labels?.length ? item.category_labels : item.categories).map((label) => (
                                                    <Badge key={label} tone="danger">{label}</Badge>
                                                ))}
                                                <span className="text-xs text-ink-soft">
                                                    risk {item.risk_score.toFixed(2)}
                                                    {item.provider ? ` · ${item.provider}` : ''}
                                                </span>
                                                {item.decision_note && (
                                                    <span className="text-xs text-ink-soft">· {item.decision_note}</span>
                                                )}
                                            </div>
                                        </div>

                                        <div className="flex shrink-0 flex-col items-end gap-2">
                                            {item.media.length > 0 && (
                                                <div className="flex gap-1.5">
                                                    {item.media.slice(0, 3).map((media) => (
                                                        <a
                                                            key={media.id}
                                                            href={`/moderation/${item.id}`}
                                                            className="relative h-14 w-14 overflow-hidden rounded-lg border border-line"
                                                            title="Open moderation item"
                                                        >
                                                            {media.type === 'video' ? (
                                                                <span className="flex h-full w-full items-center justify-center bg-surface text-ink-soft">
                                                                    <ImageIcon size={18} />
                                                                </span>
                                                            ) : (
                                                                <img
                                                                    src={media.url}
                                                                    alt=""
                                                                    className="h-full w-full object-cover"
                                                                    loading="lazy"
                                                                />
                                                            )}
                                                        </a>
                                                    ))}
                                                </div>
                                            )}
                                            <button
                                                type="button"
                                                onClick={() => router.visit(`/moderation/${item.id}`)}
                                                className="rounded-lg bg-accent-soft px-2.5 py-1.5 text-xs font-semibold text-primary-deep transition hover:bg-primary/10"
                                            >
                                                Review
                                            </button>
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