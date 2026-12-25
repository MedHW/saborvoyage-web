/* Sabor Voyage Équipe : onglet « Gains » du chauffeur (sa banque personnelle).
   Il ne montre que ce que la direction a validé : le serveur ne renvoie que les lignes du chauffeur connecté (/app/api/bank). Rien ne se supprime. */
(() => {
'use strict';
const L = ['fr', 'en', 'es', 'ar'];
const D = {
  due_t: ['À recevoir', 'To receive', 'A cobrar', 'ستتلقى'], mon: ['Lundi %s', 'Monday %s', 'Lunes %s', 'الاثنين %s'], paid: ['Versé', 'Paid', 'Pagado', 'مدفوع'],
  nothing: ['Rien de validé pour le moment.', 'Nothing validated yet.', 'Nada validado todavía.', 'لا شيء معتمد حتى الآن.'], wait: ['En attente de la direction', 'Waiting for management', 'A la espera de dirección', 'بانتظار الإدارة'],
  exp: ['Dépenses', 'Expenses', 'Gastos', 'المصاريف'], exp_0: ['Aucune dépense cette semaine.', 'No expenses this week.', 'Ningún gasto esta semana.', 'لا مصاريف هذا الأسبوع.'], exp_1: ['Notée avec votre service. Elle ne change pas ce que vous recevez.', 'Kept with your service. It does not change what you receive.', 'Queda con tu servicio. No cambia lo que cobras.', 'محفوظة مع خدمتك ولا تغيّر ما تتلقاه.'], no_tk: ['Sans reçu', 'No receipt', 'Sin recibo', 'بدون وصل'],
  tips: ['Pourboires', 'Tips', 'Propinas', 'الإكراميات'], tips_0: ['Aucun pourboire noté cette semaine.', 'No tips noted this week.', 'Ninguna propina anotada esta semana.', 'لا إكراميات هذا الأسبوع.'], pocket: ['Déjà en poche', 'Already yours', 'Ya en tu bolsillo', 'في جيبك'], tip: ['Pourboire', 'Tip', 'Propina', 'الإكرامية'],
  fuel: ['Carburant', 'Fuel', 'Combustible', 'الوقود'], parking: ['Parking', 'Parking', 'Aparcamiento', 'موقف'], toll: ['Péage', 'Toll', 'Peaje', 'رسوم الطريق'], wash: ['Lavage', 'Wash', 'Lavado', 'غسيل'], other: ['Autre', 'Other', 'Otro', 'أخرى'], spent: ['dépense', 'expense', 'gasto', 'مصروف'], kms: ['Distance', 'Distance', 'Distancia', 'المسافة'],
  today: ['Aujourd’hui', 'Today', 'Hoy', 'اليوم'], close: ['Fermer', 'Close', 'Cerrar', 'إغلاق'], cancel: ['Annuler', 'Cancel', 'Cancelar', 'إلغاء'], why: ['Origine', 'Origin', 'Origen', 'المصدر'],
  collab: ['Commission', 'Commission', 'Comisión', 'عمولة'], collab_h: ['Une boutique vous a remis de l’argent.', 'A shop gave you money.', 'Un comercio te ha dado dinero.', 'أعطاك متجر مالًا.'], declare: ['Déclarer une commission', 'Declare a commission', 'Declarar una comisión', 'صرّح بعمولة'],
  svc: ['Service', 'Service', 'Servicio', 'الخدمة'], none: ['Aucun', 'None', 'Ninguno', 'بدون'], concept: ['Ce qui a été vendu', 'What was sold', 'Qué se ha vendido', 'ماذا بيع'], concept_p: ['Tapis, épices', 'Rug, spices', 'Alfombra, especias', 'سجاد، توابل'], amount: ['Montant reçu', 'Amount received', 'Importe recibido', 'المبلغ المستلم'],
  you: ['Pour vous', 'For you', 'Para ti', 'لك'], agency: ['Agence', 'Agency', 'Agencia', 'الوكالة'], send: ['Envoyer à la direction', 'Send to management', 'Enviar a dirección', 'إرسال إلى الإدارة'],
  e_concept: ['Indiquez ce qui a été vendu.', 'Say what was sold.', 'Indica qué se ha vendido.', 'اكتب ماذا بيع.'], e_amount: ['Indiquez le montant reçu.', 'Enter the amount received.', 'Indica el importe recibido.', 'اكتب المبلغ المستلم.'], e_net: ['Pas de réseau. Réessayez.', 'No network. Try again.', 'Sin red. Inténtalo otra vez.', 'لا توجد شبكة. أعد المحاولة.'],
  st_pending: ['À valider', 'To approve', 'Por validar', 'قيد الاعتماد'], st_no: ['Refusée', 'Declined', 'Rechazada', 'مرفوضة'],
  k_task: ['Service', 'Service', 'Servicio', 'خدمة'], k_ville: ['En ville', 'In town', 'Ciudad', 'داخل المدينة'], k_depart: ['Départ', 'Departure', 'Salida', 'مغادرة'], k_arrive: ['Arrivée', 'Arrival', 'Llegada', 'وصول'], k_chauf: ['Chauffeur privé', 'Private driver', 'Chófer privado', 'سائق خاص'], k_exc: ['Excursion', 'Excursion', 'Excursión', 'رحلة'], k_ci: ['Check-in', 'Check-in', 'Check-in', 'تسجيل وصول'], k_co: ['Check-out', 'Check-out', 'Check-out', 'تسجيل مغادرة'],
  k_collab: ['Commission', 'Commission', 'Comisión', 'عمولة'], k_amb: ['Votre code promo', 'Your promo code', 'Tu código promo', 'رمزك الترويجي'], k_adj: ['Ajustement', 'Adjustment', 'Ajuste', 'تعديل'], k_rev: ['Correction', 'Correction', 'Corrección', 'تصحيح'],
};
const IC = { ok: '<path d="m5 12.5 4.5 4.5L19 7.500"/>', bill: '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6"/>' }, I = n => `<svg class="ico" viewBox="0 0 24 24" aria-hidden="true">${IC[n]}</svg>`;
const st = { data: null, err: '', dr: { ev: '', concept: '', amount: '' }, busy: false, at: null, ver: '' };
let lang = 'fr', esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])), rerender = () => {}, pn = null, back = null, ro = null;
const t = (k, a) => { const r = (D[k] || [k])[L.indexOf(lang)] || (D[k] || [k])[0]; return a === undefined ? r : r.replace('%s', a); };
const loc = { ar: 'ar-MA-u-nu-latn', en: 'en-GB', es: 'es-ES', fr: 'fr-FR' };
const num = c => (c / 100).toLocaleString(loc[lang] || 'fr-FR', { minimumFractionDigits: c % 100 ? 2 : 0, maximumFractionDigits: 2 });
const mon = (c, cur) => num(c) + ' ' + (cur || 'MAD');
const fd = (d, o) => new Date(d + 'T12:00:00Z').toLocaleDateString(loc[lang] || 'fr-FR', { timeZone: 'UTC', ...o });
const day = d => fd(d, { day: 'numeric', month: 'short' }), now = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Africa/Casablanca' });
const dayH = d => { if (!d) return ''; if (d === now()) return t('today'); const s = fd(d, { weekday: 'long', day: 'numeric', month: 'short' }); return s[0].toUpperCase() + s.slice(1); };
const range = (a, b) => day(a) + ' – ' + day(b);
const kcol = l => l.kind === 'collab' ? '#0d0d0f' : l.kc && window.SVTask ? SVTask.kcol(l.kc) : '#8b9099';
/* « Type · A → B » ou « Tapis (50 % de 800 MAD) » : le titre d'un côté, d'où vient le montant de l'autre */
const parts = l => { let s = String(l.label), why = ''; if (l.kind === 'collab' || l.kind === 'amb') { const m = s.match(/^(.*) \(([^()]*)\)$/); if (m) { s = m[1]; why = m[2]; } } if (l.kind !== 'collab') s = s.replace(/^[^·]{2,40} · /, ''); return { title: s.split(' → ').pop(), full: s, why }; };
const kn = l => t('k_' + (l.kind === 'task' ? l.kc || 'task' : l.kind));

