/* Sabor Voyage Équipe · rang Ménage. Pantalla propia: el servidor solo le envía sus tareas (clean_day_payload); aquí solo se dibuja.
   Etapas en orden (las impone el servidor): clients partis → arrivée → ménage → contrôles → problèmes → prêt. FR · EN · ES · AR (RTL). */
(function () {
'use strict';
const D = {
  hi: ['Bonjour', 'Hello', 'Hola', 'مرحبا'], today: ['Aujourd\'hui', 'Today', 'Hoy', 'اليوم'],
  n_day: ['Ménages', 'Cleans', 'Limpiezas', 'التنظيف'], n_acc: ['Compte', 'Account', 'Cuenta', 'الحساب'],
  cnt: ['%d ménage(s)', '%d clean(s)', '%d limpieza(s)', '%d تنظيف'], done_n: ['faits', 'done', 'hechas', 'منجزة'],
  none: ['Aucun ménage ce jour.', 'No cleaning this day.', 'Ninguna limpieza este día.', 'لا يوجد تنظيف في هذا اليوم.'],
  late: ['À finir', 'Unfinished', 'Pendientes', 'غير مكتملة'],
  s_todo: ['À venir', 'Upcoming', 'Próxima', 'قادمة'], s_doing: ['En cours', 'In progress', 'En curso', 'جارية'], s_done: ['Terminé', 'Done', 'Hecha', 'منتهية'],
  plan: ['Prévu', 'Planned', 'Previsto', 'المخطط'], real: ['Réel', 'Actual', 'Real', 'الفعلي'], next: ['Prochaine arrivée', 'Next arrival', 'Próxima llegada', 'الوصول القادم'],
  back: ['Retour', 'Back', 'Volver', 'رجوع'], access: ['Accès', 'Access', 'Acceso', 'الدخول'], note: ['Note', 'Note', 'Nota', 'ملاحظة'],
  g_out: ['Départ des clients', 'Guests left', 'Salida de los clientes', 'مغادرة الضيوف'], g_start: ['Arrivée sur place', 'Arrived', 'Llegada', 'الوصول إلى المكان'],
  g_clean: ['Ménage', 'Cleaning', 'Limpieza', 'التنظيف'], g_checks: ['Contrôles', 'Checks', 'Controles', 'الفحوصات'], g_issues: ['Problèmes', 'Problems', 'Problemas', 'المشاكل'], g_done: ['Prêt', 'Ready', 'Listo', 'جاهز'],
  b_out: ['Les clients sont partis', 'Guests have left', 'Los clientes se han ido', 'غادر الضيوف'], b_start: ['Je suis arrivé(e)', 'I\'ve arrived', 'He llegado', 'وصلت'],
  b_clean: ['Ménage terminé', 'Cleaning finished', 'Limpieza terminada', 'انتهى التنظيف'], b_checks: ['Envoyer les contrôles', 'Send checks', 'Enviar controles', 'إرسال الفحوصات'],
  b_issues: ['Terminer', 'Finish', 'Terminar', 'إنهاء'], b_noissue: ['Aucun problème · terminer', 'No problem · finish', 'Sin problemas · terminar', 'لا مشاكل · إنهاء'],
  chk_t: ['Tout est en ordre ?', 'Is everything fine?', '¿Todo en orden?', 'هل كل شيء بخير؟'], chk_h: ['Touchez : OK, puis manque.', 'Tap: OK, then missing.', 'Toque: OK y luego falta.', 'اضغط: سليم ثم ناقص.'],
  ok: ['OK', 'OK', 'OK', 'سليم'], miss: ['Manque', 'Missing', 'Falta', 'ناقص'],
  pb_t: ['Un problème ?', 'Any problem?', '¿Algún problema?', 'هل هناك مشكلة؟'], pb_h: ['Plusieurs choix possibles.', 'Several choices allowed.', 'Puede elegir varios.', 'يمكنك اختيار أكثر من مشكلة.'],
  other_ph: ['Décrivez en quelques mots', 'Describe in a few words', 'Descríbalo en pocas palabras', 'صف المشكلة بكلمات قليلة'],
  block: ['Bloque l\'appartement', 'Blocks the apartment', 'Bloquea el apartamento', 'يمنع استخدام الشقة'],
  checks_all: ['Répondez à chaque contrôle.', 'Answer every check.', 'Responda a cada control.', 'أجب عن كل فحص.'], need_note: ['Décrivez « Autre ».', 'Describe “Other”.', 'Describa «Otro».', 'صف «أخرى».'],
  e_order: ['Étape déjà faite ou pas encore possible.', 'Step already done or not possible yet.', 'Paso ya hecho o aún no posible.', 'هذه الخطوة منتهية أو غير ممكنة بعد.'],
  e_early: ['Pas avant le jour prévu.', 'Not before the planned day.', 'No antes del día previsto.', 'ليس قبل اليوم المحدد.'], e_net: ['Pas de réseau, réessayez.', 'No network, try again.', 'Sin red, reinténtelo.', 'لا يوجد اتصال، حاول مجددا.'],
  sent: ['Envoyé', 'Sent', 'Enviado', 'تم الإرسال'], lang_: ['Langue', 'Language', 'Idioma', 'اللغة'], th_: ['Affichage', 'Display', 'Pantalla', 'العرض'],
  th_light: ['Clair', 'Light', 'Claro', 'فاتح'], th_dark: ['Sombre', 'Dark', 'Oscuro', 'داكن'], th_auto: ['Auto', 'Auto', 'Auto', 'تلقائي'], logout: ['Se déconnecter', 'Log out', 'Cerrar sesión', 'تسجيل الخروج'],
  notif: ['Notifications', 'Notifications', 'Notificaciones', 'الإشعارات'],
  role: ['Équipe ménage', 'Cleaning team', 'Equipo de limpieza', 'فريق التنظيف'], prev: ['Jour précédent', 'Previous day', 'Día anterior', 'اليوم السابق'], nxt: ['Jour suivant', 'Next day', 'Día siguiente', 'اليوم التالي'],
};
const IC = {
  leak: 'M12 3s6 6.5 6 11a6 6 0 01-12 0c0-4.5 6-11 6-11z', equip: 'M14.7 6.3a4 4 0 00-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 005.4-5.4l-2.6 2.6-2.4-.6-.6-2.4z', damage: 'M4 4l5 5-3 3 5 4-2 5M20 4l-5 6 4 3-3 7',
  pest: 'M12 8a3 3 0 013 3v5a3 3 0 01-6 0v-5a3 3 0 013-3zM9 5l2 3M15 5l-2 3M5 12h4M15 12h4M5 18l4-2M19 18l-4-2', access: 'M8 15a4 4 0 110-8 4 4 0 010 8zm3-2l9 9m-3-3l2-2m-4-2l2-2', other: 'M5 12h.01M12 12h.01M19 12h.01',
  products: 'M9 3h6v3l2 3v11a1 1 0 01-1 1H8a1 1 0 01-1-1V9l2-3z', linen: 'M3 18v-7a3 3 0 013-3h12a3 3 0 013 3v7M3 15h18M7 8V6h4v2', towels: 'M5 4h14v6H5zM7 10v10M17 10v10M5 20h4M15 20h4', basics: 'M8 3h8l1 5H7zM6 8h12l-1 13H7z', trash: 'M4 7h16M9 7V4h6v3M6 7l1 14h10l1-14M10 11v6M14 11v6',
  tick: 'M5 12.5l4.5 4.5L19 7.5', x: 'M6 6l12 12M18 6L6 18', chev: 'M9 5l7 7-7 7', prev: 'M15 5l-7 7 7 7', day: 'M4 5h16v15H4zM4 10h16M8 3v4M16 3v4', acc: 'M12 12a4 4 0 100-8 4 4 0 000 8zM4 21a8 8 0 0116 0', pin: 'M12 21s7-6.2 7-11a7 7 0 10-14 0c0 4.8 7 11 7 11zM12 12a2.4 2.4 0 100-4.8 2.4 2.4 0 000 4.8z', clock: 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 7v5l3 2',
};
const ST = ['out', 'start', 'clean', 'checks', 'issues'];
const K = { ctx: null, sel: null, chk: {}, iss: {}, note: '', block: false, busy: false, err: '', wired: false };
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const li = () => { const L = K.ctx.lang(); return Math.max(0, ['fr', 'en', 'es', 'ar'].indexOf(L)); };
const T = (k, a) => { const r = (D[k] || [k])[li()] || (D[k] || [k])[0]; return a === undefined ? r : r.replace(/%d/, a); };
const tm = x => `<bdi dir="ltr">${esc(x)}</bdi>`;
const lab = l => (l && (l[li()] || l[0])) || '';
const I = (k, s) => `<svg viewBox="0 0 24 24" width="${s || 22}" height="${s || 22}" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${IC[k] || IC.tick}"/></svg>`;
const icoFor = k => IC[k] ? k : (IC[String(k).replace(/^[ce]_/, '')] ? String(k).replace(/^[ce]_/, '') : 'tick');
const fday = d => { try { return new Date(d + 'T12:00:00').toLocaleDateString(K.ctx.lang(), { weekday: 'long', day: 'numeric', month: 'long' }); } catch (e) { return d; } };
const fshort = d => { try { return new Date(d + 'T12:00:00').toLocaleDateString(K.ctx.lang(), { day: 'numeric', month: 'short' }); } catch (e) { return d; } };
const stageIdx = t => t.state === 'done' ? 5 : Math.max(0, ST.indexOf(t.stage));
const NAV = [['day', 'day'], ['acc', 'acc']];

function ring(done, total) {
  const r = 34, c = 2 * Math.PI * r, p = total ? done / total : 0;
  return `<svg class="cl-ring" viewBox="0 0 80 80" width="84" height="84" aria-hidden="true"><circle cx="40" cy="40" r="${r}" fill="none" stroke="#ffffff40" stroke-width="8"/><circle cx="40" cy="40" r="${r}" fill="none" stroke="#fff" stroke-width="8" stroke-linecap="round" stroke-dasharray="${(c * p).toFixed(1)} ${c.toFixed(1)}" transform="rotate(-90 40 40)"/><text x="40" y="46" text-anchor="middle" font-size="20" font-weight="700" fill="#fff">${done}/${total}</text></svg>`;
}
function photo(t, cls) { return t.ph ? `<img class="${cls}" src="${esc(t.ph)}" alt="" loading="lazy">` : `<span class="${cls}"></span>`; }
function chip(t) { const s = t.state === 'done' ? 'done' : t.state === 'doing' ? 'doing' : 'todo'; return `<span class="cl-chip ${s}">${esc(T('s_' + s))}</span>`; }

function homeView(d) {
  const ts = d.tasks, dn = ts.filter(t => t.state === 'done').length;
  const nx = ts.find(t => t.state !== 'done');
  let h = `<section class="cl-hero"><div><small>${esc(T('hi'))}</small><h1>${esc(d.me.first || d.me.name)}</h1><p>${esc(fday(d.day))}</p>${nx ? `<p class="n">${I('clock', 16)} ${tm(nx.from)} · ${esc(nx.name)}</p>` : ''}</div>${ring(dn, ts.length)}</section>`;
  if (d.open > 0 && d.day === d.today) h += `<p class="cl-warn">${esc(T('late'))} · ${d.open}</p>`;
  h += ts.length ? '<div class="cl-tl">' + ts.map(t => {
    const r = t.real, rt = t.state === 'done' ? tm((r.start || r.out) + '–' + r.end) : '';
    return `<button type="button" class="cl-task ${t.state}" data-cl="open" data-id="${t.id}">${photo(t, 'cl-ph')}<span class="cl-m"><b>${esc(t.name)}</b><small>${esc(t.res)}</small><span class="cl-tm">${I('clock', 14)} ${esc(T('plan'))} ${tm(t.from + '–' + t.to)}${rt ? ` · ${esc(T('real'))} ${rt}` : ''}</span></span>${chip(t)}</button>`;
  }).join('') + '</div>' : `<p class="cl-none">${esc(T('none'))}</p>`;
  return h;
}
function tile(k, label, cls, extra) { return `<span class="cl-ti ${cls}">${I(icoFor(k), 26)}<b>${esc(label)}</b>${extra || ''}</span>`; }
function detailView(d, t) {
  const si = stageIdx(t), steps = ST.concat(['done']);
  let h = `<button type="button" class="cl-back" data-cl="back">${I('prev', 20)}<span>${esc(T('back'))}</span></button><section class="cl-dh">${photo(t, 'cl-cover')}<div class="cl-dt"><h1>${esc(t.name)}</h1><p>${esc(t.res)}</p><p class="n">${I('clock', 16)} ${esc(T('plan'))} ${tm(t.from + '–' + t.to)}${t.next_in ? ` · ${esc(T('next'))} ${esc(fshort(t.next_in))}` : ''}</p></div></section>`;
  h += '<ol class="cl-st">' + steps.map((s, i) => `<li class="${i < si ? 'ok' : i === si ? 'on' : ''}"><i>${i < si ? I('tick', 14) : i + 1}</i><span>${esc(T('g_' + s))}</span>${t.real[s === 'issues' ? 'end' : s] && i < si ? `<em>${tm(t.real[s === 'issues' ? 'end' : s])}</em>` : ''}</li>`).join('') + '</ol>';
  if (t.access || t.note) h += `<div class="cl-info">${t.access ? `<p><b>${esc(T('access'))}</b> ${esc(t.access)}</p>` : ''}${t.note ? `<p><b>${esc(T('note'))}</b> ${esc(t.note)}</p>` : ''}</div>`;
  if (K.err) h += `<p class="cl-er">${esc(K.err)}</p>`;
  const st = t.state === 'done' ? 'done' : t.stage;
  if (st === 'checks') {
    const a = K.chk[t.id] || (K.chk[t.id] = {});
    h += `<h2>${esc(T('chk_t'))}</h2><p class="cl-h">${esc(T('chk_h'))}</p><div class="cl-grid">` + t.checks.map(c => {
      const v = a[c.k]; const cls = v === 1 ? 'ok' : v === 0 ? 'ko' : '';
      return `<button type="button" class="cl-ti ${cls}" data-cl="chk" data-k="${esc(c.k)}">${I(icoFor(c.k), 26)}<b>${esc(lab(c.l))}</b><i class="cl-mk">${v === 1 ? I('tick', 16) + esc(T('ok')) : v === 0 ? I('x', 16) + esc(T('miss')) : ''}</i></button>`;
    }).join('') + '</div>';
  } else if (st === 'issues') {
    const sel = K.iss[t.id] || (K.iss[t.id] = []);
    h += `<h2>${esc(T('pb_t'))}</h2><p class="cl-h">${esc(T('pb_h'))}</p><div class="cl-grid">` + d.problems.map(p => `<button type="button" class="cl-ti pb ${sel.includes(p.k) ? 'on' : ''}" data-cl="iss" data-k="${esc(p.k)}">${I(icoFor(p.k), 26)}<b>${esc(lab(p.l))}</b></button>`).join('') + '</div>';
    if (sel.includes('other')) h += `<textarea class="cl-ta" maxlength="400" data-cl="note" placeholder="${esc(T('other_ph'))}">${esc(K.note)}</textarea>`;
    if (sel.length) h += `<label class="cl-bl"><input type="checkbox" data-cl="blk" ${K.block ? 'checked' : ''}><span>${esc(T('block'))}</span></label>`;
  }
  if (st !== 'done') {
    const lbl = st === 'issues' && !(K.iss[t.id] || []).length ? T('b_noissue') : T('b_' + st);
    h += `<button type="button" class="cl-go" data-cl="act" ${K.busy ? 'disabled' : ''}>${esc(lbl)}</button>`;
  } else h += `<p class="cl-ok">${I('tick', 20)} ${esc(T('s_done'))} · ${tm(t.real.end)}</p>`;
  return h;
}
function accView(d) {
  const L = K.ctx.lang(), th = K.ctx.TH.get();
  return `<h2 class="cl-ah">${esc(T('n_acc'))}</h2><div class="cl-card"><b>${esc(d.me.name)}</b><small>${esc(T('role'))}</small></div>`
    + `<div class="cl-card"><div class="cl-r"><span>${esc(T('lang_'))}</span><span class="cl-sg">${['fr', 'en', 'es', 'ar'].map(l => `<button type="button" data-lang="${l}" class="${l === L ? 'on' : ''}">${l.toUpperCase()}</button>`).join('')}</span></div>`
    + `<div class="cl-r"><span>${esc(T('th_'))}</span><span class="cl-sg">${['light', 'dark', 'auto'].map(k => `<button type="button" data-th="${k}" class="${k === th ? 'on' : ''}" aria-pressed="${k === th}">${esc(T('th_' + k))}</button>`).join('')}</span></div><div class="cl-r"><span>${esc(T('notif'))}</span><button type="button" class="sw ${K.ctx.S.push === 'granted' ? 'on' : ''}" data-push aria-label="${esc(T('notif'))}"></button></div></div>`
    + `<button type="button" class="cl-out" data-logout>${esc(T('logout'))}</button>`;
}
function draw() {
  const { ctx } = K, d = ctx.S.data; if (!d) return;
  const root = ctx.root, tab = ctx.S.tab === 'acc' ? 'acc' : 'day';
  const t = tab === 'day' && K.sel != null ? d.tasks.find(x => x.id === K.sel) : null; if (K.sel != null && !t) K.sel = null;
  let main = tab === 'acc' ? accView(d) : t ? detailView(d, t) : homeView(d);
  const bar = tab === 'day' && !t ? `<div class="cl-bar"><button type="button" class="cl-dp" data-day="-1" aria-label="${esc(T('prev'))}">${I('prev', 20)}</button><b>${esc(d.day === d.today ? T('today') : fshort(d.day))}</b><button type="button" class="cl-dp nx" data-day="1" aria-label="${esc(T('nxt'))}">${I('prev', 20)}</button></div>` : '';
  const html = `<div class="cl" id="cl"><header class="cl-hd"><img src="/assets/logo-v2.png" alt="Sabor Voyage" width="62" height="32">${d.me.poli ? `<select class="poli" data-poli aria-label="Rôle de test">${Object.keys(d.me.poli.opts).map(k => `<option value="${k}"${k === d.me.poli.role ? ' selected' : ''}>${esc(d.me.poli.opts[k])}</option>`).join('')}</select>` : ''}</header>${bar}<main class="cl-body" id="clb">${main}</main><nav class="cl-nav">${NAV.map(([k, ic]) => `<button type="button" data-tab="${k}" class="${tab === k ? 'on' : ''}">${I(ic, 22)}<span>${esc(T('n_' + k))}</span></button>`).join('')}</nav></div>`;
  const sc = $('#clb'); const top = sc ? sc.scrollTop : 0;
  if (root._cl !== html) { root.innerHTML = html; root._cl = html; root._h = null; const n = $('#clb'); if (n && K.keep) n.scrollTop = top; }
  K.keep = false;
}
const $ = s => document.querySelector(s);
function wire() {
  if (K.wired) return; K.wired = true;
  K.ctx.root.addEventListener('click', async e => {
    const b = e.target.closest('[data-cl]'); if (!b || !K.ctx.S.data || K.ctx.S.data.role !== 'clean') return;
    const d = K.ctx.S.data, a = b.dataset.cl, t = d.tasks.find(x => x.id === K.sel);
    if (a === 'open') { K.sel = +b.dataset.id; K.err = ''; K.note = ''; K.block = false; draw(); const m = $('#clb'); if (m) m.scrollTop = 0; }
    else if (a === 'back') { K.sel = null; K.err = ''; draw(); }
    else if (!t) return;
    else if (a === 'chk') { const m = K.chk[t.id] || (K.chk[t.id] = {}), v = m[b.dataset.k]; if (v === undefined) m[b.dataset.k] = 1; else if (v === 1) m[b.dataset.k] = 0; else delete m[b.dataset.k]; K.err = ''; K.keep = true; draw(); }
    else if (a === 'iss') { const s = K.iss[t.id] || (K.iss[t.id] = []), k = b.dataset.k, i = s.indexOf(k); if (i < 0) s.push(k); else s.splice(i, 1); K.err = ''; K.keep = true; draw(); }
    else if (a === 'act') await act(t);
  });
  K.ctx.root.addEventListener('error', e => { if (e.target && e.target.tagName === 'IMG' && e.target.closest('#cl')) e.target.style.visibility = 'hidden'; }, true);   // sin manejadores en línea: la CSP de la app no los admite
  K.ctx.root.addEventListener('input', e => { if (e.target.matches('[data-cl=note]')) K.note = e.target.value; });
  K.ctx.root.addEventListener('change', e => { if (e.target.matches('[data-cl=blk]')) K.block = e.target.checked; });
}
async function act(t) {
  if (K.busy) return; const st = t.stage; let body = { id: t.id, act: st };
  if (st === 'checks') { const a = K.chk[t.id] || {}; if (t.checks.some(c => a[c.k] === undefined)) { K.err = T('checks_all'); K.keep = true; draw(); return; } body.checks = a; }
  if (st === 'issues') { const s = K.iss[t.id] || []; if (s.includes('other') && !K.note.trim()) { K.err = T('need_note'); K.keep = true; draw(); return; } body.kinds = s; body.note = K.note; body.block = K.block && s.length ? 1 : 0; }
  K.busy = true; K.err = ''; draw();
  try {
    const r = await K.ctx.api('clean/act', body, true);
    const d = K.ctx.S.data, i = d.tasks.findIndex(x => x.id === t.id); if (i >= 0) d.tasks[i] = r.task;
    if (r.task.state === 'done') { delete K.chk[t.id]; delete K.iss[t.id]; K.note = ''; K.block = false; K.ctx.toast(T('sent')); }
    K.ctx.invalidate();
  } catch (e) { K.err = e && e.msg === 'order' ? T('e_order') : e && e.msg === 'early' ? T('e_early') : e && e.msg === 'checks' ? T('checks_all') : e && e.msg === 'note' ? T('need_note') : T('e_net'); }
  K.busy = false; K.keep = true; draw();
}
window.SVClean = {
  render(d, ctx) { K.ctx = ctx; wire(); if (!ctx.root.querySelector('#cl')) ctx.root._cl = null; draw(); },
  reset() { K.sel = null; K.chk = {}; K.iss = {}; K.note = ''; K.block = false; K.err = ''; },
};
})();
