import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.jsx'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600, 700],
                }),
            ],
        }),
        react(),
        tailwindcss(),
    ],
    server: {
        // Port przypiety jawnie, bo domyslny 5173 zajmuje kontener Docker
        // (ai-assistant-laravel.test-1 publikuje 127.0.0.1:5173). Bez tego
        // Vite laduje tylko na IPv6, a wszystko, co rozwiaze "localhost" na
        // IPv4, trafia do Dockera, ktory przyjmuje polaczenie i milczy -
        // kazde takie zadanie wisi do timeoutu.
        host: '127.0.0.1',
        port: 5174,
        strictPort: true,
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
