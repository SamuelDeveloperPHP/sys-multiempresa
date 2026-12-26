import '../css/app.css';
import './bootstrap';

import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import LimiteDeErro from './Components/LimiteDeErro';
import { iniciarRegistroErros, registrarErro } from './utils/registroErros';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: async (name) => {
        const page = await resolvePageComponent(`./Pages/${name}.jsx`, import.meta.glob('./Pages/**/*.jsx'));
        if (name.startsWith('Mobile/')) {
            const { default: MobileContext } = await import('./offline/MobileContext');
            page.default.layout = child => <MobileContext>{child}</MobileContext>;
        }
        return page;
    },
    setup({ el, App, props }) {
        iniciarRegistroErros({ pagina: props.initialPage, roteador: router, http: window.axios });
        const root = createRoot(el, {
            onCaughtError: (erro) => { console.error(erro); registrarErro(erro); },
            onUncaughtError: (erro) => { console.error(erro); registrarErro(erro); },
        });
        root.render(<LimiteDeErro><App {...props} /></LimiteDeErro>);
    },
    progress: {
        color: '#4B5563',
    },
});
