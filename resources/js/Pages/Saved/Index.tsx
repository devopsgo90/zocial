import { Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/Layout/AppLayout';
import PostCard from '@/Components/Feed/PostCard';
import { EmptyState } from '@/Components/UI/Icon';
import { Bookmark } from 'lucide-react';
import type { PostsPage } from '@/Types';

interface Props {
    posts: PostsPage & { current_page: number; last_page: number; total: number };
}

/**
 * TASK-272 (S1): /saved — bookmarked posts, newest save first. Cards are
 * the ordinary PostCard, so un-saving here (toggle) removes the post from
 * the list on the next visit; hidden/removed posts vanish automatically
 * server-side.
 */
export default function SavedIndex({ posts }: Props) {
    return (
        <AppLayout>
            <div className="mx-auto max-w-2xl space-y-4">
                <header className="flex items-baseline justify-between">
                    <h1 className="text-xl font-bold text-ink">Saved</h1>
                    <p className="text-sm text-ink-soft">{posts.total} saved</p>
                </header>

                {posts.data.length === 0 ? (
                    <div className="rounded-card border border-line/70 bg-card shadow-card">
                        <EmptyState
                            icon={Bookmark}
                            title="Nothing saved yet"
                            description="Tap Save on any post to keep it here for later — bookmarks are private to you."
                        />
                    </div>
                ) : (
                    posts.data.map((post) => <PostCard key={post.id} post={post} />)
                )}

                {(posts.current_page > 1 || posts.current_page < posts.last_page) && (
                    <nav className="flex items-center justify-between py-2" aria-label="Saved pages">
                        {posts.current_page > 1 ? (
                            <button
                                type="button"
                                className="text-sm font-semibold text-primary hover:text-primary-dark"
                                onClick={() => router.get('/saved', { page: posts.current_page - 1 }, { preserveScroll: true })}
                            >
                                ← Newer saves
                            </button>
                        ) : (
                            <span />
                        )}
                        {posts.current_page < posts.last_page && (
                            <button
                                type="button"
                                className="text-sm font-semibold text-primary hover:text-primary-dark"
                                onClick={() => router.get('/saved', { page: posts.current_page + 1 }, { preserveScroll: true })}
                            >
                                Older saves →
                            </button>
                        )}
                    </nav>
                )}

                <p className="py-2 text-center text-xs text-ink-soft">
                    Looking for the feed? <Link href="/" className="font-semibold text-primary">Back home</Link>
                </p>
            </div>
        </AppLayout>
    );
}
