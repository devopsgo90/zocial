import Button from '@/Components/UI/Button';
import Modal from '@/Components/UI/Modal';
import { useToast } from '@/Components/UI/Toast';
import { jsonRequest } from '@/Utils/api';
import { router } from '@inertiajs/react';
import { UserCheck, UserPlus, UserX } from 'lucide-react';
import { useState } from 'react';
import type { Person } from '@/Types';

interface Props {
    person: Pick<Person, 'id' | 'username' | 'friend_status' | 'friendship_id' | 'is_following' | 'is_self'>;
    size?: 'sm' | 'md';
    /** Show the Follow button alongside friend actions. */
    withFollow?: boolean;
}

/**
 * Phase 8 relationship controls: add / cancel / accept / reject / unfriend / follow.
 * All mutations are JSON fetches + router.reload() so the server stays the source
 * of truth for statuses (TASK-104..110, 118).
 */
export default function PersonActions({ person, size = 'sm', withFollow = true }: Props) {
    const toast = useToast();
    const [busy, setBusy] = useState<string | null>(null);
    const [confirmUnfriend, setConfirmUnfriend] = useState(false);
    const [following, setFollowing] = useState(person.is_following);

    function reload() {
        router.reload();
    }

    async function act(kind: string, fn: () => Promise<unknown>, ok: string) {
        setBusy(kind);
        try {
            await fn();
            toast.push('success', ok);
            reload();
        } catch (e) {
            toast.push('error', e instanceof Error ? e.message : 'Something went wrong.');
        } finally {
            setBusy(null);
        }
    }

    if (person.is_self) return null;

    switch (person.friend_status) {
        case 'friends':
            return (
                <div className="flex flex-wrap gap-2">
                    <Button
                        size={size}
                        variant="outline"
                        loading={busy === 'unfriend'}
                        onClick={() => setConfirmUnfriend(true)}
                    >
                        <UserX size={14} /> Friends
                    </Button>
                    <LinkMessage username={person.username} />
                    <Modal show={confirmUnfriend} onClose={() => setConfirmUnfriend(false)} title="Remove friend?" maxWidth="sm">
                        <p className="text-sm text-ink-soft">
                            You and this person will no longer see each other&apos;s friends-only posts in feeds.
                        </p>
                        <div className="mt-5 flex justify-end gap-2">
                            <Button variant="ghost" onClick={() => setConfirmUnfriend(false)}>
                                Keep friend
                            </Button>
                            <Button
                                variant="danger"
                                loading={busy === 'unfriend-yes'}
                                onClick={() => {
                                    setConfirmUnfriend(false);
                                    void act('unfriend-yes', () => jsonRequest(`/friends/${person.username}`, 'DELETE'), 'Unfriended.');
                                }}
                            >
                                Unfriend
                            </Button>
                        </div>
                    </Modal>
                </div>
            );

        case 'pending_sent':
            return (
                <div className="flex flex-wrap gap-2">
                    <Button
                        size={size}
                        variant="outline"
                        loading={busy === 'cancel'}
                        onClick={() =>
                            void act('cancel', () => jsonRequest(`/friends/requests/${person.friendship_id}`, 'DELETE'), 'Request cancelled.')
                        }
                    >
                        <UserX size={14} /> Cancel request
                    </Button>
                </div>
            );

        case 'pending_received':
            return (
                <div className="flex flex-wrap gap-2">
                    <Button
                        size={size}
                        loading={busy === 'accept'}
                        onClick={() =>
                            void act('accept', () => jsonRequest(`/friends/requests/${person.friendship_id}`, 'PATCH', { action: 'accept' }), 'You are now friends.')
                        }
                    >
                        <UserCheck size={14} /> Confirm
                    </Button>
                    <Button
                        size={size}
                        variant="outline"
                        loading={busy === 'reject'}
                        onClick={() =>
                            void act('reject', () => jsonRequest(`/friends/requests/${person.friendship_id}`, 'DELETE'), 'Request removed.')
                        }
                    >
                        <UserX size={14} /> Delete
                    </Button>
                </div>
            );

        default:
            return (
                <div className="flex flex-wrap gap-2">
                    <Button
                        size={size}
                        loading={busy === 'add'}
                        onClick={() =>
                            void act('add', () => jsonRequest('/friends/requests', 'POST', { receiver_id: person.id }), 'Friend request sent.')
                        }
                    >
                        <UserPlus size={14} /> Add friend
                    </Button>
                    {withFollow && (
                        <Button
                            size={size}
                            variant={following ? 'outline' : 'secondary'}
                            loading={busy === 'follow'}
                            onClick={() => {
                                const next = !following;
                                setFollowing(next);
                                void act('follow', () => jsonRequest(`/users/${person.username}/follow`, next ? 'POST' : 'DELETE'), next ? 'Following.' : 'Unfollowed.');
                            }}
                        >
                            {following ? 'Following' : 'Follow'}
                        </Button>
                    )}
                </div>
            );
    }
}

/** Opens (or creates) the 1:1 conversation with this user. */
export function LinkMessage({ username }: { username: string }) {
    return (
        <Button size="sm" variant="secondary" onClick={() => router.visit(`/messages/new/${username}`)}>
            Message
        </Button>
    );
}
