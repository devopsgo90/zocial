import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Heart, MessageSquare, Search as SearchIcon, FileText, Users, UsersRound } from 'lucide-react';
import AppLayout from '@/Components/Layout/AppLayout';
import GroupCard from '@/Components/Social/GroupCard';
import PersonCard from '@/Components/Social/PersonCard';
import Avatar from '@/Components/UI/Avatar';
import Card from '@/Components/UI/Card';
import Highlight from '@/Components/UI/Highlight';
import { EmptyState } from '@/Components/UI/Icon';
import { Pager } from '@/Pages/Friends/Index';
import timeAgo from '@/Utils/timeAgo';
import type { Group, Person, Post, SharedProps, UsersPage } from '@/Types';

interface SectionProps {
    data: unknown[];
    current_page: number;
    last_page: number;
    total: number;
}

interface Props {
    q: string;
    type: 'all' | 'people' | 'posts' | 'groups';
    people: UsersPage | null;
    posts: SectionProps | null;
    groups: SectionProps | null;
}

const TABS = [
    { id: 'all', label: 'All' },
    { id: 'people', label: 'People' },
    { id: 'posts', label: 'Posts' },
    { id: 'groups', label: 'Groups' },
] as const;

/** TASK-141/142: unified search — All / People / Posts / Groups tabs, highlighting, per-tab empty states. */
export default function SearchIndex({ q: serverQ, people, posts, groups }: Props) {
    const page = usePage<SharedProps & { q?: string; type?: string }>();
    const [q, setQ] = useState(String(page.props.q ?? ''));
    const active = (['all', 'people', 'posts', 'groups'].includes(String(page.props.type)) ? String(page.props.type) : 'all') as Props['type'];

    // 400 ms debounce → /search?q=&type= (SRCH-01/05)
    useEffect(() => {
        const t = setTimeout(() => {
            const current = String(page.props.q ?? '');
            if (q !== current) {
                router.get('/search', q ? { q, type: active } : { type: active }, { preserveState: true, replace: true });
            }
        }, 400);
        return () => clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [q]);

    function switchTab(id: Props['type']) {
        router.get('/search', q ? { q, type: id } : { type: id }, { preserveState: true });
    }

    const empty = (what: string, icon = SearchIcon) => (
        <Card>
            <EmptyState icon={icon} title={`No ${what} found for “${serverQ}”`} description="Check the spelling or try a different term." />
        </Card>
    );

    const peopleGrid = people && (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {(people.data as Person[]).map((p) => (
                <PersonCard key={p.id} person={p} showFollowers />
            ))}
        </div>
    );

    const postsList = posts && (
        <div className="space-y-3">
            {(posts.data as Post[]).map((p) => (
                <PostResult key={p.id} post={p} q={serverQ} />
            ))}
        </div>
    );

    const groupsGrid = groups && (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {(groups.data as Group[]).map((g) => (
                <GroupCard key={g.id} group={g} />
            ))}
        </div>
    );

    return (
        <AppLayout>
            <div className="mx-auto max-w-3xl space-y-4">
                <h1 className="text-xl font-extrabold text-ink">Search Zocial</h1>

                <div className="relative">
                    <SearchIcon size={18} className="absolute left-3.5 top-1/2 -translate-y-1/2 text-ink-soft" />
                    <input
                        autoFocus
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                        placeholder="Search people, posts and groups…"
                        className="h-11 w-full rounded-full border border-line bg-white pl-10 pr-4 text-[15px] text-ink placeholder:text-ink-soft/70 transition focus:border-primary focus:outline-none focus:ring-2 focus:ring-accent/30"
                        aria-label="Search"
                    />
                </div>

                <div className="flex gap-2" role="tablist" aria-label="Search result tabs">
                    {TABS.map((t) => (
                        <button
                            key={t.id}
                            type="button"
                            role="tab"
                            aria-selected={active === t.id}
                            onClick={() => switchTab(t.id)}
                            className={`rounded-full px-4 py-1.5 text-sm font-bold transition ${
                                active === t.id ? 'bg-primary text-white' : 'bg-accent-soft text-ink-soft hover:text-ink'
                            }`}
                        >
                            {t.label}
                            {serverQ && t.id !== 'all' && (
                                <span className="ml-1.5 text-xs opacity-75">
                                    {((t.id === 'people' ? people?.total : t.id === 'posts' ? posts?.total : groups?.total) ?? 0).toLocaleString()}
                                </span>
                            )}
                        </button>
                    ))}
                </div>

                {!serverQ ? (
                    <Card>
                        <EmptyState
                            icon={SearchIcon}
                            title="Search Zocial"
                            description="Find people by name or @username, posts by content, and public groups — results open in their own tab."
                        />
                    </Card>
                ) : active === 'all' ? (
                    <div className="space-y-6">
                        <ResultSection title="People" icon={Users} href={`/search?q=${encodeURIComponent(serverQ)}&type=people`} count={people?.total ?? 0}>
                            {people && people.data.length > 0 ? peopleGrid : <p className="px-1 text-sm text-ink-soft">No people matched “{serverQ}”.</p>}
                        </ResultSection>
                        <ResultSection title="Posts" icon={FileText} href={`/search?q=${encodeURIComponent(serverQ)}&type=posts`} count={posts?.total ?? 0}>
                            {posts && posts.data.length > 0 ? postsList : <p className="px-1 text-sm text-ink-soft">No posts matched “{serverQ}”.</p>}
                        </ResultSection>
                        <ResultSection title="Groups" icon={UsersRound} href={`/search?q=${encodeURIComponent(serverQ)}&type=groups`} count={groups?.total ?? 0}>
                            {groups && groups.data.length > 0 ? groupsGrid : <p className="px-1 text-sm text-ink-soft">No groups matched “{serverQ}”.</p>}
                        </ResultSection>
                    </div>
                ) : active === 'people' ? (
                    people && people.data.length > 0 ? (
                        <>
                            {peopleGrid}
                            <Pager page={people.current_page} last={people.last_page} params={{ q: serverQ, type: 'people' }} />
                        </>
                    ) : (
                        empty('people', Users)
                    )
                ) : active === 'posts' ? (
                    posts && posts.data.length > 0 ? (
                        <>
                            {postsList}
                            <Pager page={posts.current_page} last={posts.last_page} params={{ q: serverQ, type: 'posts' }} />
                        </>
                    ) : (
                        empty('posts', FileText)
                    )
                ) : groups && groups.data.length > 0 ? (
                    <>
                        {groupsGrid}
                        <Pager page={groups.current_page} last={groups.last_page} params={{ q: serverQ, type: 'groups' }} />
                    </>
                ) : (
                    empty('groups', UsersRound)
                )}
            </div>
        </AppLayout>
    );
}

function ResultSection({ title, icon: Icon, href, count, children }: { title: string; icon: typeof Users; href: string; count: number; children: React.ReactNode }) {
    return (
        <section aria-label={title}>
            <div className="mb-2 flex items-center justify-between">
                <h2 className="flex items-center gap-1.5 text-sm font-extrabold uppercase tracking-wide text-ink">
                    <Icon size={15} className="text-primary" /> {title}
                </h2>
                {count > 0 && (
                    <Link href={href} className="text-xs font-bold text-primary hover:underline">
                        See all {count.toLocaleString()} →
                    </Link>
                )}
            </div>
            {children}
        </section>
    );
}

/** TASK-142: post result card with highlighted snippet, links to the permalink. */
function PostResult({ post, q }: { post: Post; q: string }) {
    const content = post.content ?? '';
    const idx = content.toLowerCase().indexOf(q.toLowerCase());
    const start = Math.max(0, idx - 60);
    const snippet = (start > 0 ? '…' : '') + content.slice(start, start + 240) + (content.length > start + 240 ? '…' : '');

    return (
        <Link href={`/posts/${post.id}`} className="block">
            <Card className="transition hover:shadow-pop">
                <div className="flex items-center gap-2 text-sm">
                    <Avatar src={post.author.avatar_url} name={post.author.name} size="sm" />
                    <span className="font-bold text-ink">{post.author.name}</span>
                    <span className="truncate text-xs text-ink-soft">
                        @{post.author.username} · {timeAgo(post.created_at)}
                    </span>
                    {post.group && (
                        <span className="ml-auto shrink-0 rounded-full bg-accent-soft px-2 py-0.5 text-xs font-bold text-primary-deep">
                            in {post.group.name}
                        </span>
                    )}
                </div>
                <p className="mt-1.5 text-sm leading-6 text-ink">
                    <Highlight text={snippet} term={q} />
                </p>
                <div className="mt-2 flex items-center gap-4 text-xs font-semibold text-ink-soft">
                    <span className="inline-flex items-center gap-1"><Heart size={13} /> {post.likes_count}</span>
                    <span className="inline-flex items-center gap-1"><MessageSquare size={13} /> {post.comments_count}</span>
                </div>
            </Card>
        </Link>
    );
}
