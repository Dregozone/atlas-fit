/**
 * Atlas Fit service worker.
 *
 * - Caches the offline page, icons and the built (hashed) assets in /build/.
 * - Never caches HTML pages, Livewire requests or anything that isn't a GET:
 *   those always go to the network so logged-in data is never stale or shared.
 * - When a page navigation fails because there's no connection, shows the offline page.
 */
const CACHE_NAME = 'atlas-fit-v1';
const OFFLINE_URL = '/offline.html';
const PRECACHE_URLS = [
    OFFLINE_URL,
    '/favicon.svg',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
    '/manifest.webmanifest',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => cache.addAll(PRECACHE_URLS))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

function isCacheableAsset(url) {
    return url.origin === self.location.origin
        && (url.pathname.startsWith('/build/') || PRECACHE_URLS.includes(url.pathname));
}

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(() => caches.match(OFFLINE_URL)),
        );

        return;
    }

    const url = new URL(request.url);

    if (!isCacheableAsset(url)) {
        return;
    }

    event.respondWith(
        caches.match(request).then((cached) => {
            if (cached) {
                return cached;
            }

            return fetch(request).then((response) => {
                if (response.ok) {
                    const copy = response.clone();
                    caches.open(CACHE_NAME).then((cache) => cache.put(request, copy));
                }

                return response;
            });
        }),
    );
});
