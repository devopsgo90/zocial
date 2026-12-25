import { router, usePage } from '@inertiajs/react';
import { Link } from '@inertiajs/react';
import AppLayout from '@/Components/Layout/AppLayout';
import PersonCard from '@/Components/Social/PersonCard';
import { Input } from '@/Components/UI/Input';
import { EmptyState } from '@/Components/UI/Icon';
import Card from '@/Components/UI/Card';
import { Inbox, UserPlus, Users } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { SharedProps, UsersPage } from '@/Types';

interface Props {
    friends: UsersPage;
    requestsCount: number;
    sentCount: number;
}

/** TASK-108: my friends grid — search/filter, mutual count, unfriend/message, pagination. */
export default function FriendsIndex({ friends, requestsCount }: Props) {
    const page = usePage<SharedProps & { q?: string }>();
    const [q, setQ] = useState(String(page.props.q ?? ''));

    // debounced server-side filter
    useEffect(() => {
        const t = setTimeout(() => {
            const current = String(page.props.q ?? '');
            if (q !== current) {
                router.get('/friends', q ? { q } : {}, { preserveState: true, replace: true });
            }
        }, 350);
        return () => clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [q]);

    return (
        <AppLayout>
            <div className="mx-auto max-w-3xl space-y-4">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="flex items-center gap-2 text-xl font-extrabold text-ink">
                        <Users size={22} className="text-primary" /> Friends
                        <span className="text-sm font-semibold text-ink-soft">({friends.total})</span>
                    </h1>
                    <Link
                        href="/friend-requests"
                        className="flex items-center gap-1.5 rounded-full border border-line bg-white px-3 py-1.5 text-sm font-semibold text-ink transition hover:border-accent hover:text-primary-deep"
                    >
                        <UserPlus size={15} /> Friend requests
                        {requestsCount ? (
                            <span className="flex h-5 min-w-5 items-center justify-center rounded-full bg-primary px-1 text-[10px] font-bold text-white">
                                {requestsCount}
                            </span>
                        ) : null}
                    </Link>
                </header>

                <Input
                    icon={Users}
                    placeholder="Search friends by name or username…"
                    value={q}
                    onChange={(e) => setQ(e.target.value)}
                    aria-label="Search friends"
                />

                {friends.data.length === 0 ? (
                    <Card>
                        <EmptyState
                            icon={Inbox}
                            title={q ? 'No friends match that search' : 'No friends yet'}
                            description={q ? 'Try a different name or username.' : 'Send friend requests from profiles or search — they show up here.'}
                        />
                    </Card>
                ) : (
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {friends.data.map((f) => (
                            <PersonCard key={f.id} person={f} />
                        ))}
                    </div>
                )}

                <Pager page={friends.current_page} last={friends.last_page} params={q ? { q } : undefined} />
            </div>
        </AppLayout>
    );
}

export function Pager({ page, last, href, params }: { page: number; last: number; href?: string; params?: Record<string, string | number> }) {
    if (last <= 1) return null;
    const go = (n: number) => router.get(href ?? window.location.pathname, { ...(params ?? {}), page: n }, { preserveState: true });
    return (
        <nav className="flex items-center justify-center gap-2 py-2 text-sm" aria-label="Pagination">
            <button
                type="button"
                disabled={page <= 1}
                onClick={() => go(page - 1)}
                className="rounded-lg border border-line bg-white px-3 py-1.5 font-semibold text-ink transition hover:border-accent disabled:opacity-40"
            >
                ← Prev
            </button>
            <span className="text-ink-soft">
                Page {page} / {last}
            </span>
            <button
                type="button"
                disabled={page >= last}
                onClick={() => go(page + 1)}
                className="rounded-lg border border-line bg-white px-3 py-1.5 font-semibold text-ink transition hover:border-accent disabled:opacity-40"
            >
                Next →
            </button>
        </nav>
    );
}
