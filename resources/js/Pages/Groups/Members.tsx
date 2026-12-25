import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ArrowLeftRight, Check, Crown, ShieldOff, UserPlus, Users, X } from 'lucide-react';
import AppLayout from '@/Components/Layout/AppLayout';
import Avatar from '@/Components/UI/Avatar';
import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import Card, { CardHeader, CardTitle } from '@/Components/UI/Card';
import { EmptyState } from '@/Components/UI/Icon';
import { Input } from '@/Components/UI/Input';
import { Pager } from '@/Pages/Friends/Index';
import { jsonRequest } from '@/Utils/api';
import timeAgo from '@/Utils/timeAgo';
import type { AuthUser, Group, SharedProps } from '@/Types';

interface MemberRow {
    id: number;
    user: AuthUser;
    role: 'owner' | 'admin' | 'moderator' | 'member';
    joined_at: string | null;
}

interface PageMembers {
    data: MemberRow[];
    current_page: number;
    last_page: number;
    total: number;
}

interface Props {
    group: Group;
    members: PageMembers;
    pendingRequests: (AuthUser & { membership_id: number; requested_at?: string })[];
    isManager: boolean;
    myRole: string | null;
}

const roleTone: Record<string, 'primary' | 'warning' | 'neutral'> = {
    owner: 'primary',
    admin: 'warning',
    moderator: 'warning',
    member: 'neutral',
};

