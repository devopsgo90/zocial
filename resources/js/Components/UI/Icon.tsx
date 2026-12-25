import type { ReactNode } from 'react';
import type { LucideIcon } from 'lucide-react';

/** Consistent default sizing for all Lucide icons across the app. */
export default function Icon({
    icon: IconComp,
    size = 20,
    className = '',
    strokeWidth = 2,
}: {
    icon: LucideIcon;
    size?: number;
    className?: string;
    strokeWidth?: number;
}) {
    return <IconComp size={size} strokeWidth={strokeWidth} className={className} aria-hidden="true" />;
}

export function EmptyState({
    icon: IconComp,
    title,
    description,
    action,
}: {
    icon: LucideIcon;
    title: string;
    description?: string;
    action?: ReactNode;
}) {
    return (
        <div className="flex flex-col items-center justify-center px-6 py-12 text-center">
            <div className="flex h-14 w-14 items-center justify-center rounded-full bg-accent-soft text-primary">
                <IconComp size={26} />
            </div>
            <h3 className="mt-4 font-bold text-ink">{title}</h3>
            {description && <p className="mt-1 max-w-sm text-sm text-ink-soft">{description}</p>}
            {action && <div className="mt-5">{action}</div>}
        </div>
    );
}
