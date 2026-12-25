import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Check, Inbox, Lock, MoreHorizontal, Settings, UserPlus, Users, X } from 'lucide-react';
import AppLayout from '@/Components/Layout/AppLayout';
import GroupComposer from '@/Components/Social/GroupComposer';
import PostCard from '@/Components/Feed/PostCard';
import Avatar from '@/Components/UI/Avatar';
import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import Card, { CardHeader, CardTitle } from '@/Components/UI/Card';
import Dropdown, { DropdownItem } from '@/Components/UI/Dropdown';
import { EmptyState } from '@/Components/UI/Icon';
import { jsonRequest } from '@/Utils/api';
import timeAgo from '@/Utils/timeAgo';
import type { AuthUser, Group, PostsPage, SharedProps } from '@/Types';

interface BriefUser extends AuthUser {
    membership_id?: number;
}

interface Props {
    group: Group;
    posts: PostsPage;
    members: BriefUser[];
    pendingRequests: BriefUser[];
    canPost: boolean;
    isManager: boolean;
    myRole: string | null;
    hasPendingRequest: boolean;
    categories: string[];
}

/** TASK-135: group profile — cover, badges, join/leave, feed, member sidebar, admin links. */
export default function GroupShow({ group: g, posts: initial, members, pendingRequests, canPost, isManager, hasPendingRequest }: Props) {
    const page = usePage<SharedProps & { posts?: PostsPage; group?: Group }>();
    const user = page.props.auth.user as AuthUser;
    const live = page.props.group ?? g;

    const [items, setItems] = useState(initial.data);
    const [cursor, setCursor] = useState<string | null>(initial.next_cursor);
    const [busy, setBusy] = useState(false);
    const [confirmLeave, setConfirmLeave] = useState(false);

    useEffect(() => {
        if (page.props.posts) {
            setItems(page.props.posts.data);
            setCursor(page.props.posts.next_cursor);
        }
    }, [page.props.posts]);

    async function join() {
        setBusy(true);
        try {
            await jsonRequest(`/g/${live.slug}/join`);
            router.reload();
        } finally {
            setBusy(false);
        }
    }

    async function leave() {
        setBusy(true);
        try {
            await jsonRequest(`/g/${live.slug}/leave`, 'DELETE');
            router.visit('/groups');
        } finally {
            setBusy(false);
        }
    }

    async function decide(username: string, action: 'approve' | 'decline') {
        await jsonRequest(`/g/${live.slug}/members/${username}`, 'PATCH', { action });
        router.reload();
    }

    function loadMore() {
        if (!cursor) return;
        router.reload({ only: ['posts'], data: { cursor } });
    }

    const member = live.my_role === 'owner' || live.my_role === 'admin' || live.my_role === 'moderator' || live.my_role === 'member';

    return (
        <AppLayout rightOverride={<GroupSideCards group={live} members={members} />}>
            <div className="mx-auto max-w-2xl space-y-4">
                {/* header */}
                <Card padded={false} className="overflow-hidden">
                    <div className="h-40 w-full bg-gradient-to-br from-accent to-accent-soft sm:h-48">
                        {live.cover_url && <img src={live.cover_url} alt="" className="h-full w-full object-cover" />}
                    </div>
                    <div className="px-5 pb-5">
                        <div className="-mt-10 flex flex-wrap items-end justify-between gap-3">
                            <div className="flex items-end gap-3">
                                <Avatar src={live.avatar_url} name={live.name} size="lg" className="h-20 w-20 ring-4 ring-white" />
                                <div className="pb-1">
                                    <h1 className="flex items-center gap-2 text-xl font-extrabold text-ink">
                                        {live.name}
                                        {live.privacy === 'private' ? (
                                            <Badge tone="neutral">
                                                <Lock size={12} /> Private
                                            </Badge>
                                        ) : (
                                            <Badge tone="success">Public</Badge>
                                        )}
                                    </h1>
                                    <p className="mt-0.5 text-sm text-ink-soft">
                                        <Users size={13} className="mr-1 inline" />
                                        {live.members_count.toLocaleString()} member{live.members_count === 1 ? '' : 's'} · by{' '}
                                        <Link href={`/u/${live.creator.username}`} className="font-semibold text-primary hover:underline">
                                            {live.creator.name}
                                        </Link>
                                        {live.category && <span className="capitalize"> · {live.category}</span>}
                                    </p>
                                </div>
                            </div>

                            <div className="flex items-center gap-2 pb-1">
                                {!member && live.my_role !== 'pending' && (
                                    <Button onClick={join} loading={busy}>
                                        <UserPlus size={16} /> {live.privacy === 'private' ? 'Request to join' : 'Join group'}
                                    </Button>
                                )}
                                {live.my_role === 'pending' || (hasPendingRequest && !member) ? (
                                    <span className="inline-flex items-center gap-1.5 rounded-lg bg-accent-soft px-3.5 py-2 text-sm font-bold text-primary-deep">
                                        <Check size={15} /> Request pending
                                    </span>
                                ) : null}
                                {member && live.my_role !== 'owner' && (
                                    confirmLeave ? (
                                        <span className="flex items-center gap-2">
                                            <Button size="sm" variant="danger" onClick={leave} loading={busy}>Yes, leave</Button>
                                            <Button size="sm" variant="ghost" onClick={() => setConfirmLeave(false)}>Cancel</Button>
                                        </span>
                                    ) : (
                                        <Button size="sm" variant="secondary" onClick={() => setConfirmLeave(true)}>Leave</Button>
                                    )
                                )}
                                {(isManager || live.my_role === 'owner') && (
                                    <Dropdown
                                        trigger={
                                            <button type="button" aria-label="Admin actions" className="rounded-lg border border-line bg-white p-2 text-ink-soft transition hover:border-accent">
                                                <MoreHorizontal size={18} />
                                            </button>
                                        }
                                    >
                                        <DropdownItem href={`/g/${live.slug}/members`} icon={Users}>Members & requests</DropdownItem>
                                        {(live.my_role === 'owner' || live.my_role === 'admin') && (
                                            <DropdownItem href={`/g/${live.slug}/edit`} icon={Settings}>Edit settings</DropdownItem>
                                        )}
                                    </Dropdown>
                                )}
                            </div>
                        </div>
                    </div>
                </Card>

                {/* pending join requests (TASK-137) */}
                {isManager && pendingRequests.length > 0 && (
                    <Card className="border-accent/40">
                        <CardHeader>
                            <CardTitle>
                                Join requests <span className="ml-1 rounded-full bg-primary px-2 py-0.5 text-xs text-white">{pendingRequests.length}</span>
                            </CardTitle>
                        </CardHeader>
                        <ul className="divide-y divide-line/70">
                            {pendingRequests.map((p) => (
                                <li key={p.id} className="flex items-center gap-3 py-2">
                                    <Link href={`/u/${p.username}`}>
                                        <Avatar src={p.avatar_url} name={p.name} size="sm" />
                                    </Link>
                                    <div className="min-w-0 flex-1">
                                        <Link href={`/u/${p.username}`} className="block truncate text-sm font-bold text-ink hover:text-primary-dark">{p.name}</Link>
                                        <p className="truncate text-xs text-ink-soft">@{p.username}</p>
                                    </div>
                                    <Button size="sm" onClick={() => decide(p.username, 'approve')}>
                                        <Check size={14} /> Approve
                                    </Button>
                                    <Button size="sm" variant="ghost" onClick={() => decide(p.username, 'decline')}>
                                        <X size={14} />
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}

                {/* composer (TASK-139) */}
                {canPost && <GroupComposer groupSlug={live.slug} user={user} />}
                {!canPost && member === false && (
                    <Card>
                        <EmptyState
                            icon={Lock}
                            title="Members can post here"
                            description={live.privacy === 'private' ? 'Request to join (or get invited) to participate.' : 'Join the group to start the discussion.'}
                        />
                    </Card>
                )}

                {/* feed */}
                {items.length === 0 ? (
                    <Card>
                        <EmptyState icon={Inbox} title="No posts yet" description={canPost ? 'Be the first to post in this group.' : 'Posts will appear here.'} />
                    </Card>
                ) : (
                    items.map((post) => <PostCard key={post.id} post={post} />)
                )}
                {cursor && (
                    <div className="text-center">
                        <Button variant="secondary" onClick={loadMore}>Load older posts</Button>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}

/** Members preview + about card, used as AppLayout.rightOverride. */
export function GroupSideCards({ group, members }: { group: Group; members: BriefUser[] }) {
    return (
        <div className="space-y-4">
            <Card padded={false}>
                <CardHeader className="border-b border-line px-5 py-3.5">
                    <CardTitle>Members · {group.members_count.toLocaleString()}</CardTitle>
                </CardHeader>
                <ul className="divide-y divide-line/70">
                    {members.slice(0, 10).map((m) => (
                        <li key={m.id}>
                            <Link href={`/u/${m.username}`} className="flex items-center gap-3 px-5 py-2.5 transition hover:bg-accent-soft/50">
                                <Avatar src={m.avatar_url} name={m.name} size="sm" />
                                <div className="min-w-0">
                                    <p className="truncate text-sm font-bold text-ink">{m.name}</p>
                                    <p className="truncate text-xs text-ink-soft">@{m.username}</p>
                                </div>
                            </Link>
                        </li>
                    ))}
                </ul>
                <div className="border-t border-line px-5 py-2.5">
                    <Link href={`/g/${group.slug}/members`} className="text-sm font-bold text-primary hover:underline">
                        See all members
                    </Link>
                </div>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>About</CardTitle>
                </CardHeader>
                <p className="whitespace-pre-line text-sm text-ink-soft">{group.description || 'No description yet.'}</p>
                <dl className="mt-3 space-y-1 text-xs text-ink-soft">
                    <div className="flex items-center gap-2">
                        <dt className="font-bold text-ink">Created</dt>
                        <dd>{timeAgo(group.created_at)}</dd>
                    </div>
                    {group.category && (
                        <div className="flex items-center gap-2">
                            <dt className="font-bold text-ink">Category</dt>
                            <dd className="capitalize">{group.category}</dd>
                        </div>
                    )}
                </dl>
            </Card>
        </div>
    );
}
