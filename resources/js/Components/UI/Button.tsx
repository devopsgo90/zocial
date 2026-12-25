import { forwardRef, type ButtonHTMLAttributes } from 'react';
import { Loader2 } from 'lucide-react';

type Variant = 'primary' | 'secondary' | 'outline' | 'ghost' | 'danger';
type Size = 'sm' | 'md' | 'lg';

const variants: Record<Variant, string> = {
    primary:
        'bg-primary text-white shadow-card hover:bg-primary-dark active:bg-primary-deep disabled:bg-accent',
    secondary:
        'bg-accent-soft text-primary-deep hover:bg-accent/30 active:bg-accent/40 disabled:text-ink-soft',
    outline:
        'border border-line bg-white text-ink hover:border-accent hover:bg-accent-soft hover:text-primary-dark',
    ghost: 'text-ink-soft hover:bg-accent-soft hover:text-primary-dark',
    danger: 'bg-red-600 text-white hover:bg-red-700 active:bg-red-800 disabled:bg-red-300',
};

const sizes: Record<Size, string> = {
    sm: 'h-8 px-3 text-sm gap-1.5',
    md: 'h-10 px-4 text-sm gap-2',
    lg: 'h-11 px-6 text-base gap-2',
};

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
    variant?: Variant;
    size?: Size;
    loading?: boolean;
    block?: boolean;
}

const Button = forwardRef<HTMLButtonElement, ButtonProps>(function Button(
    { variant = 'primary', size = 'md', loading = false, block = false, className = '', disabled, children, ...rest },
    ref,
) {
    return (
        <button
            ref={ref}
            disabled={disabled || loading}
            className={[
                'inline-flex items-center justify-center rounded-lg font-semibold transition-all duration-150',
                'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
                'disabled:cursor-not-allowed active:scale-[.98]',
                variants[variant],
                sizes[size],
                block ? 'w-full' : '',
                className,
            ].join(' ')}
            {...rest}
        >
            {loading && <Loader2 className="animate-spin" size={size === 'sm' ? 14 : 16} />}
            {children}
        </button>
    );
});

export default Button;
