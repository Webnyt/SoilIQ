/**
 * SOILIQ Service Worker v5
 * Production-hardened caching, background sync, and scheduled notifications.
 */

const CACHE_VERSION = 'soiliq-v10';
const STATIC_CACHE = `${CACHE_VERSION}-static`;
const DYNAMIC_CACHE = `${CACHE_VERSION}-dynamic`;

/** Base path when app is in a subfolder (e.g. /soiliq). */
const BASE = self.location.pathname.replace(/\/service-worker\.js$/, '');

function appPath(path) {
  const normalized = path.startsWith('/') ? path : `/${path}`;
  return `${BASE}${normalized}`;
}

const OFFLINE_URL = appPath('/index.html');

const STATIC_ASSETS = [
  OFFLINE_URL,
  appPath('/'),
  appPath('/manifest.json'),
  appPath('/css/variables.css'),
  appPath('/css/darkmode.css'),
  appPath('/css/animations.css'),
  appPath('/css/components.css'),
  appPath('/css/app.css'),
  appPath('/css/analysis.css'),
  appPath('/css/features.css'),
  appPath('/css/chat.css'),
  appPath('/js/app.js'),
  appPath('/js/router.js'),
  appPath('/js/api.js'),
  appPath('/js/base.js'),
  appPath('/js/storage.js'),
  appPath('/js/language.js'),
  appPath('/js/ui.js'),
  appPath('/js/offline.js'),
  appPath('/js/sync.js'),
  appPath('/js/geo.js'),
  appPath('/js/weather.js'),
  appPath('/js/camera.js'),
  appPath('/js/chat.js'),
  appPath('/js/components/home.js'),
  appPath('/js/components/soil.js'),
  appPath('/js/components/doctor.js'),
  appPath('/js/components/image-capture.js'),
  appPath('/js/components/weather-page.js'),
  appPath('/js/components/pests.js'),
  appPath('/js/components/calendar.js'),
  appPath('/js/components/chat-page.js'),
  appPath('/js/components/profile.js'),
  appPath('/js/components/auth-page.js'),
  appPath('/js/components/admin-page.js'),
  appPath('/js/components/sync-status.js'),
  appPath('/api/lang/en.json'),
  appPath('/api/lang/twi.json'),
  appPath('/api/lang/dagbani.json'),
  appPath('/assets/icons/icon.svg'),
  appPath('/assets/icons/icon-192.png'),
  appPath('/assets/icons/icon-512.png'),
];

/**
 * Install — precache app shell.
 */
self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(STATIC_CACHE)
      .then((cache) => cache.addAll(STATIC_ASSETS))
      .then(() => self.skipWaiting())
      .catch((err) => console.warn('[SW] Cache install partial failure:', err))
  );
});

/**
 * Activate — purge old caches and claim clients.
 */
self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(
        keys
          .filter((key) => key.startsWith('soiliq-') && key !== STATIC_CACHE && key !== DYNAMIC_CACHE)
          .map((key) => caches.delete(key))
      ))
      .then(() => self.clients.claim())
  );
});

/**
 * Fetch — route requests to appropriate caching strategy.
 */
self.addEventListener('fetch', (event) => {
  const { request } = event;
  if (request.method !== 'GET') return;

  const url = new URL(request.url);

  if (url.pathname.includes('/api/')) {
    event.respondWith(networkFirstStrategy(request));
    return;
  }

  if (request.mode === 'navigate') {
    event.respondWith(navigationStrategy(request));
    return;
  }

  const path = url.pathname.toLowerCase();
  if (path.endsWith('.js') || path.endsWith('.css')) {
    event.respondWith(networkFirstStaticStrategy(request));
    return;
  }

  event.respondWith(cacheFirstStrategy(request));
});

/**
 * Network-first for JS/CSS so dashboard updates reach users quickly.
 */
async function networkFirstStaticStrategy(request) {
  try {
    const response = await fetch(request);
    if (response.ok) {
      const cache = await caches.open(STATIC_CACHE);
      cache.put(request, response.clone());
    }
    return response;
  } catch {
    const cached = await caches.match(request);
    if (cached) return cached;
    return offlineResponse();
  }
}

/**
 * Cache-first for static assets.
 */
async function cacheFirstStrategy(request) {
  const cached = await caches.match(request);
  if (cached) return cached;

  try {
    const response = await fetch(request);
    if (response.ok) {
      const cache = await caches.open(STATIC_CACHE);
      cache.put(request, response.clone());
    }
    return response;
  } catch {
    return caches.match(OFFLINE_URL) || offlineResponse();
  }
}

/**
 * Navigation requests — network first, fallback to cached shell.
 */
async function navigationStrategy(request) {
  try {
    const response = await fetch(request);
    if (response.ok) {
      const cache = await caches.open(STATIC_CACHE);
      cache.put(request, response.clone());
    }
    return response;
  } catch {
    return caches.match(OFFLINE_URL) || caches.match('/') || offlineResponse();
  }
}

/**
 * Network-first for API with stale cache fallback.
 */
async function networkFirstStrategy(request) {
  try {
    const response = await fetch(request);
    if (response.ok) {
      const cache = await caches.open(DYNAMIC_CACHE);
      cache.put(request, response.clone());
    }
    return response;
  } catch {
    const cached = await caches.match(request);
    if (cached) return cached;

    return new Response(
      JSON.stringify({ success: false, error: 'Offline — data unavailable', offline: true }),
      { status: 503, headers: { 'Content-Type': 'application/json' } }
    );
  }
}

/**
 * Generic offline response.
 */
function offlineResponse() {
  return new Response('Offline', { status: 503, statusText: 'Service Unavailable' });
}

/**
 * Background Sync — notify clients to process upload queue.
 */
self.addEventListener('sync', (event) => {
  if (event.tag === 'soiliq-upload-sync') {
    event.waitUntil(notifyClients({ type: 'SYNC_QUEUE' }));
  }
});

self.addEventListener('message', (event) => {
  const { type, payload } = event.data || {};

  if (type === 'SKIP_WAITING') {
    self.skipWaiting();
  }
});

/**
 * Notify all open clients with a message.
 */
async function notifyClients(message) {
  const clients = await self.clients.matchAll({ type: 'window' });
  clients.forEach((client) => client.postMessage(message));
}
