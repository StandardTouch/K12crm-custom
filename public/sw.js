// Service worker for the tablet kiosk. It caches the app's built files and the kiosk page,
// so a tablet that loses its connection still opens the kiosk. Lead capture itself is saved on
// the device first (see EventKiosk.vue), so nothing is lost while offline.
const CACHE = 'crm-kiosk-v1';
const KIOSK_PAGE = /^\/s\/[^/]+\/event\/[^/]+$/;
// Attendance register pages (SIS, phone register). The same network-first rule: the last copy opens offline,
// with the roster it had when it was last loaded. Changes are queued on the device by the page itself.
const REGISTER_PAGE = /^(\/s\/[^/]+)?\/sis\/attendance\/(registers\/\d+|register\/\d+\/[^/]+|period\/\d+\/\d+\/[^/]+)$/;

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    if (url.pathname.startsWith('/build/')) {
        // Built files have hashed names, so a cached copy never goes stale.
        event.respondWith(caches.open(CACHE).then((cache) => cache.match(request).then((hit) => hit || fetch(request).then((res) => {
            if (res.ok) cache.put(request, res.clone());
            return res;
        }))));
        return;
    }

    if ((KIOSK_PAGE.test(url.pathname) || REGISTER_PAGE.test(url.pathname)) && request.mode === 'navigate') {
        // Network first, so the kiosk gets new questions when it is online; the last copy when it is not.
        event.respondWith(fetch(request).then((res) => {
            const copy = res.clone();
            caches.open(CACHE).then((cache) => cache.put(request, copy));
            return res;
        }).catch(() => caches.match(request)));
    }
});
