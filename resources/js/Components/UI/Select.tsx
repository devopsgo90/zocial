import { forwardRef, useId, type SelectHTMLAttributes } from 'react';
import { ChevronDown } from 'lucide-react';

export interface SelectProps extends SelectHTMLAttributes<HTMLSelectElement> {
    label?: string;
    error?: string;
    options: { value: string; label: string }[];
    placeholder?: string;
}

const Select = forwardRef<HTMLSelectElement, SelectProps>(function Select(
    { label, error, options, placeholder, className = '', required, id, ...rest },
    ref,
) {
    const autoId = useId();
    const selectId = id ?? autoId;
    return (
        <div className="w-full">
            {label && (
                <label htmlFor={selectId} className="mb-1.5 block text-sm font-semibold text-ink">
                    {label}
                </label>
            )}
            <div className="relative">
                <select
                    ref={ref}
                    id={selectId}
                    required={required}
                    className={[
                        'h-11 w-full appearance-none rounded-lg border bg-white pl-3.5 pr-10 text-[15px] text-ink',
                        'transition-colors duration-150 focus:outline-none focus:ring-2',
                        error
                            ? 'border-red-400 focus:border-red-500 focus:ring-red-100'
                            : 'border-line hover:border-accent focus:border-primary focus:ring-accent/30',
                        className,
                    ].join(' ')}
                    {...rest}
                >
                    {placeholder && <option value="">{placeholder}</option>}
                    {options.map((o) => (
                        <option key={o.value} value={o.value}>
                            {o.label}
                        </option>
                    ))}
                </select>
                <ChevronDown
                    size={16}
                    className="pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2 text-ink-soft"
                />
            </div>
            {error && <p className="mt-1.5 text-sm text-red-600">{error}</p>}
        </div>
    );
});

export default Select;
