/*
 * The dashboard installed as an app (Add to Home Screen). Pages always come from the network,
 * so nothing goes stale; if there's no connection, a friendly offline page shows instead of the
 * browser's error. Nothing else is cached or intercepted.
 */
const CACHE = 'offline-v2';   // bump when offline.html or the icon changes
const OFFLINE = '/offline.html';

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll([OFFLINE, '/icons/icon-192.png'])));
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))));
    self.clients.claim();
});

self.addEventListener('fetch', (event) => {
    if (event.request.mode !== 'navigate' || event.request.method !== 'GET') {
        return;
    }

    event.respondWith(fetch(event.request).catch(() => caches.match(OFFLINE)));
});
