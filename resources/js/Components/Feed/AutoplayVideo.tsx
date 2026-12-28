import { useEffect, useRef, useState } from 'react';

/**
 * Video that plays muted as soon as it enters the viewport, and pauses and
 * mutes when it leaves. Muted autoplay is the only autoplay browsers reliably
 * allow; the controls still let the viewer unmute. Used for @videohype uploads
 * only.
 */
export default function AutoplayVideo({ src, poster }: { src: string; poster?: string | null }) {
    const ref = useRef<HTMLVideoElement>(null);
    const [inView, setInView] = useState(false);

    useEffect(() => {
        const el = ref.current;
        if (!el) return;

        if (typeof IntersectionObserver === 'undefined') {
            setInView(true);
            return;
        }

        const observer = new IntersectionObserver(
            ([entry]) => {
                if (entry) setInView(entry.isIntersecting);
            },
            { rootMargin: '0px 0px' },
        );

        observer.observe(el);

        return () => observer.disconnect();
    }, []);

    useEffect(() => {
        const el = ref.current;
        if (!el) return;

        if (inView) {
            el.muted = true;
            void el.play().catch(() => {});
        } else {
            el.muted = true;
            el.pause();
        }
    }, [inView]);

    return (
        <video
            ref={ref}
            src={src}
            poster={poster ?? undefined}
            controls
            muted
            playsInline
            preload="metadata"
            className="mt-3 max-h-[480px] w-full rounded-lg bg-black"
        />
    );
}