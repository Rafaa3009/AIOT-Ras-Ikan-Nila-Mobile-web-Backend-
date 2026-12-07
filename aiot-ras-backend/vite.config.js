import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    // Pastikan hanya ada satu instance registry Firebase di bundel. Tanpa ini,
    // `firebase/app` dan `firebase/messaging` dapat memakai salinan
    // `@firebase/app` berbeda sehingga getMessaging() gagal.
    resolve: {
        dedupe: ['@firebase/app', '@firebase/component', '@firebase/util'],
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
