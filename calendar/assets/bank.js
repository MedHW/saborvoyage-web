/* Sabor Voyage Équipe : onglet « Gains » du chauffeur (sa banque personnelle).
   Il ne montre que ce que la direction a validé : le serveur ne renvoie que les lignes du chauffeur connecté (/app/api/bank). Rien ne se supprime. */
(() => {
'use strict';
const L = ['fr', 'en', 'es', 'ar'];
const D = {
  title: ['Mes gains', 'My earnings', 'Mis ganancias', 'أرباحي'],
  next: ['À recevoir le lundi %s', 'To receive on Monday %s', 'A cobrar el lunes %s', 'يُدفع يوم الاثنين %s'],
  sub: ['Services validés du %s au %s', 'Validated work from %s to %s', 'Servicios validados del %s al %s', 'خدمات مُعتمدة من %s إلى %s'],
  nothing: ['Rien de validé pour le moment.', 'Nothing validated yet.', 'Nada validado todavía.', 'لا شيء معتمد حتى الآن.'],
  paid: ['Versé', 'Paid', 'Pagado', 'مدفوع'], due: ['À venir', 'Coming', 'Pendiente', 'قادم'],
  weeks: ['Semaines', 'Weeks', 'Semanas', 'الأسابيع'],
  collab: ['Commission collaboration', 'Collaboration commission', 'Comisión de colaboración', 'عمولة تعاون'],
  collab_h: ['Un commerçant vous a remis une commission ? Déclarez-la : vous en gardez %s %, le reste revient à l\'agence.', 'A shop gave you a commission? Declare it: you keep %s %, the rest goes to the agency.', '¿Un comercio te dio una comisión? Decláralo: te quedas %s %, el resto es de la agencia.', 'أعطاك تاجر عمولة؟ صرّح بها: تحتفظ بـ %s ٪ والباقي للوكالة.'],
  declare: ['Déclarer', 'Declare', 'Declarar', 'صرّح'],
  svc: ['Service (facultatif)', 'Service (optional)', 'Servicio (opcional)', 'الخدمة (اختياري)'],
  none: ['Aucun', 'None', 'Ninguno', 'بدون'],
  concept: ['Concept (ex. tapis)', 'What was sold (e.g. rug)', 'Concepto (p. ej. alfombra)', 'ماذا بيع (مثلاً سجادة)'],
  amount: ['Montant reçu du commerçant (MAD)', 'Amount received from the shop (MAD)', 'Importe recibido del comercio (MAD)', 'المبلغ المستلم من التاجر (درهم)'],
  send: ['Envoyer', 'Send', 'Enviar', 'إرسال'],
  sent: ['Déclaration envoyée. Elle apparaît dès que la direction la valide.', 'Sent. It appears once management approves it.', 'Enviado. Aparece cuando la dirección lo valide.', 'تم الإرسال. يظهر بعد اعتماد الإدارة.'],
  st_pending: ['En attente', 'Pending', 'En espera', 'قيد الانتظار'], st_ok: ['Validée', 'Approved', 'Validada', 'معتمدة'], st_no: ['Refusée', 'Declined', 'Rechazada', 'مرفوضة'],
  k_task: ['Service', 'Service', 'Servicio', 'خدمة'], k_ci: ['Check-in', 'Check-in', 'Check-in', 'تسجيل وصول'], k_co: ['Check-out', 'Check-out', 'Check-out', 'تسجيل مغادرة'],
  k_collab: ['Collaboration', 'Collaboration', 'Colaboración', 'تعاون'], k_amb: ['Code promo', 'Promo code', 'Código promo', 'رمز ترويجي'], k_adj: ['Ajustement', 'Adjustment', 'Ajuste', 'تعديل'], k_rev: ['Correction', 'Correction', 'Corrección', 'تصحيح'],
  note: ['Les montants s\'ajoutent seulement après validation par la direction. Rien ne peut être supprimé.', 'Amounts are added only after management approves them. Nothing can be deleted.', 'Los importes se suman solo tras la validación de la dirección. Nada se puede borrar.', 'تُضاف المبالغ بعد اعتماد الإدارة فقط. لا يمكن حذف أي شيء.'],
};
const st = { data: null, err: '', form: false, dr: { ev: '', concept: '', amount: '' }, busy: false, ok: '' };
let lang = 'fr', esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])), rerender = () => {};
const t = (k, a) => { const r = (D[k] || [k])[L.indexOf(lang)] || (D[k] || [k])[0]; return a === undefined ? r : [].concat(a).reduce((s, x) => s.replace(/%s/, x), r); };
const loc = { ar: 'ar-MA-u-nu-latn', en: 'en-GB', es: 'es-ES', fr: 'fr-FR' };
const mad = c => (c / 100).toLocaleString(loc[lang] || 'fr-FR', { minimumFractionDigits: c % 100 ? 2 : 0, maximumFractionDigits: 2 }) + ' MAD';
const day = d => new Date(d + 'T12:00:00Z').toLocaleDateString(loc[lang] || 'fr-FR', { day: 'numeric', month: 'short', timeZone: 'UTC' });

