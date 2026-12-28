import { render, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import AutoplayVideo from '@/Components/Feed/AutoplayVideo';

describe('AutoplayVideo', () => {
    let observe = vi.fn();
    let disconnect = vi.fn();
    let trigger: (entries: IntersectionObserverEntry[]) => void = () => {};

    beforeEach(() => {
        observe = vi.fn();
        disconnect = vi.fn();
        trigger = () => {};

        class MockIntersectionObserver {
            constructor(callback: IntersectionObserverCallback) {
                trigger = (entries) => callback(entries, this as unknown as IntersectionObserver);
            }

            observe = observe;
            disconnect = disconnect;
            unobserve = vi.fn();
            takeRecords = () => [];
        }

        vi.stubGlobal('IntersectionObserver', MockIntersectionObserver);
        vi.spyOn(HTMLVideoElement.prototype, 'play').mockResolvedValue(undefined);
        vi.spyOn(HTMLVideoElement.prototype, 'pause').mockImplementation(() => {});
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    it('plays muted in view and mutes/pauses out of view', async () => {
        render(<AutoplayVideo src="/video.mp4" poster="/poster.jpg" />);

        const video = document.querySelector('video');
        expect(video).not.toBeNull();
        expect(video?.muted).toBe(true);
        expect(video?.playsInline).toBe(true);
        expect(video).toHaveAttribute('preload', 'metadata');
        expect(observe).toHaveBeenCalled();

        trigger([{ isIntersecting: true } as IntersectionObserverEntry]);
        await waitFor(() => expect(HTMLVideoElement.prototype.play).toHaveBeenCalled());

        trigger([{ isIntersecting: false } as IntersectionObserverEntry]);
        await waitFor(() => expect(HTMLVideoElement.prototype.pause).toHaveBeenCalled());
        expect(video?.muted).toBe(true);
    });
});