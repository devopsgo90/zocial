/** Skeleton primitives for loading states. */

export function SkeletonLine({ w = 'w-full', h = 'h-3.5', className = '' }: { w?: string; h?: string; className?: string }) {
    return <div className={`animate-pulse rounded-md bg-line/80 ${w} ${h} ${className}`} />;
}

export function SkeletonCircle({ d = 40, className = '' }: { d?: number; className?: string }) {
    return (
        <div
            className={`animate-pulse rounded-full bg-line/80 ${className}`}
            style={{ width: d, height: d }}
        />
    );
}

export function SkeletonBlock({ h = 'h-40', className = '' }: { h?: string; className?: string }) {
    return <div className={`animate-pulse rounded-lg bg-line/70 ${h} ${className}`} />;
}

export function PostSkeleton() {
    return (
        <div className="rounded-card border border-line/70 bg-white p-5 shadow-card">
            <div className="flex items-center gap-3">
                <SkeletonCircle d={44} />
                <div className="flex-1 space-y-2">
                    <SkeletonLine w="w-2/5" />
                    <SkeletonLine w="w-1/4" h="h-3" />
                </div>
            </div>
            <div className="mt-4 space-y-2">
                <SkeletonLine />
                <SkeletonLine w="w-4/5" />
            </div>
            <SkeletonBlock h="h-52" className="mt-4" />
        </div>
    );
}

export function ListSkeleton({ rows = 4 }: { rows?: number }) {
    return (
        <div className="space-y-3">
            {Array.from({ length: rows }).map((_, i) => (
                <div key={i} className="flex items-center gap-3">
                    <SkeletonCircle d={36} />
                    <SkeletonLine w="w-1/3" />
                </div>
            ))}
        </div>
    );
}

export function ProfileSkeleton() {
    return (
        <div className="space-y-4">
            <SkeletonBlock h="h-48" className="rounded-card" />
            <div className="flex items-center gap-3">
                <SkeletonCircle d={96} />
                <div className="space-y-2">
                    <SkeletonLine w="w-40" h="h-5" />
                    <SkeletonLine w="w-24" />
                </div>
            </div>
            <SkeletonLine w="w-3/4" />
            <PostSkeleton />
        </div>
    );
}

export function MessageSkeleton() {
    return (
        <div className="space-y-3">
            {Array.from({ length: 6 }).map((_, i) => (
                <div key={i} className={`flex ${i % 2 ? 'justify-end' : ''}`}>
                    <SkeletonBlock h="h-10" className={`rounded-2xl ${i % 2 ? 'w-2/5' : 'w-1/2'}`} />
                </div>
            ))}
        </div>
    );
}
