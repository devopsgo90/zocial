interface Props {
    status?: number;
    message?: string;
}

const copy: Record<number, { heading: string; sub: string }> = {
    403: { heading: 'Access denied', sub: 'You do not have permission to view this page.' },
    404: { heading: 'Page not found', sub: 'The page you are looking for was moved or no longer exists.' },
    500: { heading: 'Something went wrong', sub: 'An unexpected error occurred. Our team has been notified.' },
    503: { heading: 'Under maintenance', sub: 'Zocial is briefly down for maintenance. Check back soon.' },
};

export default function ErrorPage({ status = 500 }: Props) {
    const { heading, sub } = (copy[status] ?? copy[500])!;
    return (
        <div className="flex min-h-screen flex-col items-center justify-center bg-surface px-6 text-center">
            <a href="/" className="text-7xl font-extrabold tracking-tight text-primary">
                {status}
            </a>
            <h1 className="mt-4 text-2xl font-bold text-ink">{heading}</h1>
            <p className="mt-2 max-w-md text-ink-soft">{sub}</p>
            <a
                href="/"
                className="mt-8 rounded-lg bg-primary px-6 py-2.5 font-semibold text-white shadow-card transition hover:bg-primary-dark"
            >
                Back to Zocial
            </a>
        </div>
    );
}
