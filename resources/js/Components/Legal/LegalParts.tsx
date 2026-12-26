import type { ReactNode } from 'react';

export function LegalSection({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="space-y-2">
            <h3 className="text-base font-bold text-ink">{title}</h3>
            <div className="space-y-2 text-sm leading-relaxed text-ink-soft">{children}</div>
        </section>
    );
}

export function LegalList({ items }: { items: string[] }) {
    return (
        <ul className="list-disc space-y-1.5 pl-5 text-sm leading-relaxed text-ink-soft">
            {items.map((item) => (
                <li key={item}>{item}</li>
            ))}
        </ul>
    );
}