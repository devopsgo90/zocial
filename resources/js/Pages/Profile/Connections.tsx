import AppLayout from '@/Components/Layout/AppLayout';
import PersonCard from '@/Components/Social/PersonCard';
import { Pager } from '@/Pages/Friends/Index';
import Avatar from '@/Components/UI/Avatar';
import Card from '@/Components/UI/Card';
import { EmptyState } from '@/Components/UI/Icon';
import { Input } from '@/Components/UI/Input';
import Tabs from '@/Components/UI/Tabs';
import { router, usePage } from '@inertiajs/react';
import { Link } from '@inertiajs/react';
import { Users } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { SharedProps, UsersPage } from '@/Types';

interface Owner {
    id: number;
    name: string;
    username: string;
    avatar_url: string | null;
    is_self: boolean;
}

interface Props {
    owner: Owner;
    tab: 'friends' | 'followers' | 'following';
    counts: { friends: number; followers: number; following: number };
    q: string;
    users: UsersPage;
}

/** TASK-111: friends / followers / following lists on any profile. */
export default function ProfileConnections({ owner, tab, counts, q: initialQ, users }: Props) {
    const page = usePage<SharedProps & { q?: string }>();
    const [q, setQ] = useState(String(page.props.q ?? ''));

    useEffect(() => {
        const t = setTimeout(() => {
            if (q !== String(page.props.q ?? '')) {
                router.get(`/u/${owner.username}/${tab}`, q ? { q } : {}, { preserveState: true, replace: true });
            }
        }, 350);
        return () => clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [q, tab]);

    const switchTab = (next: string) => router.get(`/u/${owner.username}/${next}`, q ? { q } : {});

    const title = tab === 'friends' ? 'Friends' : tab === 'followers' ? 'Followers' : 'Following';

    return (
        <AppLayout>
            <div className="mx-auto max-w-3xl space-y-4">
                <Card className="flex items-center gap-3">
                    <Avatar src={owner.avatar_url} name={owner.name} size="md" />
                    <div>
                        <h1 className="font-extrabold text-ink">
                            {owner.name}&apos;s {title.toLowerCase()}
                        </h1>
                        <Link href={`/u/${owner.username}`} className="text-xs text-primary hover:underline">
                            View profile
                        </Link>
                    </div>
                </Card>

                <Card padded={false}>
                    <Tabs
                        variant="pill"
                        active={tab}
                        onChange={switchTab}
                        tabs={[
                            { id: 'friends', label: 'Friends', count: counts.friends },
                            { id: 'followers', label: 'Followers', count: counts.followers },
                            { id: 'following', label: 'Following', count: counts.following },
                        ]}
                    />

                    <div className="p-4">
                        {tab === 'friends' && (
                            <Input
                                icon={Users}
                                placeholder="Search…"
                                value={q}
                                onChange={(e) => setQ(e.target.value)}
                                aria-label="Search connections"
                            />
                        )}

                        {users.data.length === 0 ? (
                            <EmptyState
                                icon={Users}
                                title={`No ${title.toLowerCase()} ${q ? 'found' : 'yet'}`}
                                description={
                                    tab === 'following'
                                        ? `${owner.name} hasn't followed anyone yet.`
                                        : tab === 'followers'
                                          ? 'No one has followed them yet.'
                                          : 'No friends to show here yet.'
                                }
                            />
                        ) : (
                            <div className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                {users.data.map((p) => (
                                    <PersonCard
                                        key={p.id}
                                        person={p}
                                        showFollowers={tab !== 'friends'}
                                        footer={
                                            tab === 'followers' && p.mutual_count > 0 ? (
                                                <p className="mt-2 text-center text-xs text-ink-soft">
                                                    Follows {p.mutual_count} of your friends
                                                </p>
                                            ) : undefined
                                        }
                                    />
                                ))}
                            </div>
                        )}

                        <Pager page={users.current_page} last={users.last_page} href={`/u/${owner.username}/${tab}`} params={q ? { q } : undefined} />
                    </div>
                </Card>
            </div>
        </AppLayout>
    );
}
