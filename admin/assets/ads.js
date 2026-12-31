/* Publicité : étude (prévision), réel (dépense et résultats) et campagnes (liens à donner à la plateforme).
   Les textes sont en français, chacun dans son propre nœud : adm-i18n.js les traduit (dictionnaire adm-dict.js). Les nombres restent à part.
   Aucun texte saisi par l'équipe ne passe par innerHTML : tout est créé avec el(). */
(() => {
const root = document.getElementById('ad'); if (!root) return;
const BOOT = window.ADBOOT || {}, API = window.AD_API || null;
const LANG = () => ({ fr: 'fr-FR', en: 'en-GB', es: 'es-ES' }[document.documentElement.lang] || 'fr-FR');
const S = { p: 'openai', view: 'study', days: 30, camp: 0, data: null, study: null, busy: false, msg: null, edit: null, imp: null, starting: false, startErr: '', fresh: 0 };

/* ---------- petits outils ---------- */
function el(tag, attrs, ...kids) {
  const e = /^(svg|rect|line|path|g|text|circle|title)$/.test(tag) ? document.createElementNS('http://www.w3.org/2000/svg', tag) : document.createElement(tag);
  for (const k in attrs || {}) { const v = attrs[k]; if (v == null || v === false) continue;
    if (k.startsWith('on')) e.addEventListener(k.slice(2), v); else if (k === 'cls') e.setAttribute('class', v); else if (k === 'value' && 'value' in e) e.value = v; else e.setAttribute(k, v === true ? '' : v); }
  for (const c of kids.flat(9)) if (c != null && c !== false) e.append(c.nodeType ? c : document.createTextNode(String(c)));
  return e;
}
const nf = (x, d = 0) => (isFinite(x) ? x : 0).toLocaleString(LANG(), { maximumFractionDigits: d, minimumFractionDigits: d });
const mad = x => nf(Math.round(x)) + ' MAD';
const cur = (x, c) => c === 'MAD' ? mad(x) : nf(x, x < 100 ? 2 : 0) + (c === 'EUR' ? ' €' : ' $');
const pct = (a, b) => b > 0 ? nf(100 * a / b, 100 * a / b < 10 ? 1 : 0) + ' %' : '—';
const dayLbl = d => new Date(d + 'T12:00:00Z').toLocaleDateString(LANG(), { day: 'numeric', month: 'short', timeZone: 'UTC' });
const iso = dt => dt.toISOString().slice(0, 10);
async function call(path, body) {
  if (API) return API(path, body);
  /* jamais d'attente sans fin : sur un réseau lent, un bouton qui ne répond pas semble mort */
  const ab = new AbortController(), tm = setTimeout(() => ab.abort(), 25000); let r;
  try { r = await fetch(path, body ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': BOOT.csrf || '' }, body: JSON.stringify(body), signal: ab.signal } : { headers: { Accept: 'application/json' }, signal: ab.signal }); }
  catch (e) { throw new Error('Pas de réponse du serveur. Vérifiez la connexion et réessayez.'); }
  finally { clearTimeout(tm); }
  let j = null; try { j = await r.json(); } catch (e) {}
  if (!r.ok) throw new Error((j && j.error) || (r.status === 401 || r.status === 403 ? 'Session expirée : rechargez la page.' : 'Erreur ' + r.status));
  return j;
}
function flash(text, bad) { S.msg = { text, bad: !!bad }; draw(); const m = document.getElementById('ad-msg'); if (m && m.scrollIntoView) m.scrollIntoView({ block: 'nearest' }); clearTimeout(flash.t); flash.t = setTimeout(() => { S.msg = null; draw(); }, 6000); }
async function load() {
  const to = new Date(), from = new Date(Date.now() - 864e5 * (S.days - 1));
  try { S.data = await call('/ads/data?p=' + S.p + '&from=' + iso(from) + '&to=' + iso(to)); }
  catch (e) { root.replaceChildren(el('p', { cls: 'ad-err' }, e.message)); return; }
  if (S.camp && !S.data.camps.some(c => c.id === S.camp)) S.camp = 0;
  if (!S.study) S.study = studyFor(S.data.camps.find(c => c.plan) || S.data.camps.find(c => c.status === 'live') || S.data.camps[0] || null);
  draw();
}
async function post(path, body, okText) {
  if (S.busy) return null; S.busy = true;
  try { const r = await call(path, body); S.busy = false; if (okText) S.msg = { text: okText }; await load(); return r; }
  catch (e) { S.busy = false; flash(e.message, true); return null; }
}

/* ---------- d'un coup d'œil : chaque plateforme, même période ---------- */
function sumBox() {
  const rows = (S.data.sum || []); if (rows.length < 2) return null;
  const th = t => el('th', { scope: 'col' }, t), td = (v, cls) => el('td', { translate: 'no', cls: cls || '' }, v);
  return el('section', { cls: 'ad-card ad-sum' },
    el('div', { cls: 'ad-sum-h' }, el('h2', {}, 'D\'où viennent vos clients'), el('span', {}, el('span', { translate: 'no' }, dayLbl(S.data.range.from) + ' – ' + dayLbl(S.data.range.to)))),
    el('div', { cls: 'ad-scroll' }, el('table', {},
      el('thead', {}, el('tr', {}, th('Plateforme'), th('Dépensé'), th('Visites'), th('Réservations payées'), th('Vos clients ont payé'), th('Il vous reste'))),
      el('tbody', {}, rows.map(r => { const net = r.margin_mad - r.spend_mad;
        return el('tr', { cls: r.p === S.p ? 'on' : '' },
          el('th', { scope: 'row' }, el('button', { type: 'button', translate: 'no', onclick: () => { if (r.p !== S.p) { S.p = r.p; S.study = null; S.camp = 0; S.edit = null; S.imp = null; S.view = 'real'; load(); } } }, r.n)),
          td(mad(r.spend_mad)), td(nf(r.visits)), td(nf(r.bookings)), td(mad(r.value_mad)),
          td((Math.round(net) > 0 ? '+' : Math.round(net) < 0 ? '−' : '') + mad(Math.abs(net)), Math.round(net) > 0 ? 'ok' : Math.round(net) < 0 ? 'bad' : '')); })))),
    el('p', { cls: 'ad-note' }, 'Visites et réservations : comptées par votre site, pour chaque lien d\'annonce. Dépense : celle que vous avez reportée.'));
}

/* ---------- premier pas : rien n'existe encore sur cette plateforme ---------- */
async function startCamp(ev) {
  if (S.starting) return;
  const D = S.data, plan = { svc: 'exc', budget: 25, days: 10, cpc: .6, conv: 2, basket: BASKET.exc, margin: +D.conf.margin.exc || 30, cur: D.platforms[S.p].cur };
  S.starting = true; S.msg = null; draw();
  let r = null, err = '';
  try { r = await call('/ads/camp', { platform: S.p, name: 'Excursions depuis Marrakech', service: 'exc', budget: 25, status: 'draft', plan, once: true }); }
  catch (e) { err = e.message; }
  S.starting = false;
  if (!r || !r.id) { S.startErr = err || 'La campagne n\'a pas pu être préparée. Réessayez.'; draw(); const m = document.getElementById('ad-start-err'); if (m) m.scrollIntoView({ block: 'center' }); return; }
  S.startErr = ''; S.view = 'camps'; S.fresh = r.id; S.study = null;
  S.msg = { text: r.existing ? 'Cette campagne existe déjà. Son adresse est ci-dessous.' : 'Campagne préparée en brouillon. Copiez son adresse dans l\'annonce.' };
  await load();
  const card = document.getElementById('ad-camp-' + r.id); if (card) card.scrollIntoView({ behavior: 'smooth', block: 'center' });
  setTimeout(() => { S.fresh = 0; S.msg = null; draw(); }, 12000);
}
function startBox() {
  const st = (n, t, d) => el('li', {}, el('i', { translate: 'no' }, n), el('div', {}, el('b', {}, t), el('span', {}, d)));
  return el('section', { cls: 'ad-start' },
    el('div', { cls: 'ad-start-h' }, el('h2', {}, 'Pour commencer'), el('p', {}, 'Rien n\'est encore lancé sur cette plateforme. Trois gestes suffisent.')),
    el('ol', {},
      st('1', 'Préparer la campagne ici', 'Elle reçoit un code et une adresse à coller dans l\'annonce.'),
      st('2', 'Créer l\'annonce sur la plateforme', 'Avec cette adresse comme page de destination.'),
      st('3', 'Reporter la dépense et les clics', 'À la main ou avec le fichier de la plateforme. Les réservations arrivent seules.')),
    el('div', { cls: 'ad-act' },
      el('button', { type: 'button', cls: 'sv-btn', disabled: S.starting, 'aria-busy': S.starting ? 'true' : null, onclick: startCamp }, S.starting ? 'Préparation…' : 'Préparer la campagne conseillée'),
      el('button', { type: 'button', cls: 'sv-btn ghost', disabled: S.starting, onclick: () => { S.view = 'camps'; S.edit = {}; draw(); } }, 'Créer la mienne'),
      S.startErr ? el('p', { cls: 'ad-flash bad', id: 'ad-start-err', role: 'alert' }, S.startErr) : null,
      el('small', {}, 'Conseillée : excursions depuis Marrakech, en brouillon. Rien n\'est dépensé ici.')));
}

/* ---------- étude : hypothèses et calcul ---------- */
const BASKET = { transfer: 350, acc: 2100, exc: 900, chauf: 1200, all: 800 };
function studyFor(c, svc) {
  const D = S.data, P = D.platforms[S.p];
  if (c && c.plan && !svc) return Object.assign({ camp: c.id }, c.plan);
  const k = svc || (c ? c.service : 'transfer'), own = D.own.basket[k];
  return { camp: c ? c.id : 0, svc: k, budget: c && c.budget ? c.budget : 25, days: 30, cpc: 0.6, conv: 1,
    basket: own && own.n >= 3 ? own.mad : BASKET[k] || 800, margin: D.conf.margin[k] || 25, cur: c ? c.cur : P.cur };
}
function rateOf(c) { const D = S.data; return c === 'MAD' ? 1 : c === 'EUR' ? D.conf.eur : D.conf.usd; }
function calc(s, k) {
  k = k || { conv: 1, cpc: 1 };
  const rate = rateOf(s.cur || S.data.platforms[S.p].cur), cpc = s.cpc * k.cpc, conv = s.conv * k.conv;
  const spend = s.budget * s.days, clicks = spend / cpc, book = clicks * conv / 100, rev = book * s.basket, keep = rev * s.margin / 100, cost = spend * rate;
  return { rate, spend, cost, clicks, book, rev, keep, net: keep - cost, per100: cost > 0 ? 100 * keep / cost : 0,
    maxCpc: s.basket * s.margin / 100 * conv / 100 / rate, needEvery: cpc * rate > 0 ? s.basket * s.margin / 100 / (cpc * rate) : 0 };
}

/* ---------- vues ---------- */
function draw() {
  const D = S.data; if (!D) return;
  const keep = document.activeElement && document.activeElement.id;
  const tabs = el('nav', { cls: 'ad-plats', 'aria-label': 'Plateformes' }, Object.keys(D.platforms).map(k =>
    el('button', { type: 'button', cls: k === S.p ? 'on' : '', onclick: () => { if (k !== S.p) { S.p = k; S.startErr = ''; S.study = null; S.camp = 0; S.edit = null; S.imp = null; load(); } } },
      el('span', { translate: 'no' }, D.platforms[k].n), D.platforms[k].camps ? el('i', {}, D.platforms[k].camps) : null)));
  const views = [['study', 'Étude'], ['real', 'Réel'], ['camps', 'Campagnes et liens']];
  root.replaceChildren(...[
    el('header', { cls: 'ad-h' }, el('div', {}, el('h1', {}, 'Publicité'), el('p', {}, 'Ce que l\'on prévoit, ce que l\'on dépense et ce qui revient.')), tabs),
    !D.camps.length && !S.edit ? startBox() : null,
    sumBox(),
    el('nav', { cls: 'ad-views', role: 'tablist' }, views.map(([k, l]) => el('button', { type: 'button', role: 'tab', 'aria-selected': S.view === k ? 'true' : 'false', cls: S.view === k ? 'on' : '', onclick: () => { S.view = k; draw(); } }, l))),
    S.msg && !(S.fresh && S.view === 'camps') ? el('p', { cls: 'ad-flash' + (S.msg.bad ? ' bad' : ''), id: 'ad-msg', role: 'status' }, S.msg.text) : null,
    S.view === 'study' ? viewStudy() : S.view === 'real' ? viewReal() : viewCamps()].filter(Boolean));
  if (keep) { const f = document.getElementById(keep); if (f) f.focus({ preventScroll: true }); }
}

/* ----- Étude ----- */
function slider(id, label, hint, min, max, step, val, show, on) {
  const out = el('b', { translate: 'no' }, show(val));
  const inp = el('input', { type: 'range', id, min, max, step, value: val, 'aria-label': label, oninput: e => { const v = +e.target.value; out.textContent = show(v); on(v); paintStudy(); } });
  return el('label', { cls: 'ad-sl' }, el('span', {}, label), out, inp, hint ? el('small', {}, hint) : null);
}
function viewStudy() {
  const D = S.data, s = S.study, c = D.camps.find(x => x.id === s.camp) || null, cu = s.cur || D.platforms[S.p].cur, sym = cu === 'EUR' ? '€' : cu === 'MAD' ? 'MAD' : '$';
  const svc = el('div', { cls: 'ad-chips', role: 'group', 'aria-label': 'Service' }, Object.keys(D.services).filter(k => k !== 'all').map(k =>
    el('button', { type: 'button', cls: s.svc === k ? 'on' : '', onclick: () => { S.study = Object.assign(studyFor(c, k), { camp: s.camp, budget: s.budget, days: s.days, cpc: s.cpc, conv: s.conv }); draw(); } }, D.services[k].n)));
  const own = D.own.basket[s.svc];
  const left = el('section', { cls: 'ad-card ad-ctl' },
    el('div', { cls: 'ad-mini', id: 'ad-mini', 'aria-hidden': 'true' }),
    el('h2', {}, 'Vos hypothèses'),
    D.camps.length ? el('label', { cls: 'ad-f' }, el('span', {}, 'Étude pour'), el('select', { id: 'ad-sc', onchange: e => { const x = D.camps.find(y => y.id === +e.target.value) || null; S.study = studyFor(x); draw(); } },
      el('option', { value: 0, selected: !c }, 'Étude libre'), D.camps.map(x => el('option', { value: x.id, selected: c && c.id === x.id, translate: 'no' }, x.name)))) : null,
    svc,
    slider('ad-b', 'Budget par jour', 'La plateforme peut dépenser jusqu\'au double certains jours ; la moyenne reste celle-ci.', 5, 300, 5, s.budget, v => nf(v) + ' ' + sym, v => s.budget = v),
    slider('ad-d', 'Durée', null, 7, 90, 1, s.days, v => v + ' j', v => s.days = v),
    slider('ad-c', 'Prix d\'un clic', 'Vous ne payez que lorsqu\'une personne clique sur l\'annonce.', 0.05, 3, 0.05, s.cpc, v => nf(v, 2) + ' ' + sym, v => s.cpc = v),
    slider('ad-n', 'Une réservation tous les', 'Sur les personnes qui cliquent, combien finissent par réserver et payer.', 10, 500, 5, Math.round(100 / s.conv), v => v + ' clics', v => s.conv = 100 / v),
    slider('ad-k', 'Valeur d\'une réservation', own && own.n >= 3 ? 'Départ : votre moyenne réelle sur ce service.' : 'Exemple de départ : il n\'y a pas encore assez de réservations réelles.', 100, 8000, 50, s.basket, v => mad(v), v => s.basket = v),
    slider('ad-m', 'Ce qui vous reste sur une réservation', 'Après avoir payé le chauffeur, le propriétaire ou le prestataire.', 5, 80, 1, s.margin, v => v + ' %', v => s.margin = v));
  const right = el('div', { cls: 'ad-out', id: 'ad-out' });
  const wrap = el('div', { cls: 'ad-study' }, left, right);
  setTimeout(paintStudy, 0);
  return wrap;
}
function paintStudy() {
  const o = document.getElementById('ad-out'); if (!o) return;
  const D = S.data, s = S.study, r = calc(s), lo = calc(s, { conv: .5, cpc: 1.25 }), hi = calc(s, { conv: 1.5, cpc: .85 }), cu = s.cur || D.platforms[S.p].cur, c = D.camps.find(x => x.id === s.camp);
  const good = r.net >= 0, mx = Math.max(r.cost, r.keep, 1);
  const mini = document.getElementById('ad-mini'); if (mini) { mini.className = 'ad-mini ' + (good ? 'good' : 'bad'); mini.replaceChildren(el('span', {}, el('span', {}, good ? 'Vous gagneriez en' : 'Vous perdriez en'), ' ', el('b', { translate: 'no' }, String(s.days)), ' ', el('span', {}, 'jours')), el('b', { translate: 'no' }, mad(Math.abs(r.net)))); }
  const step = (l, v, sub) => el('li', {}, el('span', {}, l), el('b', { translate: 'no' }, v), sub ? el('small', { translate: 'no' }, sub) : null);
  const bar = (l, v, cls) => el('div', { cls: 'ad-cmp-r' }, el('span', {}, l), el('div', { cls: 'ad-cmp-t' }, el('i', { cls, style: 'width:' + Math.max(1, 100 * v / mx) + '%' })), el('b', { translate: 'no' }, mad(v)));
  const sc = (l, x, cls) => el('div', { cls: 'ad-sc ' + cls }, el('span', {}, l), el('b', { translate: 'no' }, (x.net >= 0 ? '+' : '−') + mad(Math.abs(x.net))), el('small', {}, el('span', { translate: 'no' }, nf(x.book, x.book < 10 ? 1 : 0) + ' '), 'réservations'));
  o.replaceChildren(
    el('section', { cls: 'ad-hero ' + (good ? 'good' : 'bad') },
      el('span', {}, el('span', {}, good ? 'Vous gagneriez en' : 'Vous perdriez en'), ' ', el('b', { translate: 'no' }, String(s.days)), ' ', el('span', {}, 'jours')),
      el('strong', { translate: 'no' }, mad(Math.abs(r.net))),
      el('p', {}, 'Pour 100 MAD de publicité, il reviendrait ', el('b', { translate: 'no' }, mad(r.per100)), ' après vos frais.')),
    el('section', { cls: 'ad-card' }, el('h2', {}, 'Le chemin de l\'argent'),
      el('ol', { cls: 'ad-flow' },
        step('Vous payez', mad(r.cost), cu === 'MAD' ? '' : cur(r.spend, cu)),
        step('Personnes qui cliquent', nf(r.clicks)),
        step('Réservations payées', nf(r.book, r.book < 10 ? 1 : 0)),
        step('Vos clients paient', mad(r.rev)),
        step('Il vous reste', mad(r.keep))),
      el('div', { cls: 'ad-cmp' }, bar('Publicité', r.cost, 'c1'), bar('Ce qui vous reste', r.keep, 'c2'))),
    el('section', { cls: 'ad-card' }, el('h2', {}, 'Si cela se passe moins bien, ou mieux'),
      el('div', { cls: 'ad-scs' }, sc('Prudent', lo, lo.net >= 0 ? 'good' : 'bad'), sc('Probable', r, good ? 'good' : 'bad'), sc('Optimiste', hi, hi.net >= 0 ? 'good' : 'bad')),
      el('p', { cls: 'ad-note' }, 'Prudent : moitié moins de réservations et un clic un quart plus cher. Optimiste : moitié plus de réservations et un clic moins cher.')),
    el('section', { cls: 'ad-card ad-lim' }, el('h2', {}, 'Vos limites pour ne pas perdre'),
      el('p', {}, 'Prix maximum d\'un clic : ', el('b', { translate: 'no' }, cur(r.maxCpc, cu))),
      el('p', {}, 'Il faut au moins une réservation tous les ', el('b', { translate: 'no' }, nf(Math.floor(r.needEvery))), ' clics.'),
      D.own.conv > 0 ? el('p', { cls: 'ad-note' }, 'Aujourd\'hui, sur votre site, une visite sur ', el('b', { translate: 'no' }, nf(Math.round(100 / Math.max(D.own.conv, .01)))), ' se termine par un paiement (90 derniers jours, toutes origines).')
        : el('p', { cls: 'ad-note' }, 'Personne ne connaît encore le vrai taux de réservation : c\'est la première chose que la campagne mesurera.')),
    c ? el('div', { cls: 'ad-act' }, el('button', { type: 'button', cls: 'sv-btn', onclick: () => post('/ads/plan', { id: c.id, plan: s }, 'Étude enregistrée comme plan de la campagne.') }, 'Enregistrer comme plan de la campagne'),
          el('small', {}, 'Le réel sera ensuite comparé à ce plan.'))
      : el('p', { cls: 'ad-note' }, 'Créez une campagne pour garder cette étude et la comparer ensuite au réel.'));
}

/* ----- Réel ----- */
function verdict(r, minClicks) {
  if (!r.clicks && !r.spend_mad) return ['none', 'Pas encore de chiffres'];
  if (r.clicks < minClicks) return ['wait', 'Trop tôt pour juger'];
  const net = r.margin_mad - r.spend_mad;
  return net >= 0 ? ['good', 'Rentable'] : r.margin_mad >= .6 * r.spend_mad ? ['warn', 'À surveiller'] : ['bad', 'Perd de l\'argent'];
}
function viewReal() {
  const D = S.data, c = D.camps.find(x => x.id === S.camp) || null, r = c ? c.real : D.total, minC = D.conf.min_clicks;
  if (!D.camps.length) return el('div', { cls: 'ad-empty' }, el('b', {}, 'Aucune campagne pour le moment'), el('span', {}, 'Créez la campagne et son lien : dès que l\'annonce tourne, les visites et les réservations se comptent ici toutes seules.'),
    el('button', { type: 'button', cls: 'sv-btn', onclick: () => { S.view = 'camps'; S.edit = {}; draw(); } }, 'Créer une campagne'));
  const bar = el('div', { cls: 'ad-bar' },
    el('div', { cls: 'ad-chips', role: 'group', 'aria-label': 'Période' }, [7, 30, 90, 365].map(n => el('button', { type: 'button', cls: S.days === n ? 'on' : '', onclick: () => { S.days = n; load(); } }, n === 365 ? '12 mois' : n + ' jours'))),
    el('label', { cls: 'ad-f in' }, el('span', {}, 'Campagne'), el('select', { id: 'ad-rc', onchange: e => { S.camp = +e.target.value; draw(); } }, el('option', { value: 0, selected: !c }, 'Toutes'), D.camps.map(x => el('option', { value: x.id, selected: c && c.id === x.id, translate: 'no' }, x.name)))));
  const net = r.margin_mad - r.spend_mad, [vk, vl] = verdict(r, minC);
  const ban = vk === 'none' ? el('section', { cls: 'ad-hero none' }, el('span', {}, 'Aucun chiffre sur cette période'), el('p', {}, 'Saisissez la dépense du jour ou importez le fichier de la plateforme, plus bas.'))
    : el('section', { cls: 'ad-hero ' + (vk === 'wait' ? 'none' : net >= 0 ? 'good' : 'bad') },
      el('span', {}, vk === 'wait' ? 'Résultat provisoire' : net >= 0 ? 'La publicité vous a fait gagner' : 'La publicité vous a coûté'),
      el('strong', { translate: 'no' }, (vk === 'wait' && net >= 0 ? '+' : '') + mad(vk === 'wait' ? net : Math.abs(net))),
      vk === 'wait' ? el('p', {}, 'Trop tôt pour juger : ', el('b', { translate: 'no' }, nf(r.clicks) + ' / ' + nf(minC)), ' clics. En dessous, une seule réservation change tout.')
        : el('p', {}, 'Pour 100 MAD de publicité, il est revenu ', el('b', { translate: 'no' }, mad(r.spend_mad > 0 ? 100 * r.margin_mad / r.spend_mad : 0)), ' après vos frais.'));
  const k = (l, v, sub) => el('div', { cls: 'ad-k' }, el('small', {}, l), el('strong', { translate: 'no' }, v), sub ? el('span', {}, sub) : null);
  const kpis = el('div', { cls: 'ad-kpis' },
    k('Dépensé', mad(r.spend_mad), c && c.cur !== 'MAD' ? el('span', { translate: 'no' }, cur(r.spend, c.cur)) : null),
    k('Clics', nf(r.clicks), r.clicks ? [el('span', { translate: 'no' }, mad(r.spend_mad / r.clicks) + ' '), 'par clic'] : null),
    k('Réservations payées', nf(r.bookings), r.bookings ? [el('span', { translate: 'no' }, mad(r.spend_mad / r.bookings) + ' '), 'de publicité par réservation'] : null),
    k('Vos clients ont payé', mad(r.value_mad), r.paid_mad < r.value_mad ? [el('span', { translate: 'no' }, mad(r.paid_mad) + ' '), 'déjà encaissés'] : null),
    k('Il vous reste', mad(r.margin_mad), 'après vos frais, avant la publicité'));
  /* parcours : la plateforme d'un côté, nos propres mesures de l'autre */
  const steps = [['Affichages de l\'annonce', r.imp, 'p'], ['Clics sur l\'annonce', r.clicks, 'p'], ['Visites arrivées sur le site', r.visits, 'o'], ['Réservation commencée', r.started, 'o'], ['Paiement ouvert', r.topay, 'o'], ['Réservations payées', r.bookings, 'o']];
  const top = Math.max(r.clicks, r.visits, 1);
  const fun = el('section', { cls: 'ad-card' }, el('h2', {}, 'Le parcours des personnes'),
    el('div', { cls: 'ad-fun' }, steps.map(([l, v, w], i) => el('div', { cls: 'ad-fun-r' }, el('span', {}, l, el('small', {}, w === 'p' ? 'chiffre de la plateforme' : 'compté par votre site')),
      el('div', { cls: 'ad-fun-t' }, i === 0 ? null : el('i', { cls: w, style: 'width:' + Math.max(v ? 1.5 : 0, Math.min(100, 100 * v / top)) + '%' })),
      el('b', { translate: 'no' }, nf(v)), el('em', { translate: 'no' }, i === 0 ? '' : i === 1 ? pct(v, steps[0][1]) : pct(v, steps[i - 1][1]))))),
    el('p', { cls: 'ad-note' }, 'Le pourcentage compare chaque étape à la précédente. ', r.contacts ? [el('b', { translate: 'no' }, nf(r.contacts)), ' visiteurs venus des annonces ont aussi ouvert WhatsApp, le téléphone ou l\'e-mail. '] : null,
      r.conv_p || r.bookings ? ['La plateforme annonce ', el('b', { translate: 'no' }, nf(r.conv_p)), ' conversions ; votre site a vérifié ', el('b', { translate: 'no' }, nf(r.bookings)), ' paiements. '] : null,
      r.lost ? [el('b', { translate: 'no' }, nf(r.lost)), ' réservations annulées ou remboursées ne sont pas comptées.'] : null));
  return el('div', { cls: 'ad-real' }, bar, ban, kpis, vk === 'none' && !r.visits ? null : fun, chart(c), planVs(c), campTable(), entry(c), lastList());
}
function chart(c) {
  const D = S.data; let rows = D.series;
  if (c) { const by = {}; c.days.forEach(d => by[d.d] = { d: d.d, spend_mad: d.spend * c.rate, value_mad: 0, bookings: 0, clicks: d.clicks }); const ds = Object.values(by); if (ds.length) { rows = D.series.filter(x => by[x.d] || x.value_mad).map(x => Object.assign({}, x, { spend_mad: by[x.d] ? by[x.d].spend_mad : 0 })); } }
  if (c) return null;   // par campagne : le tableau des jours, plus bas, suffit
  rows = rows.filter(x => x.spend_mad || x.value_mad);
  if (rows.length < 2) return null;
  if (rows.length > 45) { const w = {}; rows.forEach(x => { const d = new Date(x.d + 'T12:00:00Z'); d.setUTCDate(d.getUTCDate() - ((d.getUTCDay() + 6) % 7)); const k = iso(d); w[k] = w[k] || { d: k, spend_mad: 0, value_mad: 0, bookings: 0, clicks: 0, wk: 1 }; ['spend_mad', 'value_mad', 'bookings', 'clicks'].forEach(f => w[k][f] += x[f]); }); rows = Object.values(w); }
  const W = 720, H = 220, L = 46, B = 26, T = 8, mx = Math.max(...rows.map(x => Math.max(x.spend_mad, x.value_mad)), 1);
  const nice = (() => { const p = Math.pow(10, Math.floor(Math.log10(mx))); return [1, 2, 2.5, 5, 10].map(m => m * p).find(v => v >= mx); })();
  const bw = (W - L - 8) / rows.length, y = v => T + (H - T - B) * (1 - v / nice), tip = el('div', { cls: 'ad-tip', hidden: true });
  const svg = el('svg', { viewBox: `0 0 ${W} ${H}`, role: 'img', 'aria-label': 'Publicité payée et réservations obtenues, par jour' });
  [0, .5, 1].forEach(f => svg.append(el('line', { x1: L, x2: W - 4, y1: y(nice * f), y2: y(nice * f), cls: 'g' }), el('text', { x: L - 6, y: y(nice * f) + 4, 'text-anchor': 'end', cls: 'ax' }, nf(nice * f))));
  rows.forEach((x, i) => {
    const x0 = L + i * bw, w = Math.max(2, Math.min(14, (bw - 6) / 2)), mid = x0 + bw / 2;
    const rect = (v, dx, cls) => v > 0 ? el('path', { cls, d: `M${mid + dx},${y(0)}V${y(v) + Math.min(3, (y(0) - y(v)) / 2)}q0,-3 3,-3h${w - 6}q3,0 3,3V${y(0)}z` }) : null;
    const g = el('g', { cls: 'col', tabindex: 0, 'aria-label': dayLbl(x.d) + ' : ' + mad(x.spend_mad) + ' / ' + mad(x.value_mad) }, el('rect', { x: x0, y: T, width: bw, height: H - T - B, cls: 'hit' }), rect(x.spend_mad, -w - 1, 's1'), rect(x.value_mad, 1, 's2'));
    const show = () => { tip.hidden = false; tip.replaceChildren(el('b', { translate: 'no' }, (x.wk ? '≥ ' : '') + dayLbl(x.d)), el('span', {}, 'Publicité payée : ', el('b', { translate: 'no' }, mad(x.spend_mad))), el('span', {}, 'Réservations obtenues : ', el('b', { translate: 'no' }, mad(x.value_mad) + (x.bookings ? ' (' + x.bookings + ')' : ''))), el('span', {}, 'Clics : ', el('b', { translate: 'no' }, nf(x.clicks)))); tip.style.left = Math.min(92, Math.max(8, 100 * mid / W)) + '%'; };
    g.addEventListener('pointerenter', show); g.addEventListener('focus', show); g.addEventListener('pointerleave', () => tip.hidden = true); g.addEventListener('blur', () => tip.hidden = true);
    svg.append(g);
    if (rows.length <= 12 || i % Math.ceil(rows.length / 8) === 0) svg.append(el('text', { x: mid, y: H - 8, 'text-anchor': 'middle', cls: 'ax' }, dayLbl(x.d)));
  });
  return el('section', { cls: 'ad-card' }, el('h2', {}, 'Jour après jour'),
    el('div', { cls: 'ad-leg' }, el('span', {}, el('i', { cls: 's1' }), 'Publicité payée'), el('span', {}, el('i', { cls: 's2' }), 'Réservations obtenues'), el('small', {}, 'en dirhams')),
    el('div', { cls: 'ad-chart' }, svg, tip));
}
function planVs(c) {
  if (!c || !c.plan) return null;
  const p = c.plan, r = c.real, rows = [
    ['Prix d\'un clic', cur(p.cpc, c.cur), r.clicks ? cur(r.spend / r.clicks, c.cur) : '—', r.clicks ? r.spend / r.clicks <= p.cpc : null],
    ['Une réservation tous les', nf(Math.round(100 / p.conv)) + ' clics', r.bookings ? nf(Math.round(r.clicks / r.bookings)) + ' clics' : '—', r.bookings ? r.clicks / r.bookings <= 100 / p.conv : null],
    ['Valeur d\'une réservation', mad(p.basket), r.bookings ? mad(r.value_mad / r.bookings) : '—', r.bookings ? r.value_mad / r.bookings >= p.basket : null]];
  return el('section', { cls: 'ad-card' }, el('h2', {}, 'Ce qui était prévu, ce qui arrive'),
    el('table', { cls: 'ad-t' }, el('thead', {}, el('tr', {}, el('th', {}, ''), el('th', { cls: 'n' }, 'Prévu'), el('th', { cls: 'n' }, 'Réel'), el('th', {}, ''))),
      el('tbody', {}, rows.map(([l, a, b, ok]) => el('tr', {}, el('th', { scope: 'row' }, l), el('td', { cls: 'n', translate: 'no' }, a), el('td', { cls: 'n', translate: 'no' }, b),
        el('td', {}, ok == null ? null : el('span', { cls: 'ad-chip ' + (ok ? 'good' : 'bad') }, ok ? 'Mieux que prévu' : 'Moins bien que prévu')))))));
}
function campTable() {
  const D = S.data, minC = D.conf.min_clicks;
  return el('section', { cls: 'ad-card' }, el('h2', {}, 'Campagne par campagne'),
    el('div', { cls: 'ad-tw' }, el('table', { cls: 'ad-t' },
      el('thead', {}, el('tr', {}, ['Campagne', 'Dépensé', 'Clics', 'Visites', 'Réservations', 'Clients ont payé', 'Résultat', ''].map((t, i) => el('th', { cls: i && i < 7 ? 'n' : '' }, t)))),
      el('tbody', {}, D.camps.map(c => { const r = c.real, [vk, vl] = verdict(r, minC), net = r.margin_mad - r.spend_mad;
        return el('tr', {}, el('th', { scope: 'row' }, el('button', { type: 'button', cls: 'ad-lk', translate: 'no', onclick: () => { S.camp = c.id; draw(); scrollTo({ top: 0, behavior: 'smooth' }); } }, c.name)),
          el('td', { cls: 'n', translate: 'no' }, mad(r.spend_mad)), el('td', { cls: 'n', translate: 'no' }, nf(r.clicks)), el('td', { cls: 'n', translate: 'no' }, nf(r.visits)), el('td', { cls: 'n', translate: 'no' }, nf(r.bookings)),
          el('td', { cls: 'n', translate: 'no' }, mad(r.value_mad)), el('td', { cls: 'n', translate: 'no' }, vk === 'none' ? '—' : (net >= 0 ? '+' : '−') + mad(Math.abs(net))), el('td', {}, el('span', { cls: 'ad-chip ' + vk }, vl))); })))),
    el('p', { cls: 'ad-note' }, 'Résultat = ce qui vous reste sur les réservations, moins la publicité. Seules comptent les réservations réelles et payées.'));
}
function entry(c) {
  const D = S.data, tgt = c || D.camps[0], f = {};
  const inp = (k, l, t, v, more) => el('label', { cls: 'ad-f' }, el('span', {}, l), f[k] = el('input', Object.assign({ type: t, value: v == null ? '' : v, id: 'ad-e-' + k }, more || {})));
  const sel = f.id = el('select', { id: 'ad-e-id' }, D.camps.map(x => el('option', { value: x.id, selected: x.id === tgt.id, translate: 'no' }, x.name)));
  const manual = el('form', { cls: 'ad-form', onsubmit: e => { e.preventDefault(); post('/ads/day', { id: +sel.value, d: f.d.value, spend: +String(f.spend.value).replace(',', '.') || 0, clicks: +f.clicks.value || 0, imp: +f.imp.value || 0, conv: +f.conv.value || 0 }, 'Journée enregistrée.'); } },
    el('label', { cls: 'ad-f' }, el('span', {}, 'Campagne'), sel), inp('d', 'Jour', 'date', D.today, { max: D.today, required: true }),
    inp('spend', 'Dépense', 'text', '', { inputmode: 'decimal', placeholder: '0', required: true }), inp('clicks', 'Clics', 'number', '', { min: 0, placeholder: '0' }),
    inp('imp', 'Affichages', 'number', '', { min: 0, placeholder: '0' }), inp('conv', 'Conversions annoncées', 'number', '', { min: 0, placeholder: '0' }),
    el('button', { cls: 'sv-btn' }, 'Enregistrer la journée'));
  /* import du fichier de la plateforme : aperçu d'abord, enregistrement ensuite */
  const ta = el('textarea', { id: 'ad-csv', rows: 4, placeholder: 'Collez ici le contenu du fichier, ou choisissez-le ci-dessous.', 'aria-label': 'Contenu du fichier' });
  if (S.imp && S.imp.csv) ta.value = S.imp.csv;
  const file = el('input', { type: 'file', accept: '.csv,text/csv,text/plain', 'aria-label': 'Fichier de la plateforme', onchange: e => { const fl = e.target.files[0]; if (!fl) return; if (fl.size > 1500000) return flash('Fichier trop lourd.', true); fl.text().then(t => { ta.value = t; }); } });
  const preview = async commit => {
    if (!ta.value.trim()) return flash('Collez ou choisissez d\'abord le fichier.', true);
    try { const r = await call('/ads/import', { p: S.p, csv: ta.value, id: +sel.value, commit }); if (commit) { S.imp = null; S.msg = { text: 'Fichier importé.' }; await load(); } else { S.imp = { csv: ta.value, res: r }; draw(); } }
    catch (e) { const m = { empty: 'Le fichier est vide.', nodate: 'Aucune colonne de date trouvée. Exportez les valeurs par jour.', nocols: 'Aucune colonne de dépense ou de clics trouvée.', norows: 'Aucune ligne avec une date lisible.' }[e.message]; flash(m || e.message, true); }
  };
  const res = S.imp && S.imp.res;
  const imp = el('div', { cls: 'ad-imp' }, ta, el('div', { cls: 'ad-row' }, file, el('button', { type: 'button', cls: 'sv-btn ghost', onclick: () => preview(false) }, 'Vérifier le fichier')),
    res ? el('div', { cls: 'ad-prev' },
      res.camps.length ? el('table', { cls: 'ad-t' }, el('thead', {}, el('tr', {}, ['Campagne', 'Jours', 'Dépense', 'Clics'].map((t, i) => el('th', { cls: i ? 'n' : '' }, t)))),
        el('tbody', {}, res.camps.map(x => el('tr', {}, el('th', { scope: 'row', translate: 'no' }, x.name), el('td', { cls: 'n', translate: 'no' }, x.days + ' · ' + dayLbl(x.from) + ' → ' + dayLbl(x.to)), el('td', { cls: 'n', translate: 'no' }, cur(x.spend, x.cur)), el('td', { cls: 'n', translate: 'no' }, nf(x.clicks)))))) : null,
      res.unknown.length ? el('p', { cls: 'ad-warn' }, 'Campagnes du fichier que le site ne connaît pas : ', el('b', { translate: 'no' }, res.unknown.map(x => x.name).join(', ')), '. Donnez-leur le même nom, ou leur identifiant, dans « Campagnes et liens ».') : null,
      res.rows ? el('div', { cls: 'ad-row' }, el('button', { type: 'button', cls: 'sv-btn', onclick: () => preview(true) }, 'Enregistrer ces chiffres'), el('small', {}, 'Un jour déjà saisi est remplacé par celui du fichier.')) : null) : null);
  const days = c && c.days.length ? el('div', { cls: 'ad-tw' }, el('table', { cls: 'ad-t' }, el('thead', {}, el('tr', {}, ['Jour', 'Dépense', 'Clics', 'Affichages', 'Origine', ''].map((t, i) => el('th', { cls: i && i < 4 ? 'n' : '' }, t)))),
    el('tbody', {}, c.days.slice(0, 60).map(d => el('tr', {}, el('th', { scope: 'row', translate: 'no' }, dayLbl(d.d)), el('td', { cls: 'n', translate: 'no' }, cur(d.spend, c.cur)), el('td', { cls: 'n', translate: 'no' }, nf(d.clicks)), el('td', { cls: 'n', translate: 'no' }, nf(d.imp)),
      el('td', {}, d.src === 'csv' ? 'Fichier' : 'Saisie'), el('td', {}, el('button', { type: 'button', cls: 'ad-lk', onclick: async () => { if (await svAsk(dayLbl(d.d) + ' ?', 'Effacer')) post('/ads/day', { id: c.id, d: d.d, delete: true }, 'Journée effacée.'); } }, 'Effacer'))))))) : null;
  return el('section', { cls: 'ad-card' }, el('h2', {}, 'Entrer les chiffres de la plateforme'),
    el('p', { cls: 'ad-note' }, 'La dépense, les clics et les affichages viennent de la plateforme. Les visites et les réservations, elles, se comptent toutes seules.'),
    el('h3', {}, 'À la main, un jour'), manual, el('h3', {}, 'Avec le fichier de la plateforme'),
    el('p', { cls: 'ad-note' }, 'Dans le gestionnaire d\'annonces : menu à trois points, puis « Export daily values ».'), imp, days ? el('h3', {}, 'Jours enregistrés') : null, days);
}
function lastList() {
  const D = S.data, cs = D.camps.find(x => x.id === S.camp), list = cs ? D.last.filter(b => b.camp === cs.name) : D.last; if (!list.length) return null;
  const st = { paid: ['good', 'Payée'], refunded: ['bad', 'Remboursée'], cancelled: ['bad', 'Annulée'] };
  return el('section', { cls: 'ad-card' }, el('h2', {}, 'Dernières réservations venues des annonces'),
    el('ul', { cls: 'ad-last' }, list.map(b => el('li', {}, el('a', { href: '/reservations/' + b.ref, translate: 'no' }, b.ref), el('span', { cls: 'l', translate: 'no' }, b.label, el('small', {}, dayLbl(b.d) + ' · ' + b.camp)), el('b', { translate: 'no' }, mad(b.total)), el('span', { cls: 'ad-chip ' + st[b.status][0] }, st[b.status][1])))));
}

/* ----- Campagnes et liens ----- */
function copyBtn(text) {
  const b = el('button', { type: 'button', cls: 'ad-cp', onclick: async () => { try { await navigator.clipboard.writeText(text); } catch (e) { const t = el('textarea', { value: text }); document.body.append(t); t.select(); document.execCommand('copy'); t.remove(); } b.textContent = 'Copié'; setTimeout(() => b.textContent = 'Copier', 1600); } }, 'Copier');
  return b;
}
const ST = { draft: ['none', 'En préparation'], live: ['good', 'En ligne'], paused: ['warn', 'En pause'], ended: ['none', 'Terminée'] };
function viewCamps() {
  const D = S.data, P = D.platforms[S.p];
  const cards = D.camps.map(c => el('article', { cls: 'ad-camp' + (S.fresh === c.id ? ' fresh' : ''), id: 'ad-camp-' + c.id },
    S.fresh === c.id && S.msg ? el('p', { cls: 'ad-flash', role: 'status' }, S.msg.text) : null,
    el('header', {}, el('div', {}, el('h3', { translate: 'no' }, c.name), el('small', {}, el('span', {}, D.services[c.service].n), c.budget ? el('span', { translate: 'no' }, ' · ' + cur(c.budget, c.cur) + ' / j') : null, c.starts ? el('span', { translate: 'no' }, ' · ' + dayLbl(c.starts) + (c.ends ? ' → ' + dayLbl(c.ends) : '')) : null)),
      el('span', { cls: 'ad-chip ' + ST[c.status][0] }, ST[c.status][1])),
    el('div', { cls: 'ad-link' }, el('span', {}, 'Adresse à mettre dans l\'annonce'), el('code', { translate: 'no' }, c.url), copyBtn(c.url)),
    el('details', {}, el('summary', {}, 'Si la plateforme ajoute elle-même les paramètres'), el('div', { cls: 'ad-link' }, el('span', {}, 'À coller dans « Landing page query parameters »'), el('code', { translate: 'no' }, c.params), copyBtn(c.params))),
    el('div', { cls: 'ad-act' }, el('button', { type: 'button', cls: 'sv-btn ghost', onclick: () => { S.edit = Object.assign({}, c); draw(); document.getElementById('ad-form').scrollIntoView({ behavior: 'smooth' }); } }, 'Modifier'),
      el('button', { type: 'button', cls: 'sv-btn ghost', onclick: () => { S.study = studyFor(c); S.view = 'study'; draw(); } }, 'Faire l\'étude'),
      el('button', { type: 'button', cls: 'sv-btn ghost', onclick: () => { S.camp = c.id; S.view = 'real'; draw(); } }, 'Voir le réel'),
      el('button', { type: 'button', cls: 'ad-lk bad', onclick: async () => { if (await svAsk(c.name + ' ?', 'Supprimer')) post('/ads/camp/delete', { id: c.id }, 'Campagne supprimée.'); } }, 'Supprimer'))));
  const e = S.edit, f = {};
  const fld = (k, l, node) => el('label', { cls: 'ad-f' }, el('span', {}, l), f[k] = node);
  const form = e ? el('form', { cls: 'ad-card ad-form wide', id: 'ad-form', onsubmit: ev => { ev.preventDefault();
      post('/ads/camp', { id: e.id || 0, platform: S.p, name: f.name.value, service: f.service.value, landing: f.landing.value, cur: f.cur.value, budget: +String(f.budget.value).replace(',', '.') || 0, starts: f.starts.value, ends: f.ends.value, status: f.status.value, ext_id: f.ext.value }, e.id ? 'Campagne enregistrée.' : 'Campagne créée : son lien est prêt.').then(r => { if (r) { S.edit = null; draw(); } }); } },
    el('h2', {}, e.id ? 'Modifier la campagne' : 'Nouvelle campagne'),
    fld('name', 'Nom (comme dans la plateforme)', el('input', { id: 'ad-c-name', value: e.name || '', required: true, maxlength: 120, placeholder: 'Transferts aéroport Marrakech' })),
    fld('service', 'Service annoncé', el('select', { id: 'ad-c-svc', onchange: ev => { if (!e.id) f.landing.value = D.services[ev.target.value].land; } }, Object.keys(D.services).map(k => el('option', { value: k, selected: (e.service || 'transfer') === k }, D.services[k].n)))),
    fld('landing', 'Page d\'arrivée sur le site', el('input', { id: 'ad-c-land', value: e.landing || D.services[e.service || 'transfer'].land, maxlength: 160, translate: 'no' })),
    fld('budget', 'Budget par jour', el('input', { id: 'ad-c-bud', inputmode: 'decimal', value: e.budget || '', placeholder: '25' })),
    fld('cur', 'Monnaie de la plateforme', el('select', { id: 'ad-c-cur' }, ['USD', 'EUR', 'MAD'].map(k => el('option', { value: k, selected: (e.cur || P.cur) === k }, k)))),
    fld('starts', 'Début', el('input', { id: 'ad-c-s', type: 'date', value: e.starts || '' })), fld('ends', 'Fin', el('input', { id: 'ad-c-e', type: 'date', value: e.ends || '' })),
    fld('status', 'État', el('select', { id: 'ad-c-st' }, Object.keys(ST).map(k => el('option', { value: k, selected: (e.status || 'draft') === k }, ST[k][1])))),
    fld('ext', 'Identifiant dans la plateforme (facultatif)', el('input', { id: 'ad-c-x', value: e.ext_id || '', maxlength: 64, translate: 'no' })),
    el('div', { cls: 'ad-act' }, el('button', { cls: 'sv-btn' }, 'Enregistrer'), el('button', { type: 'button', cls: 'sv-btn ghost', onclick: () => { S.edit = null; draw(); } }, 'Annuler')),
    e.id ? el('p', { cls: 'ad-note' }, 'Le code du lien ne change jamais : une annonce déjà publiée continue d\'être comptée.') : null) : null;
  const cf = D.conf, g = {};
  const num = (k, l, v, step) => el('label', { cls: 'ad-f' }, el('span', {}, l), g[k] = el('input', { type: 'number', step: step || 1, min: 1, value: v, id: 'ad-g-' + k }));
  const conf = el('form', { cls: 'ad-card ad-form wide', onsubmit: ev => { ev.preventDefault(); const m = {}; Object.keys(cf.margin).forEach(k => m[k] = +g['m_' + k].value); post('/ads/conf', { usd: +g.usd.value, eur: +g.eur.value, min_clicks: +g.min.value, margin: m }, 'Réglages enregistrés.'); } },
    el('h2', {}, 'Réglages des calculs'), el('p', { cls: 'ad-note' }, 'Ces chiffres servent à tout convertir en dirhams et à savoir ce qu\'il vous reste vraiment sur une réservation.'),
    num('usd', '1 dollar en dirhams', cf.usd, .01), num('eur', '1 euro en dirhams', cf.eur, .01), num('min', 'Clics avant de juger une campagne', cf.min_clicks),
    Object.keys(cf.margin).map(k => num('m_' + k, ['Ce qui vous reste, en % : ', el('span', {}, D.services[k].n)], cf.margin[k])),
    el('div', { cls: 'ad-act' }, el('button', { cls: 'sv-btn' }, 'Enregistrer les réglages')));
  const how = el('section', { cls: 'ad-card ad-how' }, el('h2', {}, 'Comment une réservation est reliée à une annonce'),
    el('ol', {}, el('li', {}, 'Chaque campagne a sa propre adresse. Vous la mettez dans l\'annonce.'), el('li', {}, 'La personne clique et arrive sur le site : la visite est comptée, sans cookie et sans son nom.'),
      el('li', {}, 'Si elle réserve pendant cette visite, la réservation garde le nom de la campagne.'), el('li', {}, 'La dépense et les clics viennent de la plateforme : à la main ou avec son fichier.')),
    el('p', { cls: 'ad-note' }, 'Rien n\'est envoyé à la plateforme publicitaire. Une personne qui clique puis revient un autre jour n\'est pas reliée à l\'annonce : le résultat affiché est donc un minimum. Les appareils de l\'équipe ne sont pas comptés ; pour essayer un lien, utilisez une fenêtre de navigation privée.'));
  return el('div', { cls: 'ad-cv' },
    el('div', { cls: 'ad-row sp' }, el('p', { cls: 'ad-note' }, 'Une campagne ici = une campagne dans ', el('span', { translate: 'no' }, P.n), '. Son adresse permet de savoir d\'où vient chaque réservation.'),
      e ? null : el('button', { type: 'button', cls: 'sv-btn', onclick: () => { S.edit = {}; draw(); } }, 'Nouvelle campagne')),
    form, cards.length ? el('div', { cls: 'ad-camps' }, cards) : (e ? null : el('div', { cls: 'ad-empty' }, el('b', {}, 'Aucune campagne pour le moment'), el('span', {}, 'Créez-en une pour obtenir l\'adresse à mettre dans l\'annonce.'))),
    how, conf);
}
load();
})();