/* les appels passent par ceux de l'application (session, adresse du serveur dans l'application installée) */
let call = async () => { throw new Error('err'); };
const amt = (c, cur, x = '') => `<div class="gn-a ${num(c).length > 5 ? 'md' : ''} ${x}"><span>${esc(num(c))}</span><b>${esc(cur || 'MAD')}</b></div>`;
const grp = (rows, f) => { let d = null, h = ''; rows.forEach(r => { if (r.day !== d) { h += (d === null ? '' : '</ul>') + `<h3>${esc(dayH(r.day))}</h3><ul>`; d = r.day; } h += `<li>${f(r)}</li>`; }); return rows.length ? h + '</ul>' : ''; };
const row = (id, k, title, sub, val, lead) => `<button type="button" class="gn-r" data-gd="${id}" style="--k:${k}">${lead || '<i></i>'}<span>${esc(title)}<small>${esc(sub)}</small></span><b>${esc(val)}</b></button>`;
const hdr = (a, b, ok) => `<div class="gn-h"><h2>${esc(a)}</h2><span class="${ok ? 'ok' : ''}">${esc(b)}</span></div>`;

/* Les feuilles, de la plus ancienne à la dernière : semaines versées, à recevoir, dépenses, pourboires */
function sheets() {
  const d = st.data, out = [], line = l => row('l' + l.id, kcol(l), parts(l).title, kn(l), num(l.c));
  const mix = ls => { const m = new Map(); ls.forEach(l => { if (l.c > 0) { const k = kcol(l); m.set(k, (m.get(k) || 0) + l.c); } }); return m.size ? `<div class="gn-x" aria-hidden="true">${[...m].map(([k, v]) => `<i style="--k:${k};flex:${v}"></i>`).join('')}</div>` : ''; };
  const desc = ls => ls.slice().sort((a, b) => a.day < b.day ? 1 : a.day > b.day ? -1 : b.id - a.id);
  /* une ligne validée après un versement reste à recevoir, même si sa semaine a déjà été versée : on trie ligne par ligne */
  d.periods.map(p => ({ p, ls: p.lines.filter(l => l.ok) })).filter(x => x.ls.length).slice(0, 8).reverse().forEach(({ p, ls }) => { const c = ls.reduce((s, l) => s + l.c, 0); out.push({ k: range(p.from, p.to), v: mon(c), ok: 1, h: hdr(range(p.from, p.to), t('paid'), 1) + amt(c) + mix(ls) + `<div class="gn-l">${grp(desc(ls), line)}</div>` }); });
  const open = desc(d.periods.flatMap(p => p.lines).filter(l => !l.ok)), wait = d.collab.filter(c => c.status === 'pending' || (c.status === 'no' && Date.now() - Date.parse(c.at.replace(' ', 'T') + 'Z') < 12096e5));
  const w = wait.length ? `<h3>${esc(t('wait'))}</h3><ul>${wait.map(c => `<li><div class="gn-r" style="--k:var(--fld)"><i></i><span>${esc(c.concept)}<small>${esc(t('k_collab'))}</small></span><b class="st ${c.status}">${esc(t('st_' + c.status))}</b></div></li>`).join('')}</ul>` : '';
  out.now = out.length;
  out.push({ k: t('due_t'), v: mon(d.due_c), h: hdr(t('due_t'), t('mon', day(d.next))) + amt(d.due_c) + mix(open) + (open.length || w ? `<div class="gn-l">${w}${grp(open, line)}</div>` : `<p class="gn-n">${esc(t('nothing'))}</p>`) + `<div class="gn-f"><button type="button" class="gn-bt" data-gnew>${esc(t('declare'))}</button></div>` });
  const wk = d.week || [], mine = k => (d.slips || []).filter(s => s.kind === k && s.day >= wk[0] && s.day <= wk[1]).sort((a, b) => a.day < b.day ? 1 : a.day > b.day ? -1 : b.id - a.id), rg = wk.length ? range(wk[0], wk[1]) : '';
  const ex = mine('exp'), tot = ex.reduce((s, x) => s + x.c, 0);
  out.push({ k: t('exp'), v: mon(tot), h: hdr(t('exp'), rg) + amt(tot) + (ex.length ? `<div class="gn-l">${grp(ex, x => row('s' + x.id, '#8b9099', t(x.cat || 'other'), x.file ? x.title || t('svc') : t('no_tk'), num(x.c), x.file ? `<span class="tk">${I('bill')}</span>` : '<span class="tk q">?</span>'))}</div>` : `<p class="gn-n">${esc(t('exp_0'))}</p>`) });
  const tp = mine('tip'), by = {}; tp.forEach(x => { by[x.cur] = (by[x.cur] || 0) + x.c; }); const cs = Object.keys(by).sort((a, b) => (b === 'MAD') - (a === 'MAD')), c0 = cs[0] || 'MAD', more = cs.slice(1).map(c => '+ ' + mon(by[c], c)).join('  ');
  out.push({ k: t('tips'), v: mon(by[c0] || 0, c0), h: hdr(t('tips'), t('pocket'), 1) + amt(by[c0] || 0, c0) + (more ? `<p class="gn-m">${esc(more)}</p>` : '') + (tp.length ? `<div class="gn-l">${grp(tp, x => row('s' + x.id, x.kc && window.SVTask ? SVTask.kcol(x.kc) : '#8b9099', x.title || t('svc'), x.kc ? t('k_' + x.kc) : t('tip'), x.cur === 'MAD' ? num(x.c) : mon(x.c, x.cur)))}</div>` : `<p class="gn-n">${esc(t('tips_0'))}</p>`) });
  return out;
}
let S = [];
const html = () => { queueMicrotask(mount); return '<section class="gn" data-gn></section>'; };   // toujours le même texte : l'application ne le redessine pas, l'animation des feuilles survit
function mount() {
  const g = document.querySelector('[data-gn]'); if (!g) return;
  if (!st.data) { g._v = ''; g.innerHTML = `<div class="sh on" style="--h:calc(100% - 26px);--y:12px;--s:1;--o:1"><div class="in"><p class="gn-n">${esc(st.err || '…')}</p></div></div>`; return; }
  const v = lang + now() + st.ver; if (g._v === v) return; const same = !!g._v, at = same && g.querySelector('.on .gn-l') ? g.querySelector('.on .gn-l').scrollTop : 0;
  S = sheets(); if (st.at === null || st.at >= S.length) st.at = S.now; g._v = v;
  g.innerHTML = S.map((x, n) => `<section class="sh"><button type="button" class="pk" data-gs="${n}"><span>${x.ok ? I('ok') : ''}${esc(x.k)}</span><b>${esc(x.v)}</b></button><div class="in">${x.h}</div></section>`).join('');
  lay(g); const l = g.querySelector('.on .gn-l'); if (l && at) l.scrollTop = at;
  if (window.ResizeObserver) { if (ro) ro.disconnect(); ro = new ResizeObserver(() => lay(g)); ro.observe(g); }
}
function lay(g) {
  const H = g.clientHeight; if (!H || !S.length) return; const i = st.at, low = H < 560, bk = low ? 1 : 2, pk = low ? 44 : 60, st1 = low ? 36 : 40, top = 12 + Math.min(i, bk) * st1, last = i === S.length - 1; g.classList.toggle('low', low);
  [...g.children].forEach((e, n) => { const d = n - i, far = d < -bk || d > 1; e.className = 'sh' + (d ? '' : ' on') + (d === 1 ? ' nx' : ''); e.style.zIndex = 20 + d;
    for (const [k, v] of [['h', H - top - (last ? 14 : pk + 12) + 'px'], ['y', (d === 0 ? top : d === 1 ? H - pk : d > 1 ? H + 30 : Math.max(0, top + d * st1)) + 'px'], ['s', d >= 0 ? 1 : d === -1 ? .945 : .89], ['o', d < -bk ? 0 : 1]]) e.style.setProperty('--' + k, v);
    e.lastChild.inert = d !== 0; const b = e.firstChild; b.tabIndex = d === 0 || far ? -1 : 0; b.setAttribute('aria-hidden', d === 0 || far); });
}
const go = n => { const g = document.querySelector('[data-gn]'); if (!g || n < 0 || n >= S.length || !st.data) return; st.at = n; lay(g); };

