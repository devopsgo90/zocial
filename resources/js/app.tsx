import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import { ToastProvider } from '@/Components/UI/Toast';
import ThemeProvider from '@/Components/UI/ThemeProvider';
import '../css/app.css';

const appName = import.meta.env.VITE_APP_NAME || 'Zocial';

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: async (name) => {
        // TASK-156: lazy page chunks — only the current route's code loads initially.
        const pages = import.meta.glob<{ default: React.ComponentType }>('./Pages/**/*.tsx');
        const loader = pages[`./Pages/${name}.tsx`];
        if (!loader) throw new Error(`Inertia page not found: ${name}`);
        const page = await loader();
        return page.default;
    },
    setup({ el, App, props }) {
        createRoot(el).render(
            <ToastProvider>
                <ThemeProvider>
                    <App {...props} />
                </ThemeProvider>
            </ToastProvider>,
        );
    },
    progress: {
        color: '#7c3aed',
        showSpinner: false,
    },
});
