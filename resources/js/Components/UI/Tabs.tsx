import { useRef, useState } from 'react';

export interface TabDef {
    id: string;
    label: string;
    count?: number;
}

interface TabsProps {
    tabs: TabDef[];
    active: string;
    onChange: (id: string) => void;
    variant?: 'underline' | 'pill';
    /** Provide render fn for lazy panels. */
    renderPanel?: (id: string) => React.ReactNode;
}

/** Accessible tabs with arrow-key navigation (underline & pill styles). */
export default function Tabs({ tabs, active, onChange, variant = 'underline', renderPanel }: TabsProps) {
    const listRef = useRef<HTMLDivElement>(null);

    const onKeyDown = (e: React.KeyboardEvent) => {
        if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
        e.preventDefault();
        const idx = tabs.findIndex((t) => t.id === active);
        const next = e.key === 'ArrowRight' ? (idx + 1) % tabs.length : (idx - 1 + tabs.length) % tabs.length;
        onChange(tabs[next]!.id);
        (listRef.current?.querySelector(`[data-tab="${tabs[next]!.id}"]`) as HTMLElement)?.focus();
    };

    return (
        <>
            <div
                ref={listRef}
                role="tablist"
                onKeyDown={onKeyDown}
                className={
                    variant === 'pill'
                        ? 'flex gap-1 rounded-full bg-surface p-1'
                        : 'flex gap-1 border-b border-line'
                }
            >
                {tabs.map((t) => {
                    const isActive = t.id === active;
                    return (
                        <button
                            key={t.id}
                            type="button"
                            role="tab"
                            data-tab={t.id}
                            aria-selected={isActive}
                            tabIndex={isActive ? 0 : -1}
                            onClick={() => onChange(t.id)}
                            className={
                                variant === 'pill'
                                    ? `flex-1 rounded-full px-4 py-1.5 text-sm font-semibold transition ${
                                          isActive ? 'bg-white text-primary-deep shadow-card' : 'text-ink-soft hover:text-ink'
                                      }`
                                    : `-mt-px border-b-2 px-4 py-2.5 text-sm font-semibold transition ${
                                          isActive
                                              ? 'border-primary text-primary-deep'
                                              : 'border-transparent text-ink-soft hover:border-line hover:text-ink'
                                      }`
                            }
                        >
                            {t.label}
                            {t.count != null && <span className="ml-1.5 text-xs opacity-70">{t.count}</span>}
                        </button>
                    );
                })}
            </div>
            {renderPanel && (
                <div role="tabpanel" className="pt-4">
                    {renderPanel(active)}
                </div>
            )}
        </>
    );
}
