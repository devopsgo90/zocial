import { usePage } from '@inertiajs/react';
import { CheckCircle2, Info, X, XCircle } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FlashMessages, SharedProps } from '@/Types';

const styles = {
    success: { cls: 'border-green-200 bg-green-50 text-green-800', Icon: CheckCircle2 },
    error: { cls: 'border-red-200 bg-red-50 text-red-700', Icon: XCircle },
    info: { cls: 'border-accent/40 bg-accent-soft text-primary-deep', Icon: Info },
} as const;

export default function FlashToast() {
    const { flash } = usePage<SharedProps>().props;
    const [visible, setVisible] = useState(false);
    const [key, setKey] = useState(0);

    useEffect(() => {
        if (hasAny(flash)) {
            setVisible(true);
            setKey((k) => k + 1);
            const t = setTimeout(() => setVisible(false), 5000);
            return () => clearTimeout(t);
        }
    }, [flash]);

    if (!visible || !hasAny(flash)) return null;

    return (
        <div className="fixed bottom-20 right-4 z-50 flex flex-col gap-2 md:bottom-6" key={key}>
            {(['success', 'error', 'info'] as const).map((kind) => {
                const msg = flash[kind];
                if (!msg) return null;
                const { cls, Icon } = styles[kind];
                return (
                    <div
                        role="status"
                        className={`animate-fade-in flex w-80 items-start gap-2.5 rounded-card border px-4 py-3 text-sm font-medium shadow-pop ${cls}`}
                    >
                        <Icon size={18} className="mt-0.5 shrink-0" />
                        <p className="flex-1">{msg}</p>
                        <button type="button" onClick={() => setVisible(false)} aria-label="Dismiss">
                            <X size={16} />
                        </button>
                    </div>
                );
            })}
        </div>
    );
}

function hasAny(f: FlashMessages): boolean {
    return Boolean(f.success || f.error || f.info);
}
