import AppLayout from '@/Components/Layout/AppLayout';
import PostCard from '@/Components/Feed/PostCard';
import { EmptyState } from '@/Components/UI/Icon';
import timeAgo from '@/Utils/timeAgo';
import { Clock } from 'lucide-react';
import type { Post } from '@/Types';

interface Props {
    posts: { data: Post[] };
}

/**
 * TASK-273 (S1): /recent — viewing history from the Redis-backed tracker.
 * No pagination: the history itself is capped (50 tracked, 24 shown), and
 * posts that went hidden since you viewed them drop out automatically.
 */
export default function RecentIndex({ posts }: Props) {
    return (
        <AppLayout>
            <div className="mx-auto max-w-2xl space-y-4">
                <header className="flex items-baseline justify-between">
                    <h1 className="text-xl font-bold text-ink">Recently viewed</h1>
                    <p className="text-sm text-ink-soft">Last 30 days</p>
                </header>

                {posts.data.length === 0 ? (
                    <div className="rounded-card border border-line/70 bg-card shadow-card">
                        <EmptyState
                            icon={Clock}
                            title="No history yet"
                            description="Open any post and it will show up here so you can find your way back to it."
                        />
                    </div>
                ) : (
                    posts.data.map((post) => (
                        <div key={post.id} className="space-y-1">
                            {post.viewed_at && (
                                <p className="px-1 text-xs text-ink-soft">Viewed {timeAgo(post.viewed_at)}</p>
                            )}
                            <PostCard post={post} />
                        </div>
                    ))
                )}
            </div>
        </AppLayout>
    );
}