async function call(path, body) {
  const r = await fetch('/app/api/' + path, { method: body ? 'POST' : 'GET', headers: { 'X-SV-App': '1', 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined, credentials: 'same-origin', cache: 'no-store' });
  const j = await r.json().catch(() => ({}));
  if (!r.ok) throw new Error(j.error || 'err');
  return j;
}
function line(l) {
  return `<li class="bk-l"><span class="bk-k">${esc(t('k_' + l.kind))}</span><span class="bk-t">${esc(l.label)}<small>${esc(day(l.day))}</small></span><b class="${l.c < 0 ? 'neg' : ''}">${esc(mad(l.c))}</b></li>`;
}
function html() {
  const d = st.data; if (!d) return `<h2 class="h">${esc(t('title'))}</h2><p class="fn">${esc(st.err || '…')}</p>`;
  const cur = d.periods[0];
  let h = `<h2 class="h">${esc(t('title'))}</h2><div class="bk-big"><small>${esc(t('next', day(d.next)))}</small><b>${esc(mad(d.due_c))}</b><span>${esc(t('sub', [day(cur.from), day(cur.to)]))}</span></div>`;
  h += `<div class="bk-sec">${esc(t('weeks'))}</div>`;
  const ps = d.periods.filter(p => p.lines.length);
  h += ps.length ? ps.map((p, i) => `<details class="bk-w" ${i === 0 ? 'open' : ''}><summary><span>${esc(day(p.from))} – ${esc(day(p.to))}</span><i class="${p.paid ? 'ok' : ''}">${esc(t(p.paid ? 'paid' : 'due'))}</i><b>${esc(mad(p.total_c))}</b></summary><ul>${p.lines.map(line).join('')}</ul></details>`).join('') : `<p class="fn">${esc(t('nothing'))}</p>`;
  h += `<div class="bk-sec">${esc(t('collab'))}</div><p class="fn">${esc(t('collab_h', d.collab_pct))}</p>`;
  if (st.ok) h += `<p class="bn">${esc(st.ok)}</p>`;
  if (st.form) {
    h += `<form class="bk-f" data-bk-form><label>${esc(t('svc'))}<select name="ev" data-bk-dr="ev"><option value="">${esc(t('none'))}</option>${d.recent.map(r => `<option value="${esc(r.id)}" ${st.dr.ev === r.id ? 'selected' : ''}>${esc(day(r.day))} · ${esc(r.text.slice(0, 70))}</option>`).join('')}</select></label>
      <label>${esc(t('concept'))}<input name="concept" maxlength="80" required data-bk-dr="concept" value="${esc(st.dr.concept)}"></label>
      <label>${esc(t('amount'))}<input name="amount" inputmode="decimal" required data-bk-dr="amount" value="${esc(st.dr.amount)}"></label>
      ${st.err ? `<p class="er">${esc(st.err)}</p>` : ''}<button class="bt" ${st.busy ? 'disabled' : ''}>${esc(t('send'))}</button></form>`;
  } else h += `<button class="bt s" data-bk-open>${esc(t('declare'))}</button>`;
  if (d.collab.length) h += `<ul class="bk-c">${d.collab.map(c => `<li><span>${esc(c.concept)}<small>${esc(day(c.at.slice(0, 10)))}</small></span><i class="${c.status}">${esc(t('st_' + c.status))}</i><b>${c.status === 'ok' ? esc(mad(c.share_c)) : ''}</b></li>`).join('')}</ul>`;
  return h + `<p class="fn">${esc(t('note'))}</p>`;
}
async function load() { try { st.data = await call('bank'); st.err = ''; } catch (e) { if (e.message === 'auth') return; st.err = e.message; } rerender(); }
document.addEventListener('input', e => { const k = e.target && e.target.dataset && e.target.dataset.bkDr; if (k) st.dr[k] = e.target.value; });
document.addEventListener('change', e => { const k = e.target && e.target.dataset && e.target.dataset.bkDr; if (k) st.dr[k] = e.target.value; });
document.addEventListener('click', e => { if (e.target.closest('[data-bk-open]')) { st.form = true; st.ok = ''; st.err = ''; rerender(); } });
document.addEventListener('submit', async e => {
  const f = e.target.closest('[data-bk-form]'); if (!f) return;
  e.preventDefault(); if (st.busy) return; st.busy = true; st.err = ''; rerender();
  try { st.data = await call('bank/collab', { ev: st.dr.ev, concept: st.dr.concept, amount: st.dr.amount }); st.form = false; st.dr = { ev: '', concept: '', amount: '' }; st.ok = t('sent'); }
  catch (x) { st.err = x.message === 'err' ? '' : x.message; }
  st.busy = false; rerender();
});
window.SVBank = { html, load, setup(o) { lang = o.lang; esc = o.esc || esc; rerender = o.rerender || rerender; }, reset() { st.data = null; st.form = false; st.ok = ''; } };
})();
