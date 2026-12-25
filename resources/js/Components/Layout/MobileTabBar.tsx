import { Link, usePage } from '@inertiajs/react';
import { Bell, Home, Mail, Plus, Users, type LucideIcon } from 'lucide-react';
import type { SharedProps } from '@/Types';

interface TabDef {
    href: string;
    label: string;
    icon: LucideIcon;
    accent?: boolean;
    badge?: 'unreadMessages' | 'unreadNotifications';
}

const tabs: TabDef[] = [
    { href: '/', label: 'Home', icon: Home },
    { href: '/friends', label: 'Friends', icon: Users },
    { href: '/create', label: 'Create', icon: Plus, accent: true },
    { href: '/messages', label: 'Messages', icon: Mail, badge: 'unreadMessages' },
    { href: '/notifications', label: 'Alerts', icon: Bell, badge: 'unreadNotifications' },
];

export default function MobileTabBar() {
    const page = usePage<SharedProps & { unreadMessages?: number; unreadNotifications?: number }>();
    const current = new URL(page.url, window.location.origin).pathname;

    return (
        <nav
            className="fixed inset-x-0 bottom-0 z-30 flex border-t border-line/80 bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur md:hidden"
            aria-label="Mobile navigation"
        >
            {tabs.map(({ href, label, icon: Icon, accent, badge }) => {
                const active = href === '/' ? current === '/' : current.startsWith(href);
                const n = badge ? Number(page.props[badge] ?? 0) : 0;
                if (accent) {
                    return (
                        <Link key={href} href="/posts/create" className="flex flex-1 justify-center py-1.5" aria-label="Create post">
                            <span className="flex h-10 w-14 items-center justify-center rounded-full bg-gradient-to-br from-primary to-primary-deep text-white shadow-card">
                                <Icon size={22} />
                            </span>
                        </Link>
                    );
                }
                return (
                    <Link
                        key={href}
                        href={href}
                        className={`relative flex flex-1 flex-col items-center gap-0.5 py-2 text-[10px] font-semibold transition-colors ${
                            active ? 'text-primary' : 'text-ink-soft'
                        }`}
                    >
                        <Icon size={22} />
                        {label}
                        {n > 0 && (
                            <span className="absolute right-[26%] top-1 h-2 w-2 rounded-full bg-red-500 ring-2 ring-white" />
                        )}
                    </Link>
                );
            })}
        </nav>
    );
}
