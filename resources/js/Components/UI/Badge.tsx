import type { ReactNode } from 'react';

type Tone = 'primary' | 'success' | 'warning' | 'danger' | 'neutral';

const tones: Record<Tone, string> = {
    primary: 'bg-accent-soft text-primary-deep',
    success: 'bg-green-50 text-green-700',
    warning: 'bg-amber-50 text-amber-700',
    danger: 'bg-red-50 text-red-600',
    neutral: 'bg-surface text-ink-soft',
};

export default function Badge({
    children,
    tone = 'primary',
    className = '',
}: {
    children: ReactNode;
    tone?: Tone;
    className?: string;
}) {
    return (
        <span
            className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold ${tones[tone]} ${className}`}
        >
            {children}
        </span>
    );
}

/** Numeric counter pill (nav badges). */
export function CounterBadge({ count, className = '' }: { count: number; className?: string }) {
    if (count <= 0) return null;
    return (
        <span
            className={`flex h-5 min-w-5 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-bold leading-none text-white ${className}`}
        >
            {count > 99 ? '99+' : count}
        </span>
    );
}
