/*
 * Service worker: pages and files come from the cache at once (no waiting for the network),
 * and are refreshed in the background. If a file changed on the server, open pages are told,
 * so the new version is used from the next load on. API calls, share pages and customer
 * upload links always go to the network.
 */
const CACHE = 'bbc-shell-v14';
const SHELL = ['./', 'index.html', 'styles.css', 'app.js', 'db.js', 'manifest.webmanifest', 'icon.svg'];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(SHELL)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches
      .keys()
      .then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

const version = (res) => (res && (res.headers.get('etag') || res.headers.get('last-modified'))) || '';

async function notify(url) {
  const clients = await self.clients.matchAll({ type: 'window' });
  clients.forEach((c) => c.postMessage({ type: 'updated', url }));
}

self.addEventListener('fetch', (e) => {
  const url = new URL(e.request.url);
  if (
    e.request.method !== 'GET' ||
    url.origin !== location.origin ||
    url.pathname.endsWith('.php') ||
    url.pathname.includes('/fotos/') ||
    url.search.includes('p=')
  ) return;
  e.respondWith(
    caches.open(CACHE).then(async (cache) => {
      const cached = await cache.match(e.request, { ignoreSearch: e.request.mode === 'navigate' });
      const network = fetch(e.request)
        .then(async (res) => {
          if (res.ok && res.type === 'basic') {
            if (cached && version(cached) && version(res) !== version(cached)) notify(url.pathname);
            await cache.put(e.request, res.clone());
          }
          return res;
        })
        .catch(() => null);
      if (cached) {
        e.waitUntil(network); // refresh in the background
        return cached;
      }
      const res = await network;
      return res || (await cache.match('index.html')) || Response.error();
    })
  );
});
