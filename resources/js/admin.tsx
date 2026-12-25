import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import { ToastProvider } from '@/Components/UI/Toast';
import '../css/admin.css';

const appName = 'Zocial Owner Console';

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: async (name) => {
        // TASK-207: lazy page chunks — only the current console route loads
        // initially. Pages are rendered as Admin/Login etc. and live under
        // console/Pages/Admin/... (nested Ads pages included), so the full
        // name is used as the glob key. (An earlier revision stripped the
        // Admin/ prefix and looked for console/Pages/Login.tsx, which made
        // every admin page blank — including TASK-238 ads after login.)
        const pages = import.meta.glob<{ default: React.ComponentType }>('./console/Pages/**/*.tsx');
        const key = `./console/Pages/${name}.tsx`;
        const loader = pages[key];
        if (!loader) throw new Error(`Inertia admin page not found: ${name}`);
        const page = await loader();
        return page.default;
    },
    setup({ el, App, props }) {
        createRoot(el).render(
            <ToastProvider>
                <App {...props} />
            </ToastProvider>,
        );
    },
    progress: {
        color: '#7c3aed',
        showSpinner: false,
    },
});
