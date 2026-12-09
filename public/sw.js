/* E-Repository service worker.
 * Aman-by-design: HANYA aset statis /assets/ yang di-cache. Halaman HTML, JSON, unduhan berkas,
 * dan semua permintaan non-GET tidak pernah disimpan (data repositori tidak tersimpan offline). */
const VERSION = 'rp-v1.4.0';
const OFFLINE = 'offline';
const scopePath = new URL(self.registration.scope).pathname;

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(VERSION).then((c) => c.add(new Request(scopePath + OFFLINE, { credentials: 'omit' }))).catch(() => {}).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) => Promise.all(keys.filter((k) => k.startsWith('rp-') && k !== VERSION).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') { return; }
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) { return; }

  if (req.mode === 'navigate') {
    event.respondWith(fetch(req).catch(() => caches.match(scopePath + OFFLINE).then((r) => r || Response.error())));
    return;
  }

  if (url.pathname.startsWith(scopePath + 'assets/')) {
    event.respondWith(
      caches.open(VERSION).then((cache) =>
        cache.match(req).then((hit) => {
          const net = fetch(req).then((res) => {
            if (res.ok && res.type === 'basic') { cache.put(req, res.clone()); }
            return res;
          }).catch(() => hit);
          return hit || net;
        })
      )
    );
  }
});
