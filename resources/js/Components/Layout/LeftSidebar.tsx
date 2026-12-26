import { Link, usePage } from '@inertiajs/react';
import { Bell, Bookmark, CalendarDays, Clock, Compass, Flag, Lock, Search as SearchIcon, Users, UsersRound } from 'lucide-react';
import Avatar from '@/Components/UI/Avatar';
import type { AuthUser, SharedProps } from '@/Types';

const linkBase =
    'flex items-center gap-3 rounded-lg px-3 py-2.5 text-[15px] font-semibold transition-colors';

function isActive(path: string, current: string) {
    return current === path || (path !== '/' && current.startsWith(path));
}

export default function LeftSidebar({ user }: { user: AuthUser }) {
    const { url } = usePage<SharedProps & Record<string, unknown>>();
    const current = new URL(url, window.location.origin).pathname;

    const items = [
        { href: '/', label: 'Feed', icon: Flag },
        { href: `/u/${user.username}`, label: 'Profile', icon: Users },
        { href: '/friends', label: 'Friends', icon: Users },
        { href: '/groups', label: 'Groups', icon: UsersRound },
        { href: '/explore', label: 'Explore', icon: Compass },
        { href: '/search', label: 'Search', icon: SearchIcon },
        { href: '/messages', label: 'Messages', icon: Lock },
        { href: '/notifications', label: 'Notifications', icon: Bell },
    ];

    return (
        <nav className="space-y-1" aria-label="Main navigation">
            <Link
                href={`/u/${user.username}`}
                className="mb-2 flex items-center gap-3 rounded-lg px-3 py-2 transition hover:bg-accent-soft"
            >
                <Avatar src={user.avatar_url} name={user.name} size="sm" />
                <span className="truncate font-bold text-ink">{user.name}</span>
            </Link>

            {items.map(({ href, label, icon: Icon }) => {
                const active = isActive(href, current);
                return (
                    <Link
                        key={href}
                        href={href}
                        className={`${linkBase} ${
                            active
                                ? 'bg-accent-soft text-primary-deep'
                                : 'text-ink hover:bg-surface hover:text-primary-dark'
                        }`}
                        aria-current={active ? 'page' : undefined}
                    >
                        <Icon size={20} className={active ? 'text-primary' : 'text-ink-soft'} />
                        {label}
                    </Link>
                );
            })}

            <div className="mt-4 border-t border-line pt-3">
                <p className="px-3 pb-1.5 text-xs font-bold uppercase tracking-wide text-ink-soft">
                    Shortcuts
                </p>
                // S1/S2: all three shortcuts are live pages with the main-nav
                // active rule (Events arrived with S2).
                {[
                    { href: '/events', label: 'Events', icon: CalendarDays },
                    { href: '/saved', label: 'Saved', icon: Bookmark },
                    { href: '/recent', label: 'Recent', icon: Clock },
                ].map(({ href, label, icon: Icon }) => {
                    const active = isActive(href, current);

                    return (
                        <Link
                            key={href}
                            href={href}
                            className={`${linkBase} ${
                                active ? 'bg-accent-soft text-primary-deep' : 'text-ink-soft hover:bg-surface hover:text-primary-dark'
                            }`}
                            aria-current={active ? 'page' : undefined}
                        >
                            <Icon size={20} className={active ? 'text-primary' : undefined} />
                            {label}
                        </Link>
                    );
                })}
            </div>
        </nav>
    );
}
