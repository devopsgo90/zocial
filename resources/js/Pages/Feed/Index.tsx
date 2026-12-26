import AppLayout from '@/Components/Layout/AppLayout';
import Composer from '@/Components/Feed/Composer';
import PostCard from '@/Components/Feed/PostCard';
import AdCard from '@/Components/Ads/AdCard';
import type { ServedAd } from '@/Components/Ads/types';
import { jsonRequest } from '@/Utils/api';
import { PostSkeleton } from '@/Components/UI/Skeleton';
import { EmptyState } from '@/Components/UI/Icon';
import { Inbox } from 'lucide-react';
import { router, usePage } from '@inertiajs/react';
import { type ReactNode, useEffect, useRef, useState } from 'react';
import { pickFeedAd } from '@/Components/Ads/pickFeedAd';
import type { AuthUser, PostsPage, SharedProps } from '@/Types';

interface Props {
    posts: PostsPage;
    /** TASK-245: ad slot cadence from config('admin.ads.feed_every_n_posts'). */
    adInterval?: number;
}

/**
 * TASK-245: render posts with an ad card after every `interval` posts.
 * Ads are keyed independently of post ids, so appending pages via infinite
 * scroll keeps existing cards mounted (cursor/sentinel logic untouched).
 */
function interleaveAds(posts: PostsPage['data'], banner: ServedAd | null, video: ServedAd | null, interval: number): ReactNode[] {
    const nodes: ReactNode[] = [];

    posts.forEach((post, index) => {
        nodes.push(<PostCard key={post.id} post={post} />);

        if ((index + 1) % interval === 0) {
            const ad = pickFeedAd((index + 1) / interval, banner, video);

            if (ad) {
                nodes.push(<AdCard key={`sponsored-after-${post.id}`} ad={ad} />);
            }
        }
    });

    return nodes;
}

/** Main feed with cursor-based infinite scroll. */
export default function FeedIndex({ posts: initial, adInterval }: Props) {
    const page = usePage<SharedProps & { posts: PostsPage }>();
    const user = page.props.auth.user as AuthUser;

    const [items, setItems] = useState(initial.data);
    const [cursor, setCursor] = useState<string | null>(initial.next_cursor);
    const [loading, setLoading] = useState(false);
    const loadingRef = useRef(false);
    const sentinel = useRef<HTMLDivElement>(null);

    // TASK-245: one serve call per placement per mount (the server caches
    // eligibility 30 s and rotates); failures leave the pool empty = no ads.
    const [feedAds, setFeedAds] = useState<{ banner: ServedAd | null; video: ServedAd | null }>({ banner: null, video: null });

    useEffect(() => {
        let cancelled = false;

        const load = (placement: string) =>
            jsonRequest<{ ads: ServedAd[] }>(`/ads/serve?placement=${placement}`, 'GET')
                .then((res) => res.ads[0] ?? null)
                .catch(() => null);

        Promise.all([load('feed_banner'), load('feed_video')]).then(([banner, video]) => {
            if (!cancelled) setFeedAds({ banner, video });
        });

        return () => {
            cancelled = true;
        };
    }, []);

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
                    interleaveAds(items, feedAds.banner, feedAds.video, Math.max(1, adInterval ?? 8))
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
