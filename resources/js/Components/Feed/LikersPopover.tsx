import { useEffect, useState } from 'react';
import Avatar from '@/Components/UI/Avatar';
import { jsonRequest } from '@/Utils/api';

type Liker = { id: number; name: string; username: string; avatar_url: string | null };

type Payload = { total: number; you_liked: boolean; users: Liker[] };

/**
 * Content panel for the "who liked" popover (TASK-283). The open/close and
 * outside-click/Esc handling live in the shared <Dropdown>; this panel owns
 * fetching and rendering the likers list plus the footer toggle for the
 * viewer's own like.
 */
export default function LikersPanel({
    url,
    liked,
    myId,
    onToggleLike,
}: {
    url: string;
    liked: boolean;
    myId?: number | null;
    onToggleLike: () => void;
}) {
    const [users, setUsers] = useState<Liker[] | null>(null);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        let cancelled = false;
        setUsers(null);
        setError(null);
        jsonRequest<Payload>(url, 'GET')
            .then((d) => {
                if (!cancelled) setUsers(d.users);
            })
            .catch(() => {
                if (!cancelled) setError('Gagal memuat daftar like.');
            });

        return () => {
            cancelled = true;
        };
    }, [url]);

    return (
        <div className="min-w-64">
            <p className="px-3 pb-1.5 text-sm font-bold text-ink">Liked by</p>

            <div className="max-h-64 overflow-y-auto">
                {!users && !error && <p className="px-3 py-2 text-xs text-ink-soft">Loading…</p>}
                {error && <p className="px-3 py-2 text-xs text-red-600 dark:text-red-400">{error}</p>}
                {users && users.length === 0 && !error && (
                    <p className="px-3 py-2 text-xs text-ink-soft">Belum ada yang menyukai.</p>
                )}
                {users?.map((u) => (
                    <div key={u.id} className="flex items-center gap-2 px-3 py-1.5">
                        <Avatar src={u.avatar_url} name={u.name} size="sm" />
                        <div className="min-w-0 flex-1">
                            <p className="truncate text-sm font-semibold text-ink">
                                {u.name}
                                {u.id === myId && (
                                    <span className="ml-1 text-xs font-normal text-ink-soft">(kamu)</span>
                                )}
                            </p>
                            <p className="truncate text-xs text-ink-soft">@{u.username}</p>
                        </div>
                    </div>
                ))}
            </div>

            <div className="mt-1 border-t border-line">
                <button
                    type="button"
                    onClick={onToggleLike}
                    className={`w-full px-3 py-2 text-left text-sm font-semibold transition active:scale-[.99] ${
                        liked
                            ? 'text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-950'
                            : 'text-primary-dark hover:bg-accent-soft'
                    }`}
                >
                    {liked ? 'Hapus like saya' : 'Suka'}
                </button>
            </div>
        </div>
    );
}

