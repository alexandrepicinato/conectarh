const CACHE = 'gestrix-44113-creditos-profissional-r6';
const assets = [
  'assets/app.css',
  'assets/core.js',
  'assets/suite-menu.js',
  'assets/suite.js',
  'assets/module-host.js',
  'assets/module-host.css',
  'assets/module-entry.js',
  'assets/cad-page.js',
  'assets/gx-shell.css',
  'assets/navigation-layout.js',
  'assets/suite.css',
  'assets/planejamento/brand/symbol.svg',
  'assets/brand/symbol.svg',
  'assets/brand/logo.svg',
  'assets/brand/logo-light.svg',
  'assets/field-offline.js',
  'campo-offline.html',
  'icons/icon-192.png',
  'icons/icon-512.png',
  'js/obraos-api.js',
  'js/app.js',
  'js/obra-modulos.js'
];
self.addEventListener('install', e => {
  e.waitUntil(
    caches
      .open(CACHE)
      .then(c => Promise.allSettled(assets.map(path => c.add(new Request(path, { cache: 'reload' })))))
      .then(() => self.skipWaiting())
  );
});
self.addEventListener('activate', e =>
  e.waitUntil(
    caches
      .keys()
      .then(ks => Promise.all(ks.filter(k => /^(gestrix-|obraflux-|obraos-|obrasos-)/.test(k) && k !== CACHE).map(k => caches.delete(k))))
      .then(() => self.clients.claim())
  )
);
self.addEventListener('fetch', e => {
  const u = new URL(e.request.url);
  const base = new URL(self.registration.scope).pathname;
  const path = u.pathname.slice(base.length);
  if (e.request.method !== 'GET' || u.origin !== self.location.origin || !assets.includes(path)) return;
  e.respondWith(
    fetch(e.request)
      .then(r => {
        if (r.ok) {
          const cp = r.clone();
          caches.open(CACHE).then(c => c.put(e.request, cp));
        }
        return r;
      })
      .catch(() => caches.match(e.request))
  );
});
