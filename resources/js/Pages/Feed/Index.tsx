import AppLayout from '@/Components/Layout/AppLayout';
import Composer from '@/Components/Feed/Composer';
import PostCard from '@/Components/Feed/PostCard';
import { PostSkeleton } from '@/Components/UI/Skeleton';
import { EmptyState } from '@/Components/UI/Icon';
import { Inbox } from 'lucide-react';
import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { AuthUser, PostsPage, SharedProps } from '@/Types';

interface Props {
    posts: PostsPage;
}

/** Main feed with cursor-based infinite scroll. */
export default function FeedIndex({ posts: initial }: Props) {
    const page = usePage<SharedProps & { posts: PostsPage }>();
    const user = page.props.auth.user as AuthUser;

    const [items, setItems] = useState(initial.data);
    const [cursor, setCursor] = useState<string | null>(initial.next_cursor);
    const [loading, setLoading] = useState(false);
    const loadingRef = useRef(false);
    const sentinel = useRef<HTMLDivElement>(null);

    // react to changes of the posts prop (fresh visits + partial reloads)
    useEffect(() => {
        const p = page.props.posts;
        if (loadingRef.current) {
            loadingRef.current = false;
            setLoading(false);
            setItems((prev) => {
                const seen = new Set(prev.map((x) => x.id));
                return [...prev, ...p.data.filter((x) => !seen.has(x.id))];
            });
        } else {
            setItems(p.data);
        }
        setCursor(p.next_cursor);
    }, [page.props.posts]);

    const loadMore = () => {
        if (!cursor || loadingRef.current) return;
        loadingRef.current = true;
        setLoading(true);
        router.reload({ only: ['posts'], data: { cursor } });
    };

    useEffect(() => {
        const el = sentinel.current;
        if (!el || typeof IntersectionObserver === 'undefined') return;
        const obs = new IntersectionObserver(
            (entries) => entries[0]?.isIntersecting && loadMore(),
            { rootMargin: '600px' },
        );
        obs.observe(el);
        return () => obs.disconnect();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [cursor]);

    return (
        <AppLayout>
            <div className="mx-auto max-w-2xl space-y-4">
                <Composer
                    userName={user.name}
                    userAvatar={user.avatar_url ?? null}
                    defaultVisibility="friends"
                />

                {items.length === 0 && !loading ? (
                    <div className="rounded-card border border-line/70 bg-white shadow-card">
                        <EmptyState
                            icon={Inbox}
                            title="Your feed is empty"
                            description="Add friends and follow people you like — their posts will show up here, newest first."
                        />
                    </div>
                ) : (
                    items.map((post) => <PostCard key={post.id} post={post} />)
                )}

                {loading && (
                    <>
                        <PostSkeleton />
                        <PostSkeleton />
                    </>
                )}

                {!loading && cursor && <div ref={sentinel} className="h-4" aria-hidden />}
                {!cursor && items.length > 0 && (
                    <p className="py-4 text-center text-sm text-ink-soft">You&apos;re all caught up ✨</p>
                )}
            </div>
        </AppLayout>
    );
}
