import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import scopeSaas from './resources/js/v2/styles/scope-saas.js';

export default defineConfig({
    css: { postcss: { plugins: [scopeSaas()] } },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/bi/app.js', 'resources/js/v2/app.js'],
            refresh: true,
        }),
        tailwindcss(),
        vue(),
    ],
});
