import AppLayout from '@/Components/Layout/AppLayout';
import Avatar from '@/Components/UI/Avatar';
import Button from '@/Components/UI/Button';
import Card from '@/Components/UI/Card';
import { EmptyState } from '@/Components/UI/Icon';
import Modal from '@/Components/UI/Modal';
import { Input } from '@/Components/UI/Input';
import { jsonRequest } from '@/Utils/api';
import timeAgo from '@/Utils/timeAgo';
import { usePage, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, MessageCirclePlus, MessagesSquare, Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { Conversation, SharedProps } from '@/Types';

interface Props {
    conversations: { data: Conversation[]; current_page: number; last_page: number; total: number };
    q: string;
    unreadTotal: number;
}

interface PickUser {
    id: number;
    name: string;
    username: string;
    avatar_url: string | null;
    online: boolean;
}

/** TASK-120 + 126: inbox with unread badges, search, and compose modal. */
export default function MessagesIndex({ conversations, q: serverQ, unreadTotal }: Props) {
    const page = usePage<SharedProps & { q?: string }>();
    const [q, setQ] = useState(String(page.props.q ?? ''));

    const [composeOpen, setComposeOpen] = useState(false);
    const [pick, setPick] = useState('');
    const [people, setPeople] = useState<PickUser[]>([]);

    useEffect(() => {
        const t = setTimeout(() => {
            if (q !== String(page.props.q ?? '')) {
                router.get('/messages', q ? { q } : {}, { preserveState: true, replace: true });
            }
        }, 350);
        return () => clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [q]);

    useEffect(() => {
        if (!composeOpen) return;
        let cancel = false;
        const t = setTimeout(() => {
            jsonRequest<{ data: PickUser[] }>(`/messages/search?q=${encodeURIComponent(pick)}`)
                .then((r) => !cancel && setPeople(r.data))
                .catch(() => undefined);
        }, 250);
        return () => {
            cancel = true;
            clearTimeout(t);
        };
    }, [composeOpen, pick]);

    return (
        <AppLayout>
            <div className="mx-auto max-w-2xl space-y-4">
                <header className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="flex items-center gap-2 text-xl font-extrabold text-ink">
                        <MessagesSquare size={22} className="text-primary" /> Messages
                        {unreadTotal > 0 && (
                            <span className="rounded-full bg-primary px-2 py-0.5 text-xs font-bold text-white">{unreadTotal} new</span>
                        )}
                    </h1>
                    <Button size="sm" onClick={() => setComposeOpen(true)}>
                        <MessageCirclePlus size={15} /> New message
                    </Button>
                </header>

                <Input
                    icon={Search}
                    placeholder="Search conversations…"
                    value={q}
                    onChange={(e) => setQ(e.target.value)}
                    aria-label="Search conversations"
                />

                {conversations.data.length === 0 ? (
                    <Card>
                        <EmptyState
                            icon={MessagesSquare}
                            title={serverQ ? 'No conversations match' : 'No conversations yet'}
                            description="Message friends from their profile or use New message to start a chat."
                        />
                    </Card>
                ) : (
                    <Card padded={false} className="divide-y divide-line/70">
                        {conversations.data.map((c) => (
                            <button
                                key={c.id}
                                type="button"
                                onClick={() => router.visit(`/messages/${c.id}`)}
                                className={`flex w-full items-center gap-3 px-4 py-3 text-left transition hover:bg-accent-soft/40 ${c.unread_count > 0 ? 'bg-accent-soft/20' : ''}`}
                            >
                                <span className="relative shrink-0">
                                    <Avatar src={c.other_user?.avatar_url} name={c.other_user?.name ?? '?'} size="md" />
                                    {c.other_user?.online && (
                                        <span className="absolute -bottom-0.5 -right-0.5 h-3 w-3 rounded-full border-2 border-white bg-green-500" aria-label="Online" />
                                    )}
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="flex items-baseline justify-between gap-2">
                                        <span className={`truncate ${c.unread_count > 0 ? 'font-extrabold text-ink' : 'font-bold text-ink'}`}>
                                            {c.other_user?.name}
                                        </span>
                                        <span className="shrink-0 text-xs text-ink-soft">{timeAgo(c.last_message_at)}</span>
                                    </span>
                                    <span className="mt-0.5 flex items-center justify-between gap-2">
                                        <span className={`block truncate text-sm ${c.unread_count > 0 ? 'font-semibold text-ink' : 'text-ink-soft'}`}>
                                            {c.last_message_sender === 'me' && c.last_message ? 'You: ' : ''}
                                            {c.last_message ?? 'No messages yet'}
                                        </span>
                                        {c.unread_count > 0 && (
                                            <span className="flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-primary px-1 text-[10px] font-bold text-white">
                                                {c.unread_count}
                                            </span>
                                        )}
                                    </span>
                                </span>
                            </button>
                        ))}
                    </Card>
                )}

                {conversations.last_page > 1 && (
                    <nav className="flex items-center justify-center gap-3 text-sm" aria-label="Conversations pages">
                        <button
                            type="button"
                            disabled={conversations.current_page <= 1}
                            onClick={() => router.get('/messages', { page: conversations.current_page - 1, q: q || '' }, { preserveState: true })}
                            className="rounded-lg border border-line bg-white p-2 disabled:opacity-40"
                        >
                            <ChevronLeft size={16} />
                        </button>
                        <span className="text-ink-soft">
                            {conversations.current_page} / {conversations.last_page}
                        </span>
                        <button
                            type="button"
                            disabled={conversations.current_page >= conversations.last_page}
                            onClick={() => router.get('/messages', { page: conversations.current_page + 1, q: q || '' }, { preserveState: true })}
                            className="rounded-lg border border-line bg-white p-2 disabled:opacity-40"
                        >
                            <ChevronRight size={16} />
                        </button>
                    </nav>
                )}
            </div>

            <Modal show={composeOpen} onClose={() => setComposeOpen(false)} title="New message">
                <Input
                    icon={Search}
                    autoFocus
                    placeholder="Search people…"
                    value={pick}
                    onChange={(e) => setPick(e.target.value)}
                />
                <ul className="mt-3 max-h-72 divide-y divide-line/60 overflow-y-auto">
                    {people.length === 0 && <li className="py-4 text-center text-sm text-ink-soft">No people found.</li>}
                    {people.map((p) => (
                        <li key={p.id}>
                            <button
                                type="button"
                                onClick={() => {
                                    setComposeOpen(false);
                                    router.visit(`/messages/new/${p.username}`);
                                }}
                                className="flex w-full items-center gap-3 py-2.5 text-left hover:bg-accent-soft/40"
                            >
                                <Avatar src={p.avatar_url} name={p.name} size="sm" />
                                <span className="min-w-0">
                                    <span className="block truncate text-sm font-bold text-ink">{p.name}</span>
                                    <span className="block truncate text-xs text-ink-soft">@{p.username}</span>
                                </span>
                                {p.online && <span className="ml-auto h-2.5 w-2.5 rounded-full bg-green-500" aria-label="Online" />}
                            </button>
                        </li>
                    ))}
                </ul>
            </Modal>
        </AppLayout>
    );
}
