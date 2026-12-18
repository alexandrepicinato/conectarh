const CACHE = 'obraritmo-shell-v4.4.113-ia-prazo';
const BASE = new URL('./', self.location).pathname;
const ASSETS = [
  'assets/costs/costs.css',
  'assets/costs/costs-register.js',
  'assets/costs/costs-core.js',
  'assets/costs/costs-charts.js',
  'assets/costs/costs-closing.js',
  'assets/costs/costs-trend.js',
  'assets/costs/costs-import.js',
  'assets/costs/costs-settings.js',
  'assets/costs/costs-history.js',
  'assets/costs/costs-portfolio.js',
  'assets/gantt-tree.js',
  'assets/gantt-tree.css',
  'assets/planning-templates.js',
  'assets/planning-templates.css',
  'offline.html',
  'assets/offline.js',
  'assets/app.js',
  'assets/diagram-dnd.js',
  'assets/gantt-gestrix.js',
  'assets/gantt-gestrix.css',
  'assets/improvements-core.js',
  'assets/improvements-ui.js',
  'assets/improvements.css',
  'assets/keyboard-shortcuts.js',
  'assets/keyboard-shortcuts.css',
  'assets/project-management.css',
  'assets/prevision-home.css',
  'assets/prevision-home.js',
  'assets/prevision-shell.css',
  'assets/prevision-shell.js',
  'assets/prevision-dashboard.css',
  'assets/prevision-dashboard.js',
  'assets/prevision-work.css',
  'assets/prevision-work.js',
  'assets/prevision-restrictions.js',
  'assets/prevision-restrictions.css',
  'assets/prevision-schedule.css',
  'assets/prevision-schedule.js',
  'assets/cronograma-ia.js',
  'assets/cronograma-ia.css',
  'assets/prevision-drawers.js',
  'assets/prevision-drawers.css',
  'assets/prevision-measurements.css',
  'assets/prevision-measurements.js',
  'assets/prevision-measurements-scroll-v2.js',
  'assets/prevision-settings.css',
  'assets/prevision-settings.js',
  'assets/prevision-budget.css',
  'assets/prevision-budget.js',
  'assets/images/mini-logo.svg',
  'assets/images/ai-logo.svg',
  'assets/images/home/phases/phases-pre-construction.svg',
  'assets/images/home/phases/phases-pre-execution.svg',
  'assets/images/home/phases/phases-construction.svg',
  'assets/schedule-tools.js',
  'assets/features24.js',
  'assets/lots-prevision.js',
  'assets/prevision-layout.css',
  'assets/responsive-fixes.css',
  'assets/vendor/mdi/materialdesignicons.min.css',
  'assets/vendor/mdi/materialdesignicons-webfont.woff2',
  'assets/vendor/roboto/roboto-latin-400-normal.woff2',
  'assets/vendor/roboto/roboto-latin-500-normal.woff2',
  'assets/vendor/roboto/roboto-latin-700-normal.woff2',
  'assets/style.css',
  'assets/prevision-inspired.css',
  'assets/icon.svg',
  'assets/icon-192.png',
  'assets/icon-512.png',
  'manifest.webmanifest'
];
self.addEventListener('install', event =>
  event.waitUntil(
    caches
      .open(CACHE)
      .then(c => c.addAll(ASSETS))
      .then(() => self.skipWaiting())
  )
);
self.addEventListener('activate', event =>
  event.waitUntil(
    caches
      .keys()
      .then(keys => Promise.all(keys.filter(k => k !== CACHE && k.startsWith('obraritmo-shell')).map(k => caches.delete(k))))
      .then(() => self.clients.claim())
  )
);
self.addEventListener('fetch', event => {
  const url = new URL(event.request.url);
  if (url.origin !== location.origin || event.request.method !== 'GET') return;
  // Auth, API, exports and attachments never enter shared browser caches.
  if (/(?:api|export|download|installer|account|settings|project_cover)\.php$/.test(url.pathname)) return;
  if (event.request.mode === 'navigate') {
    event.respondWith(fetch(event.request).catch(() => caches.match(BASE + 'offline.html')));
    return;
  }
  // Rede primeiro: uma atualização publicada aparece no próximo carregamento; o cache só cobre o modo offline.
  if (ASSETS.some(a => url.pathname === BASE + a))
    event.respondWith(
      fetch(event.request)
        .then(r => {
          if (r.ok) {
            const copy = r.clone();
            caches
              .open(CACHE)
              .then(c => c.put(BASE + url.pathname.slice(BASE.length), copy))
              .catch(() => {});
          }
          return r;
        })
        .catch(() => caches.match(BASE + url.pathname.slice(BASE.length)))
    );
});
