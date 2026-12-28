import type { MediaItem } from '@/Types';
import { useEffect, useRef, useState } from 'react';
import { ChevronLeft, ChevronRight, X } from 'lucide-react';
import Modal from '@/Components/UI/Modal';
import AutoplayVideo from '@/Components/Feed/AutoplayVideo';

/**
 * Photo/video renderer. TASK-157: responsive srcset from the WebP width
 * variants (150/600/1200 + full) with a blurred 150px placeholder underneath,
 * plus native lazy loading on every image. The lightbox supports a close
 * button, prev/next navigation, and horizontal swipe/scroll for multi-photo
 * posts (all uploads are reachable, not just the first six grid cells).
 *
 * autoPlayVideo enables muted autoplay/pause on viewport for feeds that show
 * @videohype uploads.
 */
export default function MediaGallery({ media, autoPlayVideo = false }: { media: MediaItem[]; autoPlayVideo?: boolean }) {
    const [lightboxIndex, setLightboxIndex] = useState<number | null>(null);
    const scrollRef = useRef<HTMLDivElement>(null);

    const photos = media.filter((m) => m.type === 'photo');
    const videos = media.filter((m) => m.type === 'video');
    const visiblePhotos = photos.slice(0, 6);
    const hiddenCount = photos.length - visiblePhotos.length;
    const cols = photos.length === 1 ? 'grid-cols-1' : photos.length === 2 ? 'grid-cols-2' : 'grid-cols-2 sm:grid-cols-3';
    const cellH = photos.length === 1 ? 'max-h-[480px]' : photos.length === 4 ? 'h-40' : 'h-52 sm:h-64';

    const goTo = (index: number) => {
        if (photos.length === 0) return;
        setLightboxIndex(Math.min(photos.length - 1, Math.max(0, index)));
    };

    const go = (delta: number) => {
        if (lightboxIndex === null) return;
        goTo(lightboxIndex + delta);
    };

    useEffect(() => {
        if (lightboxIndex === null) return;
        const el = scrollRef.current;
        if (!el) return;
        const left = lightboxIndex * el.clientWidth;
        if (typeof el.scrollTo === 'function') {
            el.scrollTo({ left, behavior: 'smooth' });
        } else {
            el.scrollLeft = left;
        }
    }, [lightboxIndex]);

    useEffect(() => {
        if (lightboxIndex === null) return;
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'ArrowLeft') setLightboxIndex((current) => (current === null ? null : Math.max(0, current - 1)));
            if (e.key === 'ArrowRight') setLightboxIndex((current) => (current === null ? null : Math.min(photos.length - 1, current + 1)));
        };
        document.addEventListener('keydown', onKey);
        return () => document.removeEventListener('keydown', onKey);
    }, [lightboxIndex, photos.length]);

    if (media.length === 0) return null;

    const handleScroll = () => {
        const el = scrollRef.current;
        if (!el || el.clientWidth === 0) return;
        const index = Math.round(el.scrollLeft / el.clientWidth);
        setLightboxIndex((current) => (current === index ? current : index));
    };

    return (
        <>
            {videos.map((v) =>
                autoPlayVideo ? (
                    <AutoplayVideo key={v.id} src={v.url} poster={v.thumb_url} />
                ) : (
                    <video
                        key={v.id}
                        src={v.url}
                        poster={v.thumb_url ?? undefined}
                        controls
                        preload="metadata"
                        playsInline
                        className="mt-3 max-h-[480px] w-full rounded-lg bg-black"
                    />
                )
            )}
            {photos.length > 0 && (
                <div className={'mt-3 grid gap-1 overflow-hidden rounded-lg ' + cols}>
                    {visiblePhotos.map((m, i) => (
                        <PhotoCell
                            key={m.id}
                            photo={m}
                            label={`Open photo ${i + 1}`}
                            onClick={() => setLightboxIndex(i)}
                            className={cellH}
                            wide={photos.length === 1}
                        />
                    ))}
                    {hiddenCount > 0 && (
                        <button
                            type="button"
                            onClick={() => goTo(visiblePhotos.length)}
                            aria-label={`Show ${hiddenCount} more photo${hiddenCount === 1 ? '' : 's'}`}
                            className={'relative overflow-hidden bg-surface ' + cellH}
                        >
                            <span className="text-sm font-semibold text-ink-soft">+{hiddenCount}</span>
                        </button>
                    )}
                </div>
            )}
            <Modal show={lightboxIndex !== null} onClose={() => setLightboxIndex(null)} maxWidth="lg">
                {lightboxIndex !== null && (
                    <div className="relative">
                        <div
                            ref={scrollRef}
                            onScroll={handleScroll}
                            data-testid="lightbox-strip"
                            className="flex snap-x snap-mandatory items-center justify-start overflow-x-auto overscroll-x-contain [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
                        >
                            {photos.map((m, i) => (
                                <div key={m.id} className="flex w-full shrink-0 snap-start items-center justify-center p-1">
                                    <img
                                        src={m.url}
                                        srcSet={fullSrcSet(m)}
                                        sizes="(max-width: 1024px) 100vw, 1024px"
                                        alt=""
                                        loading="lazy"
                                        decoding="async"
                                        data-testid="lightbox-image"
                                        className="max-h-[75vh] w-full object-contain"
                                    />
                                </div>
                            ))}
                        </div>
                        <button
                            type="button"
                            onClick={() => setLightboxIndex(null)}
                            aria-label="Close image"
                            className="absolute right-2 top-2 z-10 rounded-full bg-black/60 p-2 text-white shadow-pop transition hover:bg-black/80"
                        >
                            <X size={20} />
                        </button>
                        {photos.length > 1 && (
                            <>
                                <button
                                    type="button"
                                    onClick={() => go(-1)}
                                    disabled={lightboxIndex === 0}
                                    aria-label="Previous image"
                                    className="absolute left-2 top-1/2 z-10 -translate-y-1/2 rounded-full bg-black/60 p-2 text-white shadow-pop transition hover:bg-black/80 disabled:opacity-40"
                                >
                                    <ChevronLeft size={20} />
                                </button>
                                <button
                                    type="button"
                                    onClick={() => go(1)}
                                    disabled={lightboxIndex === photos.length - 1}
                                    aria-label="Next image"
                                    className="absolute right-2 top-1/2 z-10 -translate-y-1/2 rounded-full bg-black/60 p-2 text-white shadow-pop transition hover:bg-black/80 disabled:opacity-40"
                                >
                                    <ChevronRight size={20} />
                                </button>
                                <div className="absolute bottom-2 left-1/2 z-10 -translate-x-1/2 rounded-full bg-black/60 px-3 py-1 text-xs font-semibold text-white">
                                    {lightboxIndex + 1} / {photos.length}
                                </div>
                            </>
                        )}
                    </div>
                )}
            </Modal>
        </>
    );
}

