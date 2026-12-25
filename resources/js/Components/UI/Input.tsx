import { forwardRef, useId, type InputHTMLAttributes, type TextareaHTMLAttributes } from 'react';
import type { LucideIcon } from 'lucide-react';

interface FieldWrapProps {
    label?: string;
    error?: string;
    hint?: string;
    htmlFor: string;
    required?: boolean;
    children: React.ReactNode;
}

function FieldWrap({ label, error, hint, htmlFor, required, children }: FieldWrapProps) {
    return (
        <div className="w-full">
            {label && (
                <label htmlFor={htmlFor} className="mb-1.5 block text-sm font-semibold text-ink">
                    {label}
                    {required && <span className="ml-0.5 text-red-500">*</span>}
                </label>
            )}
            {children}
            {error ? (
                <p className="mt-1.5 text-sm text-red-600">{error}</p>
            ) : hint ? (
                <p className="mt-1.5 text-xs text-ink-soft">{hint}</p>
            ) : null}
        </div>
    );
}

const inputClass = (hasError: boolean, hasIcon: boolean) =>
    [
        'w-full rounded-lg border bg-white text-ink placeholder:text-ink-soft/60',
        'transition-colors duration-150 focus:outline-none focus:ring-2',
        hasIcon ? 'pl-10' : 'pl-3.5',
        hasError
            ? 'border-red-400 focus:border-red-500 focus:ring-red-100'
            : 'border-line hover:border-accent focus:border-primary focus:ring-accent/30',
        'h-11 text-[15px]',
    ].join(' ');

export interface InputProps extends InputHTMLAttributes<HTMLInputElement> {
    label?: string;
    error?: string;
    hint?: string;
    icon?: LucideIcon;
}

const Input = forwardRef<HTMLInputElement, InputProps>(function Input(
    { label, error, hint, icon: Icon, className = '', required, id, ...rest },
    ref,
) {
    const autoId = useId();
    const inputId = id ?? autoId;
    return (
        <FieldWrap label={label} error={error} hint={hint} htmlFor={inputId} required={required}>
            <div className="relative">
                {Icon && (
                    <Icon
                        size={18}
                        className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-soft"
                    />
                )}
                <input
                    ref={ref}
                    id={inputId}
                    required={required}
                    className={`${inputClass(Boolean(error), Boolean(Icon))} ${className}`}
                    {...rest}
                />
            </div>
        </FieldWrap>
    );
});

export interface TextareaProps extends TextareaHTMLAttributes<HTMLTextAreaElement> {
    label?: string;
    error?: string;
    hint?: string;
}

const Textarea = forwardRef<HTMLTextAreaElement, TextareaProps>(function Textarea(
    { label, error, hint, className = '', required, id, rows = 4, ...rest },
    ref,
) {
    const autoId = useId();
    const inputId = id ?? autoId;
    return (
        <FieldWrap label={label} error={error} hint={hint} htmlFor={inputId} required={required}>
            <textarea
                ref={ref}
                id={inputId}
                rows={rows}
                required={required}
                className={[
                    'w-full rounded-lg border bg-white px-3.5 py-2.5 text-ink placeholder:text-ink-soft/60',
                    'transition-colors duration-150 focus:outline-none focus:ring-2',
                    error
                        ? 'border-red-400 focus:border-red-500 focus:ring-red-100'
                        : 'border-line hover:border-accent focus:border-primary focus:ring-accent/30',
                    className,
                ].join(' ')}
                {...rest}
            />
        </FieldWrap>
    );
});

export { Input, Textarea };
