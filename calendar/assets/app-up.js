/* Sabor Voyage Équipe : l'application installée se met à jour toute seule.
   Les écrans neufs sont préparés par le serveur (admin/src/appshell.php), téléchargés en arrière-plan, vérifiés (SHA-256) et gardés dans le téléphone.
   Ils ne prennent la place des anciens qu'à l'ouverture, ou au retour après une longue pause, et jamais pendant un service, avec un envoi en attente
   ou un texte commencé. Si une version ne démarre pas, Android revient seul à celle du paquet et ne réessaie plus la même.
   Si le serveur ne répond plus, l'application lit dans le dépôt public une adresse de secours signée (native/adresse.mjs) : changer de domaine
   n'oblige pas à réinstaller. Sur le web, et dans les anciens paquets sans ce greffon, rien de tout cela n'existe. */
(() => {
'use strict';
const PL = () => (window.SV_NATIVE && window.Capacitor && window.Capacitor.Plugins) || {};
const EVERY = 15 * 60e3, PAUSE = 3 * 60e3, WAIT = 8000;   // recherche toutes les 15 min ; « longue pause » : 3 min ; délai pour s'afficher
const get = k => { try { return JSON.parse(localStorage.getItem(k) || 'null'); } catch (e) { return null; } };
const set = (k, v) => { try { if (v) localStorage.setItem(k, JSON.stringify(v)); else localStorage.removeItem(k); } catch (e) {} };
/* ---------- Adresse du serveur : celle du paquet, ou celle de secours une fois vérifiée ---------- */
const HOME = window.SV_BASE || '', LOST = 20 * 60e3, DAY = 864e5;
const NOTE = ['https://raw.githubusercontent.com/MedHW/saborvoyage-web/main/native/adresse.json', 'https://cdn.jsdelivr.net/gh/MedHW/saborvoyage-web@main/native/adresse.json'];
const PUB = 'MIICIjANBgkqhkiG9w0BAQEFAAOCAg8AMIICCgKCAgEAwKakEwJOGMQf0qlsO0fbL5LzVXK4CWaaZWqUpIHDnbSMBEHwP7OqWWHzv3v6dhsuKv7EdbLL1bNXxLHknskbIAefYimI75awE4rG8gVSJCfmpMNGzgZAkWkWwwJk1zj45Grf9nCmts/R0TB6f5xxHtz3gUaO4YIX275KxfVp6S2g47Mvee4aZCuzSptRxnXzDp10MVArVb7pMQtrQcaEZBjC9AkUbaouZwjhw3TuWUQ8OTSPfaTVoOh9uG94uX8XoiDkRVkVrm2JvDYf6rrJX6hSSi8pH3Tz9oZHUbqwInMabm+6BzMoMtszOZDzNZcAkmdMULHWfOl4XjMZZvssH9yX26nnRZARFX69CRIvL7D77yFSsWT1Fh0IrxmMgmOV4M3QOFlEdZuA+Qby3IXBTPQRm1GwmD2EVi5FsqTryWzFGZDQlD1iTR3qwnLT5UiBArZgewhzZKgCcQR67tEo71LVsxAKzPbzGaplbQ1z9C76kZHqwCr9C+xqRSOuDf6KsKqidijjEwVcvhVhKX09KiVyBlaw+nbnzodpt6UcRSiJX65iDzxlNxo9HomZSoDubFk9IpgoPiuUk/VKrkU83R85yMriZ19kMKEa/jYlVh1SzoCYGIEJmbrEIhI3rOk+3UMI3efSH4Vfb3VpbiR7w9raghH1bOaAfHoVAaSJkm0CAwEAAQ==';   // clé publique de la signature des paquets
const URLOK = /^https:\/\/[a-z0-9-]+(\.[a-z0-9-]+)+$/, bytes = b => Uint8Array.from(atob(b), c => c.charCodeAt(0));
{ const m = get('sv_base'); if (window.SV_NATIVE && m && m.home === HOME && URLOK.test(m.base)) window.SV_BASE = m.base; }
async function note() {
  for (const u of NOTE) try {
    const r = await fetch(u, { cache: 'no-store' }); if (!r.ok) continue;
    let d = await r.json(); if (typeof d === 'string') d = JSON.parse(d);
    const k = await crypto.subtle.importKey('spki', bytes(PUB), { name: 'RSASSA-PKCS1-v1_5', hash: 'SHA-256' }, false, ['verify']);
    if (!await crypto.subtle.verify('RSASSA-PKCS1-v1_5', k, bytes(d.s), new TextEncoder().encode(d.p))) continue;   // non signée par nous : ignorée
    return JSON.parse(d.p);
  } catch (e) {}
  return null;
}
/* Le serveur ne répond plus depuis 20 min alors qu'il y a du réseau (ou une fois par jour si l'adresse de secours sert déjà) */
async function move(N) {
  const p = await note(), old = get('sv_base') || { n: 0 }, w = p && p.map && p.map[HOME]; set('sv_note', { t: Date.now() });
  if (!w || !URLOK.test(w.base) || !(p.n > old.n)) return;
  const r = await fetch(w.base + '/app/www.json', { cache: 'no-store' }), d = r.ok ? await r.json() : null; if (!d || !('id' in d)) return;   // on ne déménage que vers un serveur qui répond
  if (N && N.hosts) await N.hosts({ list: w.hosts || [] });
  set('sv_base', { n: p.n, home: HOME, base: w.base }); set('sv_lost', null); window.SV_BASE = w.base;
}
let o = null, build = 0, touched = false, away = 0, last = 0, busy = false, going = false;
const touch = () => { touched = true; };
['pointerdown', 'keydown'].forEach(k => addEventListener(k, touch, true));

/* Version téléchargée qui attend son tour, si elle est toujours valable pour ce paquet */
async function waiting(LU) {
  const n = get('sv_up'); if (!n || n.id === window.SV_ID || n.build !== build || n.id === get('sv_bad')) return null;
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
  if (busy || document.hidden) return; busy = true; last = Date.now(); const P = PL(), N = P.SvNative;
  try {
    let d = null; try { const r = await fetch(window.SV_BASE + '/app/www.json', { cache: 'no-store' }); if (r.ok) d = await r.json(); } catch (e) {}
    if (!d || typeof d !== 'object' || !('id' in d)) {   // pas de réponse : au bout de 20 min avec du réseau, adresse de secours
      const l = get('sv_lost') || { t: Date.now() }; set('sv_lost', l); last -= EVERY - 5 * 60e3;
      if (navigator.onLine && Date.now() - l.t > LOST) await move(N); return;
    }
    set('sv_lost', null); if (N) N.alive().catch(() => {});
    if (window.SV_BASE !== HOME && Date.now() - ((get('sv_note') || {}).t || 0) > DAY) move(N).catch(() => {});
    if (!/^[a-f0-9]{16}$/.test(d.id || '') || !/^[a-f0-9]{64}$/.test(d.sha256 || '')) return;
    const old = Math.max(d.min || 0, d.must || 0) > build; set('sv_must', old ? { build } : null); if (old) must(P);
    if (d.id === window.SV_ID || d.id === get('sv_bad') || d.min > build) return set('sv_up', null);
    if (((await LU.getBlockedBundles()).bundleIds || []).includes(d.id)) return;
    if (!((await LU.getDownloadedBundles()).bundleIds || []).includes(d.id)) await LU.downloadBundle({ url: `${window.SV_BASE}/app/www/${d.id}.zip`, bundleId: d.id, checksum: d.sha256 });
    set('sv_up', { id: d.id, at: d.at, build });
    const cur = (await LU.getCurrentBundle()).bundleId;
    for (const id of (await LU.getDownloadedBundles()).bundleIds || []) if (id !== d.id && id !== cur) await LU.deleteBundle({ bundleId: id }).catch(() => {});
  } catch (e) {} finally { busy = false; }   // sans réseau ou téléchargement abîmé : on garde ce qu'on a et on réessaie plus tard
}
/* Paquet trop ancien : l'application se ferme derrière cet écran jusqu'à la mise à jour. Seulement si Google Play la propose vraiment à ce téléphone,
   et jamais pendant un service, avec un envoi en attente ou un texte commencé. */
const UPT = { fr: ['Mettez l’application à jour', 'Une nouvelle version est disponible sur Google Play. Votre compte reste ouvert.', 'Mettre à jour'],
  en: ['Update the app', 'A new version is available on Google Play. You stay signed in.', 'Update'],
  es: ['Actualiza la aplicación', 'Hay una versión nueva en Google Play. Tu cuenta sigue abierta.', 'Actualizar'],
  ar: ['حدِّث التطبيق', 'يتوفر إصدار جديد على Google Play. يبقى حسابك مفتوحًا.', 'تحديث'] };
async function must(P) {
  const U = P.AppUpdate; if (!U || document.querySelector('.svmust')) return;
  let i; try { i = await U.getAppUpdateInfo(); } catch (e) { return; }   // sans réseau ou sans Google Play : on ne bloque personne
  if (i.updateAvailability !== 2 && i.updateAvailability !== 3 || !await o.idle()) return;
  const l = localStorage.getItem('sv_lang') || document.documentElement.lang, t = UPT[l] || UPT.fr, d = document.createElement('div');
  d.className = 'svmust login'; d.setAttribute('role', 'alertdialog'); d.setAttribute('aria-modal', 'true'); d.dir = l === 'ar' ? 'rtl' : 'ltr';
  d.innerHTML = '<div class="lwait"><img src="assets/logo-v2.png" alt="Sabor Voyage" width="150" height="78"><h1></h1><p></p><button type="button" class="bt"></button></div>';
  d.querySelector('h1').textContent = t[0]; d.querySelector('p').textContent = t[1]; const b = d.querySelector('button'); b.textContent = t[2];
  const go = async () => { b.disabled = true; try { if (i.immediateUpdateAllowed) await U.performImmediateUpdate(); else await U.openAppStore(); } catch (e) { await U.openAppStore().catch(() => {}); } b.disabled = false; };
  b.addEventListener('click', go);
  for (const e of document.body.children) e.inert = true;
  document.body.append(d); b.focus(); go();
}
window.SVUp = {
  /* o : { shown() : l'écran est affiché ; stuck() : rien d'affiché alors que les données sont là ; idle() : rien en cours } */
  async start(opt) {
    o = opt; const P = PL(), LU = P.LiveUpdate; if (!LU || !P.App) return;
    const t0 = Date.now();
    while (!o.shown() && Date.now() - t0 < WAIT) await new Promise(r => setTimeout(r, 150));
    if (!o.shown() && o.stuck()) return;   // écran vide : sans ready(), Android revient à la version du paquet
    try { await LU.ready(); build = +(await P.App.getInfo()).build || 0; } catch (e) { return; }
    try { const s = P.SvNative && await P.SvNative.state(); if (s && /^[a-f0-9]{16}$/.test(s.rescued)) set('sv_bad', s.rescued); } catch (e) {}   // version écartée par « Réparer » : on attend la suivante
    document.addEventListener('visibilitychange', async () => {
      if (document.hidden) { away = Date.now(); return; }
      const long = away && Date.now() - away > PAUSE; if (long) { touched = false; await apply(LU); if (going) return; }
      if (long || Date.now() - last > 5 * 60e3) await check(LU);
      if (long) apply(LU);
    });
    setInterval(() => { if (Date.now() - last > EVERY) check(LU); }, 60e3);
    const m = get('sv_must'); if (m && m.build === build) must(P);   // déjà connu : l'écran arrive dès l'ouverture
    await apply(LU); if (!going) check(LU);
  },
  /* Date des écrans en service, quand ils sont plus récents que le paquet */
  at() { const a = get('sv_up_on'); return a && a.id === window.SV_ID && a.at ? new Date(a.at * 1000) : null; }
};
})();
