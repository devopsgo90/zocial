import type { ReactNode } from 'react';

export default function GuestLayout({ children }: { children: ReactNode }) {
    return (
        <div className="flex min-h-screen items-center justify-center bg-gradient-to-br from-white via-accent-soft to-surface px-4 py-10">
            <div className="w-full max-w-5xl">
                <div className="grid items-center gap-10 md:grid-cols-2">
                    <div className="hidden md:block">
                        <svg width="120" height="120" viewBox="0 0 48 48" fill="none" aria-label="Zocial">
                            <rect x="2" y="2" width="44" height="44" rx="14" fill="#7C3AED" />
                            <path d="M15 16h18L20 32h13" stroke="#fff" strokeWidth="5" strokeLinecap="round" strokeLinejoin="round" />
                            <circle cx="15.5" cy="32.5" r="2.5" fill="#A78BFA" />
                        </svg>
                        <h1 className="mt-6 text-4xl font-extrabold tracking-tight text-ink">
                            Zocial
                        </h1>
                        <p className="mt-3 text-lg text-ink-soft">
                            Connect with friends, join communities, and share what matters —
                            all in one clean, modern place.
                        </p>
                        <ul className="mt-6 space-y-2 text-sm text-ink-soft">
                            <li>• Share posts, photos and videos</li>
                            <li>• Private messaging with live notifications</li>
                            <li>• Groups, discovery and trends</li>
                        </ul>
                    </div>
                    <div className="animate-fade-in mx-auto w-full max-w-md rounded-card bg-white p-8 shadow-pop">
                        {children}
                    </div>
                </div>
            </div>
        </div>
    );
}
