export interface CardProps {
    children: React.ReactNode;
    className?: string;
    padded?: boolean;
}

export default function Card({ children, className = '', padded = true }: CardProps) {
    return (
        <section
            className={`rounded-card border border-line/70 bg-white shadow-card ${padded ? 'p-4 sm:p-5' : ''} ${className}`}
        >
            {children}
        </section>
    );
}

export function CardHeader({ children, className = '' }: CardProps) {
    return (
        <header className={`mb-3 flex items-center justify-between ${className}`}>{children}</header>
    );
}

export function CardTitle({ children, className = '' }: CardProps) {
    return <h2 className={`text-base font-bold text-ink ${className}`}>{children}</h2>;
}
