import { AlertOctagon } from 'lucide-react';
import Button from '@/Components/UI/Button';

/** Failure state with retry — for async panels (feed pages, sidebars). */
export default function ErrorState({
    title = 'Failed to load',
    description = 'Something went wrong while loading this content.',
    onRetry,
}: {
    title?: string;
    description?: string;
    onRetry?: () => void;
}) {
    return (
        <div className="flex flex-col items-center justify-center px-6 py-10 text-center">
            <div className="flex h-12 w-12 items-center justify-center rounded-full bg-red-50 text-red-500">
                <AlertOctagon size={24} />
            </div>
            <h3 className="mt-3 font-bold text-ink">{title}</h3>
            <p className="mt-1 max-w-sm text-sm text-ink-soft">{description}</p>
            {onRetry && (
                <Button variant="outline" size="sm" className="mt-4" onClick={onRetry}>
                    Try again
                </Button>
            )}
        </div>
    );
}
