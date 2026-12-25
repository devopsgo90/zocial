import { useEffect, useRef, useState, type ReactNode } from 'react';

export interface DropdownProps {
    trigger: ReactNode;
    children: ReactNode;
    align?: 'left' | 'right';
    widthClass?: string;
}

/** Lightweight click-toggle dropdown with outside-click + Escape handling. */
export default function Dropdown({ trigger, children, align = 'right', widthClass = 'w-56' }: DropdownProps) {
    const [open, setOpen] = useState(false);
    const root = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!open) return;
        const onClick = (e: MouseEvent) => {
            if (root.current && !root.current.contains(e.target as Node)) setOpen(false);
        };
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') setOpen(false);
        };
        document.addEventListener('mousedown', onClick);
        document.addEventListener('keydown', onKey);
        return () => {
            document.removeEventListener('mousedown', onClick);
            document.removeEventListener('keydown', onKey);
        };
    }, [open]);

    return (
        <div className="relative" ref={root}>
            <div onClick={() => setOpen((v) => !v)}>{trigger}</div>
            {open && (
                <div
                    className={`animate-fade-in absolute z-40 mt-2 overflow-hidden rounded-card border border-line/70 bg-white py-1.5 shadow-pop ${widthClass} ${
                        align === 'right' ? 'right-0' : 'left-0'
                    }`}
                    role="menu"
                >
                    {children}
                </div>
            )}
        </div>
    );
}

export function DropdownItem({
    children,
    onClick,
    href,
    danger = false,
    icon: Icon,
}: {
    children: ReactNode;
    onClick?: () => void;
    href?: string;
    danger?: boolean;
    icon?: React.ComponentType<{ size?: number }>;
}) {
    const cls = [
        'flex w-full items-center gap-2.5 px-4 py-2.5 text-left text-sm font-medium transition-colors',
        danger ? 'text-red-600 hover:bg-red-50' : 'text-ink hover:bg-accent-soft hover:text-primary-deep',
    ].join(' ');
    const content = (
        <>
            {Icon && <Icon size={16} />}
            {children}
        </>
    );
    return href ? (
        <a href={href} className={cls} role="menuitem">
            {content}
        </a>
    ) : (
        <button type="button" className={cls} onClick={onClick} role="menuitem">
            {content}
        </button>
    );
}

export function DropdownDivider() {
    return <div className="my-1.5 h-px bg-line" />;
}
