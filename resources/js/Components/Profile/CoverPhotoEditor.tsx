import { RotateCcw } from 'lucide-react';
import { useCallback, useEffect, useRef, useState, type PointerEvent as ReactPointerEvent } from 'react';

const TARGET_WIDTH = 1400;
const TARGET_HEIGHT = 400;

export default function CoverPhotoEditor({ src, onCrop }: { src: string; onCrop: (file: File | null) => void }) {
    const frameRef = useRef<HTMLDivElement>(null);
    const imageRef = useRef<HTMLImageElement>(null);
    const dragRef = useRef<{ startX: number; startY: number; originX: number; originY: number } | null>(null);
    const onCropRef = useRef(onCrop);
    onCropRef.current = onCrop;

    const [frame, setFrame] = useState({ width: 0, height: 0 });
    const [natural, setNatural] = useState({ width: 0, height: 0 });
    const [position, setPosition] = useState({ x: 0, y: 0 });

    useEffect(() => {
        const el = frameRef.current;
        if (!el) return;
        const update = () => {
            const rect = el.getBoundingClientRect();
            setFrame({ width: rect.width, height: rect.height });
        };
        update();
        const observer = new ResizeObserver(update);
        observer.observe(el);
        return () => observer.disconnect();
    }, []);

    const scale = natural.width && natural.height && frame.width && frame.height ? Math.max(frame.width / natural.width, frame.height / natural.height) : 0;
    const displayWidth = natural.width * scale;
    const displayHeight = natural.height * scale;
    const minX = frame.width / 2 - displayWidth / 2;
    const maxX = displayWidth / 2 - frame.width / 2;
    const minY = frame.height / 2 - displayHeight / 2;
    const maxY = displayHeight / 2 - frame.height / 2;

    const clamp = (value: number, min: number, max: number) => Math.min(max, Math.max(min, value));

    const commit = useCallback(() => {
        const image = imageRef.current;
        if (!image || !image.complete || !natural.width || !frame.width || !displayWidth || !displayHeight) return;

        const sx = (displayWidth / 2 - frame.width / 2 - position.x) / displayWidth * natural.width;
        const sy = (displayHeight / 2 - frame.height / 2 - position.y) / displayHeight * natural.height;
        const sw = frame.width / displayWidth * natural.width;
        const sh = frame.height / displayHeight * natural.height;

        const canvas = document.createElement('canvas');
        canvas.width = TARGET_WIDTH;
        canvas.height = TARGET_HEIGHT;
        const ctx = canvas.getContext('2d');
        if (!ctx) return;

        ctx.drawImage(image, sx, sy, sw, sh, 0, 0, TARGET_WIDTH, TARGET_HEIGHT);
        canvas.toBlob((blob) => {
            if (!blob) {
                onCropRef.current(null);
                return;
            }
            const file = new File([blob], 'cover.webp', { type: blob.type || 'image/webp' });
            onCropRef.current(file);
        }, 'image/webp', 0.9);
    }, [displayHeight, displayWidth, frame.height, frame.width, natural.height, natural.width, position.x, position.y]);

    useEffect(() => {
        commit();
    }, [commit]);

    const onPointerDown = (event: ReactPointerEvent<HTMLDivElement>) => {
        if (event.pointerType === 'mouse' && event.button !== 0) return;
        event.currentTarget.setPointerCapture(event.pointerId);
        dragRef.current = {
            startX: event.clientX,
            startY: event.clientY,
            originX: position.x,
            originY: position.y,
        };
    };

    const onPointerMove = (event: ReactPointerEvent<HTMLDivElement>) => {
        const drag = dragRef.current;
        if (!drag) return;
        setPosition({
            x: clamp(drag.originX + event.clientX - drag.startX, minX, maxX),
            y: clamp(drag.originY + event.clientY - drag.startY, minY, maxY),
        });
    };

    const endDrag = (event: ReactPointerEvent<HTMLDivElement>) => {
        dragRef.current = null;
        if (event.currentTarget.hasPointerCapture(event.pointerId)) {
            event.currentTarget.releasePointerCapture(event.pointerId);
        }
        commit();
    };

    return (
        <div className="space-y-2">
            <div
                ref={frameRef}
                className="relative w-full overflow-hidden rounded-lg bg-surface select-none touch-none"
                style={{ aspectRatio: '1400 / 400' }}
                onPointerDown={onPointerDown}
                onPointerMove={onPointerMove}
                onPointerUp={endDrag}
                onPointerCancel={endDrag}
            >
                <img
                    ref={imageRef}
                    src={src}
                    alt="Cover preview"
                    draggable={false}
                    onLoad={(event) => {
                        const target = event.currentTarget;
                        setNatural({ width: target.naturalWidth, height: target.naturalHeight });
                    }}
                    style={
                        natural.width
                            ? {
                                  width: displayWidth,
                                  height: displayHeight,
                                  left: '50%',
                                  top: '50%',
                                  transform: `translate(-50%, -50%) translate(${position.x}px, ${position.y}px)`,
                              }
                            : { width: '100%', height: '100%', objectFit: 'cover' }
                    }
                    className="absolute object-cover"
                />
                <div className="pointer-events-none absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent p-3">
                    <p className="text-xs font-medium text-white">Drag to reposition · 3.5:1</p>
                </div>
            </div>
            <div className="flex items-center justify-between gap-3 px-1">
                <p className="text-xs text-ink-soft">Saved at 1400 × 400</p>
                <button
                    type="button"
                    onClick={() => setPosition({ x: 0, y: 0 })}
                    className="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold text-ink-soft transition hover:bg-accent-soft hover:text-primary-deep"
                >
                    <RotateCcw size={13} /> Reset
                </button>
            </div>
        </div>
    );
}