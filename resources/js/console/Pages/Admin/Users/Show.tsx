import { useState } from 'react';
import { router } from '@inertiajs/react';
import Badge from '@/Components/UI/Badge';
import Card, { CardHeader, CardTitle } from '@/Components/UI/Card';
import AdminLayout from '../Layout/AdminLayout';

type UserDetail = {
    id: number;
    name: string;
    username: string | null;
    email: string;
    avatar_url: string | null;
    registered_at: string | null;
    last_seen_at: string | null;
    status: 'active' | 'suspended' | 'deactivated';
    posts_count: number;
    comments_count: number;
    friends_count: number;
    bio: string | null;
    location: string | null;
    website: string | null;
    is_active: boolean;
    email_verified_at: string | null;
    suspended_at: string | null;
    suspension_reason: string | null;
    deleted_at: string | null;
    moderation_cases: number;
};

type PostRow = {
    id: number;
    excerpt: string;
    moderation_status: string;
    visibility: string;
    created_at: string | null;
    removed: boolean;
    moderation: { status: string; categories: string[] | null; risk_score: number } | null;
};

type CommentRow = {
    id: number;
    excerpt: string;
    post_id: number;
    moderation_status: string;
    created_at: string | null;
    removed: boolean;
};

type ActionRow = { label: string; created_at: string | null; detail: string | null };

type Props = {
    user: UserDetail;
    posts: PostRow[];
    comments: CommentRow[];
    actions: ActionRow[];
};

const MOD_TONES: Record<string, 'success' | 'warning' | 'danger' | 'neutral'> = {
    approved: 'success',
    pending: 'warning',
    flagged: 'danger',
    rejected: 'danger',
    removed: 'danger',
};

function formatDate(value: string | null): string {
    if (!value) return '—';

    return new Date(value).toLocaleString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}

