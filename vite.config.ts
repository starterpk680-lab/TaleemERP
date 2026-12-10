import inertia from '@inertiajs/vite';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/css/marketing.css', 'resources/js/app.tsx', 'resources/js/public/home.ts'],
            refresh: true,
        }),
        inertia(),
        react(),
        tailwindcss(),
    ],
    build: {
        // Keep vendor chunks stable for long-term browser caching on shared hosting.
        rollupOptions: {
            output: {
                manualChunks(id: string) {
                    // recharts/d3 are left to automatic splitting: only chart pages import them, so they load on demand.
                    if (id.includes('node_modules/motion') || id.includes('node_modules/framer-motion')) return 'motion';
                    if (id.includes('node_modules/@radix-ui')) return 'radix';
                    if (id.includes('node_modules/react') || id.includes('node_modules/scheduler')) return 'react';
                    return undefined;
                },
            },
        },
    },
    server: {
        watch: { ignored: ['**/vendor/**', '**/storage/**'] },
    },
});
