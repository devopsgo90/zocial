/** Tiny fetch wrapper for optimistic social toggles (mirrors PostCard.like). */

export function csrfToken(): string {
    return document.querySelector('meta[name=csrf-token]')?.getAttribute('content') ?? '';
}

export async function jsonRequest<T>(url: string, method = 'POST', body?: Record<string, unknown>): Promise<T> {
    const res = await fetch(url, {
        method,
        headers: {
            'X-CSRF-TOKEN': csrfToken(),
            'Content-Type': 'application/json',
            Accept: 'application/json',
        },
        body: body ? JSON.stringify(body) : undefined,
    });

    if (!res.ok) {
        const detail = await res.json().catch(() => ({}));
        throw new Error((detail as { message?: string }).message ?? `Request failed (${res.status})`);
    }

    return res.json() as Promise<T>;
}
