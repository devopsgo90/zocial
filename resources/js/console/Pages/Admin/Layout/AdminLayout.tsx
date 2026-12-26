import { useEffect, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import {
    Activity,
    BarChart3,
    ChevronsLeft,
    ChevronsRight,
    LayoutDashboard,
    LogOut,
    Megaphone,
    Menu,
    Moon,
    Settings,
    Server,
    ShieldAlert,
    Sun,
    Users,
    X,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import Button from '@/Components/UI/Button';
import type { SharedProps } from '@/Types';
import {
    applyTheme,
    saveSidebar,
    saveTheme,
    sidebarCollapsed,
    storedTheme,
    type ConsoleTheme,
} from '@/console/consoleUi';

type NavItem = {
    label: string;
    href?: string;
    icon: LucideIcon;
    soon?: boolean;
};

// TASK-207 shell: 7 console areas. Dashboard + Monitoring live; the rest
// land with their own tasks and render as disabled "Soon" items so the
// navigation shape is final from day one.
const NAV_ITEMS: NavItem[] = [
    { label: 'Dashboard', href: '/dashboard', icon: LayoutDashboard },
    { label: 'Monitoring', href: '/monitoring', icon: Activity },
    { label: 'Moderation', href: '/moderation', icon: ShieldAlert },
    { label: 'Advertisements', href: '/ads', icon: Megaphone },
    { label: 'Users', href: '/users', icon: Users },
    { label: 'Analytics', href: '/analytics', icon: BarChart3 },
    { label: 'System Activity', href: '/system-activity', icon: Server },
    // TASK-254: settings hub; TASK-208 password change lives under it.
    { label: 'Settings', href: '/settings', icon: Settings },
];

type PageProps = SharedProps & {
    url?: string;
    csrfToken: string;
    title?: string;
    is_owner?: boolean;
};

export default function AdminLayout({ children }: { children: React.ReactNode }) {
    const page = usePage<PageProps>();
    // Inertia exposes the current location on the page object itself. `url` is
    // NOT a shared prop server-side, so reading it from props crashed every
    // console page in production (undefined.startsWith → blank #app).
    const url = page.url ?? page.props.url ?? '';
    const { auth, csrfToken, title, flash } = page.props;
    const [sidebarOpen, setSidebarOpen] = useState(false);

    // Owner request 2026-12-26: light/dark switch in the top bar and a
    // collapsible icon rail. Both persist in localStorage on the admin origin;
    // the blade pre-paint script covers the pre-hydration gap (no flash).
    const [theme, setTheme] = useState<ConsoleTheme>(() => storedTheme());
    const [collapsed, setCollapsed] = useState<boolean>(() => sidebarCollapsed());

    useEffect(() => {
        applyTheme(theme);
    }, [theme]);

    function toggleTheme() {
        const next: ConsoleTheme = theme === 'dark' ? 'light' : 'dark';

        saveTheme(next);
        applyTheme(next);
        setTheme(next);
    }

    function toggleSidebar() {
        const next = !collapsed;

        saveSidebar(next);
        setCollapsed(next);
    }

    // Close the mobile drawer on every navigation.
    useEffect(() => {
        setSidebarOpen(false);
    }, [url]);

    // Tailwind needs the literal class strings, so pick whole fragments here.
    const rail = collapsed ? 'md:w-[76px]' : 'md:w-64';
    const contentOffset = collapsed ? 'md:pl-[76px]' : 'md:pl-64';

    return (
        <div className="min-h-full bg-surface">
            {sidebarOpen && (
                <div
                    className="fixed inset-0 z-30 bg-ink/40 md:hidden"
                    onClick={() => setSidebarOpen(false)}
                    aria-hidden="true"
                />
            )}

            <aside
                className={`fixed inset-y-0 left-0 z-40 flex w-64 flex-col border-r border-line bg-card transition-[width,transform] duration-200 ${rail} md:translate-x-0 ${
                    sidebarOpen ? 'translate-x-0' : '-translate-x-full'
                }`}
                id="console-sidebar"
                aria-label="Console navigation"
            >
                <div className={`flex h-16 shrink-0 items-center gap-2.5 border-b border-line ${collapsed ? 'justify-center px-2' : 'px-4'}`}>
                    <span className="h-3 w-3 shrink-0 rounded-full bg-primary" aria-hidden="true" />
                    {!collapsed && <span className="truncate text-sm font-bold text-ink">Zocial Owner Console</span>}
                    <button
                        type="button"
                        className={`ml-auto rounded p-1 text-ink-soft hover:bg-surface md:hidden ${collapsed ? 'hidden' : ''}`}
                        onClick={() => setSidebarOpen(false)}
                        aria-label="Close navigation"
                    >
                        <X size={18} />
                    </button>
                </div>

                <nav className="flex-1 overflow-y-auto px-3 py-4">
                    {!collapsed && (
                        <p className="px-3 pb-2 text-xs font-semibold uppercase tracking-wide text-ink-soft">Console</p>
                    )}
                    {NAV_ITEMS.map((item) => {
                        const Icon = item.icon;
                        if (item.soon) {
                            return (
                                <div
                                    key={item.label}
                                    className={`flex items-center gap-3 rounded-lg px-3 py-2 text-sm text-ink-soft ${collapsed ? 'justify-center px-2' : ''}`}
                                    title="Coming soon"
                                >
                                    <Icon size={18} className="shrink-0" />
                                    {!collapsed && <span className="flex-1">{item.label}</span>}
                                    {!collapsed && (
                                        <span className="rounded-md bg-accent-soft px-1.5 py-0.5 text-[10px] font-semibold text-primary-deep">
                                            Soon
                                        </span>
                                    )}
                                </div>
                            );
                        }
                        const active = item.href !== undefined && url.startsWith(item.href);
                        return (
                            <Link
                                key={item.label}
                                href={item.href!}
                                title={item.label}
                                aria-label={item.label}
                                aria-current={active ? 'page' : undefined}
                                className={`flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors ${
                                    collapsed ? 'justify-center px-2' : ''
                                } ${active ? 'bg-accent-soft text-primary-dark' : 'text-ink hover:bg-surface'}`}
                            >
                                <Icon size={18} className={active ? 'shrink-0 text-primary' : 'shrink-0 text-ink-soft'} />
                                {!collapsed && item.label}
                            </Link>
                        );
                    })}
                </nav>

                {/* Rail toggle at the bottom of the sidebar keeps the fold
                    discoverable even while labels are hidden. */}
                <div className="shrink-0 border-t border-line p-3">
                    <button
                        type="button"
                        onClick={toggleSidebar}
                        className={`flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-ink-soft transition-colors hover:bg-surface hover:text-ink ${collapsed ? 'justify-center px-2' : ''}`}
                        aria-expanded={!collapsed}
                        aria-controls="console-sidebar"
                        aria-label={collapsed ? 'Expand menu' : 'Collapse menu'}
                        title={collapsed ? 'Expand menu' : 'Collapse menu'}
                    >
                        {collapsed ? <ChevronsRight size={18} /> : <ChevronsLeft size={18} />}
                        {!collapsed && 'Collapse'}
                    </button>
                </div>
            </aside>

            <header className={`sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-line bg-card/90 px-4 backdrop-blur sm:px-6 ${contentOffset}`}>
                <button
                    type="button"
                    className="rounded-lg p-2 text-ink-soft hover:bg-surface hover:text-ink md:hidden"
                    onClick={() => setSidebarOpen(true)}
                    aria-label="Open navigation"
                >
                    <Menu size={20} />
                </button>

                <button
                    type="button"
                    onClick={toggleSidebar}
                    className="hidden rounded-lg p-2 text-ink-soft hover:bg-surface hover:text-ink md:block"
                    aria-expanded={!collapsed}
                    aria-label={collapsed ? 'Expand menu' : 'Collapse menu'}
                    title={collapsed ? 'Expand menu' : 'Collapse menu'}
                >
                    {collapsed ? <ChevronsRight size={20} /> : <ChevronsLeft size={20} />}
                </button>

                <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-semibold text-ink">{title ?? 'Owner Console'}</p>
                </div>

                <button
                    type="button"
                    onClick={toggleTheme}
                    className="rounded-lg p-2 text-ink-soft hover:bg-surface hover:text-ink"
                    aria-pressed={theme === 'dark'}
                    aria-label={theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'}
                    title={theme === 'dark' ? 'Light mode' : 'Dark mode'}
                >
                    {theme === 'dark' ? <Sun size={20} /> : <Moon size={20} />}
                </button>

                <span className="hidden truncate text-sm text-ink-soft sm:block">{auth.user?.name ?? 'Owner'}</span>

                <form method="POST" action="/logout">
                    <input type="hidden" name="_token" value={csrfToken} />
                    <Button variant="ghost" size="sm" type="submit">
                        <LogOut size={16} />
                        Sign out
                    </Button>
                </form>
            </header>

            <main className={`px-4 py-6 sm:px-6 ${contentOffset}`}>
                {flash?.success && (
                    <div
                        role="status"
                        className="mx-auto mb-4 max-w-5xl rounded-lg border border-green-200 bg-green-50 px-4 py-2.5 text-sm text-green-800 dark:border-green-900 dark:bg-green-950 dark:text-green-200"
                    >
                        {flash.success}
                    </div>
                )}
                {flash?.info && (
                    <div
                        role="status"
                        className="mx-auto mb-4 max-w-5xl rounded-lg border border-blue-200 bg-blue-50 px-4 py-2.5 text-sm text-blue-800 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-200"
                    >
                        {flash.info}
                    </div>
                )}
                {children}
            </main>
        </div>
    );
}