/* ---------- Panneau : détail d'une ligne, ou déclaration ---------- */
function shut() { if (!pn) return; pn.remove(); pn = null; if (back && back.isConnected) back.focus({ preventScroll: true }); back = null; }
function show(h, k, label) {
  shut(); back = document.activeElement; pn = document.createElement('div'); pn.className = 'gn-p'; pn.style.setProperty('--k', k || '#8b9099');
  pn.innerHTML = `<div class="gn-d" data-gx></div><section class="gn-s" role="dialog" aria-modal="true" aria-label="${esc(label)}" tabindex="-1">${h}</section>`; document.body.appendChild(pn); pn.lastChild.focus({ preventScroll: true });
}
const kv = a => a.length ? `<ul class="kv">${a.map(r => `<li><span>${esc(r[0])}${r[2] ? `<small>${esc(r[2])}</small>` : ''}</span><b>${esc(r[1])}</b></li>`).join('')}</ul>` : '', bye = () => `<button type="button" class="gn-bt gh" data-gx>${esc(t('close'))}</button>`;
function detail(id) {
  const d = st.data, n = +id.slice(1);
  if (id[0] === 's') {
    const x = d.slips.find(s => s.id === n); if (!x) return; if (x.kind === 'tip') return show(`<h2>${esc(t('tip'))}</h2><p class="s">${esc([dayH(x.day), x.title].filter(Boolean).join(', '))}</p>${amt(x.c, x.cur)}<p class="s" style="margin:0 0 16px">${esc(t('pocket'))}</p>${bye()}`, '', t('tip'));
    return show(`<h2>${esc(t(x.cat || 'other'))}</h2><p class="s">${esc([dayH(x.day), x.title].filter(Boolean).join(', '))}</p><div class="rc">${x.file ? `<img data-fid="${x.file}" alt="${esc(t(x.cat || 'other'))}">` : esc(t('no_tk'))}</div>${amt(x.c)}<p class="s" style="margin:0 0 16px">${esc(x.note || t('exp_1'))}</p>${bye()}`, '', t(x.cat || 'other'));
  }
  const l = d.periods.flatMap(p => p.lines).find(x => x.id === n); if (!l) return; const p = parts(l), a = [], x = l.x || {};
  if (p.why) a.push([t('why'), p.why]);
  if (x.ev) d.slips.filter(s => s.ev === x.ev).forEach(s => a.push(s.kind === 'tip' ? [t('tip'), mon(s.c, s.cur), t('pocket')] : [t(s.cat || 'other'), mon(s.c), t('spent')])); if (x.km != null) a.push([t('kms'), x.km + ' km']);
  show(`<p class="kd"><i></i>${esc(kn(l))}</p><h2>${esc(p.title)}</h2><p class="s">${esc([dayH(l.day), x.time].filter(Boolean).join(', '))}</p>${amt(l.c)}${kv(a)}${bye()}`, kcol(l), p.title);
}
const amtIn = () => { const s = String(st.dr.amount).replace(/\s/g, '').replace(',', '.'); return /^\d+(\.\d{1,2})?$/.test(s) ? Math.round(parseFloat(s) * 100) : 0; };
const split = () => { const c = amtIn(), me = Math.floor(c * st.data.collab_pct / 100); return [mon(me), mon(c - me)]; };
function form() {
  const d = st.data, s = split();
  show(`<h2>${esc(t('collab'))}</h2><p class="s">${esc(t('collab_h'))}</p><form data-gf novalidate><label>${esc(t('concept'))}<input name="concept" data-gi maxlength="80" autocomplete="off" placeholder="${esc(t('concept_p'))}" value="${esc(st.dr.concept)}"></label>
    <label>${esc(t('amount'))}<span class="bg"><input name="amount" data-gi inputmode="decimal" maxlength="9" autocomplete="off" placeholder="0" value="${esc(st.dr.amount)}"><b>MAD</b></span></label>
    <label>${esc(t('svc'))}<select name="ev" data-gi><option value="">${esc(t('none'))}</option>${d.recent.map(r => `<option value="${esc(r.id)}" ${st.dr.ev === r.id ? 'selected' : ''}>${esc(day(r.day))} · ${esc(r.text.slice(0, 70))}</option>`).join('')}</select></label>
    <div class="sp"><div style="flex:${Math.max(30, d.collab_pct)}">${esc(t('you'))}<b data-g1>${esc(s[0])}</b></div><div style="flex:${Math.max(30, 100 - d.collab_pct)}">${esc(t('agency'))}<b data-g2>${esc(s[1])}</b></div></div>
    <p class="er" role="alert"></p><button class="gn-bt">${esc(t('send'))}</button><button type="button" class="gn-bt gh" data-gx>${esc(t('cancel'))}</button></form>`, '', t('collab'));
}
const put = d => { st.data = d; st.ver = JSON.stringify(d); st.err = ''; };
async function load() { try { put(await call('bank')); } catch (e) { if (e.message === 'auth') return; st.err = e.message === 'err' || !e.http ? t('e_net') : e.message; } rerender(); mount(); }
document.addEventListener('input', e => { const k = e.target; if (!k.closest || !k.closest('[data-gf]') || k.dataset.gi === undefined) return; st.dr[k.name] = k.value; pn.querySelector('.er').textContent = ''; const s = split(); pn.querySelector('[data-g1]').textContent = s[0]; pn.querySelector('[data-g2]').textContent = s[1]; });
document.addEventListener('click', e => {
  if (!e.target.closest) return; if (e.target.closest('[data-gx]')) return shut(); const b = e.target.closest('.gn button'); if (!b || !st.data) return; const d = b.dataset;
  if (d.gs !== undefined) go(+d.gs); else if (d.gd) detail(d.gd); else if (d.gnew !== undefined) form();
});
document.addEventListener('keydown', e => { if (!pn) return; if (e.key === 'Escape') return shut(); if (e.key !== 'Tab') return; const f = [...pn.querySelectorAll('button,input,select')]; if (!f.length) return; const a = f[0], z = f[f.length - 1], c = document.activeElement; if (e.shiftKey && (c === a || c === pn.lastChild)) { e.preventDefault(); z.focus(); } else if (!e.shiftKey && c === z) { e.preventDefault(); a.focus(); } });
/* glisser une feuille vers le haut ou vers le bas change aussi de feuille */
let y0 = null; document.addEventListener('pointerdown', e => { y0 = e.target.closest && e.target.closest('.gn') && !e.target.closest('.gn-l') ? e.clientY : null; }); document.addEventListener('pointerup', e => { if (y0 === null) return; const v = e.clientY - y0; y0 = null; if (Math.abs(v) > 50) go(st.at + (v < 0 ? 1 : -1)); });
document.addEventListener('submit', async e => {
  const f = e.target.closest('[data-gf]'); if (!f) return; e.preventDefault(); if (st.busy) return; const er = f.querySelector('.er'), bt = f.querySelector('.gn-bt');
  if (st.dr.concept.trim().length < 2) { er.textContent = t('e_concept'); return; } if (amtIn() < 100) { er.textContent = t('e_amount'); return; }
  st.busy = true; bt.disabled = true;
  try { put(await call('bank/collab', { ev: st.dr.ev, concept: st.dr.concept.trim(), amount: String(amtIn() / 100) })); st.dr = { ev: '', concept: '', amount: '' }; st.at = null; shut(); rerender(); mount(); }
  catch (x) { if (f.isConnected) er.textContent = !x.http || x.message === 'err' ? t('e_net') : x.message; }
  st.busy = false; bt.disabled = false;
});
window.SVBank = { html, load, setup(o) { lang = o.lang; esc = o.esc || esc; if (o.api) call = o.api; rerender = o.rerender || rerender; }, reset() { st.data = null; st.ver = ''; st.at = null; st.err = ''; st.dr = { ev: '', concept: '', amount: '' }; S = []; shut(); } };
})();
