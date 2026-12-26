import type { ServedAd } from '@/Components/Ads/types';

/**
 * TASK-245: pick the ad for feed slot k (1-based). Odd slots prefer the
 * banner pool, even slots the video pool; a slot falls back to the other
 * pool only when its preferred one is empty. Both pools empty → null, so no
 * node renders and the layout is unchanged when no ad is running.
 */
export function pickFeedAd(slot: number, banner: ServedAd | null, video: ServedAd | null): ServedAd | null {
    if (!banner && !video) return null;

    return slot % 2 === 0 ? (video ?? banner) : (banner ?? video);
}
