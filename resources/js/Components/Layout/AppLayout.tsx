import { usePage } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import FlashToast from '@/Components/Layout/FlashToast';
import LeftSidebar from '@/Components/Layout/LeftSidebar';
import MobileTabBar from '@/Components/Layout/MobileTabBar';
import RightSidebar, { type Contact, type Suggestion, type Trend, type TrendingPost } from '@/Components/Layout/RightSidebar';
import TopNav from '@/Components/Layout/TopNav';
import useRealtime from '@/Hooks/useRealtime';
import type { AuthUser, SharedProps } from '@/Types';

export interface AppLayoutProps {
    children: ReactNode;
    /** Render the right column (desktop ≥1024px). */
    showRight?: boolean;
    /** Content shown in the right column instead of the default sidebars. */
    rightOverride?: ReactNode;
}

/**
 * Authenticated three-column shell.
 * Desktop: left nav · center content · right contacts/suggestions/trends.
 * Tablet: left collapses to hidden, drawer via menu. Mobile: bottom tabs + drawer.
 */
export default function AppLayout({ children, showRight = true, rightOverride }: AppLayoutProps) {
    const page = usePage<
        SharedProps & {
            contacts?: Contact[];
            suggestions?: Suggestion[];
            trends?: Trend[];
            trendingPosts?: TrendingPost[];
            unreadNotifications?: number;
            unreadMessages?: number;
        }
    >();
    const user = page.props.auth.user as AuthUser | null;
    const [drawer, setDrawer] = useState(false);
    const live = useRealtime({
        notifications: page.props.unreadNotifications ?? 0,
        messages: page.props.unreadMessages ?? 0,
    });

    // close drawer on navigation
    useEffect(() => setDrawer(false), [page.url]);

    if (!user) return null;

    return (
        <div className="min-h-screen bg-surface">
            <TopNav
                user={user}
                unreadNotifications={live.notifications}
                unreadMessages={live.messages}
                onMenu={() => setDrawer(true)}
            />

            {/* mobile drawer */}
            {drawer && (
                <div className="fixed inset-0 z-40 lg:hidden" role="dialog" aria-modal="true">
                    <div className="absolute inset-0 bg-black/50" onClick={() => setDrawer(false)} />
                    <aside className="animate-fade-in absolute inset-y-0 left-0 w-72 overflow-y-auto bg-card p-4 shadow-pop">
                        <LeftSidebar user={user} />
                    </aside>
                </div>
            )}

            <div className="mx-auto flex w-full max-w-[1400px] gap-6 px-4 py-6">
                {/* left column */}
                <aside className="sticky top-20 hidden h-fit w-60 shrink-0 lg:block xl:w-64">
                    <LeftSidebar user={user} />
                </aside>

                {/* center */}
                <main className="min-w-0 flex-1 pb-20 md:pb-0">{children}</main>

                {/* right column */}
                {showRight && (
                    <aside className="sticky top-20 hidden h-fit w-80 shrink-0 xl:block">
                        {rightOverride ?? (
                            <RightSidebar
                                contacts={page.props.contacts ?? []}
                                suggestions={page.props.suggestions ?? []}
                                trends={page.props.trends ?? []}
                                trendingPosts={page.props.trendingPosts ?? []}
                            />
                        )}
                    </aside>
                )}
            </div>

            <MobileTabBar />
            <FlashToast />
        </div>
    );
}
