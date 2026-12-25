/* Sabor Voyage Équipe : file d'envoi hors réseau.
   Un envoi qui porte un `cid` (identifiant unique, que le serveur dédoublonne) et qui échoue faute de réseau
   est gardé ici, dans l'appareil, puis renvoyé dans l'ordre dès que le réseau revient.
   Rien n'est jamais effacé avant d'avoir été accepté par le serveur ; chaque envoi reste attaché au compte qui l'a créé. */
(() => {
'use strict';
let dbp = null;
const db = () => dbp || (dbp = new Promise((ok, ko) => { const r = indexedDB.open('sv-outbox', 1); r.onupgradeneeded = () => r.result.createObjectStore('q', { keyPath: 'cid' }); r.onsuccess = () => ok(r.result); r.onerror = () => { dbp = null; ko(r.error); }; }));
const run = async (mode, fn) => { const d = await db(); return new Promise((ok, ko) => { const tx = d.transaction('q', mode), rq = fn(tx.objectStore('q')); tx.oncomplete = () => ok(rq && rq.result); tx.onerror = tx.onabort = () => ko(tx.error); }); };
const mine = async uid => ((await run('readonly', s => s.getAll())) || []).filter(x => x.uid === uid).sort((a, b) => a.t - b.t);
window.SVOutbox = {
  put: it => run('readwrite', s => s.put(it)),
  list: mine,
  count: async uid => (await mine(uid)).filter(x => !x.err).length,
  /* send(it) rend le code HTTP, ou lève une erreur si le réseau manque. Arrêt au premier échec de réseau ou de serveur : l'ordre des étapes est conservé. */
  flush: async (uid, send) => {
    let sent = 0;
    for (const it of await mine(uid)) {
      if (it.err) continue;
      const st = await send(it);
      if (st >= 500 || st === 401) break;
      if (st < 300) { await run('readwrite', s => s.delete(it.cid)); sent++; }
      else { it.err = st; await run('readwrite', s => s.put(it)); }   // refusé par le serveur : gardé, marqué, jamais effacé en silence
    }
    return sent;
  }
};
})();