function PhotoCell({
    photo,
    label,
    onClick,
    className,
    wide,
}: {
    photo: MediaItem;
    label: string;
    onClick: () => void;
    className: string;
    wide: boolean;
}) {
    const [loaded, setLoaded] = useState(false);
    const blur = photo.variants?.['150'] ?? photo.thumb_url;

    return (
        <button type="button" onClick={onClick} aria-label={label} className={'relative overflow-hidden bg-surface ' + className}>
            {blur && (
                <img
                    src={blur}
                    alt=""
                    aria-hidden
                    className={'absolute inset-0 h-full w-full scale-110 object-cover blur-md transition-opacity duration-300 ' + (loaded ? 'opacity-0' : 'opacity-100')}
                />
            )}
            <img
                src={photo.thumb_url ?? photo.url}
                srcSet={cellSrcSet(photo)}
                sizes={wide ? '(max-width: 640px) 100vw, 640px' : '(max-width: 640px) 50vw, 213px'}
                alt=""
                loading="lazy"
                decoding="async"
                onLoad={() => setLoaded(true)}
                className={`relative h-full w-full object-cover transition-opacity duration-300 hover:opacity-95 ${loaded ? 'opacity-100' : 'opacity-0'}`}
            />
        </button>
    );
}

/** Grid cells: pick from the generated width variants (600 covers cell size). */
function cellSrcSet(m: MediaItem): string | undefined {
    const v = m.variants ?? {};
    const entries: string[] = [];
    if (v['150']) entries.push(`${v['150']} 150w`);
    if (v['600']) entries.push(`${v['600']} 600w`);
    if (v['1200']) entries.push(`${v['1200']} 1200w`);
    return entries.length >= 2 ? entries.join(', ') : undefined;
}

/** Lightbox: largest variants + original. */
function fullSrcSet(m: MediaItem): string | undefined {
    const v = m.variants ?? {};
    const entries: string[] = [];
    if (v['600']) entries.push(`${v['600']} 600w`);
    if (v['1200']) entries.push(`${v['1200']} 1200w`);
    entries.push(`${m.url} 1600w`);
    return entries.length >= 2 ? entries.join(', ') : undefined;
}