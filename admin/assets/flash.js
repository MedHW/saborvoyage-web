/* Offres flash : quatre catégories (logements, excursions, transferts, voitures avec chauffeur), une période choisie dans un calendrier
   qui montre les jours déjà occupés, fermés, en haute saison ou couverts par une autre offre, et un compte à rebours facultatif.
   Les textes sont en français, chacun dans son propre nœud : adm-i18n.js les traduit (dictionnaire adm-dict.js).
   Aucun texte saisi par l'équipe ne passe par innerHTML : tout est créé avec el(). Le prix payé est toujours recalculé par le serveur. */
(() => {
const root = document.getElementById('fl'); if (!root) return;
const BOOT = window.FLBOOT || {};
const LANG = () => ({ fr: 'fr-FR', en: 'en-GB', es: 'es-ES' }[document.documentElement.lang] || 'fr-FR');
const CATS = { acc: 'Logements', exc: 'Excursions', trf: 'Transferts', chauf: 'Voitures avec chauffeur' };
const S = { data: null, cat: 'acc', edit: null, cal: {}, cm: '', hov: '', msg: null, busy: false, err: '' };

function el(tag, attrs, ...kids) {
  const e = document.createElement(tag);
  for (const k in attrs || {}) { const v = attrs[k]; if (v == null || v === false) continue;
    if (k.startsWith('on')) e.addEventListener(k.slice(2), v); else if (k === 'cls') e.setAttribute('class', v); else if (k === 'value' && 'value' in e) e.value = v; else e.setAttribute(k, v === true ? '' : String(v)); }
  for (const c of kids.flat(9)) if (c != null && c !== false) e.append(c.nodeType ? c : document.createTextNode(String(c)));
  return e;
}
const nf = x => (isFinite(x) ? x : 0).toLocaleString(LANG(), { maximumFractionDigits: 2 });
const mad = x => nf(x) + ' MAD';
const pad = n => String(n).padStart(2, '0');
const addD = (s, n) => { const d = new Date(s + 'T12:00:00Z'); d.setUTCDate(d.getUTCDate() + n); return d.getUTCFullYear() + '-' + pad(d.getUTCMonth() + 1) + '-' + pad(d.getUTCDate()); };
const dayLbl = (s, o) => new Date(s + 'T12:00:00Z').toLocaleDateString(LANG(), Object.assign({ day: 'numeric', month: 'short', timeZone: 'UTC' }, o || {}));
const span = (a, b) => a === b ? dayLbl(a, { year: 'numeric' }) : dayLbl(a) + ' → ' + dayLbl(b, { year: 'numeric' });
const days = (a, b) => Math.round((Date.parse(b + 'T12:00:00Z') - Date.parse(a + 'T12:00:00Z')) / 864e5) + 1;

async function call(path, body) {
  const r = await fetch(path, body ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': BOOT.csrf || '' }, body: JSON.stringify(body) } : { headers: { Accept: 'application/json' } });
  let j = null; try { j = await r.json(); } catch (e) {}
  if (!r.ok) throw new Error((j && j.error) || 'Erreur ' + r.status);
  return j;
}
function note(text, bad) { S.msg = { text, bad: !!bad }; draw(); clearTimeout(note.t); note.t = setTimeout(() => { S.msg = null; draw(); }, 5000); }
async function load() {
  try { S.data = await call('/offres-flash/data'); } catch (e) { root.replaceChildren(el('p', { cls: 'fl-err' }, e.message)); return; }
  if (!S.cm) S.cm = S.data.today.slice(0, 7);
  draw();
}

/* ---------- services et états ---------- */
const SV = () => S.data.services;
const svc = (cat, id) => (SV()[cat] || []).find(x => x.id === id);
function title(o) {
  if (o.cat === 'chauf') return 'Voiture avec chauffeur privé';
  if (o.cat === 'trf') return o.item ? ((svc('trf', o.item) || {}).n || o.item) : 'Tous les véhicules';
  const s = svc(o.cat, o.item); if (!s) return o.item || '—';
  if (o.cat === 'acc') { const u = (s.units || []).find(x => x.id === o.unit); return s.n + ' · ' + (u ? u.n : 'tous les appartements'); }
  return s.n;
}
function status(o) {
  const t = S.data.today, now = S.data.now;
  if (!o.on) return ['off', 'Désactivée'];
  if (o.to < t || (o.timer && o.until && o.until < now)) return ['end', 'Terminée'];
  if (o.from > t) return ['soon', 'À venir'];
  return ['live', 'En cours'];
}
const valTxt = o => o.mode === 'fix' ? mad(+o.v) + (o.cat === 'acc' ? ' / nuit' : ' / pers.') : '−' + nf(+o.v) + ' %';

/* ---------- calendrier ---------- */
const mFirst = ym => ym + '-01';
const mAdd = (ym, n) => { const d = new Date(ym + '-01T12:00:00Z'); d.setUTCMonth(d.getUTCMonth() + n); return d.getUTCFullYear() + '-' + pad(d.getUTCMonth() + 1); };
const calKey = e => [e.cat, e.item, e.unit].join('|');
async function calLoad() {
  const e = S.edit; if (!e || !(e.cat === 'acc' || e.cat === 'exc') || !e.item) return;
  const k = calKey(e), from = mFirst(S.cm), to = addD(mFirst(mAdd(S.cm, 3)), -1);
  const c = S.cal[k] || (S.cal[k] = { have: {} });
  const need = [0, 1, 2, 3].map(i => mAdd(S.cm, i)).filter(m => !c.have[m]);
  if (!need.length) return;
  need.forEach(m => c.have[m] = 'wait');
  try { const j = await call('/offres-flash/cal?cat=' + e.cat + '&item=' + encodeURIComponent(e.item) + '&unit=' + encodeURIComponent(e.unit) + '&from=' + from + '&to=' + to); Object.assign(c, j.days); need.forEach(m => c.have[m] = 1); if (S.edit === e) draw(); }
  catch (x) { need.forEach(m => delete c.have[m]); }
}
function dayInfo(d) {
  const e = S.edit, c = S.cal[calKey(e)] || {}, k = c[d] || [], o = [];
  for (const f of S.data.offers) if (f.id !== e.id && f.cat === e.cat && (!f.item || !e.item || f.item === e.item) && f.on && d >= f.from && d <= f.to) o.push(f);
  return { busy: k.includes('busy'), closed: k.includes('closed'), surge: k.includes('surge'), other: o.length };
}
function pick(d) {
  const e = S.edit; if (d < S.data.today) return;
  if (S.pickOne !== 'b') { e.from = d; e.to = d; S.pickOne = 'b'; }
  else { if (d < e.from) { e.to = e.from; e.from = d; } else e.to = d; S.pickOne = ''; }
  S.hov = ''; draw();
}
/* la plage affichée : pendant le choix de la fin, elle suit la souris sans redessiner la page */
function rng() { const e = S.edit, hi = S.pickOne === 'b' && S.hov && S.hov >= e.from ? S.hov : e.to; return [e.from, hi]; }
function paintHover() {
  const [lo, hi] = rng();
  document.querySelectorAll('.fl-d[data-d]').forEach(b => { const d = b.dataset.d, inr = lo && hi && d >= lo && d <= hi; b.classList.toggle('in', !!inr); b.classList.toggle('a', d === lo); b.classList.toggle('b', d === hi); });
}
function month(ym) {
  const e = S.edit, first = new Date(ym + '-01T12:00:00Z'), lead = (first.getUTCDay() + 6) % 7, n = new Date(Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + 1, 0)).getUTCDate();
  const g = el('div', { cls: 'fl-grid', role: 'grid' });
  ['L', 'M', 'M', 'J', 'V', 'S', 'D'].forEach((x, i) => g.append(el('b', { cls: 'fl-dow' }, new Date(Date.UTC(2024, 0, 1 + i, 12)).toLocaleDateString(LANG(), { weekday: 'narrow', timeZone: 'UTC' }))));
  for (let i = 0; i < lead; i++) g.append(el('i'));
  for (let i = 1; i <= n; i++) {
    const d = ym + '-' + pad(i), inf = dayInfo(d), past = d < S.data.today;
    const [lo, hi] = rng(), inr = lo && hi && d >= lo && d <= hi;
    const cls = ['fl-d', past && 'past', inf.busy && 'busy', inf.closed && 'closed', inf.surge && 'surge', inf.other && 'other', inr && 'in', d === lo && 'a', d === hi && 'b', d === S.data.today && 'today'].filter(Boolean).join(' ');
    const tip = [inf.busy && 'Occupé', inf.closed && 'Fermé', inf.surge && 'Haute saison', inf.other && 'Autre offre flash'].filter(Boolean).join(' · ');
    g.append(el('button', { type: 'button', cls, 'data-d': d, disabled: past, title: tip || null, 'aria-label': dayLbl(d, { year: 'numeric' }) + (tip ? ', ' + tip : ''), 'aria-pressed': inr ? 'true' : 'false', onclick: () => pick(d), onmouseenter: () => { if (S.pickOne === 'b') { S.hov = d; paintHover(); } } }, String(i)));
  }
  return el('div', { cls: 'fl-m' }, el('h4', null, new Date(ym + '-01T12:00:00Z').toLocaleDateString(LANG(), { month: 'long', year: 'numeric', timeZone: 'UTC' })), g);
}
function calendar() {
  const e = S.edit, hint = (e.cat === 'acc' || e.cat === 'exc') && !e.item;
  const legend = el('ul', { cls: 'fl-lg' }, [['', 'Libre'], ['busy', 'Occupé'], ['closed', 'Fermé'], ['surge', 'Haute saison'], ['other', 'Autre offre flash'], ['in', 'Cette offre']].map(([k, t]) => el('li', null, el('span', { cls: 'fl-d ' + k }), t)));
  return el('div', { cls: 'fl-cal' },
    el('div', { cls: 'fl-cn' }, el('button', { type: 'button', 'aria-label': 'Mois précédent', onclick: () => { S.cm = mAdd(S.cm, -1); draw(); calLoad(); } }, '‹'), el('b', null, 'Choisissez les dates'), el('button', { type: 'button', 'aria-label': 'Mois suivant', onclick: () => { S.cm = mAdd(S.cm, 1); draw(); calLoad(); } }, '›')),
    hint ? el('p', { cls: 'fl-note' }, 'Choisissez d’abord le service : le calendrier montrera ses jours occupés ou fermés.') : null,
    el('div', { cls: 'fl-ms' }, month(S.cm), month(mAdd(S.cm, 1))), legend,
    el('p', { cls: 'fl-sum' }, e.from ? el('b', null, span(e.from, e.to || e.from)) : 'Aucune date', e.from ? ' · ' + days(e.from, e.to || e.from) + (days(e.from, e.to || e.from) > 1 ? ' jours' : ' jour') : ''));
}

/* ---------- éditeur ---------- */
function blank(cat) { return { id: '', cat, item: '', unit: '', mode: 'pct', v: 20, from: '', to: '', timer: false, until: '', label: '', on: true, min: 1, pax: 0, tr: false, web: false, fam: false, np: false, img: '' }; }
function openEdit(o) { S.edit = Object.assign(blank(S.cat), o || {}); S.err = ''; S.pickOne = ''; S.hov = ''; if (o && o.from) S.cm = o.from.slice(0, 7); else S.cm = S.data.today.slice(0, 7); draw(); calLoad(); root.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
function baseOf(e) {
  if (e.cat === 'acc') { const s = svc('acc', e.item); if (!s) return null; const u = (s.units || []).find(x => x.id === e.unit); const ps = u ? [u.p] : (s.units || []).map(x => x.p).filter(x => x > 0); return ps.length ? Math.min(...ps) : null; }
  if (e.cat === 'exc') { const s = svc('exc', e.item); return s ? (s.g > 0 ? s.g : s.p) : null; }
  return null;
}
function preview(e) {
  const b = baseOf(e), v = +e.v; if (!b || !(v > 0)) return null;
  const p = e.mode === 'fix' ? v : Math.round(b * (100 - v)) / 100, pc = Math.round((1 - p / b) * 100);
  if (p >= b) return el('p', { cls: 'fl-warn' }, 'Ce prix n’est pas inférieur au prix de base (' + mad(b) + ') : aucune remise ne s’appliquera.');
  return el('p', { cls: 'fl-prev' }, 'Prix de base ', el('s', null, mad(b)), ' → ', el('b', null, mad(p)), ' (−' + pc + ' %)', e.cat === 'acc' ? ' par nuit' : ' par personne');
}
function field(label, ctl, help) { return el('label', { cls: 'fl-f' }, el('span', null, label), ctl, help ? el('small', null, help) : null); }
function sel(opts, val, on, empty) { const s = el('select', { onchange: ev => on(ev.target.value) }, empty != null ? el('option', { value: '' }, empty) : null, opts.map(o => el('option', { value: o.id, selected: o.id === val }, o.n))); return s; }
function toggle(label, help, on, set) { return el('label', { cls: 'fl-sw' }, el('span', null, el('b', null, label), help ? el('small', null, help) : null), el('input', { type: 'checkbox', role: 'switch', checked: on, onchange: ev => set(ev.target.checked) })); }
function editor() {
  const e = S.edit, list = e.cat === 'acc' || e.cat === 'exc';
  const s = e.cat === 'acc' ? svc('acc', e.item) : null;
  const F = [];
  if (list) F.push(field('Service', sel(SV()[e.cat], e.item, v => { e.item = v; e.unit = ''; draw(); calLoad(); }, 'Choisir…')));
  if (e.cat === 'acc') F.push(field('Appartement', sel((s && s.units) || [], e.unit, v => { e.unit = v; draw(); calLoad(); }, 'Tous les appartements')));
  if (e.cat === 'trf') F.push(field('Véhicule', sel(SV().trf, e.item, v => { e.item = v; draw(); }, 'Tous les véhicules')));
  F.push(el('div', { cls: 'fl-f' }, el('span', null, 'Remise'), el('div', { cls: 'fl-seg', role: 'group' },
    el('button', { type: 'button', cls: e.mode === 'pct' ? 'on' : '', 'aria-pressed': String(e.mode === 'pct'), onclick: () => { e.mode = 'pct'; if (e.v > 80) e.v = 20; draw(); } }, 'Pourcentage'),
    list ? el('button', { type: 'button', cls: e.mode === 'fix' ? 'on' : '', 'aria-pressed': String(e.mode === 'fix'), onclick: () => { e.mode = 'fix'; e.v = baseOf(e) ? Math.round(baseOf(e) * .8) : 300; draw(); } }, e.cat === 'acc' ? 'Prix fixe par nuit' : 'Prix fixe par personne') : null),
    el('div', { cls: 'fl-num' }, el('input', { type: 'number', min: '1', max: e.mode === 'pct' ? '80' : '1000000', step: e.mode === 'pct' ? '1' : '1', value: e.v, 'aria-label': 'Valeur', oninput: ev => { e.v = ev.target.value; const p = document.getElementById('fl-prev'); if (p) p.replaceChildren(preview(e) || ''); } }), el('em', null, e.mode === 'pct' ? '%' : 'MAD')),
    el('div', { id: 'fl-prev' }, preview(e) || '')));
  F.push(el('div', { cls: 'fl-f fl-cwrap' }, calendar()));
  F.push(toggle('Compte à rebours', 'Un minuteur apparaît sur le site, jusqu’à la fin de la vente. Passé ce moment, le prix normal revient.', e.timer, v => { e.timer = v; if (v && !e.until) { const t = S.data.now; e.until = addD(t.slice(0, 10), 2) + 'T23:59'; } draw(); }));
  if (e.timer) F.push(field('Fin du compte à rebours (heure du Maroc)', el('input', { type: 'datetime-local', min: S.data.now, value: e.until, onchange: ev => { e.until = ev.target.value; } })));
  F.push(field('Nom court (facultatif)', el('input', { type: 'text', maxlength: '60', value: e.label, placeholder: 'Ex. Week-end d’hiver', oninput: ev => { e.label = ev.target.value; } }), 'Remplace le nom du service dans le bandeau.'));
  if (e.cat === 'acc') F.push(el('div', { cls: 'fl-num2' }, field('Nuits minimum', el('input', { type: 'number', min: '1', max: '30', value: e.min, oninput: ev => { e.min = ev.target.value; } })), field('Personnes au plus (0 = sans limite)', el('input', { type: 'number', min: '0', max: '20', value: e.pax, oninput: ev => { e.pax = ev.target.value; } }))));
  F.push(toggle('Transferts inclus', 'Affiché sur l’offre et noté sur la réservation pour l’équipe.', e.tr, v => { e.tr = v; }));
  if (e.cat === 'acc') F.push(toggle('Familles et couples mariés', 'Une mention « réservée aux familles et aux couples mariés » apparaît sur l’offre et à la réservation. Rien n’est bloqué automatiquement.', e.fam, v => { e.fam = v; }));
  if (e.cat === 'acc') F.push(toggle('Non cumulable avec les codes promo', 'Aucun code promo, partenaires compris, ne fonctionne sur cette offre.', e.np, v => { e.np = v; }));
  F.push(toggle('Exclusif sur le site', 'Un sceau « Exclusif sur le site » apparaît sur l’offre.', e.web, v => { e.web = v; }));
  F.push(field('Image (facultatif)', el('input', { type: 'text', maxlength: '80', value: e.img, placeholder: 'img/offre.jpg', oninput: ev => { e.img = ev.target.value; } }), 'Chemin d’une image du site. Vide : photo du service.'));
  F.push(toggle('Offre active', 'Désactivée, elle reste ici mais disparaît du site.', e.on, v => { e.on = v; }));
  return el('section', { cls: 'fl-ed', 'aria-label': e.id ? 'Modifier l’offre' : 'Nouvelle offre' },
    el('div', { cls: 'fl-edh' }, el('h2', null, e.id ? 'Modifier l’offre' : 'Nouvelle offre · ' + CATS[e.cat]), el('button', { type: 'button', cls: 'fl-x', 'aria-label': 'Fermer', onclick: () => { S.edit = null; draw(); } }, '×')),
    S.err ? el('p', { cls: 'fl-warn' }, S.err) : null, el('div', { cls: 'fl-fs' }, F),
    el('div', { cls: 'fl-act' }, el('button', { type: 'button', cls: 'fl-b pri', disabled: S.busy, onclick: save }, S.busy ? 'Enregistrement…' : 'Enregistrer'), el('button', { type: 'button', cls: 'fl-b', onclick: () => { S.edit = null; draw(); } }, 'Annuler'),
      e.id ? el('button', { type: 'button', cls: 'fl-b bad', onclick: () => remove(e.id) }, 'Supprimer') : null));
}
async function save() {
  const e = S.edit; S.err = '';
  if (!e.from) { S.err = 'Choisissez les dates dans le calendrier.'; draw(); return; }
  S.busy = true; draw();
  try { await call('/offres-flash/save', { id: e.id, cat: e.cat, item: e.item, unit: e.unit, mode: e.mode, v: +e.v, from: e.from, to: e.to || e.from, timer: e.timer, until: e.until, label: e.label, on: e.on, min: +e.min || 1, pax: +e.pax || 0, tr: e.tr, web: e.web, fam: e.fam, np: e.np, img: e.img }); S.busy = false; S.edit = null; await load(); note('Offre enregistrée. Le site est à jour.'); }
  catch (x) { S.busy = false; S.err = x.message; draw(); }
}
async function remove(id) {
  if (!await svAsk('Supprimer cette offre ?', 'Supprimer')) return;
  try { await call('/offres-flash/delete', { id }); S.edit = null; await load(); note('Offre supprimée.'); } catch (x) { note(x.message, true); }
}
async function flip(o, on) { try { await call('/offres-flash/toggle', { id: o.id, on }); await load(); note(on ? 'Offre activée.' : 'Offre désactivée.'); } catch (x) { note(x.message, true); } }

/* ---------- liste ---------- */
function row(o) {
  const [k, t] = status(o);
  return el('article', { cls: 'fl-row ' + k },
    el('div', { cls: 'fl-rb' }, el('b', { cls: 'notranslate' }, o.label || title(o)), o.label ? el('small', { cls: 'notranslate' }, title(o)) : null,
      el('small', null, span(o.from, o.to), ' · ', valTxt(o), o.timer && o.until ? [' · fin du minuteur ', dayLbl(o.until.slice(0, 10)), ' ', o.until.slice(11)] : '')),
    el('span', { cls: 'fl-st ' + k }, t),
    el('label', { cls: 'fl-tg', title: 'Activer ou désactiver' }, el('input', { type: 'checkbox', role: 'switch', checked: o.on, 'aria-label': 'Offre active', onchange: ev => flip(o, ev.target.checked) })),
    el('button', { type: 'button', cls: 'fl-b', onclick: () => openEdit(o) }, 'Modifier'));
}
function draw() {
  if (!S.data) return;
  const C = S.data.cats, tabs = el('div', { cls: 'fl-tabs', role: 'tablist' }, Object.keys(C).map(c => { const n = S.data.offers.filter(o => o.cat === c && status(o)[0] === 'live').length; return el('button', { type: 'button', role: 'tab', cls: S.cat === c ? 'on' : '', 'aria-selected': String(S.cat === c), onclick: () => { S.cat = c; S.edit = null; draw(); } }, CATS[c], n ? el('i', null, String(n)) : null); }));
  const L = S.data.offers.filter(o => o.cat === S.cat).sort((a, b) => ({ live: 0, soon: 1, off: 2, end: 3 }[status(a)[0]] - { live: 0, soon: 1, off: 2, end: 3 }[status(b)[0]]) || a.from.localeCompare(b.from));
  const ed = S.edit;
  const top = el('header', { cls: 'fl-h' }, el('div', null, el('h1', null, 'Offres flash'), el('p', null, 'Un prix réduit, pour une période, avec un compte à rebours si vous le souhaitez. Elles défilent dans le bandeau du site.')),
    el('button', { type: 'button', cls: 'fl-b pri', onclick: () => openEdit() }, '+ Nouvelle offre'));
  const body = el('div', null, S.msg ? el('p', { cls: 'fl-msg' + (S.msg.bad ? ' bad' : '') }, S.msg.text) : null, tabs,
    ed ? editor() : null,
    L.length ? el('div', { cls: 'fl-list' }, L.map(row)) : el('div', { cls: 'fl-empty' }, el('p', null, 'Aucune offre dans cette catégorie.'), el('button', { type: 'button', cls: 'fl-b pri', onclick: () => openEdit() }, 'Créer une offre')),
    el('p', { cls: 'fl-foot' }, 'Le serveur recalcule toujours le prix au paiement. La meilleure remise l’emporte : elle ne s’additionne ni à la promotion fixe d’une fiche ni à une autre offre flash. Un code promo s’applique ensuite sur le prix de l’offre.'));
  root.replaceChildren(top, body);
}
load();
})();
