import { useRef } from 'react';
import { BadgeCheck } from 'lucide-react';
import { useImpressionBeacon } from '@/Components/Ads/useImpressionBeacon';
import type { ServedAd } from '@/Components/Ads/types';

/**
 * TASK-244: sponsored card for the feed (banner + video) and the sidebar
 * banner slot. Every card:
 *  - is labelled Sponsored (mandatory ad disclosure, ADS-03),
 *  - reports an impression via the beacon hook at >= 50 % visibility for 1 s,
 *  - links through the tracking URL (TASK-241), never the raw destination,
 *    so clicks are counted and the open-redirect surface stays server-side.
 * Media comes from the gated user-site media route (TASK-243), which 404s
 * as soon as the creative stops running.
 */
export default function AdCard({ ad, compact = false }: { ad: ServedAd; compact?: boolean }) {
    const ref = useRef<HTMLDivElement>(null);

    useImpressionBeacon(ref, ad.impression_url);

    return (
        <div
            ref={ref}
            className="overflow-hidden rounded-card border border-line/70 bg-white shadow-card"
            data-testid="ad-card"
            data-placement={ad.placement}
        >
            <div className="flex items-center justify-between px-4 pt-3">
                <span className="inline-flex items-center gap-1 text-[11px] font-extrabold uppercase tracking-wide text-ink-soft">
                    <BadgeCheck size={13} className="text-primary" aria-hidden />
                    Sponsored
                </span>
                {ad.format === 'video' && ad.duration_seconds ? (
                    <span className="text-[11px] font-semibold text-ink-soft">{ad.duration_seconds}s</span>
                ) : null}
            </div>

            <a href={ad.click_url} className="block focus:outline-none" aria-label={`Sponsored: ${ad.title}`}>
                {ad.format === 'video' ? (
                    <video
                        src={ad.media_url}
                        className="aspect-video w-full bg-black object-cover"
                        muted
                        autoPlay
                        loop
                        playsInline
                        preload="metadata"
                    />
                ) : (
                    <img
                        src={ad.media_url}
                        alt={ad.title}
                        className="max-h-44 w-full bg-surface object-contain"
                        loading="lazy"
                    />
                )}

                <div className="px-4 pb-3.5 pt-2.5">
                    <p className="text-sm font-bold text-ink">{ad.title}</p>
                    {ad.description && <p className="mt-0.5 line-clamp-2 text-xs text-ink-soft">{ad.description}</p>}
                </div>
            </a>
        </div>
    );
}
