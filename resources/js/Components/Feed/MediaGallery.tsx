import type { MediaItem } from '@/Types';
import { useState } from 'react';
import Modal from '@/Components/UI/Modal';

/**
 * Photo/video renderer. TASK-157: responsive srcset from the WebP width
 * variants (150/600/1200 + full) with a blurred 150px placeholder underneath,
 * plus native lazy loading on every image.
 */
export default function MediaGallery({ media }: { media: MediaItem[] }) {
    const [lightbox, setLightbox] = useState<MediaItem | null>(null);

    if (media.length === 0) return null;

    const photos = media.filter((m) => m.type === 'photo');
    const videos = media.filter((m) => m.type === 'video');
    const cols = photos.length === 1 ? 'grid-cols-1' : photos.length === 2 ? 'grid-cols-2' : 'grid-cols-2 sm:grid-cols-3';
    const cellH = photos.length === 1 ? 'max-h-[480px]' : photos.length === 4 ? 'h-40' : 'h-52 sm:h-64';

    return (
        <>
            {videos.map((v) => (
                <video
                    key={v.id}
                    src={v.url}
                    poster={v.thumb_url ?? undefined}
                    controls
                    preload="metadata"
                    playsInline
                    className="mt-3 max-h-[480px] w-full rounded-lg bg-black"
                />
            ))}
            {photos.length > 0 && (
                <div className={'mt-3 grid gap-1 overflow-hidden rounded-lg ' + cols}>
                    {photos.slice(0, 6).map((m) => (
                        <PhotoCell key={m.id} photo={m} onClick={() => setLightbox(m)} className={cellH} wide={photos.length === 1} />
                    ))}
                </div>
            )}
            <Modal show={lightbox !== null} onClose={() => setLightbox(null)} maxWidth="lg">
                {lightbox && (
                    <img
                        src={lightbox.url}
                        srcSet={fullSrcSet(lightbox)}
                        sizes="(max-width: 1024px) 100vw, 1024px"
                        alt=""
                        loading="lazy"
                        decoding="async"
                        className="max-h-[75vh] w-full rounded-lg object-contain"
                    />
                )}
            </Modal>
        </>
    );
}

function PhotoCell({ photo, onClick, className, wide }: { photo: MediaItem; onClick: () => void; className: string; wide: boolean }) {
    const [loaded, setLoaded] = useState(false);
    const blur = photo.variants?.['150'] ?? photo.thumb_url;

    return (
        <button type="button" onClick={onClick} className={'relative overflow-hidden bg-surface ' + className}>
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
