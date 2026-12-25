/* Sabor Voyage Équipe : service worker. Reçoit les push (sans contenu), va lire la boîte de réception du serveur et affiche les avis. */
const SHELL = 'sv-shell-1';
self.addEventListener('install', e => { self.skipWaiting(); });
self.addEventListener('activate', e => { e.waitUntil(Promise.all([self.clients.claim(), caches.keys().then(ks => Promise.all(ks.filter(k => k !== SHELL).map(k => caches.delete(k))))])); });
/* Hors ligne : la page et ses fichiers se rouvrent depuis le cache ; l'API n'est jamais mise en cache. */
self.addEventListener('fetch', e => {
  const r = e.request, u = new URL(r.url);
  if (r.method !== 'GET' || u.origin !== location.origin) return;
  if (!(u.pathname === '/app' || u.pathname.startsWith('/assets/app') || u.pathname.startsWith('/assets/svcal') || u.pathname.startsWith('/assets/svtask') || u.pathname === '/assets/logo-v2.png' || u.pathname === '/app/manifest.webmanifest')) return;
  e.respondWith(fetch(r).then(res => { if (res.ok) { const c = res.clone(); caches.open(SHELL).then(ch => ch.put(r, c)); } return res; }).catch(() => caches.match(r, { ignoreSearch: u.pathname.startsWith('/assets/') })));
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
