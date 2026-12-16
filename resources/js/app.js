import '../css/app.css';
import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { createI18n } from 'vue-i18n';
import en from './lang/en.json';
import ar from './lang/ar.json';

const i18n = createI18n({
    legacy: false,
    locale: document.documentElement.lang?.startsWith('ar') ? 'ar' : 'en',
    fallbackLocale: 'en',
    messages: { en, ar },
});

const pages = import.meta.glob('./Pages/**/*.vue', { eager: true });

createInertiaApp({
    title: (title) => (title ? `${title} · Admissions demo` : 'Admissions demo'),
    resolve: (name) => {
        const page = pages[`./Pages/${name}.vue`];
        if (!page) throw new Error(`Page not found: ${name}`);
        return page.default ?? page;
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(i18n)
            .mount(el);
    },
    progress: { color: '#8E3A9D' },
});
