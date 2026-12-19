/* Sabor Voyage Équipe : application des chauffeurs et de la direction (PWA).
   Données : /app/api/* (même serveur que les réservations). Aucune bibliothèque. */
(() => {
'use strict';
const LANGS = ['fr', 'en', 'es', 'ar'];
const D = {
  login_t: ['Équipe Sabor Voyage', 'Sabor Voyage team', 'Equipo Sabor Voyage', 'فريق صابور فوياج'],
  user: ['Utilisateur', 'Username', 'Usuario', 'اسم المستخدم'],
  pass: ['Mot de passe', 'Password', 'Contraseña', 'كلمة المرور'],
  enter: ['Entrer', 'Sign in', 'Entrar', 'دخول'],
  today: ['Aujourd\'hui', 'Today', 'Hoy', 'اليوم'],
  total: ['Total', 'Total', 'Total', 'المجموع'],
  todo: ['Pas commencé', 'Not started', 'Sin empezar', 'لم تبدأ'],
  doing: ['En cours', 'In progress', 'En curso', 'جارية'],
  done: ['Terminé', 'Finished', 'Finalizado', 'منتهية'],
  late: ['En retard', 'Late', 'Con retraso', 'متأخرة'],
  nodrv: ['Sans chauffeur', 'No driver', 'Sin conductor', 'بدون سائق'],
  all: ['Tout', 'All', 'Todo', 'الكل'],
  trf: ['Trajets', 'Transfers', 'Traslados', 'التوصيل'],
  exc: ['Excursions', 'Excursions', 'Excursiones', 'الرحلات'],
  acc: ['Logements', 'Stays', 'Alojamientos', 'الإقامات'],
  chauf: ['Chauffeur privé', 'Private driver', 'Chófer privado', 'سائق خاص'],
  t_trf: ['Transfert', 'Transfer', 'Traslado', 'توصيل'],
  t_acc: ['Arrivée logement', 'Stay arrival', 'Llegada alojamiento', 'وصول إلى الإقامة'],
  t_exc: ['Excursion', 'Excursion', 'Excursión', 'رحلة'],
  start: ['Commencer le service', 'Start service', 'Comenzar servicio', 'بدء الخدمة'],
  finish: ['Terminer le service', 'Finish service', 'Terminar servicio', 'إنهاء الخدمة'],
  force_done: ['Marquer terminé', 'Mark finished', 'Marcar finalizado', 'تعليم كمنتهية'],
  call: ['Appeler', 'Call', 'Llamar', 'اتصال'],
  call_client: ['Appeler le client', 'Call client', 'Llamar al cliente', 'اتصال بالعميل'],
  call_drv: ['Appeler le chauffeur', 'Call driver', 'Llamar al conductor', 'اتصال بالسائق'],
  wa: ['WhatsApp', 'WhatsApp', 'WhatsApp', 'واتساب'],
  msg: ['Message', 'Message', 'Mensaje', 'رسالة'],
  route: ['Itinéraire', 'Directions', 'Itinerario', 'المسار'],
  driver: ['Chauffeur', 'Driver', 'Conductor', 'السائق'],
  unassigned: ['Non attribué', 'Unassigned', 'Sin asignar', 'غير معيَّن'],
  time_set: ['Heure à fixer', 'Set a time', 'Fijar hora', 'تحديد الوقت'],
  send: ['Envoyer', 'Send', 'Enviar', 'إرسال'],
  sent: ['Message envoyé', 'Message sent', 'Mensaje enviado', 'تم الإرسال'],
  write: ['Votre message…', 'Your message…', 'Tu mensaje…', 'رسالتك…'],
  q1: ['Où êtes-vous ?', 'Where are you?', '¿Dónde estás?', 'أين أنت؟'],
  q2: ['Appelez-moi', 'Call me', 'Llámame', 'اتصل بي'],
  q3: ['Le client attend', 'The client is waiting', 'El cliente espera', 'العميل ينتظر'],
  notif_ask: ['Activer les notifications', 'Turn on notifications', 'Activar notificaciones', 'تفعيل الإشعارات'],
  notif_why: ['Pour recevoir les avis, même application fermée.', 'To get alerts even when the app is closed.', 'Para recibir avisos con la app cerrada.', 'لتصلك التنبيهات حتى والتطبيق مغلق.'],
  notif_off: ['Notifications bloquées : autorisez-les dans les réglages du téléphone.', 'Notifications blocked: allow them in phone settings.', 'Notificaciones bloqueadas: permítelas en los ajustes del móvil.', 'الإشعارات محظورة: اسمح بها من إعدادات الهاتف.'],
  notif_ok: ['Notifications activées', 'Notifications on', 'Notificaciones activadas', 'تم تفعيل الإشعارات'],
  install: ['Installer l\'application', 'Install the app', 'Instalar la app', 'تثبيت التطبيق'],
  keep: ['Rester connecté', 'Stay signed in', 'Mantener sesión iniciada', 'ابقَ متصلًا'],
  inst_hint: ['Pas de bouton ? Dans Chrome : menu ⋮ puis « Installer l\'application ».', 'No button? In Chrome: ⋮ menu, then “Install app”.', '¿Sin botón? En Chrome: menú ⋮ y «Instalar aplicación».', 'لا يظهر الزر؟ في Chrome: القائمة ⋮ ثم «تثبيت التطبيق».'],
  inst_then: ['Installez d\'abord, connectez-vous ensuite.', 'Install first, sign in afterwards.', 'Primero instala, luego inicia sesión.', 'ثبّت التطبيق أولًا ثم سجّل الدخول.'],
  messages: ['Messages', 'Messages', 'Mensajes', 'الرسائل'],
  no_msgs: ['Aucun message.', 'No messages.', 'Sin mensajes.', 'لا توجد رسائل.'],
  none: ['Aucun service ce jour.', 'No services this day.', 'Ningún servicio este día.', 'لا توجد خدمات في هذا اليوم.'],
  logout: ['Se déconnecter', 'Sign out', 'Cerrar sesión', 'تسجيل الخروج'],
  offline: ['Hors ligne : dernière liste enregistrée.', 'Offline: showing the last saved list.', 'Sin conexión: última lista guardada.', 'بدون اتصال: آخر قائمة محفوظة.'],
  loc_note: ['La position n\'est suivie que lorsque l\'application est ouverte.', 'Location is only tracked while the app is open.', 'La ubicación solo se sigue con la app abierta.', 'يُتتبَّع الموقع فقط أثناء فتح التطبيق.'],
  pos: ['Dernière position', 'Last position', 'Última posición', 'آخر موقع'],
  ago: ['il y a %d min', '%d min ago', 'hace %d min', 'منذ %d دقيقة'],
  in_: ['dans %s', 'in %s', 'en %s', 'بعد %s'],
  delay: ['%s de retard', '%s late', '%s de retraso', 'تأخر %s'],
  pax: ['pers.', 'pax', 'pers.', 'أشخاص'],
  geo_end: ['terminé par position', 'finished by location', 'terminado por ubicación', 'انتهت حسب الموقع'],
  confirm_finish: ['Terminer ce service ?', 'Finish this service?', '¿Terminar este servicio?', 'إنهاء هذه الخدمة؟'],
  e_wait: ['Trop d\'essais. Patientez un quart d\'heure.', 'Too many attempts. Wait fifteen minutes.', 'Demasiados intentos. Espera un cuarto de hora.', 'محاولات كثيرة. انتظر ربع ساعة.'],
  e_noaccess: ['Ce compte n\'a pas accès à l\'application.', 'This account has no access to the app.', 'Esta cuenta no tiene acceso a la app.', 'هذا الحساب لا يملك صلاحية استخدام التطبيق.'],
  err: ['Erreur : réessayez.', 'Error: try again.', 'Error: inténtalo de nuevo.', 'خطأ: حاول مجددًا.'],
  bad: ['Identifiant ou mot de passe incorrect.', 'Wrong username or password.', 'Usuario o contraseña incorrectos.', 'اسم المستخدم أو كلمة المرور غير صحيحة.'],
  unsupported: ['Ce navigateur ne gère pas les notifications. Utilisez Chrome.', 'This browser does not support notifications. Use Chrome.', 'Este navegador no admite notificaciones. Usa Chrome.', 'هذا المتصفح لا يدعم الإشعارات. استخدم Chrome.'],
  next: ['Prochain service', 'Next service', 'Próximo servicio', 'الخدمة التالية'],
  alerts: ['À traiter', 'Needs attention', 'Requiere atención', 'يتطلب انتباهًا'],
  issue: ['Signaler un problème', 'Report a problem', 'Informar de un problema', 'الإبلاغ عن مشكلة'],
  ik_noshow: ['Client absent', 'Client not there', 'Cliente ausente', 'العميل غائب'],
  ik_clientlate: ['Client en retard', 'Client late', 'Cliente con retraso', 'العميل متأخر'],
  ik_breakdown: ['Panne / accident', 'Breakdown / accident', 'Avería / accidente', 'عطل / حادث'],
  ik_other: ['Autre', 'Other', 'Otro', 'أخرى'],
  issue_sent: ['Direction prévenue', 'Management alerted', 'Dirección avisada', 'تم إبلاغ الإدارة'],
  pick_kind: ['Choisissez le type de problème.', 'Pick the type of problem.', 'Elige el tipo de problema.', 'اختر نوع المشكلة.'],
  back_trip: ['retour', 'return', 'regreso', 'عودة'],
};
let LANG = localStorage.getItem('sv_lang') || (navigator.language || 'fr').slice(0, 2);
if (!LANGS.includes(LANG)) LANG = 'fr';
const T = (k, a) => { const r = (D[k] || [k])[LANGS.indexOf(LANG)] || (D[k] || [k])[0]; return a === undefined ? r : r.replace(/%[sd]/, a); };
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const $ = (s, r = document) => r.querySelector(s);
const root = $('#root');
const S = { iss: {}, ik: {}, data: null, day: null, cal: 'all', drv: 'all', st: 'all', tab: 'day', msgs: [], open: {}, focus: new URLSearchParams(location.search).get('ev'), offline: false, push: 'default', installEv: null, toast: '' };

async function api(path, body) {
  const r = await fetch('/app/api/' + path, { method: body ? 'POST' : 'GET', headers: { 'X-SV-App': '1', 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined, credentials: 'same-origin', cache: 'no-store' });
  if (r.status === 401 && path !== 'login') { S.data = null; renderLogin(); throw new Error('auth'); }
  const j = await r.json().catch(() => ({}));
  if (!r.ok) { const e = new Error(j.error || 'err'); e.msg = j.error; throw e; }
  return j;
}
function toast(m) { S.toast = m; const t = $('#toast'); if (t) { t.textContent = m; t.classList.add('on'); setTimeout(() => t.classList.remove('on'), 2600); } }
const setDir = () => { document.documentElement.lang = LANG; document.documentElement.dir = LANG === 'ar' ? 'rtl' : 'ltr'; };
const pad = n => String(n).padStart(2, '0');
const addDays = (d, n) => { const x = new Date(d + 'T12:00:00Z'); x.setUTCDate(x.getUTCDate() + n); return x.toISOString().slice(0, 10); };
const fmtDay = d => new Date(d + 'T12:00:00Z').toLocaleDateString(LANG === 'ar' ? 'ar-MA-u-nu-latn' : LANG, { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' });
const dur = m => { m = Math.abs(m); return m >= 60 ? Math.floor(m / 60) + ' h ' + (m % 60 ? pad(m % 60) : '').trim() : m + ' min'; };
const tel = p => String(p || '').replace(/[^\d+]/g, '');
const waNum = p => tel(p).replace(/^\+/, '').replace(/^00/, '');

/* ---------- Connexion ---------- */
const standalone = () => matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
function renderLogin(err) {
  setDir();
  root.innerHTML = `<main class="lg"><form id="lf"><img src="/assets/logo-v2.png" alt="Sabor Voyage" width="150" height="78"><h1>${esc(T('login_t'))}</h1>
    <label>${esc(T('user'))}<input name="u" autocomplete="username" autocapitalize="none" required></label>
    <label>${esc(T('pass'))}<input name="p" type="password" autocomplete="current-password" required></label>
    <label class="ck"><input type="checkbox" name="k" checked> ${esc(T('keep'))}</label>
    ${err ? `<p class="er">${esc(err)}</p>` : ''}<button class="bt">${esc(T('enter'))}</button>
    <div class="lgs">${LANGS.map(l => `<button type="button" data-lang="${l}" class="${l === LANG ? 'on' : ''}">${l.toUpperCase()}</button>`).join('')}</div>
    ${standalone() ? '' : `<div class="inst"><p>${esc(T('inst_then'))}</p>${S.installEv ? `<button type="button" class="bt big go" data-install>${esc(T('install'))}</button>` : `<small>${esc(T('inst_hint'))}</small>`}</div>`}</form></main>`;
  $('#lf').addEventListener('submit', async e => {
    e.preventDefault(); const f = e.target;
    try { await api('login', { username: f.u.value, password: f.p.value, keep: f.k.checked }); boot(); }
    catch (x) { renderLogin(D['e_' + x.msg] ? T('e_' + x.msg) : T('bad')); }
  });
}

/* ---------- Données ---------- */
async function load(day) {
  day = day || S.day || undefined;
  try {
    const d = await api('day' + (day ? '?d=' + day : ''));
    S.data = d; S.day = d.day; S.offline = false;
    try { localStorage.setItem('sv_day_' + d.day, JSON.stringify(d)); } catch (e) {}
  } catch (e) {
    if (e.message === 'auth') return;
    const c = day && localStorage.getItem('sv_day_' + day);
    if (c) { S.data = JSON.parse(c); S.offline = true; } else return;
  }
  render(); trackSync();
}
async function loadMsgs() { try { S.msgs = (await api('inbox')).msgs; } catch (e) {} }
async function act(path, body, ok) {
  try { await api(path, Object.assign({ d: S.day }, body)); if (ok) toast(ok); await load(); }
  catch (e) { if (e.message !== 'auth') { toast(e.msg || T('err')); await load(); } }
}

/* ---------- Position (seulement app ouverte) ---------- */
let watchId = null, lastPos = null, pingTimer = null;
const geoOnce = () => new Promise(res => { if (!navigator.geolocation) return res(null); navigator.geolocation.getCurrentPosition(p => res({ lat: p.coords.latitude, lng: p.coords.longitude }), () => res(null), { enableHighAccuracy: true, timeout: 8000, maximumAge: 30000 }); });
function trackSync() {
  const d = S.data; if (!d || d.role !== 'driver' || d.day !== d.today) return;
  const doing = d.services.filter(s => s.state === 'doing');
  if (doing.length && watchId === null && navigator.geolocation) {
    watchId = navigator.geolocation.watchPosition(p => { lastPos = { lat: p.coords.latitude, lng: p.coords.longitude }; }, () => {}, { enableHighAccuracy: true, maximumAge: 15000 });
    pingTimer = setInterval(async () => {
      const cur = (S.data?.services || []).filter(s => s.state === 'doing'); if (!cur.length || !lastPos) return;
      for (const s of cur) { try { const r = await api('ping', { ev: s.id, lat: lastPos.lat, lng: lastPos.lng }); if (r.done) { toast(T('done')); load(); } } catch (e) {} }
    }, 30000);
  }
  if (!doing.length && watchId !== null) { navigator.geolocation.clearWatch(watchId); watchId = null; clearInterval(pingTimer); }
}

/* ---------- Notifications ---------- */
const u8 = b => { const p = '='.repeat((4 - b.length % 4) % 4); const r = atob((b + p).replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from([...r].map(c => c.charCodeAt(0))); };
async function subscribePush(ask) {
  if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) { if (ask) toast(T('unsupported')); return false; }
  if (Notification.permission === 'denied') { S.push = 'denied'; if (ask) toast(T('notif_off')); render(); return false; }
  if (Notification.permission !== 'granted') { if (!ask) return false; const p = await Notification.requestPermission(); if (p !== 'granted') { S.push = p; render(); return false; } }
  try {
    const reg = await navigator.serviceWorker.ready;
    let sub = await reg.pushManager.getSubscription();
    if (!sub) sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: u8((await api('vapid')).key) });
    await api('push', { endpoint: sub.endpoint });
    S.push = 'granted'; if (ask) toast(T('notif_ok')); render(); return true;
  } catch (e) { if (ask) toast(T('err')); return false; }
}

/* ---------- Affichage ---------- */
const stLabel = s => s.state === 'done' ? T('done') : s.state === 'doing' ? T('doing') : (s.late ? T('late') : T('todo'));
const stClass = s => s.state === 'todo' && s.late ? 'late' : s.state;
function when(s) {
  if (s.state !== 'todo' || s.mins === null) return '';
  return s.mins < 0 ? T('delay', dur(s.mins)) : (s.mins <= 180 ? T('in_', dur(s.mins)) : '');
}
function route(s) {
  if (s.type === 'exc') return esc(s.label) + (s.hotel ? ' · ' + esc(s.hotel) : '');
  if (s.type === 'acc') return esc(s.label);
  if (s.type === 'chauf') return esc(s.from) + '<small>' + esc(s.to) + '</small>';
  return esc(s.from) + ' <i>→</i> ' + esc(s.to);
}
const kindOf = s => s.type === 'trf' || s.type === 'chauf' ? 'trf' : s.type;
function card(s, d, drv) {
  const admin = d.role === 'admin', col = d.colors[s.who] || '#8A857A';
  const bar = `<div class="bar st-${stClass(s)}" role="img" aria-label="${esc(stLabel(s))}"><i class="a"></i><i class="b"></i><i class="c"></i></div>`;
  const meta = [s.client, s.pax ? s.pax + ' ' + T('pax') : '', s.vehicle, s.flight ? '✈ ' + s.flight : '', s.seats ? s.seats + ' siège(s)' : '', s.nights ? s.nights + ' n' : ''].filter(Boolean).map(esc).join(' · ');
  let h = `<article class="sv ${stClass(s)}${S.focus === s.id ? ' focus' : ''}" data-ev="${esc(s.id)}" id="e-${esc(s.id)}" style="--dc:${esc(col)}">
    <div class="hd"><b class="tm">${s.time ? esc(s.time) : '—'}</b><span class="ty">${esc(T('t_' + (s.type === 'chauf' ? 'trf' : s.type)))}${s.back ? ' · ' + esc(T('back_trip')) : ''}</span>${s.type === 'acc' ? '' : `<span class="pill st-${stClass(s)}">${esc(stLabel(s))}</span>`}</div>
    <div class="rt">${route(s)}</div><div class="mt">${meta}</div>
    ${when(s) && s.type !== 'acc' ? `<div class="wn ${s.mins < 0 ? 'neg' : ''}">${esc(when(s))}</div>` : ''}${s.type === 'acc' ? '' : bar}`;
  if (s.note) h += `<div class="nt">${esc(s.note)}</div>`;
  if (s.end_how === 'geo') h += `<div class="mt">${esc(T('geo_end'))}</div>`;
  if (admin) {
    const drvo = d.drivers.find(x => x.name === s.who);
    h += `<div class="who">${s.who ? `<span class="dot"></span><b>${esc(s.who)}</b>` : `<span class="nodrv">${esc(T('unassigned'))}</span>`}</div>`;
    if (d.edit) h += `<select data-assign="${esc(s.id)}" aria-label="${esc(T('driver'))}"><option value="">${esc(T('unassigned'))}</option>${d.drivers.map(x => `<option${x.name === s.who ? ' selected' : ''}>${esc(x.name)}</option>`).join('')}</select>`;
    if (!s.time && s.type !== 'acc' || d.edit && s.type === 'exc') h += `<label class="tl">${esc(T('time_set'))}<input type="time" data-time="${esc(s.id)}" value="${esc(s.time)}"></label>`;
    h += '<div class="ac">';
    if (drvo && drvo.phone) h += `<a class="bt s" href="tel:${esc(tel(drvo.phone))}">${esc(T('call_drv'))}</a><a class="bt s" target="_blank" rel="noopener" href="https://wa.me/${esc(waNum(drvo.phone))}">${esc(T('wa'))}</a>`;
    if (s.who) h += `<button class="bt s" data-msg="${esc(s.id)}">${esc(T('msg'))}</button>`;
    if (s.phone) h += `<a class="bt s ghost" href="tel:${esc(tel(s.phone))}">${esc(T('call_client'))}</a>`;
    if (s.pos) { const m = Math.max(0, Math.round((Date.now() - Date.parse(s.pos.at + 'Z')) / 60000)); h += `<a class="bt s ghost" target="_blank" rel="noopener" href="https://www.google.com/maps?q=${s.pos.lat},${s.pos.lng}">${esc(T('pos'))} · ${esc(T('ago', m))}</a>`; }
    if (s.state === 'doing') h += `<button class="bt s ghost" data-finish="${esc(s.id)}" data-confirm="1">${esc(T('force_done'))}</button>`;
    h += '</div>';
    if (S.open[s.id]) h += `<form class="mf" data-mf="${esc(s.id)}"><div class="qs">${['q1', 'q2', 'q3'].map(k => `<button type="button" data-q="${esc(T(k))}">${esc(T(k))}</button>`).join('')}</div><div class="row"><input name="t" maxlength="300" placeholder="${esc(T('write'))}" required><button class="bt s">${esc(T('send'))}</button></div></form>`;
  } else {
    h += '<div class="ac">';
    if (s.state === 'todo') h += `<button class="bt big go" data-start="${esc(s.id)}">${esc(T('start'))}</button>`;
    if (s.state === 'doing') h += `<button class="bt big fin" data-finish="${esc(s.id)}" data-confirm="1">${esc(T('finish'))}</button>`;
    if (s.state !== 'done') h += `<button class="bt s ghost" data-iss="${esc(s.id)}">${esc(T('issue'))}</button>`;
    if (s.phone && s.state !== 'done') h += `<a class="bt s" href="tel:${esc(tel(s.phone))}">${esc(T('call_client'))}</a><a class="bt s ghost" target="_blank" rel="noopener" href="https://wa.me/${esc(waNum(s.phone))}">${esc(T('wa'))}</a>`;
    if (s.map && s.state !== 'done') h += `<a class="bt s ghost" target="_blank" rel="noopener" href="${esc(s.map)}">${esc(T('route'))}</a>`;
    h += '</div>';
    if (S.iss[s.id]) h += `<form class="mf" data-if="${esc(s.id)}"><div class="qs">${['noshow', 'clientlate', 'breakdown', 'other'].map(k => `<button type="button" data-ik="${k}" data-ev="${esc(s.id)}" class="${S.ik[s.id] === k ? 'on' : ''}">${esc(T('ik_' + k))}</button>`).join('')}</div><div class="row"><input name="t" maxlength="200" placeholder="${esc(T('write'))}"><button class="bt s">${esc(T('send'))}</button></div></form>`;
  }
  return h + '</article>';
}
function render() {
  const d = S.data; if (!d) return; setDir();
  const admin = d.role === 'admin', keep = $('#list') ? window.scrollY : 0;
  const all = d.services, svc = all.filter(s => s.type !== 'acc');
  let list = all.filter(s => (S.cal === 'all' || kindOf(s) === S.cal) && (S.drv === 'all' || (S.drv === '-' ? !s.who : s.who === S.drv)) &&
    (S.st === 'all' || (S.st === 'late' ? s.late : S.st === 'nodrv' ? s.nodrv : s.type !== 'acc' && s.state === S.st)));
  const cnt = { all: svc.length, todo: svc.filter(s => s.state === 'todo').length, doing: svc.filter(s => s.state === 'doing').length, done: svc.filter(s => s.state === 'done').length, late: svc.filter(s => s.late).length, nodrv: svc.filter(s => s.nodrv).length };
  const next = !admin && d.day === d.today ? all.find(s => s.state === 'todo') : null;
  let h = `<header class="top"><img src="/assets/logo-v2.png" alt="Sabor Voyage" width="62" height="32"><div class="dn"><button data-day="-1" aria-label="‹">‹</button><div class="dd"><b>${esc(fmtDay(d.day))}</b>${d.day === d.today ? `<small>${esc(T('today'))}</small>` : `<button class="lk" data-day="0">${esc(T('today'))}</button>`}</div><button data-day="1" aria-label="›">›</button></div>
    <button class="mb" data-tab="msg" aria-label="${esc(T('messages'))}">✉${d.unread ? `<em>${d.unread}</em>` : ''}</button><button class="mb" data-menu aria-label="Menu">⋮</button></header>`;
  if (S.menu) h += `<div class="menu"><div class="who2">${esc(d.me.name)}</div><div class="lgs">${LANGS.map(l => `<button data-lang="${l}" class="${l === LANG ? 'on' : ''}">${l.toUpperCase()}</button>`).join('')}</div>${S.installEv ? `<button class="bt s" data-install>${esc(T('install'))}</button>` : ''}<button class="bt s ghost" data-logout>${esc(T('logout'))}</button></div>`;
  h += '<main class="wrap">';
  if (S.offline) h += `<p class="bn off">${esc(T('offline'))}</p>`;
  if (S.push !== 'granted' && S.push !== 'denied' && 'Notification' in window) h += `<div class="bn"><div><b>${esc(T('notif_ask'))}</b><br><small>${esc(T('notif_why'))}</small></div><button class="bt s" data-push>${esc(T('notif_ask'))}</button></div>`;
  if (S.push === 'denied') h += `<p class="bn off">${esc(T('notif_off'))}</p>`;
  if (S.tab === 'msg') {
    h += `<button class="lk back" data-tab="day">‹ ${esc(T('today'))}</button><h2 class="h2">${esc(T('messages'))}</h2>`;
    h += S.msgs.length ? S.msgs.map(m => `<div class="msg ${m.read ? '' : 'new'}" ${m.ev ? `data-go="${esc(m.ev)}"` : ''}><b>${esc(m.title)}</b>${m.body ? `<p>${esc(m.body)}</p>` : ''}<small>${esc(m.from ? m.from + ' · ' : '')}${esc(new Date(m.at.replace(' ', 'T') + 'Z').toLocaleString(LANG === 'ar' ? 'ar-MA-u-nu-latn' : LANG, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: 'Africa/Casablanca' }))}</small></div>`).join('') : `<p class="no">${esc(T('no_msgs'))}</p>`;
    root.innerHTML = h + '</main><div id="toast" class="toast"></div>'; return;
  }
  if (admin) {
    const tile = (k, cls) => `<button class="tile ${cls} ${S.st === k ? 'on' : ''}" data-st="${k}"><b>${cnt[k]}</b><span>${esc(T(k === 'all' ? 'total' : k))}</span></button>`;
    h += `<div class="tiles">${tile('all', '')}${tile('todo', 'st-todo')}${tile('doing', 'st-doing')}${tile('done', 'st-done')}</div>`;
    if (cnt.late || cnt.nodrv) h += `<div class="alerts"><b>${esc(T('alerts'))}</b>${cnt.late ? `<button data-st="late">${cnt.late} · ${esc(T('late'))}</button>` : ''}${cnt.nodrv ? `<button data-st="nodrv">${cnt.nodrv} · ${esc(T('nodrv'))}</button>` : ''}</div>`;
    h += `<div class="chips">${['all', 'trf', 'exc', 'acc'].map(k => `<button data-cal="${k}" class="${S.cal === k ? 'on' : ''}">${esc(T(k))}</button>`).join('')}</div>`;
    h += `<select class="flt" data-drv aria-label="${esc(T('driver'))}"><option value="all">${esc(T('driver'))} · ${esc(T('all'))}</option><option value="-"${S.drv === '-' ? ' selected' : ''}>${esc(T('unassigned'))}</option>${d.drivers.map(x => `<option${S.drv === x.name ? ' selected' : ''}>${esc(x.name)}</option>`).join('')}</select>`;
  } else if (next) h += `<p class="nx">${esc(T('next'))} · <b>${esc(next.time || '—')}</b></p>`;
  h += `<div id="list">${list.length ? list.map(s => card(s, d)).join('') : `<p class="no">${esc(T('none'))}</p>`}</div>`;
  if (!admin) h += `<p class="fn">${esc(T('loc_note'))}</p>`;
  root.innerHTML = h + '</main><div id="toast" class="toast"></div>';
  window.scrollTo(0, keep);
  if (S.focus) { const el = document.getElementById('e-' + S.focus); if (el) { el.scrollIntoView({ block: 'center' }); S.focus = null; history.replaceState(null, '', '/app'); } }
}

/* ---------- Événements ---------- */
root.addEventListener('click', async e => {
  const b = e.target.closest('[data-start],[data-finish],[data-day],[data-tab],[data-cal],[data-st],[data-menu],[data-lang],[data-logout],[data-push],[data-install],[data-msg],[data-q],[data-go],[data-iss],[data-ik]');
  if (!b) { if (S.menu && !e.target.closest('.menu')) { S.menu = false; render(); } return; }
  const g = k => b.dataset[k];
  if (g('start') !== undefined) { const pos = await geoOnce(); await act('start', Object.assign({ ev: g('start') }, pos || {})); }
  else if (g('finish') !== undefined) { if (g('confirm') && !confirm(T('confirm_finish'))) return; const pos = await geoOnce(); await act('finish', Object.assign({ ev: g('finish') }, pos || {})); }
  else if (g('day') !== undefined) { const n = +g('day'); await load(n === 0 ? S.data.today : addDays(S.day, n)); }
  else if (g('tab') !== undefined) { S.tab = g('tab'); if (S.tab === 'msg') { await loadMsgs(); api('read', {}).then(() => { S.data.unread = 0; }).catch(() => {}); } render(); }
  else if (g('cal') !== undefined) { S.cal = g('cal'); render(); }
  else if (g('st') !== undefined) { S.st = S.st === g('st') ? 'all' : g('st'); render(); }
  else if (b.hasAttribute('data-menu')) { S.menu = !S.menu; render(); }
  else if (g('lang') !== undefined) { LANG = g('lang'); localStorage.setItem('sv_lang', LANG); if (S.data) { api('lang', { lang: LANG }).catch(() => {}); render(); } else renderLogin(); }
  else if (b.hasAttribute('data-logout')) { await api('logout', {}).catch(() => {}); S.data = null; S.menu = false; renderLogin(); }
  else if (b.hasAttribute('data-push')) await subscribePush(true);
  else if (b.hasAttribute('data-install')) { const ev = S.installEv; S.installEv = null; S.menu = false; if (ev) { ev.prompt(); await ev.userChoice.catch(() => {}); } S.data ? render() : renderLogin(); }
  else if (g('msg') !== undefined) { S.open[g('msg')] = !S.open[g('msg')]; render(); }
  else if (g('q') !== undefined) { const i = b.closest('form').t; i.value = g('q'); i.focus(); }
  else if (g('iss') !== undefined) { S.iss[g('iss')] = !S.iss[g('iss')]; render(); }
  else if (g('ik') !== undefined) { S.ik[b.dataset.ev] = g('ik'); render(); }
  else if (g('go') !== undefined) { S.tab = 'day'; S.focus = g('go'); render(); }
});
root.addEventListener('change', async e => {
  const t = e.target;
  if (t.dataset.assign !== undefined) await act('assign', { ev: t.dataset.assign, who: t.value });
  else if (t.dataset.time !== undefined) await act('time', { ev: t.dataset.time, time: t.value });
  else if (t.hasAttribute('data-drv')) { S.drv = t.value; render(); }
});
root.addEventListener('submit', async e => {
  const fi = e.target.closest('[data-if]');
  if (fi) { e.preventDefault(); const ev = fi.dataset.if; if (!S.ik[ev]) return toast(T('pick_kind')); try { await api('issue', { ev, d: S.day, kind: S.ik[ev], text: fi.t.value }); S.iss[ev] = false; S.ik[ev] = null; toast(T('issue_sent')); render(); } catch (x) { toast(x.msg || T('err')); } return; }
  const f = e.target.closest('[data-mf]'); if (!f) return; e.preventDefault();
  const ev = f.dataset.mf, text = f.t.value.trim(); if (!text) return;
  try { await api('msg', { ev, d: S.day, text }); S.open[ev] = false; toast(T('sent')); render(); } catch (x) { toast(x.msg || T('err')); }
});
window.addEventListener('beforeinstallprompt', e => { e.preventDefault(); S.installEv = e; if (!S.data && $('#lf') && !$('#lf').u.value && !$('#lf').p.value) renderLogin(); });
window.addEventListener('appinstalled', () => { S.installEv = null; if (!S.data) renderLogin(); });
document.addEventListener('visibilitychange', () => { if (!document.hidden && S.data) load(); });
setInterval(() => { if (!document.hidden && S.data && S.tab === 'day' && !document.querySelector('.mf input:focus')) load(); }, 15000);
navigator.serviceWorker?.addEventListener('message', e => { if (e.data?.go) { S.focus = e.data.go; S.tab = 'day'; load(e.data.day); } });

async function boot() {
  setDir();
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});
  S.push = 'Notification' in window ? Notification.permission : 'default';
  const dd = new URLSearchParams(location.search).get('d');
  try { await load(dd || undefined); } catch (e) {}
  if (!S.data) { if (!root.innerHTML) renderLogin(); return; }
  if (Notification.permission === 'granted') subscribePush(false);
}
boot();
})();
