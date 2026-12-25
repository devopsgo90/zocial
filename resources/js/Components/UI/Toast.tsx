import { createContext, useCallback, useContext, useState, type ReactNode } from 'react';
import { AlertTriangle, CheckCircle2, Info, X, XCircle } from 'lucide-react';

type ToastKind = 'success' | 'error' | 'warning' | 'info';

interface Toast {
    id: number;
    kind: ToastKind;
    message: string;
}

interface ToastContextValue {
    push: (kind: ToastKind, message: string) => void;
}

const ToastContext = createContext<ToastContextValue | null>(null);

export function useToast(): ToastContextValue {
    const ctx = useContext(ToastContext);
    if (!ctx) throw new Error('useToast must be used inside <ToastProvider>');
    return ctx;
}

const styles: Record<ToastKind, { cls: string; Icon: typeof Info }> = {
    success: { cls: 'border-green-200 bg-green-50 text-green-800', Icon: CheckCircle2 },
    error: { cls: 'border-red-200 bg-red-50 text-red-700', Icon: XCircle },
    warning: { cls: 'border-amber-200 bg-amber-50 text-amber-800', Icon: AlertTriangle },
    info: { cls: 'border-accent/40 bg-accent-soft text-primary-deep', Icon: Info },
};

let nextId = 1;

export function ToastProvider({ children }: { children: ReactNode }) {
    const [toasts, setToasts] = useState<Toast[]>([]);

    const dismiss = useCallback((id: number) => {
        setToasts((t) => t.filter((x) => x.id !== id));
    }, []);

    const push = useCallback(
        (kind: ToastKind, message: string) => {
            const id = nextId++;
            setToasts((t) => [...t.slice(-4), { id, kind, message }]);
            setTimeout(() => dismiss(id), 4500);
        },
        [dismiss],
    );

    return (
        <ToastContext.Provider value={{ push }}>
            {children}
            <div className="fixed bottom-20 right-4 z-50 flex flex-col gap-2 md:bottom-6">
                {toasts.map((t) => {
                    const { cls, Icon } = styles[t.kind];
                    return (
                        <div
                            key={t.id}
                            role="status"
                            className={`animate-fade-in flex w-80 items-start gap-2.5 rounded-card border px-4 py-3 text-sm font-medium shadow-pop ${cls}`}
                        >
                            <Icon size={18} className="mt-0.5 shrink-0" />
                            <p className="flex-1">{t.message}</p>
                            <button type="button" onClick={() => dismiss(t.id)} aria-label="Dismiss">
                                <X size={16} />
                            </button>
                        </div>
                    );
                })}
            </div>
        </ToastContext.Provider>
    );
}
