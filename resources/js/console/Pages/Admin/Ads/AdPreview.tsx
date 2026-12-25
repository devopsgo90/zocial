import Card from '@/Components/UI/Card';

type PreviewProps = {
    /** What the preview element should render: <img> or a <video> player. */
    format: 'banner' | 'video';
    /** Ad placement key — selects the mock slot frame. */
    placement: string;
    /** Owner-only media route URL (or object URL for a freshly picked file). */
    src: string | null;
    title: string;
};

type Frame = { label: string; box: string; media: string };

const FALLBACK_FRAME: Frame = { label: 'Sidebar banner', box: 'w-[300px] max-w-full', media: 'aspect-[6/5]' };

// Approximate aspect/width of each slot on the user site (TASK-245 finalises
// the real containers; this is a framing aid, not a pixel-perfect clone).
const FRAMES: Record<string, Frame> = {
    feed_banner: { label: 'Feed banner', box: 'max-w-[560px]', media: 'aspect-video' },
    feed_video: { label: 'Feed video', box: 'max-w-[560px]', media: 'aspect-video' },
    sidebar_banner: FALLBACK_FRAME,
    explore_banner: { label: 'Explore banner', box: 'max-w-[420px]', media: 'aspect-[4/3]' },
};

export default function AdPreview({ format, placement, src, title }: PreviewProps) {
    const frame: Frame = FRAMES[placement] ?? FALLBACK_FRAME;

    return (
        <Card>
            <div className="flex items-center justify-between gap-2">
                <h2 className="text-sm font-bold text-ink">Placement preview</h2>
                <span className="rounded-md bg-accent-soft px-2 py-0.5 text-[11px] font-semibold text-primary-deep">
                    {frame.label}
                </span>
            </div>
            <p className="mt-1 text-xs text-ink-soft">Approximate slot — final sizing is responsive.</p>

            <div className={`mt-3 overflow-hidden rounded-card border border-line bg-surface ${frame.box}`}>
                {src ? (
                    <div className={`${frame.media} w-full bg-ink/5`}>
                        {format === 'video' ? (
                            <video
                                key={src}
                                src={src}
                                controls
                                muted
                                playsInline
                                className="h-full w-full object-cover"
                            />
                        ) : (
                            <img
                                src={src}
                                alt={`Preview of ${title || 'advertisement'}`}
                                className="h-full w-full object-cover"
                            />
                        )}
                    </div>
                ) : (
                    <div
                        className={`${frame.media} flex w-full items-center justify-center border border-dashed border-line px-4 text-center text-xs text-ink-soft`}
                    >
                        Upload media to see it framed here.
                    </div>
                )}
            </div>

            {src && (
                <p className="mt-2 truncate text-xs font-medium text-ink-soft" title={title}>
                    {title || 'Untitled advertisement'}
                </p>
            )}
        </Card>
    );
}
