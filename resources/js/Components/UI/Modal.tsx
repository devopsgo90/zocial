import { useEffect, type ReactNode } from 'react';
import { X } from 'lucide-react';

export interface ModalProps {
    show: boolean;
    onClose: () => void;
    title?: string;
    children: ReactNode;
    maxWidth?: 'sm' | 'md' | 'lg';
}

const maxW = { sm: 'max-w-sm', md: 'max-w-lg', lg: 'max-w-2xl' };

export default function Modal({ show, onClose, title, children, maxWidth = 'md' }: ModalProps) {
    useEffect(() => {
        if (!show) return;
        const onKey = (e: KeyboardEvent) => e.key === 'Escape' && onClose();
        document.addEventListener('keydown', onKey);
        document.body.style.overflow = 'hidden';
        return () => {
            document.removeEventListener('keydown', onKey);
            document.body.style.overflow = '';
        };
    }, [show, onClose]);

    if (!show) return null;

    return (
        <div
            className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-[2px]"
            onMouseDown={(e) => e.target === e.currentTarget && onClose()}
            role="dialog"
            aria-modal="true"
        >
            <div className={`animate-fade-in w-full ${maxW[maxWidth]} rounded-card bg-card shadow-pop`}>
                {title && (
                    <header className="flex items-center justify-between border-b border-line px-5 py-3.5">
                        <h2 className="text-base font-bold text-ink">{title}</h2>
                        <button
                            type="button"
                            onClick={onClose}
                            className="rounded-full p-1.5 text-ink-soft transition hover:bg-accent-soft hover:text-primary-deep"
                            aria-label="Close"
                        >
                            <X size={18} />
                        </button>
                    </header>
                )}
                <div className="px-5 py-4">{children}</div>
            </div>
        </div>
    );
}
