import '../css/app.css';
import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { createI18n } from 'vue-i18n';
import en from './lang/en.json';
import ar from './lang/ar.json';

// Screen files add their own namespaces in lang/en/*.json and lang/ar/*.json. Each file is merged in.
function deepMerge(target, source) {
    for (const [key, value] of Object.entries(source)) {
        if (value && typeof value === 'object' && !Array.isArray(value)) {
            target[key] = deepMerge(target[key] ?? {}, value);
        } else {
            target[key] = value;
        }
    }
    return target;
}
const extraEn = import.meta.glob('./lang/en/*.json', { eager: true });
const extraAr = import.meta.glob('./lang/ar/*.json', { eager: true });
const messages = { en: deepMerge({}, en), ar: deepMerge({}, ar) };
for (const mod of Object.values(extraEn)) deepMerge(messages.en, mod.default ?? mod);
for (const mod of Object.values(extraAr)) deepMerge(messages.ar, mod.default ?? mod);

const i18n = createI18n({
    legacy: false,
    locale: document.documentElement.lang?.startsWith('ar') ? 'ar' : 'en',
    fallbackLocale: 'en',
    messages,
});

const pages = import.meta.glob('./Pages/**/*.vue', { eager: true });

createInertiaApp({
    title: (title) => (title ? `${title} · Standard Touch School CRM` : 'Standard Touch School CRM'),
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
