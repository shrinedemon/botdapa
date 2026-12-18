/**
 * Service Worker — Latihan SKD PWA
 * Network-First untuk halaman/aset agar update selalu instan saat online,
 * dengan fallback cache saat offline + respons JSON ramah untuk endpoint API.
 */
const CACHE_NAME = 'latihan-skd-pwa-v2';
const PRECACHE_ASSETS = [
    './',
    './manifest.webmanifest',
    './assets/icons/icon-192.png',
    './assets/icons/icon-512.png',
    './assets/icons/apple-touch-icon.png',
    './assets/icons/icon.svg',
    './assets/audio/dj_streak.mp3'
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => cache.addAll(PRECACHE_ASSETS))
            .catch(() => {})
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) =>
            Promise.all(
                keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k))
            )
        ).then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    const url = new URL(req.url);

    // Hanya tangani request di origin yang sama
    if (url.origin !== self.location.origin) return;

    // Endpoint API (POST/GET ke api/*.php): Network-only dengan pesan JSON rapi saat offline
    if (url.pathname.includes('/api/')) {
        event.respondWith(
            fetch(req).catch(() =>
                new Response(
                    JSON.stringify({
                        success: false,
                        error: 'Koneksi ke server terputus (Offline). Pastikan HP/perangkat terhubung ke Wi-Fi atau jaringan yang sama.'
                    }),
                    {
                        status: 503,
                        headers: { 'Content-Type': 'application/json; charset=utf-8' }
                    }
                )
            )
        );
        return;
    }

    // Hanya cache request GET statis & navigasi halaman
    if (req.method !== 'GET') return;

    // Abaikan request Range audio sebagian (HTTP 206) dari Cache.put agar tidak error di Chrome
    if (req.headers.has('range')) {
        event.respondWith(
            fetch(req).catch(() => caches.match('./assets/audio/dj_streak.mp3'))
        );
        return;
    }

    event.respondWith(
        fetch(req)
            .then((networkRes) => {
                if (networkRes && networkRes.status === 200) {
                    const resClone = networkRes.clone();
                    caches.open(CACHE_NAME).then((cache) => cache.put(req, resClone)).catch(() => {});
                }
                return networkRes;
            })
            .catch(() =>
                caches.match(req).then((cached) => cached || caches.match('./'))
            )
    );
});
