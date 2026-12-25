import { Flame } from 'lucide-react';
import AppLayout from '@/Components/Layout/AppLayout';
import PostCard from '@/Components/Feed/PostCard';
import Card from '@/Components/UI/Card';
import { EmptyState } from '@/Components/UI/Icon';
import type { Post } from '@/Types';

interface Props {
    posts: Post[];
}

/** TASK-143: /trending — posts ranked by 24 h engagement velocity. */
export default function TrendingIndex({ posts }: Props) {
    return (
        <AppLayout>
            <div className="mx-auto max-w-2xl space-y-4">
                <h1 className="flex items-center gap-2 text-xl font-extrabold text-ink">
                    <Flame size={22} className="text-orange-500" /> Trending now
                </h1>
                <p className="-mt-2 text-sm text-ink-soft">Most engaged public posts of the last 24 hours — likes, comments and shares, weighted.</p>

                {posts.length === 0 ? (
                    <Card>
                        <EmptyState icon={Flame} title="Nothing is trending yet" description="When posts start picking up engagement in the last 24 hours, they will appear here." />
                    </Card>
                ) : (
                    posts.map((p, i) => (
                        <div key={p.id} className="relative">
                            <span className="absolute -left-2 -top-2 z-10 flex h-6 w-6 items-center justify-center rounded-full bg-orange-500 text-xs font-extrabold text-white shadow-card">
                                {i + 1}
                            </span>
                            <PostCard post={p} />
                        </div>
                    ))
                )}
            </div>
        </AppLayout>
    );
}