/** TASK-137: member list + admin panel (approve, roles, remove, transfer, invite). */
export default function GroupMembers({ group, members, pendingRequests, isManager, myRole }: Props) {
    const page = usePage<SharedProps>();
    const me = page.props.auth.user as AuthUser;
    const [busyId, setBusyId] = useState<number | null>(null);
    const [inviteName, setInviteName] = useState('');
    const [inviteError, setInviteError] = useState<string | null>(null);

    const isOwner = myRole === 'owner';
    const canPromote = myRole === 'owner' || myRole === 'admin';

    async function act(path: string, body?: Record<string, unknown>, method = 'PATCH') {
        if (busyId !== null) return;
        try {
            await jsonRequest(path, method, body);
            router.reload();
        } catch (e) {
            setInviteError((e as Error).message);
        }
    }

    async function memberAction(m: MemberRow, action: string) {
        setBusyId(m.id);
        try {
            await act(`/g/${group.slug}/members/${m.user.username}`, { action });
        } finally {
            setBusyId(null);
        }
    }

    async function remove(m: MemberRow) {
        if (!window.confirm(`Remove ${m.user.name} from ${group.name}?`)) return;
        setBusyId(m.id);
        try {
            await act(`/g/${group.slug}/members/${m.user.username}`, undefined, 'DELETE');
        } finally {
            setBusyId(null);
        }
    }

    async function transfer(m: MemberRow) {
        if (!window.confirm(`Transfer ownership of ${group.name} to ${m.user.name}? You will become an admin.`)) return;
        setBusyId(m.id);
        try {
            await act(`/g/${group.slug}/transfer`, { user_id: m.id }, 'POST');
        } finally {
            setBusyId(null);
        }
    }

    async function invite(e: React.FormEvent) {
        e.preventDefault();
        setInviteError(null);
        try {
            await act(`/g/${group.slug}/invite`, { username: inviteName.trim() }, 'POST');
            setInviteName('');
        } catch (err) {
            setInviteError('Could not invite that user. Check the username.');
        }
    }

    function actionsFor(m: MemberRow) {
        if (!isManager || m.user.id === me.id || m.role === 'owner') return null;
        const outranked =
            m.role === 'admin' ? isOwner : m.role === 'moderator' ? canPromote : true;
        return (
            <span className="flex flex-wrap items-center justify-end gap-1.5">
                {canPromote && outranked && m.role !== 'admin' && (
                    <Button size="sm" variant="secondary" disabled={busyId === m.id} onClick={() => memberAction(m, 'promote_admin')}>
                        Make admin
                    </Button>
                )}
                {canPromote && outranked && m.role !== 'moderator' && (
                    <Button size="sm" variant="ghost" disabled={busyId === m.id} onClick={() => memberAction(m, 'promote_moderator')}>
                        Make mod
                    </Button>
                )}
                {canPromote && outranked && (m.role === 'admin' || m.role === 'moderator') && (
                    <Button size="sm" variant="ghost" disabled={busyId === m.id} onClick={() => memberAction(m, 'demote')}>
                        <ShieldOff size={14} /> Demote
                    </Button>
                )}
                {outranked && (
                    <Button size="sm" variant="ghost" disabled={busyId === m.id} onClick={() => remove(m)} aria-label={`Remove ${m.user.name}`}>
                        <X size={14} className="text-red-600" />
                    </Button>
                )}
                {isOwner && (
                    <Button size="sm" variant="ghost" disabled={busyId === m.id} onClick={() => transfer(m)} title="Transfer ownership">
                        <ArrowLeftRight size={14} />
                    </Button>
                )}
            </span>
        );
    }

    return (
        <AppLayout showRight={false}>
            <div className="mx-auto max-w-3xl space-y-4">
                <nav className="text-sm">
                    <Link href={`/g/${group.slug}`} className="font-bold text-primary hover:underline">
                        ← {group.name}
                    </Link>
                </nav>

                <h1 className="flex items-center gap-2 text-xl font-extrabold text-ink">
                    <Users size={22} className="text-primary" /> Members · {group.members_count.toLocaleString()}
                </h1>

                {isManager && pendingRequests.length > 0 && (
                    <Card className="border-accent/40">
                        <CardHeader>
                            <CardTitle>
                                Pending requests <Badge>{pendingRequests.length}</Badge>
                            </CardTitle>
                        </CardHeader>
                        <ul className="divide-y divide-line/70">
                            {pendingRequests.map((p) => (
                                <li key={p.id} className="flex items-center gap-3 py-2.5">
                                    <Avatar src={p.avatar_url} name={p.name} size="sm" />
                                    <div className="min-w-0 flex-1">
                                        <Link href={`/u/${p.username}`} className="block truncate text-sm font-bold text-ink hover:text-primary-dark">{p.name}</Link>
                                        <p className="text-xs text-ink-soft">@{p.username}{p.requested_at ? ` · requested ${timeAgo(p.requested_at)}` : ''}</p>
                                    </div>
                                    <Button size="sm" onClick={() => act(`/g/${group.slug}/members/${p.username}`, { action: 'approve' })}>
                                        <Check size={14} /> Approve
                                    </Button>
                                    <Button size="sm" variant="ghost" onClick={() => act(`/g/${group.slug}/members/${p.username}`, { action: 'decline' })}>
                                        <X size={14} />
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}

                {isManager && (
                    <Card>
                        <CardHeader>
                            <CardTitle>Invite by username</CardTitle>
                            <UserPlus size={16} className="text-primary" />
                        </CardHeader>
                        <form onSubmit={invite} className="flex items-start gap-2">
                            <div className="flex-1">
                                <Input value={inviteName} onChange={(e) => setInviteName(e.target.value)} placeholder="e.g. budi_s" aria-label="Username to invite" error={inviteError ?? undefined} />
                            </div>
                            <Button type="submit" disabled={!inviteName.trim()}>Invite</Button>
                        </form>
                        <p className="mt-1.5 text-xs text-ink-soft">Invited users join instantly, even in private groups.</p>
                    </Card>
                )}

                <Card padded={false}>
                    {members.data.length === 0 ? (
                        <EmptyState icon={Users} title="No members" description="Membership rows live here once people join." />
                    ) : (
                        <ul className="divide-y divide-line/70">
                            {members.data.map((m) => (
                                <li key={m.id} className="flex items-center gap-3 px-5 py-3">
                                    <Link href={`/u/${m.user.username}`}>
                                        <Avatar src={m.user.avatar_url} name={m.user.name} size="md" />
                                    </Link>
                                    <div className="min-w-0 flex-1">
                                        <Link href={`/u/${m.user.username}`} className="flex items-center gap-1.5 truncate text-sm font-bold text-ink hover:text-primary-dark">
                                            {m.user.name}
                                            {m.role === 'owner' && <Crown size={14} className="text-amber-500" />}
                                        </Link>
                                        <p className="text-xs text-ink-soft">
                                            @{m.user.username}
                                            {m.role !== 'member' && (
                                                <> · <Badge tone={roleTone[m.role]} className="capitalize">{m.role}</Badge></>
                                            )}
                                            {m.joined_at && <> · joined {timeAgo(m.joined_at)}</>}
                                        </p>
                                    </div>
                                    {m.user.id === me.id ? (
                                        <span className="text-xs font-bold text-ink-soft">You</span>
                                    ) : (
                                        actionsFor(m)
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    <div className="border-t border-line">
                        <Pager page={members.current_page} last={members.last_page} />
                    </div>
                </Card>
            </div>
        </AppLayout>
    );
}
