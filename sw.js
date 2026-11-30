// Tribune Breizh · service worker (PWA : installation sur l'écran d'accueil + notifications push des clubs favoris).
// Volontairement minimal : la page change chaque nuit (voir .htaccess, Cache-Control: no-cache sur les .html), donc
// ce service worker ne met en cache que les ressources statiques (polices, icônes) et ne fait jamais écran à une
// version plus récente de la page. Mis à jour : change CACHE_NAME pour forcer le renouvellement du cache statique.

const CACHE_NAME = 'tb-shell-v1';
const SHELL = [
  '/fonts/big-shoulders-display.woff',
  '/fonts/archivo.woff',
  '/icons/icon-192.png',
  '/icons/icon-512.png',
  '/manifest.json',
];

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(CACHE_NAME).then((c) => c.addAll(SHELL)).catch(() => {}));
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k))))
  );
  self.clients.claim();
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // Page (navigation) : toujours le réseau d'abord (contenu du jour), jamais une version mise en cache à la place.
  if (req.mode === 'navigate') {
    event.respondWith(fetch(req).catch(() => caches.match(req)));
    return;
  }

  // Ressources statiques (polices, icônes) : servies du cache si déjà vues, sinon réseau puis mises en cache.
  if (SHELL.some((p) => url.pathname === p)) {
    event.respondWith(
      caches.match(req).then((hit) => hit || fetch(req).then((res) => {
        const copy = res.clone();
        caches.open(CACHE_NAME).then((c) => c.put(req, copy));
        return res;
      }))
    );
  }
});

// Notifications push (clubs favoris, voir push-abonnement.php) : chaque message porte un JSON
// {title, body, url, tag} ; url est la page à ouvrir si la personne touche la notification (fiche du club par défaut).
self.addEventListener('push', (event) => {
  let data = {};
  try { data = event.data ? event.data.json() : {}; } catch (e) {}
  const title = data.title || 'Tribune Breizh';
  const body = data.body || '';
  const url = data.url || '/';
  event.waitUntil(
    self.registration.showNotification(title, {
      body,
      icon: '/icons/icon-192.png',
      badge: '/icons/icon-192.png',
      tag: data.tag || undefined,
      data: { url },
    })
  );
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const url = (event.notification.data && event.notification.data.url) || '/';
  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
      for (const c of list) if (new URL(c.url).pathname === new URL(url, self.location.origin).pathname && 'focus' in c) return c.focus();
      return self.clients.openWindow(url);
    })
  );
});
