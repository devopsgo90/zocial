import { router, usePage } from '@inertiajs/react';
import { Link } from '@inertiajs/react';
import AppLayout from '@/Components/Layout/AppLayout';
import Avatar from '@/Components/UI/Avatar';
import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import Card from '@/Components/UI/Card';
import ThemeToggle from '@/Components/UI/ThemeToggle';
import Modal from '@/Components/UI/Modal';
import PersonActions from '@/Components/Social/PersonActions';
import { EmptyState } from '@/Components/UI/Icon';
import { CalendarDays, Globe, Lock, Mail, MapPin, Pencil, Users } from 'lucide-react';
import { useState } from 'react';
import type { AuthUser, Post, SharedProps } from '@/Types';

interface MutualUser {
    id: number;
    name: string;
    username: string;
    avatar_url: string | null;
}

interface ProfileUser {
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

interface Props {
    profileUser: ProfileUser;
    posts: { data: Post[]; next_cursor: string | null };
}

export default function ProfileShow({ profileUser: u, posts }: Props) {
    usePage<SharedProps>();
    const [mutualOpen, setMutualOpen] = useState(false);

    const personLike = {
        id: u.id,
        username: u.username,
        friend_status: u.friend_status === 'self' ? ('none' as const) : u.friend_status,
        friendship_id: u.friendship_id,
        is_following: u.is_following,
        is_self: false,
    };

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
                            <ThemeToggle />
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

            {/* posts */}
            {posts.data.length === 0 ? (
                <Card>
                    <EmptyState icon={Users} title="No posts yet" description={u.is_self ? 'Share something — your first post is waiting.' : `${u.name} hasn't posted yet.`} />
                </Card>
            ) : (
                posts.data.map((post) => (
                    <Link key={post.id} href={`/posts/${post.id}`} className="block">
                        <Card className="transition hover:shadow-pop">
                            <div className="flex items-center justify-between">
                                <div className="flex items-center gap-2 text-sm text-ink-soft">
                                    <Badge tone={post.visibility === 'public' ? 'primary' : post.visibility === 'friends' ? 'neutral' : 'warning'}>
                                        {post.visibility === 'public' ? 'Public' : post.visibility === 'friends' ? 'Friends' : 'Only me'}
                                    </Badge>
                                    <span>{new Date(post.created_at).toLocaleDateString()}</span>
                                </div>
                            </div>
                            {post.content && <p className="mt-2 whitespace-pre-wrap text-[15px] text-ink">{post.content}</p>}
                            {post.media.length > 0 && (
                                <p className="mt-2 text-xs text-ink-soft">📎 {post.media.length} attachment{post.media.length > 1 ? 's' : ''}</p>
                            )}
                            <div className="mt-3 flex gap-5 border-t border-line pt-2.5 text-sm text-ink-soft">
                                <span>♥ {post.likes_count}</span>
                                <span>💬 {post.comments_count}</span>
                                <span>↗ {post.shares_count}</span>
                            </div>
                        </Card>
                    </Link>
                ))
            )}
            </div>
        </AppLayout>
    );
}
