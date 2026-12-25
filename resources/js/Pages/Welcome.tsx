interface Props {
    appName: string;
}

function ZocialLogo({ size = 40 }: { size?: number }) {
    return (
        <svg
            width={size}
            height={size}
            viewBox="0 0 48 48"
            fill="none"
            aria-label="Zocial logo"
        >
            <rect x="2" y="2" width="44" height="44" rx="14" fill="#7C3AED" />
            <path
                d="M15 16h18L20 32h13"
                stroke="#fff"
                strokeWidth="5"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
            <circle cx="15.5" cy="32.5" r="2.5" fill="#A78BFA" />
        </svg>
    );
}

export default function Welcome({ appName }: Props) {
    return (
        <div className="flex min-h-screen flex-col items-center justify-center bg-gradient-to-br from-white via-accent-soft to-surface px-6">
            <div className="animate-fade-in flex w-full max-w-md flex-col items-center text-center">
                <ZocialLogo size={72} />
                <h1 className="mt-6 text-4xl font-extrabold tracking-tight text-ink">
                    {appName}
                </h1>
                <p className="mt-3 text-lg text-ink-soft">
                    Connect. Share. Belong.
                </p>
                <div className="mt-8 flex w-full gap-3">
                    <a
                        href="/auth/register"
                        className="flex-1 rounded-lg bg-primary px-5 py-3 text-center font-semibold text-white shadow-card transition hover:bg-primary-dark active:scale-[.98]"
                    >
                        Create account
                    </a>
                    <a
                        href="/auth/login"
                        className="flex-1 rounded-lg border border-line bg-white px-5 py-3 text-center font-semibold text-primary transition hover:bg-accent-soft active:scale-[.98]"
                    >
                        Log in
                    </a>
                </div>
                <p className="mt-10 text-sm text-ink-soft">
                    Zocial platform · Inertia + React + Tailwind v4
                </p>
            </div>
        </div>
    );
}
