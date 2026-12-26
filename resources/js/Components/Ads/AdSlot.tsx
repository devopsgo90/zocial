import { useEffect, useState } from 'react';
import AdCard from '@/Components/Ads/AdCard';
import type { ServedAd } from '@/Components/Ads/types';
import { jsonRequest } from '@/Utils/api';

/**
 * TASK-245: self-fetching ad slot for a placement (sidebar, explore, or any
 * consumer that wants the newest served creative). Fetches /ads/serve once
 * per mount — the server already caches eligibility for 30 s and rotates.
 * Renders nothing while loading and nothing at all when no ad is running,
 * so an inactive campaign leaves the layout pixel-identical.
 */
export default function AdSlot({ placement, compact = false }: { placement: string; compact?: boolean }) {
    const [ads, setAds] = useState<ServedAd[]>([]);

    useEffect(() => {
        let cancelled = false;

        jsonRequest<{ ads: ServedAd[] }>(`/ads/serve?placement=${encodeURIComponent(placement)}`, 'GET')
            .then((res) => !cancelled && setAds(res.ads ?? []))
            .catch(() => undefined);

        return () => {
            cancelled = true;
        };
    }, [placement]);

    if (ads.length === 0) {
        return null;
    }

    const ad = ads[0];

    if (!ad) {
        return null;
    }

    return <AdCard ad={ad} compact={compact} />;
}
