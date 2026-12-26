import { Link, usePage } from '@inertiajs/react';
import { Bell, Bookmark, CalendarDays, Clock, Compass, Flag, Lock, Moon, Search as SearchIcon, Sun, Users, UsersRound } from 'lucide-react';
import Avatar from '@/Components/UI/Avatar';
import { useTheme } from '@/Components/UI/ThemeProvider';
import type { AuthUser, SharedProps } from '@/Types';

const linkBase =
    'flex items-center gap-3 rounded-lg px-3 py-2.5 text-[15px] font-semibold transition-colors';

function isActive(path: string, current: string) {
    return current === path || (path !== '/' && current.startsWith(path));
}

export default function LeftSidebar({ user }: { user: AuthUser }) {
    const { url } = usePage<SharedProps & Record<string, unknown>>();
    const current = new URL(url, window.location.origin).pathname;
    const { theme, toggleTheme } = useTheme();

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

                {/* Theme switch moved here from the profile header card
                    (owner request 2026-12-26): it belongs to the frame that
                    persists everywhere, not to one page. */}
                <div className="mt-1 border-t border-line pt-2">
                    <button
                        type="button"
                        onClick={toggleTheme}
                        className={`${linkBase} text-ink-soft hover:bg-surface hover:text-primary-dark`}
                        aria-pressed={theme === 'dark'}
                        aria-label={theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'}
                        title={theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'}
                    >
                        {theme === 'dark' ? <Sun size={20} /> : <Moon size={20} />}
                        {theme === 'dark' ? 'Light mode' : 'Dark mode'}
                    </button>
                </div>
            </div>
        </nav>
    );
}
