import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import path from 'node:path';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.tsx',
                // TASK-207: separate admin console entry — built as its own
                // manifest entry so the user-site bundle never references it.
                'resources/css/admin.css',
                'resources/js/admin.tsx',
            ],
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    resolve: {
        alias: { '@': path.resolve(__dirname, 'resources/js') },
    },
    server: {
        host: '127.0.0.1',
        strictPort: true,
    },
    build: {
        chunkSizeWarningLimit: 600,
        rollupOptions: {
            // TASK-156: split framework code from app code so the initial
            // payload is entry + vendor chunks; pages load on demand (lazy glob).
            output: {
                codeSplitting: {
                    groups: [
                        { name: 'vendor-react', test: /node_modules[\\/](react|react-dom|scheduler)[\\/]/ },
                        { name: 'vendor-inertia', test: /node_modules[\\/]@inertiajs[\\/]/ },
                        { name: 'vendor-icons', test: /node_modules[\\/]lucide-react[\\/]/ },
                    ],
                },
            },
        },
    },
});
