import '../css/app.css';
import './bootstrap';

import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import i18n, { getStoredLocale, syncLocaleCookie } from './i18n';
import { isNetworkError, isQuietError } from './utils/clientError';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

if (typeof window !== 'undefined' && !window.Capacitor?.isNativePlatform?.()) {
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        window.__crmInstallPrompt = event;
        window.dispatchEvent(new Event('crm-install-ready'));
    });
}

if (typeof window !== 'undefined' && 'serviceWorker' in navigator && !window.Capacitor?.isNativePlatform?.()) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

let noticeTimer = 0;
let noticeUntil = 0;

function showClientNotice(text) {
    if (typeof document === 'undefined' || !text) {
        return;
    }

    const now = Date.now();
    if (now < noticeUntil) {
        return;
    }

    noticeUntil = now + 8000;

    let box = document.getElementById('crm-client-notice');
    if (!box) {
        box = document.createElement('div');
        box.id = 'crm-client-notice';
        box.setAttribute('role', 'status');
        box.style.cssText = 'position:fixed;left:50%;bottom:24px;z-index:99999;max-width:min(420px,calc(100vw - 32px));transform:translateX(-50%);padding:12px 16px;border-radius:16px;background:#fff;color:#0f172a;font:500 14px/1.45 Manrope,ui-sans-serif,system-ui,sans-serif;box-shadow:0 12px 32px rgba(15,23,42,.14);border:1px solid rgba(15,23,42,.06);';
        document.body.appendChild(box);
    }

    box.textContent = text;
    window.clearTimeout(noticeTimer);
    noticeTimer = window.setTimeout(() => {
        box.remove();
    }, 4500);
}

function reportClientError(error) {
    if (isQuietError(error)) {
        return;
    }

    if (isNetworkError(error)) {
        showClientNotice(i18n.global.t('common.network'));
        return;
    }

    console.error(error);
    showClientNotice(i18n.global.t('common.unexpected'));
}

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        const locale = getStoredLocale();
        document.documentElement.lang = locale;
        syncLocaleCookie(locale);

        const vueApp = createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .use(i18n);

        vueApp.config.errorHandler = (err) => {
            reportClientError(err);
        };

        window.addEventListener('unhandledrejection', (event) => {
            const reason = event.reason;
            if (isQuietError(reason) || isNetworkError(reason)) {
                event.preventDefault();
            }
            reportClientError(reason);
        });

        return vueApp.mount(el);
    },
    progress: {
        color: '#2f6bff',
    },
});
