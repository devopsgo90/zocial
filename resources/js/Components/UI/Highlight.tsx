/** TASK-141/142: wrap query-term matches in <mark> inside plain text. */
export default function Highlight({ text, term }: { text: string; term: string }) {
    const t = term.trim();
    if (!t || t.length < 2) return <>{text}</>;

    const escaped = t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const parts = text.split(new RegExp(`(${escaped})`, 'ig'));

    return (
        <>
            {parts.map((p, i) =>
                p.toLowerCase() === t.toLowerCase() ? (
                    <mark key={i} className="rounded bg-accent px-0.5 font-semibold text-ink">
                        {p}
                    </mark>
                ) : (
                    <span key={i}>{p}</span>
                ),
            )}
        </>
    );
}
