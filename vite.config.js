import { defineConfig } from 'vite';
import inertia from '@inertiajs/vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/zh.css',
                'resources/css/huruf.css',
                'resources/js/app.js',
                'resources/css/dash.css',
                'resources/css/kamera.css',
                'resources/css/skrin.css',
                'resources/js/skrin.js',
                'resources/css/seating.css',
                'resources/js/customer/app.tsx',
                'resources/css/admin.css',
                'resources/js/admin/app.tsx',
            ],
            refresh: true,
        }),
        inertia({ ssr: false }),
        react(),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
