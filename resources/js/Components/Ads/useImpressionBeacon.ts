import { useEffect, useRef, type RefObject } from 'react';

/**
 * TASK-244: impression rule (plan B.6) — the card counts once it has been at
 * least 50 % visible for a continuous 1-second window. The timer restarts
 * whenever the card leaves the viewport, and the beacon fires at most once
 * per mount: re-scrolling past the card must not re-report, and the server
 * dedupes again for 30 min per viewer (TASK-241) so client reloads are
 * covered too.
 */
export function useImpressionBeacon<T extends HTMLElement>(
    ref: RefObject<T | null>,
    impressionUrl: string | undefined,
): void {
    const sent = useRef(false);

    useEffect(() => {
        const el = ref.current;

        if (!el || !impressionUrl || typeof IntersectionObserver === 'undefined') {
            return;
        }

        let timer: ReturnType<typeof setTimeout> | null = null;

        const observer = new IntersectionObserver(
            (entries) => {
                const visible = entries.some((entry) => entry.isIntersecting && entry.intersectionRatio >= 0.5);

                if (visible && timer === null && !sent.current) {
                    timer = setTimeout(() => {
                        sent.current = true;
                        timer = null;
                        // GET beacon, fire-and-forget; keepalive so it survives
                        // a fast navigation away from the page.
                        fetch(impressionUrl, { keepalive: true, credentials: 'same-origin' }).catch(() => undefined);
                    }, 1000);
                }

                if (!visible && timer !== null) {
                    clearTimeout(timer);
                    timer = null;
                }
            },
            { threshold: 0.5 },
        );

        observer.observe(el);

        return () => {
            if (timer !== null) {
                clearTimeout(timer);
            }
            observer.disconnect();
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [impressionUrl]);
}
