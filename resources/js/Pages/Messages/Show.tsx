import AppLayout from '@/Components/Layout/AppLayout';
import Avatar from '@/Components/UI/Avatar';
import Button from '@/Components/UI/Button';
import { jsonRequest } from '@/Utils/api';
import timeAgo from '@/Utils/timeAgo';
import { Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, Send } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { Conversation, Message } from '@/Types';

interface HistoryPage {
    data: Message[];
    oldest_id: number | null;
    has_more: boolean;
}

interface Props {
    conversation: Conversation;
    initialPage: HistoryPage;
}

function dayLabel(iso: string): string {
    const d = new Date(iso);
    const today = new Date();
    const yest = new Date(today);
    yest.setDate(today.getDate() - 1);
    if (d.toDateString() === today.toDateString()) return 'Today';
    if (d.toDateString() === yest.toDateString()) return 'Yesterday';
    return d.toLocaleDateString(undefined, { weekday: 'long', month: 'short', day: 'numeric' });
}

interface Pending extends Message {
    pending?: boolean;
    failed?: boolean;
}

/** TASK-121/122/123: thread with bubbles, date separators, scroll-up paging, optimistic send. */
export default function MessagesShow({ conversation, initialPage }: Props) {
    const other = conversation.other_user;

    const [messages, setMessages] = useState<Pending[]>(initialPage.data);
    const [oldest, setOldest] = useState<number | null>(initialPage.oldest_id);
    const [hasMore, setHasMore] = useState(initialPage.has_more);
    const [loadingOlder, setLoadingOlder] = useState(false);
    const [body, setBody] = useState('');
    const [sending, setSending] = useState(false);

    const bottomRef = useRef<HTMLDivElement>(null);
    const topSentinel = useRef<HTMLDivElement>(null);
    const listRef = useRef<HTMLDivElement>(null);
    const ids = useRef(new Set(initialPage.data.map((m) => m.id)));

    const merge = useCallback((incoming: Message[]) => {
        setMessages((prev) => {
            const fresh = incoming.filter((m) => !ids.current.has(m.id));
            if (fresh.length === 0) return prev;
            fresh.forEach((m) => ids.current.add(m.id));
            return [...prev, ...fresh].sort((a, b) => (a.id < b.id ? -1 : 1));
        });
    }, []);

    // auto-scroll to bottom on first load and when new messages arrive
    useEffect(() => {
        bottomRef.current?.scrollIntoView({ behavior: messages.length > 1 ? 'smooth' : 'auto' });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [messages.length]);

    const fetchLatest = useCallback(() => {
        jsonRequest<HistoryPage>(`/messages/${conversation.id}/history`)
            .then((r) => {
                const fresh = r.data.filter((m) => !ids.current.has(m.id));
                if (fresh.some((m) => !m.is_me)) {
                    void jsonRequest(`/messages/${conversation.id}/read`, 'PATCH');
                    router.reload({ only: ['unreadMessages'] });
                }
                merge(r.data);
            })
            .catch(() => undefined);
    }, [conversation.id, merge]);

    // TASK-125 (polling tier): while the thread is open, pull new messages
    useEffect(() => {
        const id = setInterval(() => document.visibilityState === 'visible' && fetchLatest(), 8_000);
        const onFocus = () => fetchLatest();
        window.addEventListener('focus', onFocus);
        document.addEventListener('visibilitychange', onFocus);
        return () => {
            clearInterval(id);
            window.removeEventListener('focus', onFocus);
            document.removeEventListener('visibilitychange', onFocus);
        };
    }, [fetchLatest]);

    // load older on scroll-up sentinel
    useEffect(() => {
        const el = topSentinel.current;
        if (!el || typeof IntersectionObserver === 'undefined') return;
        const obs = new IntersectionObserver((entries) => {
            if (!entries[0]?.isIntersecting || !hasMore || loadingOlder || oldest == null) return;
            setLoadingOlder(true);
            const prevHeight = listRef.current?.scrollHeight ?? 0;
            jsonRequest<HistoryPage>(`/messages/${conversation.id}/history?before=${oldest}`)
                .then((r) => {
                    setMessages((cur) => {
                        const older = r.data.filter((m) => !ids.current.has(m.id));
                        older.forEach((m) => ids.current.add(m.id));
                        return [...older, ...cur];
                    });
                    setOldest(r.oldest_id);
                    setHasMore(r.has_more);
                    requestAnimationFrame(() => {
                        if (listRef.current) listRef.current.scrollTop = listRef.current.scrollHeight - prevHeight;
                    });
                })
                .finally(() => setLoadingOlder(false));
        }, { root: listRef.current, rootMargin: '80px' });
        obs.observe(el);
        return () => obs.disconnect();
    }, [hasMore, loadingOlder, oldest, conversation.id]);

    function send() {
        const text = body.trim();
        if (!text || sending) return;
        setSending(true);
        const tempId = -Date.now();
        const optimistic: Pending = {
            id: tempId,
            conversation_id: conversation.id,
            sender: { id: 0, name: 'me', username: '' },
            body: text,
            is_me: true,
            created_at: new Date().toISOString(),
            read_at: null,
            pending: true,
        };
        setMessages((m) => [...m, optimistic]);
        setBody('');

        jsonRequest<{ message: Message }>(`/messages/${conversation.id}`, 'POST', { body: text })
            .then((res) => {
                setMessages((m) => m.map((x) => (x.id === tempId ? { ...res.message, pending: false } : x)));
                ids.current.add(res.message.id);
            })
            .catch(() => {
                setMessages((m) => m.map((x) => (x.id === tempId ? { ...x, failed: true } : x)));
            })
            .finally(() => setSending(false));
    }

    // group messages by day for separators
    const groups: { day: string; items: Pending[] }[] = [];
    for (const m of messages) {
        const day = dayLabel(m.created_at);
        const g = groups[groups.length - 1];
        if (g && g.day === day) g.items.push(m);
        else groups.push({ day, items: [m] });
    }

    const lastMine = [...messages].reverse().find((m) => m.is_me && !m.pending);

    return (
        <AppLayout showRight={false}>
            <div className="mx-auto flex h-[calc(100vh-140px)] max-w-2xl flex-col rounded-card border border-line/70 bg-white shadow-card md:h-[calc(100vh-120px)]">
                {/* header */}
                <header className="flex items-center gap-3 border-b border-line px-4 py-2.5">
                    <button type="button" onClick={() => router.visit('/messages')} className="rounded-full p-1.5 text-ink-soft hover:bg-accent-soft" aria-label="Back to inbox">
                        <ArrowLeft size={18} />
                    </button>
                    {other && (
                        <Link href={`/u/${other.username}`} className="flex min-w-0 items-center gap-2.5">
                            <span className="relative">
                                <Avatar src={other.avatar_url} name={other.name} size="sm" />
                                {other.online && <span className="absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2 border-white bg-green-500" />}
                            </span>
                            <span className="min-w-0">
                                <span className="block truncate text-sm font-bold text-ink">{other.name}</span>
                                <span className="block text-xs text-ink-soft">{other.online ? 'Online' : '@' + other.username}</span>
                            </span>
                        </Link>
                    )}
                </header>

                {/* thread */}
                <div ref={listRef} className="flex-1 space-y-4 overflow-y-auto px-4 py-4">
                    {hasMore && <div ref={topSentinel} className="h-2" aria-hidden />}
                    {loadingOlder && <p className="text-center text-xs text-ink-soft">Loading older messages…</p>}
                    {messages.length === 0 && !hasMore && (
                        <p className="py-10 text-center text-sm text-ink-soft">
                            Say hi to {other?.name ?? 'them'} — the first message starts the conversation.
                        </p>
                    )}

                    {groups.map((g) => (
                        <div key={g.day}>
                            <p className="my-2 text-center text-[11px] font-bold uppercase tracking-wide text-ink-soft">{g.day}</p>
                            <div className="space-y-1.5">
                                {g.items.map((m) => (
                                    <div key={m.id} className={`flex items-end gap-2 ${m.is_me ? 'justify-end' : 'justify-start'}`}>
                                        {!m.is_me && <Avatar src={m.sender.avatar_url} name={m.sender.name} size="xs" />}
                                        <div
                                            className={
                                                'max-w-[75%] rounded-2xl px-3.5 py-2 text-sm leading-relaxed ' +
                                                (m.is_me
                                                    ? 'rounded-br-md bg-primary text-white'
                                                    : 'rounded-bl-md bg-surface text-ink') +
                                                (m.pending ? ' opacity-60' : '') +
                                                (m.failed ? ' ring-2 ring-red-400 opacity-80' : '')
                                            }
                                        >
                                            <p className="whitespace-pre-wrap break-words">{m.body}</p>
                                            <span className={`mt-0.5 block text-right text-[10px] ${m.is_me ? 'text-white/70' : 'text-ink-soft'}`}>
                                                {timeAgo(m.created_at)}
                                                {m.pending && ' ·'}
                                                {m.failed && ' failed — retype'}
                                            </span>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    ))}
                    <div ref={bottomRef} />
                </div>

                {/* composer */}
                <form
                    className="flex items-end gap-2 border-t border-line p-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        send();
                    }}
                >
                    <textarea
                        value={body}
                        onChange={(e) => setBody(e.target.value)}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter' && !e.shiftKey) {
                                e.preventDefault();
                                send();
                            }
                        }}
                        rows={1}
                        maxLength={2000}
                        placeholder="Type a message…  (Enter to send, Shift+Enter for newline)"
                        aria-label="Message"
                        className="max-h-32 min-h-10 flex-1 resize-y rounded-2xl border border-line bg-surface px-4 py-2.5 text-sm text-ink placeholder:text-ink-soft/70 focus:border-primary focus:bg-white focus:outline-none focus:ring-2 focus:ring-accent/30"
                    />
                    <Button type="submit" aria-label="Send message" disabled={!body.trim()} loading={sending} className="!rounded-full !px-3.5">
                        <Send size={17} />
                    </Button>
                </form>

                {lastMine && lastMine.read_at && (
                    <p className="flex items-center justify-end gap-1 px-4 pb-1.5 text-[11px] text-ink-soft">
                        <Check size={12} className="text-green-600" /> Seen {timeAgo(lastMine.read_at)}
                    </p>
                )}
            </div>
        </AppLayout>
    );
}
