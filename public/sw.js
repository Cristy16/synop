// Synop service worker (ARCHITECTURE §8, D-052).
// Static assets are cached; pages and data always come from the network. When a
// page can't load (offline), the offline page is shown instead. No offline editing.

const VERSION = 'synop-v5';
const OFFLINE_URL = '/offline.html';
const PRECACHE = [OFFLINE_URL, '/icons/icon-192.png', '/favicon.svg'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(VERSION).then((cache) => cache.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== VERSION).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    // Pages: always the network; the offline page if that fails.
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));
        return;
    }

    // Built assets have the content hash in their name, so a cached copy is never stale.
    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/icons/') || url.pathname.startsWith('/fonts/')) {
        event.respondWith(
            caches.match(request).then((cached) => cached || fetch(request).then((response) => {
                if (response.ok) {
                    const copy = response.clone();
                    caches.open(VERSION).then((cache) => cache.put(request, copy));
                }

                return response;
            })),
        );
    }

    // Everything else (Livewire requests, data): straight to the network, never cached.
});

// Pushes: the morning summary (D-053) and Personal Care reminders (D-075).
// Reminders stay on screen, vibrate and, on Android, show Done / Snooze buttons.
self.addEventListener('push', (event) => {
    let data = {};
    try { data = event.data ? event.data.json() : {}; } catch (e) { data = { title: 'Synop', body: event.data?.text() }; }

    event.waitUntil(self.registration.showNotification(data.title || 'Synop', {
        body: data.body || '',
        icon: data.icon || '/icons/icon-192.png',
        badge: data.badge || '/icons/icon-192.png',
        tag: data.tag,
        renotify: Boolean(data.tag && data.renotify),
        requireInteraction: Boolean(data.requireInteraction),
        vibrate: Array.isArray(data.vibrate) ? data.vibrate : undefined,
        actions: Array.isArray(data.actions) ? data.actions.slice(0, 2) : [],
        data: data.data || { url: '/today' },
    }));
});

// Only paths on this app, never another site.
const sameOrigin = (path, fallback) => {
    const home = new URL(fallback, self.location.origin);
    try {
        // Resolve first, then compare origins: "//other.site" or "/\other.site" also start with "/".
        const url = new URL(String(path || fallback), self.location.origin);
        return url.origin === self.location.origin ? url : home;
    } catch (e) {
        return home;
    }
};

const openApp = (path) => {
    const url = sameOrigin(path, '/today').href;
    return self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
        const open = windows.find((w) => w.url.startsWith(self.location.origin));
        return open ? open.navigate(url).then((w) => (w || open).focus()) : self.clients.openWindow(url);
    });
};

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const data = event.notification.data || {};
    const link = event.action === 'done' ? data.done_url : (event.action === 'snooze' ? data.snooze_url : null);

    // Done / Snooze: only ever this app's own reminder links.
    const target = link ? sameOrigin(link, '/today') : null;

    if (target && target.pathname.startsWith('/reminders/')) {
        // Tell the app; if that fails, open Today so it can be done there.
        event.waitUntil(fetch(target.href, { method: 'POST', credentials: 'same-origin' })
            .then((response) => (response.ok ? null : openApp(data.url)))
            .catch(() => openApp(data.url)));
        return;
    }

    event.waitUntil(openApp(data.url));
});
