import '../css/app.css';
import '@fontsource-variable/newsreader';
import '@fontsource-variable/atkinson-hyperlegible-next';
import './bootstrap.ts';

import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, DefineComponent, Fragment, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import ToastContainer from './Components/ToastContainer.vue';

// Chrome 109+ (and most modern browsers) restore a page from the
// back-forward cache on Back/Forward without a network request, even when
// the response carried Cache-Control: no-store — that header stopped being
// enough to opt a page out of bfcache. A patient or staff member who logs
// out and presses Back would otherwise see their last authenticated page
// exactly as it looked before logout, until the next click made a real
// request. Forcing a reload whenever a page is restored from bfcache closes
// that gap: the reload re-requests the page from the server, which now
// correctly redirects to login.
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        window.location.reload();
    }
});

createInertiaApp({
    title: (title) => `${title} | AdU CMS`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob<DefineComponent>('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(Fragment, [h(App, props), h(ToastContainer)]) })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: {
        color: '#4B5563',
    },
});
