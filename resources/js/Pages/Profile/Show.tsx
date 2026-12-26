import { Link, router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import AppLayout from '@/Components/Layout/AppLayout';
import Avatar from '@/Components/UI/Avatar';
import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import Card from '@/Components/UI/Card';
import Tabs from '@/Components/UI/Tabs';
import Modal from '@/Components/UI/Modal';
import PersonActions from '@/Components/Social/PersonActions';
import PostCard from '@/Components/Feed/PostCard';
import { EmptyState } from '@/Components/UI/Icon';
import { CalendarDays, FileText, Globe, MapPin, MessageCircle, Pencil, Repeat2 } from 'lucide-react';
import timeAgo from '@/Utils/timeAgo';
import type { Post, ProfileActivity, ProfileComment } from '@/Types';

interface MutualUser {
    id: number;
    name: string;
    username: string;
    avatar_url: string | null;
}

export interface ProfileUser {
    id: number;
    name: string;
    username: string;
    bio: string | null;
    location: string | null;
    website: string | null;
    avatar_url: string | null;
    cover_url: string | null;
    joined_at: string | null;
    posts_count: number;
    friends_count: number;
    followers_count: number;
    is_self: boolean;
    is_friend: boolean;
    is_following: boolean;
    friend_status: 'self' | 'none' | 'friends' | 'pending_sent' | 'pending_received';
    friendship_id: number | null;
    mutual_friends_count: number;
    mutual_friends: MutualUser[];
    blocked_either_way: boolean;
}

type ActivityTab = 'posts' | 'comments' | 'shares';

interface PageState<T> {
    data: T[];
    next_cursor: string | null;
}

interface Props {
    profileUser: ProfileUser;
    activity: ProfileActivity;
}

const TABS: { id: ActivityTab; label: string; icon: typeof FileText }[] = [
    { id: 'posts', label: 'Posts', icon: FileText },
    { id: 'comments', label: 'Comments', icon: MessageCircle },
    { id: 'shares', label: 'Shares', icon: Repeat2 },
];

const CURSOR_KEY: Record<ActivityTab, string> = {
    posts: 'activity_posts',
    comments: 'activity_comments',
    shares: 'activity_shares',
};

export default function ProfileShow({ profileUser: u, activity }: Props) {
    const [mutualOpen, setMutualOpen] = useState(false);
    const [tab, setTab] = useState<ActivityTab>('posts');
    const [pages, setPages] = useState<{
        posts: PageState<Post>;
        comments: PageState<ProfileComment>;
        shares: PageState<Post>;
    }>({
        posts: { data: activity.posts.data, next_cursor: activity.posts.next_cursor },
        comments: { data: activity.comments.data, next_cursor: activity.comments.next_cursor },
        shares: { data: activity.shares.data, next_cursor: activity.shares.next_cursor },
    });
    const [loading, setLoading] = useState(false);
    const loadingRef = useRef(false);

    const personLike = {
        id: u.id,
        username: u.username,
        friend_status: u.friend_status === 'self' ? ('none' as const) : u.friend_status,
        friendship_id: u.friendship_id,
        is_following: u.is_following,
        is_self: false,
    };

    function loadMore() {
        const current = pages[tab];
        if (!current.next_cursor || loadingRef.current) return;

        loadingRef.current = true;
        setLoading(true);

        router.visit(`/u/${u.username}`, {
            data: { [CURSOR_KEY[tab]]: current.next_cursor },
            only: ['activity'],
            preserveState: true,
            preserveScroll: true,
            onSuccess: (page) => {
                const incoming = (page.props as { activity?: ProfileActivity }).activity?.[tab];
                if (!incoming) return;

                setPages((prev) => {
                    const seen = new Set(prev[tab].data.map((item) => item.id));
                    return {
                        ...prev,
                        [tab]: {
                            data: [...prev[tab].data, ...incoming.data.filter((item) => !seen.has(item.id))],
                            next_cursor: incoming.next_cursor,
                        },
                    };
                });
            },
            onFinish: () => {
                loadingRef.current = false;
                setLoading(false);
            },
        });
    }

    const posts = pages.posts;
    const comments = pages.comments;
    const shares = pages.shares;
    const emptyTitle = tab === 'posts' ? 'No posts yet' : tab === 'comments' ? 'No comments yet' : 'No shares yet';
    const emptyDescription = tab === 'posts'
        ? (u.is_self ? 'Share something — your first post is waiting.' : `${u.name} hasn't posted yet.`)
        : tab === 'comments'
            ? (u.is_self ? 'Comment on something — your comments will show up here.' : `${u.name} hasn't commented yet.`)
            : (u.is_self ? 'Share a post — your shares will show up here.' : `${u.name} hasn't shared anything yet.`);

    return (
        <AppLayout>
            <div className="mx-auto max-w-2xl space-y-4">
                {/* header card */}
                <div className="overflow-hidden rounded-card border border-line/70 bg-card shadow-card">
                    <div
                        className="h-40 bg-gradient-to-br from-primary-deep via-primary to-accent sm:h-52"
                        style={u.cover_url ? { backgroundImage: `url(${u.cover_url})`, backgroundSize: 'cover', backgroundPosition: 'center' } : undefined}
                    />
                    <div className="px-5 pb-5">
                        <div className="-mt-12 flex items-end justify-between sm:-mt-14">
                            <span className="rounded-full ring-4 ring-white dark:ring-slate-900">
                                <Avatar src={u.avatar_url} name={u.name} size="xl" />
                            </span>
                            <div className="flex flex-wrap items-center justify-end gap-2 pb-1">
                                {u.is_self ? (
                                    <Button variant="outline" size="sm" onClick={() => router.visit('/settings/profile')}>
                                        <Pencil size={14} /> Edit profile
                                    </Button>
                                ) : u.blocked_either_way ? (
                                    <Badge tone="warning">Unavailable</Badge>
                                ) : (
                                    <PersonActions person={personLike} size="sm" />
                                )}
                            </div>
                        </div>

                        <h1 className="mt-3 text-2xl font-extrabold text-ink">{u.name}</h1>
                        <p className="text-sm text-ink-soft">@{u.username}</p>

                        {u.bio && <p className="mt-3 text-[15px] text-ink">{u.bio}</p>}

                        <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-ink-soft">
                            {u.location && <span className="flex items-center gap-1"><MapPin size={14} /> {u.location}</span>}
                            {u.website && (
                                <a href={u.website} target="_blank" rel="noopener noreferrer nofollow" className="flex items-center gap-1 text-primary hover:underline">
                                    <Globe size={14} /> {new URL(u.website).hostname}
                                </a>
                            )}
                            {u.joined_at && <span className="flex items-center gap-1"><CalendarDays size={14} /> Joined {u.joined_at}</span>}
                        </div>

                        {/* TASK-113: mutual friends strip + expandable list */}
                        {!u.is_self && u.mutual_friends_count > 0 && (
                            <button
                                type="button"
                                onClick={() => setMutualOpen(true)}
                                className="mt-3 flex items-center gap-2 text-sm text-ink-soft transition hover:text-primary-dark"
                            >
                                <span className="flex -space-x-2">
                                    {u.mutual_friends.slice(0, 4).map((m) => (
                                        <span key={m.id} className="rounded-full ring-2 ring-white dark:ring-slate-900">
                                            <Avatar src={m.avatar_url} name={m.name} size="xs" />
                                        </span>
                                    ))}
                                </span>
                                {u.mutual_friends_count} mutual friend{u.mutual_friends_count === 1 ? '' : 's'}
                            </button>
                        )}

                        <div className="mt-4 flex gap-4 border-t border-line pt-3 text-sm">
                            <span className="text-ink-soft"><b className="text-ink">{u.posts_count}</b> posts</span>
                            <Link href={`/u/${u.username}/friends`} className="text-ink-soft transition hover:text-primary-dark">
                                <b className="text-ink">{u.friends_count}</b> friends
                            </Link>
                            <Link href={`/u/${u.username}/followers`} className="text-ink-soft transition hover:text-primary-dark">
                                <b className="text-ink">{u.followers_count}</b> followers
                            </Link>
                        </div>
                    </div>
                </div>

                <Modal show={mutualOpen} onClose={() => setMutualOpen(false)} title={`${u.mutual_friends_count} mutual friend${u.mutual_friends_count === 1 ? '' : 's'}`}>
                    <ul className="divide-y divide-line/70">
                        {u.mutual_friends.map((m) => (
                            <li key={m.id}>
                                <Link href={`/u/${m.username}`} className="flex items-center gap-3 py-2.5 hover:bg-accent-soft/40">
                                    <Avatar src={m.avatar_url} name={m.name} size="sm" />
                                    <span>
                                        <span className="block text-sm font-bold text-ink">{m.name}</span>
                                        <span className="block text-xs text-ink-soft">@{m.username}</span>
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                    {u.mutual_friends_count > u.mutual_friends.length && (
                        <p className="mt-2 text-xs text-ink-soft">+ {u.mutual_friends_count - u.mutual_friends.length} more</p>
                    )}
                </Modal>

                {/* activity: posts / comments / shares */}
                <Tabs
                    variant="pill"
                    active={tab}
                    onChange={(id) => setTab(id as ActivityTab)}
                    tabs={TABS.map((t) => ({ id: t.id, label: t.label }))}
                />

                {tab === 'comments' ? (
                    comments.data.length === 0 ? (
                        <Card>
                            <EmptyState icon={MessageCircle} title={emptyTitle} description={emptyDescription} />
                        </Card>
                    ) : (
                        <div className="space-y-4">
                            {comments.data.map((comment) => (
                                <CommentActivity key={comment.id} comment={comment} />
                            ))}
                        </div>
                    )
                ) : tab === 'shares' ? (
                    shares.data.length === 0 ? (
                        <Card>
                            <EmptyState icon={Repeat2} title={emptyTitle} description={emptyDescription} />
                        </Card>
                    ) : (
                        <div className="space-y-4">
                            {shares.data.map((post) => (
                                <PostCard key={post.id} post={post} />
                            ))}
                        </div>
                    )
                ) : posts.data.length === 0 ? (
                    <Card>
                        <EmptyState icon={FileText} title={emptyTitle} description={emptyDescription} />
                    </Card>
                ) : (
                    <div className="space-y-4">
                        {posts.data.map((post) => (
                            <PostCard key={post.id} post={post} />
                        ))}
                    </div>
                )}

                {pages[tab].next_cursor ? (
                    <Button variant="outline" className="w-full" loading={loading} onClick={loadMore}>
                        {loading ? 'Loading...' : 'Load more'}
                    </Button>
                ) : (tab === 'posts' ? posts.data : tab === 'comments' ? comments.data : shares.data).length > 0 ? (
                    <p className="py-2 text-center text-xs text-ink-soft">You're all caught up.</p>
                ) : null}
            </div>
        </AppLayout>
    );
}

function CommentActivity({ comment }: { comment: ProfileComment }) {
    return (
        <Card className="p-4">
            <div className="flex gap-3">
                <Avatar src={comment.author.avatar_url} name={comment.author.name} size="md" />
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-sm">
                        <Link href={`/u/${comment.author.username}`} className="font-bold text-ink hover:text-primary-dark">
                            {comment.author.name}
                        </Link>
                        <span className="text-ink-soft">@{comment.author.username}</span>
                        <span className="text-ink-soft">·</span>
                        <time dateTime={comment.created_at} className="text-ink-soft">{timeAgo(comment.created_at)}</time>
                        {comment.edited_at && <span className="text-xs text-ink-soft">(edited)</span>}
                    </div>

                    <p className="mt-2 whitespace-pre-wrap text-[15px] leading-relaxed text-ink">{comment.content}</p>

                    {comment.post && (
                        <Link
                            href={comment.post.permalink}
                            className="mt-3 block rounded-card border border-line bg-surface/60 p-3 transition hover:border-accent"
                        >
                            <div className="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs text-ink-soft">
                                <span className="font-semibold text-ink">{comment.post.author.name}</span>
                                <span>@{comment.post.author.username}</span>
                                <span>·</span>
                                <time dateTime={comment.post.created_at}>{new Date(comment.post.created_at).toLocaleDateString()}</time>
                                {comment.post.group && <span>in {comment.post.group.name}</span>}
                            </div>
                            {comment.post.content && <p className="mt-1.5 whitespace-pre-wrap text-sm text-ink-soft">{comment.post.content}</p>}
                            {comment.post.media.length > 0 && (
                                <div className="mt-2 grid grid-cols-4 gap-1">
                                    {comment.post.media.slice(0, 4).map((m) => (
                                        m.type === 'photo' ? (
                                            <img key={m.id} src={m.thumb_url ?? m.url} alt="" className="h-16 w-full rounded object-cover" />
                                        ) : (
                                            <div key={m.id} className="flex h-16 items-center justify-center rounded bg-accent-soft text-[10px] font-semibold text-primary-deep">
                                                Video
                                            </div>
                                        )
                                    ))}
                                </div>
                            )}
                            <span className="mt-2 inline-flex text-xs font-semibold text-primary">Open post</span>
                        </Link>
                    )}
                </div>
            </div>
        </Card>
    );
}