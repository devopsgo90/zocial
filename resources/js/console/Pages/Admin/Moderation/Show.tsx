import { useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { ArrowLeft, Image as ImageIcon, ShieldAlert, User, Video } from 'lucide-react';
import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import Card from '@/Components/UI/Card';
import Modal from '@/Components/UI/Modal';
import timeAgo from '@/Utils/timeAgo';
import AdminLayout from '../Layout/AdminLayout';

type Media = { id: number; type: string; url: string; thumb_url: string | null };

type ModerationItem = {
    id: number;
    kind: 'post' | 'comment' | 'event' | 'deleted';
    status: string;
    categories: string[];
    category_labels: string[];
    risk_score: number;
    decided_by_owner: boolean;
    decision_note: string | null;
    provider: string | null;
    created_at: string;
    updated_at: string | null;
    author: { id: number; name: string; username: string; avatar_url: string | null } | null;
    excerpt: string;
    content: string | null;
    post_id: number | null;
    event_slug?: string | null;
    public_url?: string | null;
    media: Media[];
    has_media: boolean;
};

type HistoryEvent = {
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

type RecentPost = { id: number; excerpt: string; status: string; created_at: string };

type AuthorCard = {
    id: number;
    name: string;
    username: string;
    avatar_url: string | null;
    members_since: string | null;
    posts_total: number;
    posts_approved: number;
    recent_posts: RecentPost[];
};

type Props = {
    title?: string;
    moderation: ModerationItem;
    history: HistoryEvent[];
    author: AuthorCard | null;
};

const STATUS_TONE: Record<string, 'primary' | 'success' | 'warning' | 'danger' | 'neutral'> = {
    pending: 'warning',
    flagged: 'danger',
    approved: 'success',
    rejected: 'neutral',
    removed: 'danger',
};

const STATUS_LABEL: Record<string, string> = {
    pending: 'Awaiting review',
    flagged: 'Flagged',
    approved: 'Approved',
    rejected: 'Rejected',
    removed: 'Removed',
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

function ActionForm({
    itemId,
    action,
    title,
    confirmLabel,
    tone,
    csrf,
}: {
    itemId: number;
    action: string;
    title: string;
    confirmLabel: string;
    tone: 'primary' | 'outline' | 'danger';
    csrf: string;
}) {
    const [open, setOpen] = useState(false);
    const [note, setNote] = useState('');
    const formRef = useRef<HTMLFormElement>(null);

    return (
        <>
            <form
                ref={formRef}
                id={`action-${itemId}-${action}`}
                method="POST"
                action={action}
                className="hidden"
            >
                <input type="hidden" name="_token" value={csrf} />
                <input type="hidden" name="confirm" value="1" />
                <input type="hidden" name="note" value={note} />
            </form>

            <Button
                variant={tone === 'primary' ? 'primary' : tone === 'danger' ? 'outline' : 'outline'}
                onClick={() => setOpen(true)}
            >
                {title}
            </Button>

            <Modal show={open} onClose={() => setOpen(false)} title={title}>
                <div className="space-y-3">
                    <p className="text-sm text-ink-soft">
                        This is recorded in the moderation history and the owner audit log. The author is notified.
                        {action === 'remove' && ' This removes published content for everyone.'}
                    </p>
                    <label className="block text-sm font-semibold text-ink" htmlFor={`note-${itemId}-${action}`}>
                        Note (optional)
                    </label>
                    <textarea
                        id={`note-${itemId}-${action}`}
                        value={note}
                        onChange={(event) => setNote(event.target.value)}
                        rows={3}
                        maxLength={2000}
                        className="w-full rounded-lg border border-line bg-white p-3 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-accent/30"
                        placeholder="Reason for this decision"
                    />
                    <div className="flex justify-end gap-2 pt-1">
                        <Button variant="outline" onClick={() => setOpen(false)}>Cancel</Button>
                        <Button
                            variant={tone === 'danger' ? 'danger' : 'primary'}
                            onClick={() => formRef.current?.requestSubmit()}
                        >
                            {confirmLabel}
                        </Button>
                    </div>
                </div>
            </Modal>
        </>
    );
}

export default function ModerationShow() {
    const { moderation, history: events, author, csrfToken } = usePage<Props & { csrfToken: string }>().props;

    const canDecide = moderation.status !== 'removed';

    return (
        <AdminLayout>
            <div className="mx-auto max-w-6xl space-y-4">
                <button
                    type="button"
                    onClick={() => window.history.back()}
                    className="flex items-center gap-1.5 text-sm font-medium text-ink-soft hover:text-ink"
                >
                    <ArrowLeft size={16} /> Back to moderation
                </button>

                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-extrabold text-ink">Moderation #{moderation.id}</h1>
                        <div className="mt-2 flex flex-wrap items-center gap-2">
                            <Badge tone={STATUS_TONE[moderation.status] ?? 'neutral'}>
                                {STATUS_LABEL[moderation.status] ?? moderation.status}
                            </Badge>
                            <Badge tone="neutral">{moderation.kind}</Badge>
                            {moderation.decided_by_owner && <Badge tone="primary">Owner decision</Badge>}
                            <span className="text-sm text-ink-soft">risk {moderation.risk_score.toFixed(2)}</span>
                            <span className="text-sm text-ink-soft">· {timeAgo(moderation.created_at)}</span>
                        </div>
                    </div>
                    <div className="flex items-center gap-2">
                        <ShieldAlert size={20} className="text-primary" />
                        {moderation.has_media && <Badge tone="warning">Media</Badge>}
                    </div>
                </header>

                <div className="grid gap-4 lg:grid-cols-3">
                    <div className="space-y-4 lg:col-span-2">
                        <Card>
                            <div className="space-y-3">
                                <div className="flex flex-wrap items-center gap-2 text-sm">
                                    <User size={16} className="text-ink-soft" />
                                    <span className="font-semibold text-ink">{moderation.author?.name ?? 'Unknown'}</span>
                                    {moderation.author?.username && (
                                        <span className="text-ink-soft">@{moderation.author.username}</span>
                                    )}
                                    {/* TASK-250: link from the Moderation Center to user management. */}
                                    {moderation.author?.id && (
                                        <a href={`/users/${moderation.author.id}`} className="text-primary-deep hover:underline">
                                            review user profile
                                        </a>
                                    )}
                                    {moderation.public_url && (
                                        <a
                                            href={moderation.public_url}
                                            className="text-primary-deep hover:underline"
                                        >
                                            {moderation.kind === 'event' ? 'open event' : 'open post'}
                                        </a>
                                    )}
                                </div>

                                <div className="whitespace-pre-wrap text-[15px] leading-relaxed text-ink">
                                    {moderation.content || moderation.excerpt || '(empty content)'}
                                </div>

                                {moderation.category_labels.length > 0 && (
                                    <div className="flex flex-wrap gap-2">
                                        {moderation.category_labels.map((label) => (
                                            <Badge key={label} tone="danger">{label}</Badge>
                                        ))}
                                        <span className="text-xs text-ink-soft">
                                            provider: {moderation.provider ?? 'none'}
                                            {moderation.decision_note ? ` · ${moderation.decision_note}` : ''}
                                        </span>
                                    </div>
                                )}

                                {moderation.has_media && (
                                    <div className="space-y-2 border-t border-line pt-3">
                                        <p className="text-xs font-semibold uppercase tracking-wide text-ink-soft">Media</p>
                                        <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                            {moderation.media.map((media) => (
                                                <a
                                                    key={media.id}
                                                    href={media.url}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="relative overflow-hidden rounded-lg border border-line bg-surface"
                                                >
                                                    {media.type === 'video' ? (
                                                        <video
                                                            src={media.url}
                                                            controls
                                                            preload="metadata"
                                                            className="aspect-video w-full object-cover"
                                                        />
                                                    ) : (
                                                        <img
                                                            src={media.url}
                                                            alt=""
                                                            className="aspect-video w-full object-cover"
                                                            loading="lazy"
                                                        />
                                                    )}
                                                    <span className="absolute left-1 top-1 flex items-center gap-0.5 rounded bg-black/60 px-1.5 py-0.5 text-[10px] font-semibold text-white">
                                                        {media.type === 'video'
                                                            ? <Video size={10} />
                                                            : <ImageIcon size={10} />}
                                                        media #{media.id}
                                                    </span>
                                                </a>
                                            ))}
                                        </div>
                                    </div>
                                )}
                            </div>
                        </Card>

                        <Card padded={false}>
                            <div className="border-b border-line px-4 py-3">
                                <h2 className="text-base font-extrabold text-ink">Decision history</h2>
                            </div>
                            <div className="divide-y divide-line/70">
                                {history.length === 0 && (
                                    <div className="px-4 py-6 text-sm text-ink-soft">No events yet.</div>
                                )}
                                {events.map((event) => (
                                    <div key={event.id} className="px-4 py-3">
                                        <div className="flex flex-wrap items-center gap-2 text-sm">
                                            <span className="font-semibold text-ink">
                                                {EVENT_LABEL[event.event] ?? event.event}
                                            </span>
                                            <span className="text-ink-soft">· {timeAgo(event.created_at)}</span>
                                            {event.moderation_status && (
                                                <Badge tone="neutral">{event.moderation_status}</Badge>
                                            )}
                                        </div>
                                        <p className="mt-1 text-sm text-ink-soft">
                                            {typeof event.payload.reason === 'string' ? event.payload.reason : ''}
                                            {event.categories.length > 0 && ` · ${event.categories.join(', ')}`}
                                            {event.risk_score > 0 && ` · risk ${event.risk_score.toFixed(2)}`}
                                        </p>
                                    </div>
                                ))}
                            </div>
                        </Card>
                    </div>

                    <div className="space-y-4">
                        <Card>
                            <div className="mb-3">
                                <h2 className="text-base font-extrabold text-ink">
                                    {canDecide ? 'Decision' : 'Item removed'}
                                </h2>
                            </div>
                            {!canDecide ? (
                                <p className="text-sm text-ink-soft">
                                    This item has been removed. It is no longer visible to anyone.
                                </p>
                            ) : (
                                <div className="space-y-3">
                                    <p className="text-sm text-ink-soft">
                                        Approve publishes the item. Reject keeps it hidden. Remove unpublishes
                                        published content immediately. Decisions are audited and the author is
                                        notified.
                                    </p>
                                    <div className="flex flex-col gap-2">
                                        <ActionForm
                                            itemId={moderation.id}
                                            action={`/moderation/${moderation.id}/approve`}
                                            title="Approve"
                                            confirmLabel="Approve content"
                                            tone="primary"
                                            csrf={csrfToken}
                                        />
                                        <ActionForm
                                            itemId={moderation.id}
                                            action={`/moderation/${moderation.id}/reject`}
                                            title="Reject"
                                            confirmLabel="Reject content"
                                            tone="outline"
                                            csrf={csrfToken}
                                        />
                                        <ActionForm
                                            itemId={moderation.id}
                                            action={`/moderation/${moderation.id}/remove`}
                                            title="Remove published content"
                                            confirmLabel="Remove content"
                                            tone="danger"
                                            csrf={csrfToken}
                                        />
                                    </div>
                                    <p className="text-[11px] text-ink-soft">
                                        {canDecide ? 'Destructive actions require this confirmation dialog.' : ''}
                                    </p>
                                </div>
                            )}
                        </Card>

                        <Card padded={false}>
                            <div className="border-b border-line px-4 py-3">
                                <h2 className="text-base font-extrabold text-ink">Author review</h2>
                            </div>
                            {author ? (
                                <div className="space-y-3">
                                    <div className="flex items-center gap-3">
                                        {author.avatar_url ? (
                                            <img src={author.avatar_url} alt="" className="h-10 w-10 rounded-full object-cover" />
                                        ) : (
                                            <span className="flex h-10 w-10 items-center justify-center rounded-full bg-accent-soft text-primary-deep">
                                                <User size={18} />
                                            </span>
                                        )}
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-semibold text-ink">{author.name}</p>
                                            <p className="text-xs text-ink-soft">@{author.username}</p>
                                        </div>
                                    </div>
                                    <div className="grid grid-cols-2 gap-2 text-xs">
                                        <div className="rounded-lg bg-surface p-2">
                                            <p className="text-ink-soft">Posts</p>
                                            <p className="font-semibold text-ink">{author.posts_total}</p>
                                        </div>
                                        <div className="rounded-lg bg-surface p-2">
                                            <p className="text-ink-soft">Approved</p>
                                            <p className="font-semibold text-ink">{author.posts_approved}</p>
                                        </div>
                                    </div>
                                    <div className="space-y-2">
                                        <p className="text-xs font-semibold uppercase tracking-wide text-ink-soft">Recent posts</p>
                                        {author.recent_posts.length === 0 && (
                                            <p className="text-xs text-ink-soft">No posts.</p>
                                        )}
                                        {author.recent_posts.map((post) => (
                                            <div key={post.id} className="rounded-lg border border-line p-2">
                                                <div className="flex items-center justify-between gap-2">
                                                    <span className="min-w-0 truncate text-xs text-ink">{post.excerpt || '(empty)'}</span>
                                                    <Badge tone="neutral">{post.status}</Badge>
                                                </div>
                                                <p className="mt-1 text-[11px] text-ink-soft">{timeAgo(post.created_at)}</p>
                                            </div>
                                        ))}
                                    </div>
                                    <a
                                        href={`/u/${author.username}`}
                                        className="inline-flex items-center gap-1 text-xs font-semibold text-primary-deep hover:underline"
                                    >
                                        <User size={14} /> View public profile
                                    </a>
                                </div>
                            ) : (
                                <p className="text-sm text-ink-soft">Author unavailable.</p>
                            )}
                        </Card>
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}