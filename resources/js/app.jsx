import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';

// Nazwa aplikacji przychodzi z konfiguracji PHP przez meta - zeby imie
// asystenta zylo w jednym miejscu, nie w dwoch jezykach.
const appName = document.querySelector('meta[name="app-name"]')?.content ?? 'Asystent';

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),

    resolve: (name) => {
        const pages = import.meta.glob('./Pages/**/*.jsx', { eager: true });

        return pages[`./Pages/${name}.jsx`];
    },

    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },

    progress: {
        color: '#6366f1',
        showSpinner: false,
    },
});
