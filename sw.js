/**
 * OrderGo Service Worker
 * Enables PWA installability, background sync readiness, and network-first handling.
 */
const CACHE_NAME = 'ordergo-cache-v2';
const PRECACHE_ASSETS = [
  './assets/css/main.css',
  './assets/images/app-logo.png',
  './assets/icons/icon-192.png',
  './assets/icons/icon-512.png',
  './manifest.json'
];

self.addEventListener('install', (event) => {
  self.skipWaiting();
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => {
      return cache.addAll(PRECACHE_ASSETS).catch((err) => {
        // Precache error non-blocking
        console.warn('Precache non-critical notice:', err);
      });
    })
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    Promise.all([
      self.clients.claim(),
      caches.keys().then((keys) => {
        return Promise.all(
          keys.map((key) => {
            if (key !== CACHE_NAME) {
              return caches.delete(key);
            }
          })
        );
      })
    ])
  );
});

// Network-first for static assets; bypass SW completely for dynamic PHP/API routes
self.addEventListener('fetch', (event) => {
  // Only handle GET requests and http/https schemes
  if (event.request.method !== 'GET' || !event.request.url.startsWith('http')) {
    return;
  }

  const reqUrl = new URL(event.request.url);
  if (
    event.request.mode === 'navigate' ||
    reqUrl.pathname.includes('/api/') ||
    reqUrl.pathname.endsWith('.php')
  ) {
    return;
  }

  event.respondWith(
    fetch(event.request)
      .then((networkResponse) => {
        // Cache static CSS, JS, images on the fly if needed
        if (
          networkResponse.status === 200 &&
          (event.request.url.includes('/assets/') || event.request.url.includes('manifest.json'))
        ) {
          const responseClone = networkResponse.clone();
          caches.open(CACHE_NAME).then((cache) => {
            cache.put(event.request, responseClone);
          });
        }
        return networkResponse;
      })
      .catch(() => {
        return caches.match(event.request);
      })
  );
});

