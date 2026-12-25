import { useRef } from 'react';
import { useForm as useInertiaForm } from '@inertiajs/react';
import type { FormDataType } from '@inertiajs/core';

/**
 * Inertia useForm wrapper with light client-side validation.
 * rules: map of field -> (data) => error message | undefined.
 */
export default function useForm<TForm extends FormDataType<TForm>>(
    initial: TForm,
    options?: {
        rules?: Partial<Record<keyof TForm, (data: TForm) => string | undefined>>;
    },
) {
    const form = useInertiaForm(initial);
    const rulesRef = useRef(options?.rules);
    rulesRef.current = options?.rules;

    const validate = (): boolean => {
        const errs: Record<string, string> = {};
        for (const key in rulesRef.current) {
            const fn = rulesRef.current[key];
            if (fn) {
                const msg = fn(form.data);
                if (msg) errs[key] = msg;
            }
        }
        form.setError(errs as never);
        return Object.keys(errs).length === 0;
    };

    const submitValid = (...args: Parameters<typeof form.submit>) => {
        if (!validate()) return;
        form.submit(...args);
    };

    return { ...form, validate, submitValid };
}
