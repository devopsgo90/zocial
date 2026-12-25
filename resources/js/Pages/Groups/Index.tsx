import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Compass, Plus, Search as SearchIcon, UsersRound } from 'lucide-react';
import AppLayout from '@/Components/Layout/AppLayout';
import GroupCard from '@/Components/Social/GroupCard';
import Card from '@/Components/UI/Card';
import { EmptyState } from '@/Components/UI/Icon';
import Select from '@/Components/UI/Select';
import { Pager } from '@/Pages/Friends/Index';
import type { GroupsPage } from '@/Types';

interface Props {
    tab: 'discover' | 'mine';
    q: string;
    category: string;
    categories: string[];
    groups: GroupsPage;
    createCount: number;
}

/** TASK-140: groups discovery — browse public groups, search, category filter, My Groups tab. */
export default function GroupsIndex({ tab, q: serverQ, category, categories, groups, createCount }: Props) {
    const page = usePage();
    const [q, setQ] = useState(serverQ);
    const activeTab = String(page.props.tab ?? 'discover') === 'mine' ? 'mine' : 'discover';

    // debounced search-as-you-type (SRCH-06 for groups listing)
    useEffect(() => {
        const t = setTimeout(() => {
            const current = String(page.props.q ?? '');
            if (q !== current) {
                router.get('/groups', compact({ tab: activeTab, q, category }), { preserveState: true, replace: true });
            }
        }, 400);
        return () => clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [q]);

    function switchTab(next: 'discover' | 'mine') {
        router.get('/groups', compact({ tab: next, q, category }), { preserveState: true });
    }

    function pickCategory(value: string) {
        router.get('/groups', compact({ tab: activeTab, q, category: value }), { preserveState: true });
    }

    const tabBtn = (id: 'discover' | 'mine', label: string) => (
        <button
            type="button"
            onClick={() => switchTab(id)}
            className={`rounded-full px-4 py-1.5 text-sm font-bold transition ${
                activeTab === id ? 'bg-primary text-white' : 'bg-accent-soft text-ink-soft hover:text-ink'
            }`}
        >
            {label}
        </button>
    );

    return (
        <AppLayout>
            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="flex items-center gap-2 text-xl font-extrabold text-ink">
                        <UsersRound size={22} className="text-primary" /> Groups
                    </h1>
                    <Link href="/groups/create">
                        <span className="inline-flex items-center gap-1.5 rounded-full bg-primary px-4 py-2 text-sm font-bold text-white transition hover:bg-primary-deep">
                            <Plus size={16} /> New group
                        </span>
                    </Link>
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    {tabBtn('discover', 'Discover')}
                    {tabBtn('mine', 'My Groups')}
                    <span className="ml-auto text-xs font-semibold text-ink-soft">{groups.total.toLocaleString()} groups</span>
                </div>

                <div className="flex flex-wrap gap-2">
                    <div className="relative min-w-[220px] flex-1">
                        <SearchIcon size={17} className="absolute left-3.5 top-1/2 -translate-y-1/2 text-ink-soft" />
                        <input
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Search groups by name…"
                            aria-label="Search groups"
                            className="h-10 w-full rounded-full border border-line bg-white pl-10 pr-4 text-sm text-ink placeholder:text-ink-soft/70 focus:border-primary focus:outline-none focus:ring-2 focus:ring-accent/30"
                        />
                    </div>
                    {activeTab === 'discover' && (
                        <div className="w-44">
                            <Select
                                aria-label="Filter by category"
                                value={category}
                                onChange={(e) => pickCategory(e.target.value)}
                                options={[{ value: '', label: 'All categories' }, ...categories.map((c) => ({ value: c, label: labelize(c) }))]}
                            />
                        </div>
                    )}
                </div>

                {groups.data.length === 0 ? (
                    <Card>
                        <EmptyState
                            icon={Compass}
                            title={activeTab === 'mine' ? 'No groups yet' : `No groups found${q ? ` for “${q}”` : ''}`}
                            description={
                                activeTab === 'mine'
                                    ? 'Join a group from the Discover tab or create your own.'
                                    : 'Try a different term or category — or create the group you are looking for.'
                            }
                            action={
                                <Link href="/groups/create">
                                    <span className="inline-flex items-center gap-1.5 rounded-full bg-primary px-4 py-2 text-sm font-bold text-white">
                                        <Plus size={15} /> Create group
                                    </span>
                                </Link>
                            }
                        />
                    </Card>
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" role="list">
                        {groups.data.map((g) => (
                            <GroupCard key={g.id} group={g} />
                        ))}
                    </div>
                )}

                <Pager page={groups.current_page} last={groups.last_page} params={compact({ tab: activeTab, q, category })} />
            </div>
        </AppLayout>
    );
}

function labelize(c: string) {
    return c.charAt(0).toUpperCase() + c.slice(1);
}

function compact(obj: Record<string, string>): Record<string, string> {
    return Object.fromEntries(Object.entries(obj).filter(([, v]) => v !== '' && v !== undefined));
}
