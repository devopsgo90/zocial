import { Link, router } from '@inertiajs/react';
import { Bell, FileText, Home, LogOut, Mail, Menu, Search, Settings, User as UserIcon, Users, UsersRound } from 'lucide-react';
import { useEffect, useState } from 'react';
import Avatar from '@/Components/UI/Avatar';
import Dropdown, { DropdownDivider, DropdownItem } from '@/Components/UI/Dropdown';
import { jsonRequest } from '@/Utils/api';
import type { AuthUser } from '@/Types';

interface TopNavProps {
    user: AuthUser;
    unreadNotifications?: number;
    unreadMessages?: number;
    onMenu?: () => void;
}

interface SuggestItem {
    type: 'person' | 'group';
    label: string;
    sub: string;
    href: string;
}

const iconBtn =
    'relative flex h-10 w-10 items-center justify-center rounded-full bg-accent-soft/60 text-ink transition hover:bg-accent-soft hover:text-primary-deep';

export default function TopNav({ user, unreadNotifications = 0, unreadMessages = 0, onMenu }: TopNavProps) {
    const [q, setQ] = useState('');
    // SRCH-06: search-as-you-type dropdown (top 5)
    const [suggests, setSuggests] = useState<SuggestItem[]>([]);
    const [focused, setFocused] = useState(false);

    useEffect(() => {
        const term = q.trim();
        if (term.length < 2) {
            setSuggests([]);
            return;
        }
        const t = setTimeout(() => {
            jsonRequest<{ items: SuggestItem[] }>(`/search/suggest?q=${encodeURIComponent(term)}`)
                .then((r) => setSuggests(r.items))
                .catch(() => setSuggests([]));
        }, 300);
        return () => clearTimeout(t);
    }, [q]);

    const submitSearch = (e: React.FormEvent) => {
        e.preventDefault();
        if (q.trim()) {
            setSuggests([]);
            router.get('/search', { q: q.trim() });
        }
    };

    return (
        <header className="sticky top-0 z-30 border-b border-line/80 bg-white/90 backdrop-blur">
            <div className="mx-auto flex h-14 max-w-[1400px] items-center gap-3 px-4">
                {/* mobile menu */}
                <button
                    type="button"
                    className={`${iconBtn} lg:hidden`}
                    onClick={onMenu}
                    aria-label="Open menu"
                >
                    <Menu size={20} />
                </button>

                {/* logo */}
                <Link href="/" className="flex items-center gap-2">
                    <svg width="34" height="34" viewBox="0 0 48 48" fill="none" aria-label="Zocial">
                        <rect x="2" y="2" width="44" height="44" rx="14" fill="#7C3AED" />
                        <path d="M15 16h18L20 32h13" stroke="#fff" strokeWidth="5" strokeLinecap="round" strokeLinejoin="round" />
                        <circle cx="15.5" cy="32.5" r="2.5" fill="#A78BFA" />
                    </svg>
                    <span className="hidden text-xl font-extrabold tracking-tight text-primary-deep sm:block">
                        Zocial
                    </span>
                </Link>

                {/* search */}
                <form onSubmit={submitSearch} className="mx-2 hidden max-w-md flex-1 md:flex">
                    <div className="relative w-full">
                        <Search size={17} className="absolute left-3.5 top-1/2 -translate-y-1/2 text-ink-soft" />
                        <input
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            onFocus={() => setFocused(true)}
                            onBlur={() => setTimeout(() => setFocused(false), 150)}
                            placeholder="Search Zocial"
                            className="h-10 w-full rounded-full border border-line bg-surface pl-10 pr-4 text-sm text-ink placeholder:text-ink-soft/70 transition focus:border-primary focus:bg-white focus:outline-none focus:ring-2 focus:ring-accent/30"
                            aria-label="Search"
                            autoComplete="off"
                        />
                        {focused && suggests.length > 0 && (
                            <ul className="absolute left-0 right-0 top-12 z-40 overflow-hidden rounded-card border border-line/70 bg-white py-1.5 shadow-pop" role="listbox">
                                {suggests.map((s) => (
                                    <li key={s.type + s.href}>
                                        <Link
                                            href={s.href}
                                            onMouseDown={() => setSuggests([])}
                                            className="flex items-center gap-2.5 px-4 py-2 text-sm transition hover:bg-accent-soft/60"
                                        >
                                            {s.type === 'group' ? <UsersRound size={15} className="text-primary" /> : <FileText size={15} className="text-ink-soft" />}
                                            <span className="font-bold text-ink">{s.label}</span>
                                            <span className="ml-auto truncate text-xs text-ink-soft">{s.sub}</span>
                                        </Link>
                                    </li>
                                ))}
                                <li className="border-t border-line/60 px-4 pt-1.5">
                                    <button
                                        type="button"
                                        onMouseDown={() => router.get('/search', { q: q.trim() })}
                                        className="text-xs font-bold text-primary hover:underline"
                                    >
                                        See all results →
                                    </button>
                                </li>
                            </ul>
                        )}
                    </div>
                </form>

                <div className="flex-1 md:hidden" />

                {/* actions */}
                <div className="ml-auto flex items-center gap-2">
                    <Link href="/" className={`${iconBtn} hidden sm:flex`} aria-label="Home">
                        <Home size={20} />
                    </Link>
                    <Link href="/friends" className={iconBtn} aria-label="Friends">
                        <Users size={20} />
                    </Link>
                    <Link href="/messages" className={iconBtn} aria-label="Messages">
                        <Mail size={20} />
                        {unreadMessages > 0 && <Dot n={unreadMessages} />}
                    </Link>
                    <Link href="/notifications" className={iconBtn} aria-label="Notifications">
                        <Bell size={20} />
                        {unreadNotifications > 0 && <Dot n={unreadNotifications} />}
                    </Link>

                    <Dropdown
                        trigger={
                            <button type="button" className="ml-1 rounded-full ring-primary/40 transition hover:ring-2 focus:outline-none focus-visible:ring-2" aria-label="Account menu">
                                <Avatar src={user.avatar_url} name={user.name} size="sm" />
                            </button>
                        }
                    >
                        <div className="border-b border-line px-4 pb-3 pt-2">
                            <Link href={`/u/${user.username}`} className="flex items-center gap-2.5">
                                <Avatar src={user.avatar_url} name={user.name} size="md" />
                                <span>
                                    <span className="block text-sm font-bold text-ink">{user.name}</span>
                                    <span className="block text-xs text-ink-soft">@{user.username}</span>
                                </span>
                            </Link>
                        </div>
                        <DropdownItem href="/settings/account" icon={Settings}>Settings</DropdownItem>
                        <DropdownItem href={`/u/${user.username}`} icon={UserIcon}>Your profile</DropdownItem>
                        <DropdownDivider />
                        <DropdownItem
                            danger
                            icon={LogOut}
                            onClick={() => router.post('/auth/logout')}
                        >
                            Log out
                        </DropdownItem>
                    </Dropdown>
                </div>
            </div>
        </header>
    );
}

function Dot({ n }: { n: number }) {
    return (
        <span className="absolute -right-0.5 -top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-bold leading-none text-white ring-2 ring-white">
            {n > 9 ? '9+' : n}
        </span>
    );
}
