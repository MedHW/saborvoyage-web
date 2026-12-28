/* Sabor Voyage Équipe : l'application installée se met à jour toute seule.
   Les écrans neufs sont préparés par le serveur (admin/src/appshell.php), téléchargés en arrière-plan, vérifiés (SHA-256) et gardés dans le téléphone.
   Ils ne prennent la place des anciens qu'à l'ouverture, ou au retour après une longue pause, et jamais pendant un service, avec un envoi en attente
   ou un texte commencé. Si une version ne démarre pas, Android revient seul à celle du paquet et ne réessaie plus la même.
   Sur le web, et dans les anciens paquets sans ce greffon, rien de tout cela n'existe. */
(() => {
'use strict';
const PL = () => (window.SV_NATIVE && window.Capacitor && window.Capacitor.Plugins) || {};
const EVERY = 15 * 60e3, PAUSE = 10 * 60e3, WAIT = 8000;   // recherche toutes les 15 min ; « longue pause » : 10 min ; délai pour s'afficher
const get = k => { try { return JSON.parse(localStorage.getItem(k) || 'null'); } catch (e) { return null; } };
const set = (k, v) => { try { if (v) localStorage.setItem(k, JSON.stringify(v)); else localStorage.removeItem(k); } catch (e) {} };
let o = null, build = 0, touched = false, away = 0, last = 0, busy = false, going = false;
const touch = () => { touched = true; };
['pointerdown', 'keydown'].forEach(k => addEventListener(k, touch, true));

/* Version téléchargée qui attend son tour, si elle est toujours valable pour ce paquet */
async function waiting(LU) {
  const n = get('sv_up'); if (!n || n.id === window.SV_ID || n.build !== build) return null;
  if (((await LU.getBlockedBundles()).bundleIds || []).includes(n.id)) return null;
  if ((await LU.getCurrentBundle()).bundleId === n.id) return null;
  return ((await LU.getDownloadedBundles()).bundleIds || []).includes(n.id) ? n : null;
}
async function apply(LU) {
  if (going) return;
  const n = await waiting(LU); if (!n || !await o.idle() || touched || document.hidden) return;
  going = true;
  try { set('sv_up_on', { id: n.id, at: n.at }); await LU.setNextBundle({ bundleId: n.id }); await LU.reload(); } catch (e) { going = false; }
}
async function check(LU) {
  if (busy || document.hidden) return; busy = true; last = Date.now();
  try {
    const r = await fetch((window.SV_BASE || '') + '/app/www.json', { cache: 'no-store' }), d = r.ok ? await r.json() : {};
    if (!/^[a-f0-9]{16}$/.test(d.id || '') || !/^[a-f0-9]{64}$/.test(d.sha256 || '')) return;
    if (d.id === window.SV_ID || d.min > build) return set('sv_up', null);   // déjà à jour, ou il faut d'abord un paquet plus récent
    if (((await LU.getBlockedBundles()).bundleIds || []).includes(d.id)) return;
    if (!((await LU.getDownloadedBundles()).bundleIds || []).includes(d.id)) await LU.downloadBundle({ url: `${window.SV_BASE}/app/www/${d.id}.zip`, bundleId: d.id, checksum: d.sha256 });
    set('sv_up', { id: d.id, at: d.at, build });
    const cur = (await LU.getCurrentBundle()).bundleId;
    for (const id of (await LU.getDownloadedBundles()).bundleIds || []) if (id !== d.id && id !== cur) await LU.deleteBundle({ bundleId: id }).catch(() => {});
  } catch (e) {} finally { busy = false; }   // sans réseau ou téléchargement abîmé : on garde ce qu'on a et on réessaie plus tard
}
window.SVUp = {
  /* o : { shown() : l'écran est affiché ; stuck() : rien d'affiché alors que les données sont là ; idle() : rien en cours } */
  async start(opt) {
    o = opt; const P = PL(), LU = P.LiveUpdate; if (!LU || !P.App) return;
    const t0 = Date.now();
    while (!o.shown() && Date.now() - t0 < WAIT) await new Promise(r => setTimeout(r, 150));
    if (!o.shown() && o.stuck()) return;   // écran vide : sans ready(), Android revient à la version du paquet
    try { await LU.ready(); build = +(await P.App.getInfo()).build || 0; } catch (e) { return; }
    document.addEventListener('visibilitychange', async () => {
      if (document.hidden) { away = Date.now(); return; }
      const long = away && Date.now() - away > PAUSE; if (long) touched = false;
      if (long || Date.now() - last > 5 * 60e3) await check(LU);
      if (long) apply(LU);
    });
    setInterval(() => { if (Date.now() - last > EVERY) check(LU); }, 60e3);
    await apply(LU); if (!going) check(LU);
  },
  /* Date des écrans en service, quand ils sont plus récents que le paquet */
  at() { const a = get('sv_up_on'); return a && a.id === window.SV_ID && a.at ? new Date(a.at * 1000) : null; }
};
})();
