import AppLayout from '@/Components/Layout/AppLayout';
import PersonActions from '@/Components/Social/PersonActions';
import Avatar from '@/Components/UI/Avatar';
import Card from '@/Components/UI/Card';
import { EmptyState } from '@/Components/UI/Icon';
import Tabs from '@/Components/UI/Tabs';
import { Link } from '@inertiajs/react';
import { Inbox, UserPlus } from 'lucide-react';
import { useState } from 'react';
import timeAgo from '@/Utils/timeAgo';
import type { RequestPerson } from '@/Types';

interface Props {
    received: RequestPerson[];
    sent: RequestPerson[];
}

/** TASK-109: received / sent friend requests with accept / reject / cancel. */
export default function FriendRequests({ received, sent }: Props) {
    const [tab, setTab] = useState<'received' | 'sent'>('received');

    const rows = tab === 'received' ? received : sent;

    return (
        <AppLayout>
            <div className="mx-auto max-w-2xl space-y-4">
                <h1 className="flex items-center gap-2 text-xl font-extrabold text-ink">
                    <UserPlus size={22} className="text-primary" /> Friend requests
                </h1>

                <Card padded={false}>
                    <Tabs
                        variant="underline"
                        active={tab}
                        onChange={(id) => setTab(id as 'received' | 'sent')}
                        tabs={[
                            { id: 'received', label: 'Received', count: received.length },
                            { id: 'sent', label: 'Sent', count: sent.length },
                        ]}
                    />

                    <div className="p-4">
                        {rows.length === 0 ? (
                            <EmptyState
                                icon={Inbox}
                                title={tab === 'received' ? 'No pending requests' : 'No requests sent'}
                                description={
                                    tab === 'received'
                                        ? 'When someone adds you, their request lands here.'
                                        : 'Find people via search or the suggestions widget.'
                                }
                            />
                        ) : (
                            <ul className="divide-y divide-line/70">
                                {rows.map((r) => (
                                    <li key={r.friendship_id} className="flex flex-wrap items-center gap-3 py-3">
                                        <Link href={`/u/${r.username}`}>
                                            <Avatar src={r.avatar_url} name={r.name} size="lg" />
                                        </Link>
                                        <div className="min-w-0 flex-1">
                                            <Link href={`/u/${r.username}`} className="block truncate font-bold text-ink hover:text-primary-dark">
                                                {r.name}
                                            </Link>
                                            <p className="truncate text-xs text-ink-soft">@{r.username}</p>
                                            <p className="mt-0.5 text-xs text-ink-soft">
                                                {timeAgo(r.requested_at)}
                                                {r.mutual_count > 0 && <> · {r.mutual_count} mutual friend{r.mutual_count === 1 ? '' : 's'}</>}
                                            </p>
                                        </div>
                                        <PersonActions
                                            person={{
                                                id: r.id,
                                                username: r.username,
                                                friend_status: tab === 'received' ? 'pending_received' : 'pending_sent',
                                                friendship_id: r.friendship_id,
                                                is_following: r.is_following,
                                                is_self: false,
                                            }}
                                            withFollow={false}
                                        />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </Card>
            </div>
        </AppLayout>
    );
}
