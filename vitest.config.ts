import vue from '@vitejs/plugin-vue';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';

// Unit tests for the dashboard chart (component and options file). They run in
// jsdom, with ApexCharts replaced by a small stub, so no browser is needed.
export default defineConfig({
    plugins: [vue()],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
            'ziggy-js': fileURLToPath(
                new URL('./vendor/tightenco/ziggy', import.meta.url),
            ),
        },
    },
    test: {
        environment: 'jsdom',
        include: ['resources/js/**/*.test.ts'],
        globals: false,
    },
});
