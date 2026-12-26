import { useState } from 'react';
import { router } from '@inertiajs/react';
import Badge from '@/Components/UI/Badge';
import Card from '@/Components/UI/Card';
import AdminLayout from '../Layout/AdminLayout';

type UserRow = {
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
    users: UserRow[];
    pagination: Pagination;
    filters: { q: string; status: string; sort: string; direction: string };
    counts: Record<string, number>;
};

const STATUSES = ['all', 'active', 'suspended', 'deactivated'];

const TONES: Record<string, 'success' | 'warning' | 'danger' | 'neutral'> = {
    active: 'success',
    suspended: 'danger',
    deactivated: 'neutral',
};

function formatDate(value: string | null): string {
    if (!value) return '—';

    return new Date(value).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

export default function AdminUsersIndex({ users, pagination, filters, counts }: Props) {
    const [query, setQuery] = useState(filters.q);

    function go(params: Record<string, string>) {
        const merged = { ...filters, ...params };
        const search = new URLSearchParams();
        if (merged.q) search.set('q', merged.q);
        if (merged.status !== 'all') search.set('status', merged.status);
        search.set('sort', merged.sort);
        search.set('direction', merged.direction);
        router.get(`/users?${search.toString()}`);
    }

    function toggleSort(key: string) {
        go({ sort: key, direction: filters.sort === key && filters.direction === 'desc' ? 'asc' : 'desc' });
    }

    function sortMark(key: string) {
        return filters.sort === key ? (filters.direction === 'asc' ? ' ↑' : ' ↓') : '';
    }

    return (
        <AdminLayout>
            <div className="mx-auto max-w-6xl space-y-6">
            <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-xl font-bold text-ink">Users</h1>
                    <p className="text-sm text-ink-soft">Search, review and suspend accounts. There is no delete action by design.</p>
                </div>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        go({ q: query });
                    }}
                    className="flex items-center gap-2"
                >
                    <input
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        placeholder="name, username or email"
                        className="rounded-input border border-line bg-card px-3 py-2 text-sm text-ink placeholder:text-ink-soft/70"
                    />
                    <button type="submit" className="rounded-input bg-accent px-4 py-2 text-sm font-semibold text-white">
                        Search
                    </button>
                </form>
            </div>

            <div className="mb-4 flex flex-wrap gap-2">
                {STATUSES.map((status) => (
                    <button
                        key={status}
                        type="button"
                        onClick={() => go({ status })}
                        className={`rounded-full px-3 py-1 text-xs font-semibold capitalize ${
                            filters.status === status ? 'bg-accent text-white' : 'border border-line bg-card text-ink-soft hover:bg-surface'
                        }`}
                    >
                        {status} ({counts[status] ?? 0})
                    </button>
                ))}
            </div>

            <Card padded={false}>
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="text-xs uppercase text-ink-soft">
                            <th className="px-4 py-3 font-semibold">User</th>
                            <th className="px-4 py-3 font-semibold">
                                <button type="button" onClick={() => toggleSort('username')}>Username{sortMark('username')}</button>
                            </th>
                            <th className="px-4 py-3 font-semibold">
                                <button type="button" onClick={() => toggleSort('registered')}>Registered{sortMark('registered')}</button>
                            </th>
                            <th className="px-4 py-3 font-semibold">
                                <button type="button" onClick={() => toggleSort('last_seen')}>Last seen{sortMark('last_seen')}</button>
                            </th>
                            <th className="px-4 py-3 font-semibold">Status</th>
                            <th className="px-4 py-3 text-right font-semibold">Posts</th>
                            <th className="px-4 py-3 text-right font-semibold">Comments</th>
                            <th className="px-4 py-3 text-right font-semibold">Friends</th>
                        </tr>
                    </thead>
                    <tbody>
                        {users.map((u) => (
                            <tr key={u.id} className="border-t border-line/70">
                                <td className="px-4 py-3">
                                    <div className="flex items-center gap-3">
                                        {u.avatar_url ? (
                                            <img src={u.avatar_url} alt="" className="h-9 w-9 rounded-full border border-line object-cover" />
                                        ) : (
                                            <span className="flex h-9 w-9 items-center justify-center rounded-full bg-surface text-xs font-bold text-ink-soft">
                                                {u.name.slice(0, 1).toUpperCase()}
                                            </span>
                                        )}
                                        <div>
                                            <a href={`/users/${u.id}`} className="font-semibold text-ink hover:underline">
                                                {u.name}
                                            </a>
                                            <p className="text-xs text-ink-soft">{u.email}</p>
                                        </div>
                                    </div>
                                </td>
                                <td className="px-4 py-3 text-ink-soft">@{u.username}</td>
                                <td className="px-4 py-3 text-ink-soft">{formatDate(u.registered_at)}</td>
                                <td className="px-4 py-3 text-ink-soft">{formatDate(u.last_seen_at)}</td>
                                <td className="px-4 py-3">
                                    <Badge tone={TONES[u.status] ?? 'neutral'}>{u.status}</Badge>
                                </td>
                                <td className="px-4 py-3 text-right tabular-nums">{u.posts_count}</td>
                                <td className="px-4 py-3 text-right tabular-nums">{u.comments_count}</td>
                                <td className="px-4 py-3 text-right tabular-nums">{u.friends_count}</td>
                            </tr>
                        ))}
                        {users.length === 0 && (
                            <tr>
                                <td colSpan={8} className="px-4 py-8 text-center text-sm text-ink-soft">
                                    No users match this view.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </Card>

            <div className="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm text-ink-soft">
                <span>
                    Showing {pagination.from ?? 0}–{pagination.to ?? 0} of {pagination.total}
                </span>
                <div className="flex items-center gap-3">
                    {pagination.prev ? <a href={pagination.prev} className="hover:underline">Previous</a> : <span />}
                    <span>
                        {pagination.current_page} / {pagination.last_page}
                    </span>
                    {pagination.next ? <a href={pagination.next} className="hover:underline">Next</a> : <span />}
                </div>
            </div>
            </div>
        </AdminLayout>
    );
}
