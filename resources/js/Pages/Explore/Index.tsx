import { Link } from '@inertiajs/react';
import { Compass, FileText, Flame, UserPlus, UsersRound } from 'lucide-react';
import AppLayout from '@/Components/Layout/AppLayout';
import PostCard from '@/Components/Feed/PostCard';
import GroupCard from '@/Components/Social/GroupCard';
import PersonCard from '@/Components/Social/PersonCard';
import Card from '@/Components/UI/Card';
import AdSlot from '@/Components/Ads/AdSlot';
import type { Group, Person, Post } from '@/Types';

interface Props {
    trendingPosts: Post[];
    recentPosts: Post[];
    suggestions: Person[];
    popularGroups: Group[];
}

/** TASK-145: /explore — curated discovery (trending, suggested people, popular groups, recent public posts). */
export default function ExploreIndex({ trendingPosts, recentPosts, suggestions, popularGroups }: Props) {
    return (
        <AppLayout showRight={false}>
            <div className="mx-auto max-w-4xl space-y-6">
                <h1 className="flex items-center gap-2 text-xl font-extrabold text-ink">
                    <Compass size={22} className="text-primary" /> Explore
                </h1>

                <section aria-label="Trending posts">
                    <SectionHead icon={Flame} title="Trending posts" action={<Link href="/trending" className="text-xs font-bold text-primary hover:underline">See all →</Link>} />
                    {trendingPosts.length === 0 ? (
                        <Card><p className="text-sm text-ink-soft">Nothing trending yet — check back once the network gets busy.</p></Card>
                    ) : (
                        <div className="space-y-3">
                            {trendingPosts.map((p) => <PostCard key={p.id} post={p} />)}
                        </div>
                    )}
                </section>

                {suggestions.length > 0 && (
                    <section aria-label="People you may know">
                        <SectionHead icon={UserPlus} title="People you may know" />
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                            {suggestions.map((p) => <PersonCard key={p.id} person={p} showMutual />)}
                        </div>
                    </section>
                )}

                {popularGroups.length > 0 && (
                    <section aria-label="Popular groups">
                        <SectionHead icon={UsersRound} title="Popular groups" action={<Link href="/groups" className="text-xs font-bold text-primary hover:underline">Browse all →</Link>} />
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            {popularGroups.map((g) => <GroupCard key={g.id} group={g} />)}
                        </div>
                    </section>
                )}

                {/* TASK-245: explore ad slot — renders nothing when no banner runs. */}
                <AdSlot placement="explore_banner" />

                <section aria-label="Latest public posts">
                    <SectionHead icon={FileText} title="Latest public posts" />
                    {recentPosts.length === 0 ? (
                        <Card><p className="text-sm text-ink-soft">No public posts yet.</p></Card>
                    ) : (
                        <div className="space-y-3">
                            {recentPosts.map((p) => <PostCard key={p.id} post={p} />)}
                        </div>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}

function SectionHead({ icon: Icon, title, action }: { icon: typeof Flame; title: string; action?: React.ReactNode }) {
    return (
        <div className="mb-2 flex items-center justify-between">
            <h2 className="flex items-center gap-1.5 text-sm font-extrabold uppercase tracking-wide text-ink">
                <Icon size={15} className="text-primary" /> {title}
            </h2>
            {action}
        </div>
    );
}
