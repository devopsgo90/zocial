import { useEffect, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import {
    Activity,
    BarChart3,
    LayoutDashboard,
    LogOut,
    Megaphone,
    Menu,
    Settings,
    Server,
    ShieldAlert,
    Users,
    X,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import Button from '@/Components/UI/Button';
import type { SharedProps } from '@/Types';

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

    // Close the mobile drawer on every navigation.
    useEffect(() => {
        setSidebarOpen(false);
    }, [url]);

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
                className={`fixed inset-y-0 left-0 z-40 flex w-64 flex-col border-r border-line bg-white transition-transform duration-200 md:translate-x-0 ${
                    sidebarOpen ? 'translate-x-0' : '-translate-x-full'
                }`}
                aria-label="Console navigation"
            >
                <div className="flex h-16 items-center gap-2.5 border-b border-line px-4">
                    <span className="h-3 w-3 shrink-0 rounded-full bg-primary" aria-hidden="true" />
                    <span className="truncate text-sm font-bold text-ink">Zocial Owner Console</span>
                    <button
                        type="button"
                        className="ml-auto rounded p-1 text-ink-soft hover:bg-surface md:hidden"
                        onClick={() => setSidebarOpen(false)}
                        aria-label="Close navigation"
                    >
                        <X size={18} />
                    </button>
                </div>

                <nav className="flex-1 overflow-y-auto px-3 py-4">
                    <p className="px-3 pb-2 text-xs font-semibold uppercase tracking-wide text-ink-soft">Console</p>
                    {NAV_ITEMS.map((item) => {
                        const Icon = item.icon;
                        if (item.soon) {
                            return (
                                <div
                                    key={item.label}
                                    className="flex items-center gap-3 rounded-lg px-3 py-2 text-sm text-ink-soft"
                                    title="Coming soon"
                                >
                                    <Icon size={18} className="shrink-0" />
                                    <span className="flex-1">{item.label}</span>
                                    <span className="rounded-md bg-accent-soft px-1.5 py-0.5 text-[10px] font-semibold text-primary-deep">
                                        Soon
                                    </span>
                                </div>
                            );
                        }
                        const active = item.href !== undefined && url.startsWith(item.href);
                        return (
                            <Link
                                key={item.label}
                                href={item.href!}
                                className={`flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors ${
                                    active ? 'bg-accent-soft text-primary-dark' : 'text-ink hover:bg-surface'
                                }`}
                            >
                                <Icon size={18} className={active ? 'text-primary' : 'text-ink-soft'} />
                                {item.label}
                            </Link>
                        );
                    })}
                </nav>
            </aside>

            <header className="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-line bg-white/90 px-4 backdrop-blur sm:px-6 md:pl-64">
                <button
                    type="button"
                    className="rounded-lg p-2 text-ink-soft hover:bg-surface hover:text-ink md:hidden"
                    onClick={() => setSidebarOpen(true)}
                    aria-label="Open navigation"
                >
                    <Menu size={20} />
                </button>

                <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-semibold text-ink">{title ?? 'Owner Console'}</p>
                </div>

                <span className="hidden truncate text-sm text-ink-soft sm:block">{auth.user?.name ?? 'Owner'}</span>

                <form method="POST" action="/logout">
                    <input type="hidden" name="_token" value={csrfToken} />
                    <Button variant="ghost" size="sm" type="submit">
                        <LogOut size={16} />
                        Sign out
                    </Button>
                </form>
            </header>

            <main className="px-4 py-6 sm:px-6 md:pl-64">
                {flash?.success && (
                    <div
                        role="status"
                        className="mx-auto mb-4 max-w-5xl rounded-lg border border-green-200 bg-green-50 px-4 py-2.5 text-sm text-green-800"
                    >
                        {flash.success}
                    </div>
                )}
                {flash?.info && (
                    <div
                        role="status"
                        className="mx-auto mb-4 max-w-5xl rounded-lg border border-blue-200 bg-blue-50 px-4 py-2.5 text-sm text-blue-800"
                    >
                        {flash.info}
                    </div>
                )}
                {children}
            </main>
        </div>
    );
}
