import { createInertiaApp } from '@inertiajs/vue3';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

/*
 * A new version was deployed. Inertia ignores version changes on background refreshes (polls), so
 * without this a page that only polls — a kiosk — would keep getting "409, please reload" forever and
 * show stale data. Kiosks reload at once; on other pages a small bar offers the reload, so nobody is
 * pulled away mid-read.
 */
document.addEventListener('inertia:location', (e) => {
    const detail = (e as CustomEvent<{ versionChange: boolean }>).detail;
    if (!detail?.versionChange) return;
    if (window.location.pathname.startsWith('/kiosk')) {
        window.location.reload();
        return;
    }
    if (document.getElementById('ww-update-bar')) return;
    const bar = document.createElement('div');
    bar.id = 'ww-update-bar';
    bar.setAttribute('role', 'status');
    bar.style.cssText = 'position:fixed;bottom:16px;left:50%;transform:translateX(-50%);z-index:100;background:#1f2937;color:#f3f4f6;'
        + 'border:1px solid #3987e5;border-radius:10px;padding:8px 14px;font:14px system-ui;box-shadow:0 4px 18px #0008';
    bar.innerHTML = 'A new version is ready · <a href="#" style="color:#60a5fa;font-weight:600">Reload</a>';
    bar.querySelector('a')!.addEventListener('click', (ev) => { ev.preventDefault(); window.location.reload(); });
    document.body.appendChild(bar);
});

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#4B5563',
    },
});
