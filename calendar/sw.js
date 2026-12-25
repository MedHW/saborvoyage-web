/* Sabor Voyage Équipe : service worker. Reçoit les push (sans contenu), va lire la boîte de réception du serveur et affiche les avis. */
const SHELL = 'sv-shell-3';
self.addEventListener('install', e => { self.skipWaiting(); });
/* Dès la première ouverture, la page et ses fichiers sont gardés : un chauffeur sans réseau peut rouvrir l'application. */
const warm = async () => { try { const r = await fetch('/app', { cache: 'no-store' }); if (!r.ok) return; const h = await r.clone().text(), ch = await caches.open(SHELL); await ch.put('/app', r); await Promise.all([...h.matchAll(/(?:src|href)="(\/assets\/[^"]+)"/g)].map(m => ch.add(m[1]).catch(() => {}))); } catch (e) {} };
self.addEventListener('activate', e => { e.waitUntil(Promise.all([self.clients.claim(), caches.keys().then(ks => Promise.all(ks.filter(k => k !== SHELL).map(k => caches.delete(k)))).then(warm)])); });
/* Hors ligne : la page et ses fichiers se rouvrent depuis le cache ; l'API n'est jamais mise en cache. */
self.addEventListener('fetch', e => {
  const r = e.request, u = new URL(r.url);
  if (r.method !== 'GET' || u.origin !== location.origin) return;
  const asset = u.pathname.startsWith('/assets/');
  if (!(u.pathname === '/app' || asset || u.pathname === '/app/manifest.webmanifest')) return;
  if (asset && !/\.(js|css|png|jpg|webp|svg|woff2)$/.test(u.pathname)) return;
  const keep = res => { if (res.ok) { const c = res.clone(); caches.open(SHELL).then(async ch => { await ch.delete(r, { ignoreSearch: true }); await ch.put(u.pathname === '/app' ? '/app' : r, c); }); } return res; };   // une seule version par fichier
  /* Un fichier demandé avec sa version (?v=) ne change jamais : il sort du cache sans attendre le réseau. La page, elle, vient toujours du réseau quand il y en a. */
  if (asset && u.searchParams.has('v')) { e.respondWith(caches.match(r).then(hit => hit || fetch(r).then(keep))); return; }
  e.respondWith(fetch(r).then(keep).catch(() => caches.match(r, { ignoreSearch: true })));
});
self.addEventListener('push', e => {
  e.waitUntil((async () => {
    let msgs = [];
    try { const r = await fetch('/app/api/inbox?sw=1', { credentials: 'same-origin', cache: 'no-store', headers: { 'X-SV-App': '1' } }); if (r.ok) msgs = (await r.json()).msgs || []; } catch (x) {}
    if (!msgs.length) msgs = [{ id: 0, title: 'Sabor Voyage', body: '', ev: '', kind: 'info' }];
    for (const m of msgs) {
      await self.registration.showNotification(m.title, { body: m.body || '', tag: 'sv-' + (m.id || 'x'), icon: '/assets/app-192.png', badge: '/assets/app-192.png', data: { ev: m.ev || '' }, requireInteraction: ['late', 'late2', 'nodrv', 'pre'].includes(m.kind), vibrate: [200, 100, 200] });
    }
  })());
});
self.addEventListener('notificationclick', e => {
  e.notification.close();
  const ev = (e.notification.data || {}).ev || '';
  const url = '/app' + (ev ? '?ev=' + encodeURIComponent(ev) : '');
  e.waitUntil((async () => {
    const cs = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    for (const c of cs) if (c.url.includes('/app')) { await c.focus(); if (ev) c.postMessage({ go: ev }); return; }
    await self.clients.openWindow(url);
  })());
});
