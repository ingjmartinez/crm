import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import AppLayout from './Layouts/AppLayout.vue';
import { uiComponents } from './Components/ui';
import { widgetComponents } from './Components/widgets';
import { loadVelzonLibrary, velzonLibraries } from './libraries';
import './styles/velzon/config/saas/app.scss';
import './styles/app.css';

const pages = import.meta.glob('./pages/**/*.vue');

createInertiaApp({
    title: (title) => `${title ? `${title} · ` : ''}CRM V2`,
    resolve: async (name) => {
        const load = pages[`./pages/${name}.vue`];
        if (!load) throw new Error(`Página V2 desconocida: ${name}`);
        const page = await load();
        page.default.layout ??= AppLayout;
        return page;
    },
    setup({ el, App, props, plugin }) {
        const app = createApp({ render: () => h(App, props) }).use(plugin);
        app.provide('velzon', { load: loadVelzonLibrary, libraries: velzonLibraries });
        for (const [name, component] of Object.entries({ ...uiComponents, ...widgetComponents })) {
            app.component(name, component);
        }
        app.mount(el);
    },
    progress: { color: '#438eff' },
});
