import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    server: {
        // Force IPv4 loopback. Without this, Vite resolves "localhost" via
        // Node's DNS order, which on some machines returns ::1 first — the
        // dev server then binds to IPv6-only, and any browser/tool that
        // connects via 127.0.0.1 gets connection-refused on every asset and
        // HMR request, hanging the whole page (looks like a frozen/duplicated UI).
        host: '127.0.0.1',
    },
    plugins: [
        laravel({
            input: 'resources/js/app.ts',
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
    ],
});
