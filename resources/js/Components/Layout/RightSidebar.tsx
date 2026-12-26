import { Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { TrendingUp, UserPlus, X } from 'lucide-react';
import Avatar from '@/Components/UI/Avatar';
import Button from '@/Components/UI/Button';
import Card, { CardHeader, CardTitle } from '@/Components/UI/Card';
import AdSlot from '@/Components/Ads/AdSlot';
import { jsonRequest } from '@/Utils/api';

export interface Contact {
    id: number;
    name: string;
    username: string;
    avatar_url?: string | null;
    online?: boolean;
}

export interface Suggestion {
    id: number;
    name: string;
    username: string;
    avatar_url?: string | null;
    mutual_count: number;
    mutual_groups?: number;
    same_location?: boolean;
}

export interface Trend {
    tag: string;
    posts: number;
}

/** TASK-143: compact trending post (top 5 sidebar widget). */
export interface TrendingPost {
    id: number;
    content: string | null;
    author: { name: string };
    likes_count: number;
    comments_count: number;
    shares_count: number;
}

interface RightSidebarProps {
    contacts: Contact[];
    suggestions: Suggestion[];
    trends: Trend[];
    trendingPosts?: TrendingPost[];
}

export default function RightSidebar({ contacts, suggestions: seed, trends, trendingPosts = [] }: RightSidebarProps) {
    /* TASK-112: live "people you may know" — top 5 by mutual friends,
       add sends a friend request, dismiss re-ranks on the spot. */
    const [suggestions, setSuggestions] = useState<Suggestion[]>(seed);
    const [dismissed, setDismissed] = useState<number[]>([]);
    const [loading, setLoading] = useState(seed.length === 0);
    const [addedIds, setAddedIds] = useState<number[]>([]);

    useEffect(() => {
        let cancelled = false;
        setLoading(true);
        jsonRequest<{ data: Suggestion[] }>(`/suggestions?exclude=${dismissed.join(',')}`)
            .then((res) => !cancelled && setSuggestions(res.data))
            .catch(() => undefined)
            .finally(() => !cancelled && setLoading(false));
        return () => {
            cancelled = true;
        };
    }, [dismissed]);

    function dismiss(id: number) {
        setDismissed((d) => [...d, id]);
    }

    function add(s: Suggestion) {
        jsonRequest<{ status: string }>('/friends/requests', 'POST', { receiver_id: s.id })
            .then(() => {
                setAddedIds((a) => [...a, s.id]);
                router.reload();
            })
            .catch(() => undefined);
    }

    return (
        <div className="space-y-4">
            {/* TASK-143: trending posts (24 h engagement velocity, top 5) */}
            {trendingPosts.length > 0 && (
                <Card padded={false}>
                    <CardHeader className="border-b border-line px-5 py-3.5">
                        <CardTitle>Trending posts</CardTitle>
                        <TrendingUp size={16} className="text-primary" />
                    </CardHeader>
                    <ul className="divide-y divide-line/70">
                        {trendingPosts.slice(0, 5).map((t, i) => (
                            <li key={t.id}>
                                <Link href={`/posts/${t.id}`} className="flex items-start gap-2.5 px-5 py-2.5 transition hover:bg-accent-soft/50">
                                    <span className="mt-0.5 text-xs font-extrabold text-primary">{i + 1}</span>
                                    <span className="min-w-0">
                                        <span className="block line-clamp-2 text-sm text-ink">{t.content ?? '📷 Photo post'}</span>
                                        <span className="mt-0.5 block text-xs text-ink-soft">
                                            ♥ {t.likes_count} · 💬 {t.comments_count} · ↗ {t.shares_count}
                                        </span>
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                    <div className="border-t border-line px-5 py-2">
                        <Link href="/trending" className="text-xs font-bold text-primary hover:underline">See all trending →</Link>
                    </div>
                </Card>
            )}

            {(loading || suggestions.length > 0) && (
                <Card padded={false}>
                    <CardHeader className="border-b border-line px-5 py-3.5">
                        <CardTitle>People you may know</CardTitle>
                    </CardHeader>
                    <ul className="divide-y divide-line/70">
                        {loading &&
                            [0, 1, 2].map((i) => (
                                <li key={i} className="flex items-center gap-3 px-5 py-3">
                                    <span className="h-10 w-10 animate-pulse rounded-full bg-accent-soft" />
                                    <span className="flex-1 space-y-1.5">
                                        <span className="block h-3 w-2/3 animate-pulse rounded bg-accent-soft" />
                                        <span className="block h-2.5 w-1/3 animate-pulse rounded bg-accent-soft/70" />
                                    </span>
                                </li>
                            ))}
                        {!loading &&
                            suggestions.map((s) => (
                                <li key={s.id} className="flex items-center gap-3 px-5 py-3">
                                    <Link href={`/u/${s.username}`}>
                                        <Avatar src={s.avatar_url} name={s.name} size="md" />
                                    </Link>
                                    <div className="min-w-0 flex-1">
                                        <Link
                                            href={`/u/${s.username}`}
                                            className="block truncate text-sm font-bold text-ink hover:text-primary-dark"
                                        >
                                            {s.name}
                                        </Link>
                                        <p className="truncate text-xs text-ink-soft">
                                            {s.mutual_count} mutual friend{s.mutual_count === 1 ? '' : 's'}
                                            {(s.mutual_groups ?? 0) > 0 && <> · {s.mutual_groups} shared group{(s.mutual_groups ?? 0) === 1 ? '' : 's'}</>}
                                            {s.same_location && <> · near you</>}
                                        </p>
                                    </div>
                                    {addedIds.includes(s.id) ? (
                                        <span className="text-xs font-bold text-primary">Requested</span>
                                    ) : (
                                        <Button size="sm" variant="secondary" onClick={() => add(s)}>
                                            <UserPlus size={14} /> Add
                                        </Button>
                                    )}
                                    <button
                                        type="button"
                                        onClick={() => dismiss(s.id)}
                                        aria-label={`Dismiss ${s.name}`}
                                        className="rounded-full p-1 text-ink-soft transition hover:bg-accent-soft hover:text-ink"
                                    >
                                        <X size={14} />
                                    </button>
                                </li>
                            ))}
                    </ul>
                </Card>
            )}

            {trends.length > 0 && (
                <Card padded={false}>
                    <CardHeader className="border-b border-line px-5 py-3.5">
                        <CardTitle>Trending</CardTitle>
                        <TrendingUp size={16} className="text-primary" />
                    </CardHeader>
                    <ul className="divide-y divide-line/70">
                        {trends.map((t) => (
                            <li key={t.tag}>
                                <Link
                                    href={`/search?q=${encodeURIComponent(t.tag)}`}
                                    className="block px-5 py-2.5 transition hover:bg-accent-soft/50"
                                >
                                    <p className="text-sm font-bold text-ink">{t.tag}</p>
                                    <p className="text-xs text-ink-soft">{t.posts.toLocaleString()} posts</p>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}

            {contacts.length > 0 && (
                <Card padded={false}>
                    <CardHeader className="border-b border-line px-5 py-3.5">
                        <CardTitle>Contacts</CardTitle>
                    </CardHeader>
                    <ul>
                        {contacts.map((c) => (
                            <li key={c.id}>
                                <Link
                                    href={`/messages?with=${c.id}`}
                                    className="flex items-center gap-3 px-5 py-2 transition hover:bg-accent-soft/50"
                                >
                                    <Avatar src={c.avatar_url} name={c.name} size="sm" online={c.online} />
                                    <span className="truncate text-sm font-semibold text-ink">{c.name}</span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}

            {/* TASK-245: sidebar ad slot — renders nothing when no banner runs. */}
            <AdSlot placement="sidebar_banner" compact />
        </div>
    );
}
