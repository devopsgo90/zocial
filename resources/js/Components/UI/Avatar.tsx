import { User } from 'lucide-react';

type Size = 'xs' | 'sm' | 'md' | 'lg' | 'xl';

const px: Record<Size, number> = { xs: 24, sm: 32, md: 40, lg: 56, xl: 128 };
const text: Record<Size, string> = {
    xs: 'text-[10px]',
    sm: 'text-xs',
    md: 'text-sm',
    lg: 'text-lg',
    xl: 'text-4xl',
};

export interface AvatarProps {
    src?: string | null;
    name: string;
    size?: Size;
    online?: boolean | null;
    className?: string;
    linkClass?: string;
    href?: string;
}

function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0]?.toUpperCase() ?? '')
        .join('');
}

export default function Avatar({
    src,
    name,
    size = 'md',
    online,
    className = '',
    href,
}: AvatarProps) {
    const d = px[size];
    const inner = (
        <span
            className={`relative inline-flex shrink-0 items-center justify-center overflow-hidden rounded-full bg-gradient-to-br from-accent to-primary text-white ${text[size]} ${className}`}
            style={{ width: d, height: d }}
            aria-label={name}
        >
            {src ? (
                <img src={src} alt={name} className="h-full w-full object-cover" loading="lazy" />
            ) : (
                initials(name) || <User size={Math.round(d * 0.5)} />
            )}
            {online != null && (
                <span
                    className={`absolute bottom-0 right-0 rounded-full ring-2 ring-white dark:ring-slate-900 ${online ? 'bg-green-500' : 'bg-ink-soft/40'}`}
                    style={{ width: Math.max(8, d * 0.22), height: Math.max(8, d * 0.22) }}
                    title={online ? 'Online' : 'Offline'}
                />
            )}
        </span>
    );
    return href ? <a href={href}>{inner}</a> : inner;
}
