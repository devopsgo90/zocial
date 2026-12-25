import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import { ToastProvider } from '@/Components/UI/Toast';
import '../css/admin.css';

const appName = 'Zocial Owner Console';

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: async (name) => {
        // TASK-207: lazy page chunks — only the current console route loads
        // initially. Pages are rendered as Admin/Login etc.; they live under
        // console/Pages (outside Pages/) so the user-site glob never picks
        // them up.
        const pages = import.meta.glob<{ default: React.ComponentType }>('./console/Pages/**/*.tsx');
        const key = `./console/Pages/${name.replace(/^Admin\//, '')}.tsx`;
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
