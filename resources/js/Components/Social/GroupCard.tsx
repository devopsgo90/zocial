import { Link, router } from '@inertiajs/react';
import { Check, Lock, Users } from 'lucide-react';
import { useState } from 'react';
import Avatar from '@/Components/UI/Avatar';
import Button from '@/Components/UI/Button';
import Card from '@/Components/UI/Card';
import { jsonRequest } from '@/Utils/api';
import type { Group } from '@/Types';

/** TASK-140: group card for discovery grids + search Groups tab. */
export default function GroupCard({ group, onChanged }: { group: Group; onChanged?: () => void }) {
    const [busy, setBusy] = useState(false);

    async function join() {
        setBusy(true);
        try {
            await jsonRequest<{ status: string }>(`/g/${group.slug}/join`);
            onChanged ? onChanged() : router.reload({ only: ['groups'] });
        } catch {
            /* flash surfaces errors */
        } finally {
            setBusy(false);
        }
    }

    return (
        <Card padded={false} className="overflow-hidden transition hover:shadow-pop">
            <Link href={`/g/${group.slug}`}>
                <div className="h-20 w-full bg-gradient-to-br from-accent to-accent-soft">
                    {group.cover_url && (
                        <img src={group.cover_url} alt="" className="h-full w-full object-cover" loading="lazy" />
                    )}
                </div>
            </Link>
            <div className="-mt-6 px-4 pb-4">
                <Link href={`/g/${group.slug}`} className="inline-block">
                    <Avatar src={group.avatar_url} name={group.name} size="lg" className="ring-4 ring-white" />
                </Link>
                <Link
                    href={`/g/${group.slug}`}
                    className="mt-1.5 line-clamp-1 block font-bold text-ink hover:text-primary-dark"
                >
                    {group.name}
                </Link>
                <p className="mt-0.5 line-clamp-2 min-h-[2.4em] text-xs text-ink-soft">{group.description ?? 'No description yet.'}</p>

                <div className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs font-semibold text-ink-soft">
                    <span className="inline-flex items-center gap-1">
                        <Users size={13} /> {group.members_count.toLocaleString()}
                    </span>
                    {group.privacy === 'private' ? (
                        <span className="inline-flex items-center gap-1">
                            <Lock size={13} /> Private
                        </span>
                    ) : (
                        <span>Public</span>
                    )}
                    {group.category && <span className="capitalize text-primary">{group.category}</span>}
                </div>

                <div className="mt-3">
                    {group.is_member ? (
                        <span className="inline-flex items-center gap-1.5 rounded-lg bg-accent-soft px-3 py-1.5 text-sm font-bold text-primary-deep">
                            <Check size={15} /> Joined
                        </span>
                    ) : group.my_role === 'pending' ? (
                        <span className="inline-flex items-center rounded-lg bg-surface px-3 py-1.5 text-sm font-bold text-ink-soft">
                            Requested
                        </span>
                    ) : (
                        <Button size="sm" onClick={join} loading={busy} className="w-full justify-center">
                            Join{group.privacy === 'private' ? ' · Request' : ''}
                        </Button>
                    )}
                </div>
            </div>
        </Card>
    );
}
