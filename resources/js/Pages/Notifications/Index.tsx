import AppLayout from '@/Components/Layout/AppLayout';
import Avatar from '@/Components/UI/Avatar';
import Button from '@/Components/UI/Button';
import Card from '@/Components/UI/Card';
import { EmptyState } from '@/Components/UI/Icon';
import { useToast } from '@/Components/UI/Toast';
import { jsonRequest } from '@/Utils/api';
import timeAgo from '@/Utils/timeAgo';
import { router, usePage } from '@inertiajs/react';
import {
    Bell,
    BellRing,
    CheckCheck,
    Eye,
    Heart,
    Mail,
    MessageCircle,
    Reply,
    Share2,
    UserCheck,
    UserPlus,
    Volume2,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import type { AppNotification, SharedProps } from '@/Types';

interface Props {
    notifications: { data: AppNotification[]; current_page: number; last_page: number; total: number };
    filter: 'all' | 'unread';
    unreadCount: number;
}

const iconFor: Record<AppNotification['type'], typeof Bell> = {
    friend_request: UserPlus,
    friend_accepted: UserCheck,
    post_liked: Heart,
    post_commented: MessageCircle,
    comment_replied: Reply,
    comment_liked: Heart,
    new_follower: Eye,
    post_shared: Share2,
    message_received: Mail,
    group_activity: Bell,
};

/** TASK-128/130/132: notifications feed + read-state ops + desktop alerts. */
export default function NotificationsIndex({ notifications, filter, unreadCount }: Props) {
    const page = usePage<SharedProps>();
    const toast = useToast();
    const [busy, setBusy] = useState<string | null>(null);
    const [sound, setSound] = useState<boolean>(() => localStorage.getItem('zocial.sound') !== 'off');
    const [perm, setPerm] = useState<NotificationPermission | 'unsupported'>(() =>
        typeof Notification === 'undefined' ? 'unsupported' : Notification.permission,
    );

    useEffect(() => {
        document.title = 'Notifications';
    }, []);

    function openRow(n: AppNotification) {
        setBusy(n.id);
        const finish = () => {
            setBusy(null);
            router.visit(n.url);
        };
        if (!n.read_at) {
            jsonRequest(`/notifications/${n.id}/read`, 'PATCH').then(finish).catch(finish);
        } else {
            finish();
        }
    }

    function toggleRead(n: AppNotification) {
        setBusy(n.id);
        jsonRequest<{ unread: number }>(`/notifications/${n.id}/read`, 'PATCH', n.read_at ? { action: 'unread' } : {})
            .then(() => router.reload({ only: ['notifications', 'unreadCount'] }))
            .catch(() => toast.push('error', 'Could not update notification.'))
            .finally(() => setBusy(null));
    }

    function markAll() {
        setBusy('all');
        jsonRequest<{ marked: number }>('/notifications/read-all', 'PATCH')
            .then(() => {
                toast.push('success', 'All caught up.');
                router.reload({ only: ['notifications', 'unreadCount'] });
            })
            .finally(() => setBusy(null));
    }

    return (
        <AppLayout>
            <div className="mx-auto max-w-2xl space-y-4">
                <header className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="flex items-center gap-2 text-xl font-extrabold text-ink">
                        <Bell size={22} className="text-primary" /> Notifications
                        {unreadCount > 0 && <span className="text-sm font-semibold text-ink-soft">({unreadCount} unread)</span>}
                    </h1>
                    <div className="flex gap-2">
                        {(['all', 'unread'] as const).map((f) => (
                            <Button
                                key={f}
                                size="sm"
                                variant={filter === f ? 'primary' : 'outline'}
                                onClick={() => router.get('/notifications', f === 'all' ? {} : { filter: f }, { preserveState: true })}
                            >
                                {f === 'all' ? 'All' : 'Unread'}
                            </Button>
                        ))}
                        {unreadCount > 0 && (
                            <Button size="sm" variant="secondary" loading={busy === 'all'} onClick={markAll}>
                                <CheckCheck size={15} /> Mark all read
                            </Button>
                        )}
                    </div>
                </header>

                {notifications.data.length === 0 ? (
                    <Card>
                        <EmptyState icon={BellRing} title={filter === 'unread' ? 'Nothing unread' : 'No notifications yet'} description="Likes, comments, friend requests and messages will show up here." />
                    </Card>
                ) : (
                    <Card padded={false} className="divide-y divide-line/70">
                        {notifications.data.map((n) => {
                            const Icon = iconFor[n.type] ?? Bell;
                            return (
                                <div
                                    key={n.id}
                                    className={`flex items-center gap-3 px-4 py-3 transition ${n.read_at ? '' : 'bg-accent-soft/30'}`}
                                >
                                    <button type="button" onClick={() => openRow(n)} className="flex min-w-0 flex-1 items-center gap-3 text-left">
                                        <span className="relative shrink-0">
                                            <Avatar src={n.actor?.avatar_url} name={n.actor?.name ?? 'Zocial'} size="md" />
                                            <span className="absolute -bottom-1 -right-1 flex h-5 w-5 items-center justify-center rounded-full border-2 border-white bg-primary text-white">
                                                <Icon size={10} />
                                            </span>
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block text-sm text-ink">
                                                <b>{n.actor?.name ?? 'Someone'}</b> {n.excerpt}
                                            </span>
                                            <span className="block text-xs text-ink-soft">{timeAgo(n.created_at)}</span>
                                        </span>
                                        {!n.read_at && <span className="h-2.5 w-2.5 shrink-0 rounded-full bg-primary" aria-label="Unread" />}
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => toggleRead(n)}
                                        disabled={busy === n.id}
                                        className="shrink-0 rounded-full p-1.5 text-ink-soft transition hover:bg-accent-soft hover:text-primary-deep"
                                        title={n.read_at ? 'Mark as unread' : 'Mark as read'}
                                    >
                                        <CheckCheck size={16} className={n.read_at ? 'opacity-50' : 'text-green-600'} />
                                    </button>
                                </div>
                            );
                        })}
                    </Card>
                )}

                {notifications.last_page > 1 && (
                    <nav className="flex items-center justify-center gap-2 text-sm" aria-label="Notification pages">
                        <Button size="sm" variant="outline" disabled={notifications.current_page <= 1} onClick={() => router.get('/notifications', { page: notifications.current_page - 1, ...(filter === 'unread' ? { filter } : {}) }, { preserveState: true })}>
                            ← Prev
                        </Button>
                        <span className="text-ink-soft">{notifications.current_page} / {notifications.last_page}</span>
                        <Button size="sm" variant="outline" disabled={notifications.current_page >= notifications.last_page} onClick={() => router.get('/notifications', { page: notifications.current_page + 1, ...(filter === 'unread' ? { filter } : {}) }, { preserveState: true })}>
                            Next →
                        </Button>
                    </nav>
                )}

                {/* TASK-132: desktop alert preferences (device-local) */}
                <Card className="space-y-2">
                    <h2 className="flex items-center gap-2 text-sm font-bold text-ink"><BellRing size={15} className="text-primary" /> Desktop alerts</h2>
                    <label className="flex items-center gap-2 text-sm text-ink-soft">
                        <input type="checkbox" checked={sound} onChange={(e) => { setSound(e.target.checked); localStorage.setItem('zocial.sound', e.target.checked ? 'on' : 'off'); }} />
                        <Volume2 size={14} /> Play a sound on new notifications
                    </label>
                    {perm !== 'unsupported' && (
                        <p className="text-sm text-ink-soft">
                            Browser notifications:{' '}
                            {perm === 'granted' ? (
                                <span className="font-semibold text-green-700">enabled</span>
                            ) : (
                                <button
                                    type="button"
                                    className="font-semibold text-primary hover:underline"
                                    onClick={() => Notification.requestPermission().then((p) => setPerm(p))}
                                >
                                    {perm === 'denied' ? 'blocked — allow in browser settings' : 'enable'}
                                </button>
                            )}
                        </p>
                    )}
                </Card>
            </div>
        </AppLayout>
    );
}