export default function AdminUserShow({ user, posts, comments, actions }: Props) {
    const [reason, setReason] = useState('');
    const [error, setError] = useState<string | null>(null);

    function suspend() {
        if (reason.trim().length < 3) {
            setError('A reason of at least 3 characters is required.');

            return;
        }

        if (!window.confirm(`Suspend @${user.username}? They will be logged out and blocked from signing in.`)) {
            return;
        }

        router.post(`/users/${user.id}/suspend`, { reason: reason.trim(), confirm: 1 }, { preserveScroll: true });
    }

    function reactivate() {
        if (!window.confirm(`Lift the suspension of @${user.username}?`)) {
            return;
        }

        router.post(`/users/${user.id}/reactivate`, { confirm: 1 }, { preserveScroll: true });
    }

    return (
        <AdminLayout>
            <div className="mx-auto max-w-6xl space-y-6">
            <div className="mb-4">
                <a href="/users" className="text-sm font-medium text-primary-deep hover:underline">
                    ← Back to users
                </a>
                <h1 className="mt-1 text-xl font-bold text-ink">{user.name}</h1>
                <p className="text-sm text-ink-soft">
                    @{user.username} · {user.email}
                </p>
            </div>

            <div className="grid gap-4 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <div className="grid grid-cols-2 gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
                        <div>
                            <p className="text-xs uppercase text-ink-soft">Status</p>
                            <Badge tone={user.status === 'active' ? 'success' : user.status === 'suspended' ? 'danger' : 'neutral'}>{user.status}</Badge>
                        </div>
                        <div>
                            <p className="text-xs uppercase text-ink-soft">Registered</p>
                            <p className="text-ink">{formatDate(user.registered_at)}</p>
                        </div>
                        <div>
                            <p className="text-xs uppercase text-ink-soft">Last seen</p>
                            <p className="text-ink">{formatDate(user.last_seen_at)}</p>
                        </div>
                        <div>
                            <p className="text-xs uppercase text-ink-soft">Posts</p>
                            <p className="text-ink tabular-nums">{user.posts_count}</p>
                        </div>
                        <div>
                            <p className="text-xs uppercase text-ink-soft">Comments</p>
                            <p className="text-ink tabular-nums">{user.comments_count}</p>
                        </div>
                        <div>
                            <p className="text-xs uppercase text-ink-soft">Friends</p>
                            <p className="text-ink tabular-nums">{user.friends_count}</p>
                        </div>
                        <div>
                            <p className="text-xs uppercase text-ink-soft">Moderation cases</p>
                            <p className="text-ink tabular-nums">{user.moderation_cases}</p>
                        </div>
                        <div>
                            <p className="text-xs uppercase text-ink-soft">Email verified</p>
                            <p className="text-ink">{formatDate(user.email_verified_at)}</p>
                        </div>
                        <div>
                            <p className="text-xs uppercase text-ink-soft">Deactivated</p>
                            <p className="text-ink">{formatDate(user.deleted_at)}</p>
                        </div>
                    </div>

                    {(user.bio || user.location || user.website) && (
                        <div className="mt-4 space-y-1 border-t border-line/70 pt-3 text-sm text-ink-soft">
                            {user.bio && <p>{user.bio}</p>}
                            {user.location && <p>📍 {user.location}</p>}
                            {user.website && <p>🔗 {user.website}</p>}
                        </div>
                    )}

                    {user.status === 'suspended' && (
                        <div className="mt-4 rounded-card border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                            <p className="font-semibold">Suspended {formatDate(user.suspended_at)}</p>
                            <p>Reason: {user.suspension_reason}</p>
                        </div>
                    )}
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Owner actions</CardTitle>
                    </CardHeader>
                    {user.status === 'suspended' ? (
                        <div className="space-y-3">
                            <p className="text-sm text-ink-soft">Reactivating lifts the suspension immediately; the user is notified.</p>
                            <button type="button" onClick={reactivate} className="w-full rounded-input bg-accent px-4 py-2 text-sm font-semibold text-white">
                                Lift suspension
                            </button>
                        </div>
                    ) : (
                        <div className="space-y-3">
                            <label className="block text-xs font-semibold uppercase text-ink-soft" htmlFor="suspend-reason">
                                Suspension reason (required, shown to the user)
                            </label>
                            <textarea
                                id="suspend-reason"
                                value={reason}
                                onChange={(e) => {
                                    setReason(e.target.value);
                                    setError(null);
                                }}
                                rows={3}
                                maxLength={500}
                                placeholder="e.g. repeated harassment reports"
                                className="w-full rounded-input border border-line bg-card px-3 py-2 text-sm text-ink placeholder:text-ink-soft/70"
                            />
                            {error && <p className="text-xs font-semibold text-red-600">{error}</p>}
                            <button type="button" onClick={suspend} className="w-full rounded-input bg-red-600 px-4 py-2 text-sm font-semibold text-white">
                                Suspend account
                            </button>
                            <p className="text-xs text-ink-soft">
                                The user is logged out on their next request and cannot sign in again. Every action here is audited. No delete
                                exists.
                            </p>
                        </div>
                    )}
                </Card>
            </div>

            <Card padded={false} className="mt-4">
                <CardHeader className="px-5 pt-4">
                    <CardTitle>Recent posts</CardTitle>
                </CardHeader>
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="border-t border-line/70 text-xs uppercase text-ink-soft">
                            <th className="px-5 py-2 font-semibold">Post</th>
                            <th className="px-5 py-2 font-semibold">Moderation</th>
                            <th className="px-5 py-2 font-semibold">Visibility</th>
                            <th className="px-5 py-2 font-semibold">Created</th>
                        </tr>
                    </thead>
                    <tbody>
                        {posts.map((p) => (
                            <tr key={p.id} className="border-t border-line/50">
                                <td className="max-w-[420px] px-5 py-2">
                                    <a href={`/moderation?subject=post-${p.id}`} className="text-ink hover:underline">
                                        #{p.id} {p.excerpt}
                                    </a>
                                    {p.removed && <span className="ml-2 text-xs font-semibold text-red-600">removed</span>}
                                </td>
                                <td className="px-5 py-2">
                                    <Badge tone={MOD_TONES[p.moderation_status] ?? 'neutral'}>{p.moderation_status}</Badge>
                                    {p.moderation?.categories?.length ? (
                                        <span className="ml-2 text-xs text-ink-soft">{p.moderation.categories.join(', ')}</span>
                                    ) : null}
                                </td>
                                <td className="px-5 py-2 text-ink-soft">{p.visibility}</td>
                                <td className="px-5 py-2 text-ink-soft">{formatDate(p.created_at)}</td>
                            </tr>
                        ))}
                        {posts.length === 0 && (
                            <tr>
                                <td colSpan={4} className="px-5 py-6 text-center text-ink-soft">
                                    This user has not posted yet.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </Card>

            <div className="mt-4 grid gap-4 lg:grid-cols-2">
                <Card padded={false}>
                    <CardHeader className="px-5 pt-4">
                        <CardTitle>Recent comments</CardTitle>
                    </CardHeader>
                    <ul className="divide-y divide-line/70">
                        {comments.map((c) => (
                            <li key={c.id} className="px-5 py-2.5 text-sm">
                                <div className="flex items-center gap-2">
                                    <Badge tone={MOD_TONES[c.moderation_status] ?? 'neutral'}>{c.moderation_status}</Badge>
                                    <span className="text-xs text-ink-soft">on post #{c.post_id}</span>
                                    {c.removed && <span className="text-xs font-semibold text-red-600">removed</span>}
                                </div>
                                <p className="mt-1 text-ink">{c.excerpt}</p>
                            </li>
                        ))}
                        {comments.length === 0 && <li className="px-5 py-6 text-center text-sm text-ink-soft">No comments yet.</li>}
                    </ul>
                </Card>

                <Card padded={false}>
                    <CardHeader className="px-5 pt-4">
                        <CardTitle>Owner actions on this account</CardTitle>
                    </CardHeader>
                    <ul className="divide-y divide-line/70">
                        {actions.map((a, i) => (
                            <li key={`${a.label}-${i}`} className="px-5 py-2.5 text-sm">
                                <span className="font-semibold text-ink">{a.label}</span>
                                <span className="ml-2 text-xs text-ink-soft">{formatDate(a.created_at)}</span>
                                {a.detail && <p className="mt-0.5 text-xs text-ink-soft">{a.detail}</p>}
                            </li>
                        ))}
                        {actions.length === 0 && <li className="px-5 py-6 text-center text-sm text-ink-soft">No actions recorded yet.</li>}
                    </ul>
                </Card>
            </div>
            </div>
        </AdminLayout>
    );
}
