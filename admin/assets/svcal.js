/* Sabor Voyage · calendrier commun (application, calendrier d'équipe, administration).
   Une seule pièce : mois, semaine et jour, avec une fiche complète par réservation. Aucune dépendance.
     const cal = SVCal.mount(el, { lang, date, view, load(from, to) -> Promise<[réservations]>, actions(ev) -> html, onAction(nom, ev, bouton), ... });
     cal.refresh()  recharge ; cal.repaint()  redessine la fiche ouverte ; cal.go(date, vue) ; cal.open(id) ; cal.close()
     SVCal.card(ev, { lang, actions })  la fiche seule, en HTML.
   Filtre actif (semaine et mois) : les services écartés restent à leur place, voilés, avec le décompte « 2 sur 14 · 12 masquées » et « Tout afficher ».
     filter(e)  filtre propre à la page ; filterVeils: true  le voile et le compte aussi (sinon ce qu'il écarte disparaît) ; onClearFilters()  appelé par « Tout afficher ».
     fx: null  revient au filtre qui masque ; dh: null  revient au titre de jour simple.
   Une réservation : { id, ref, kc, ext, date, time, min, client, phone, email, pax, from, to, label, hotel, slot, vehicle, flight, seats, sign, nights, note, lang, who, whoc, state, log:[{f,old,new,by,at}], total, paid, rest, mod:{ st:'wait'|'done'|'no', label, ask:{date,time} } }
   Les montants ne s'affichent que si le serveur les a envoyés : les droits se décident là-bas, jamais ici. */
(function () {
  'use strict';
  var KINDS = { ville: '#2F6FB0', depart: '#2E8B57', arrive: '#C0392B', chauf: '#4A4A4A', exc: '#7A4FA3', ci: '#C9A27A', co: '#6B4A2B' };
  var ORDER = ['ville', 'depart', 'arrive', 'chauf', 'exc', 'ci', 'co'];
  var LANGS = ['fr', 'en', 'es', 'ar'];
  var X = {
    ville: ['En ville', 'City', 'Ciudad', 'داخل المدينة'], depart: ['Départ', 'Departure', 'Salida', 'مغادرة'], arrive: ['Arrivée', 'Arrival', 'Llegada', 'وصول'],
    chauf: ['Chauffeur privé', 'Private driver', 'Chófer privado', 'سائق خاص'], exc: ['Excursion', 'Excursion', 'Excursión', 'رحلة'], ci: ['Check-in', 'Check-in', 'Check-in', 'تسجيل الدخول'], co: ['Check-out', 'Check-out', 'Check-out', 'تسجيل الخروج'],
    ptn_d: ['Déléguée', 'Delegated', 'Delegada', 'مُفوَّضة'], ptn_th: ['à un tiers', 'to a third party', 'a un tercero', 'لطرف ثالث'], ptn_ok: ['acceptée', 'accepted', 'aceptada', 'مقبولة'], ptn_wait: ['en attente', 'waiting', 'en espera', 'في الانتظار'], ptn_no: ['Partenaire sans réponse', 'No reply from partner', 'Partner sin respuesta', 'الشريك لم يُجب'],
    ext: ['Externe', 'External', 'Externa', 'خارجي'], extb: ['Réservation externe, saisie par l\'équipe', 'External booking, entered by the team', 'Reserva externa, introducida por el equipo', 'حجز خارجي أدخله الفريق'],
    month: ['Mois', 'Month', 'Mes', 'شهر'], week: ['Semaine', 'Week', 'Semana', 'أسبوع'], day: ['Jour', 'Day', 'Día', 'يوم'], sv1: ['service', 'service', 'servicio', 'خدمة'], sv2: ['services', 'services', 'servicios', 'خدمات'], all: ['Tout afficher', 'Show all', 'Mostrar todo', 'عرض الكل'],
    fcount: ['%n sur %t · %h %s', '%n of %t · %h %s', '%n de %t · %h %s', '%n من %t · %h %s'], fmask1: ['masquée', 'hidden', 'oculta', 'مخفية'], fmask2: ['masquées', 'hidden', 'ocultas', 'مخفية'],
    fzero: ['Aucun de ce type · %h masquées', 'None of this type · %h hidden', 'Ninguno de este tipo · %h ocultas', 'لا شيء من هذا النوع · %h مخفية'], fnone: ['Filtre actif · rien sur cette période', 'Filter on · nothing in this period', 'Filtro activo · nada en este periodo', 'فلتر نشط · لا شيء في هذه الفترة'], today: ['Aujourd\'hui', 'Today', 'Hoy', 'اليوم'],
    prev: ['Précédent', 'Previous', 'Anterior', 'السابق'], next: ['Suivant', 'Next', 'Siguiente', 'التالي'], close: ['Fermer', 'Close', 'Cerrar', 'إغلاق'],
    none: ['Rien ce jour', 'Nothing this day', 'Nada este día', 'لا شيء في هذا اليوم'], nonew: ['Rien cette semaine', 'Nothing this week', 'Nada esta semana', 'لا شيء هذا الأسبوع'], notime: ['Sans heure', 'No time', 'Sin hora', 'بدون وقت'], more: ['autres', 'more', 'más', 'أخرى'],
    err: ['Calendrier indisponible. Vérifiez la connexion.', 'Calendar unavailable. Check the connection.', 'Calendario no disponible. Revisa la conexión.', 'التقويم غير متاح. تحقق من الاتصال.'], retry: ['Réessayer', 'Try again', 'Reintentar', 'إعادة المحاولة'],
    client: ['Client', 'Client', 'Cliente', 'العميل'], pax: ['Personnes', 'People', 'Personas', 'الأشخاص'], phone: ['Téléphone', 'Phone', 'Teléfono', 'الهاتف'], email: ['E-mail', 'Email', 'Correo', 'البريد'], vehicle: ['Véhicule', 'Vehicle', 'Vehículo', 'المركبة'],
    flight: ['Vol', 'Flight', 'Vuelo', 'الرحلة الجوية'], seats: ['Sièges enfant', 'Child seats', 'Sillas infantiles', 'مقاعد الأطفال'], sign: ['Pancarte', 'Name sign', 'Cartel', 'اللافتة'], stay: ['Logement', 'Stay', 'Alojamiento', 'الإقامة'], nights: ['Nuits', 'Nights', 'Noches', 'الليالي'],
    pick: ['Prise en charge', 'Pick-up', 'Recogida', 'مكان الالتقاء'], slot: ['Créneau', 'Time slot', 'Horario', 'الفترة'], lang: ['Langue', 'Language', 'Idioma', 'اللغة'], who: ['Chauffeur', 'Driver', 'Chófer', 'السائق'], nowho: ['À attribuer', 'To assign', 'Por asignar', 'بانتظار التعيين'],
    note: ['Note', 'Note', 'Nota', 'ملاحظة'], log: ['Modifications', 'Changes', 'Cambios', 'التعديلات'], total: ['Total', 'Total', 'Total', 'المجموع'], paid: ['Payé', 'Paid', 'Pagado', 'المدفوع'], rest: ['À encaisser', 'To collect', 'Por cobrar', 'للتحصيل'],
    now: ['Date actuelle', 'Current date', 'Fecha actual', 'التاريخ الحالي'], ask: ['Date demandée', 'Requested date', 'Fecha pedida', 'التاريخ المطلوب'], asked: ['Demandé', 'Requested', 'Pedido', 'مطلوب'],
    l_addr: ['Adresse', 'Address', 'Dirección', 'العنوان'], l_day: ['Jour', 'Day', 'Día', 'اليوم'], l_time: ['Heure', 'Time', 'Hora', 'الوقت'], l_pax: ['Personnes', 'People', 'Personas', 'الأشخاص'], l_note: ['Note', 'Note', 'Nota', 'ملاحظة'],
    third: ['Géré par un tiers', 'Third party', 'Por terceros', 'طرف ثالث'],
    s_doing: ['En cours', 'In progress', 'En curso', 'جارية'], s_done: ['Terminé', 'Finished', 'Terminado', 'منتهية']
  };
  var LOC = { fr: 'fr-FR', en: 'en-GB', es: 'es-ES', ar: 'ar-MA-u-nu-latn' };
  function tr(k, l) { var a = X[k], i = LANGS.indexOf(l); return a ? a[i < 0 ? 0 : i] : k; }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function pd(s) { return new Date(s + 'T12:00:00Z'); }
  function add(s, n) { var d = pd(s); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); }
  function monday(s) { return add(s, -((pd(s).getUTCDay() + 6) % 7)); }
  function fmt(s, l, o) { o.timeZone = 'UTC'; return pd(s).toLocaleDateString(LOC[l] || LOC.fr, o); }
  function cap(s) { return s.charAt(0).toLocaleUpperCase() + s.slice(1); }
  function mins(t) { return /^\d\d:\d\d$/.test(t || '') ? +t.slice(0, 2) * 60 + +t.slice(3) : null; }
  function hm(m) { return ('0' + Math.floor(m / 60) % 24).slice(-2) + ':' + ('0' + m % 60).slice(-2); }
  function maNow() { var p = {}; new Intl.DateTimeFormat('en-GB', { timeZone: 'Africa/Casablanca', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(new Date()).forEach(function (x) { p[x.type] = x.value; }); return { d: p.year + '-' + p.month + '-' + p.day, m: +p.hour * 60 + +p.minute }; }
  function kc(e) { return KINDS[e.kc] ? e.kc : 'ville'; }
  function place(s) { return String(s || '').replace(/^Aéroport (de )?(Marrakech[- ]Menara|RAK)$/i, 'Aéroport RAK'); }
  function isRide(e) { var k = kc(e); return k === 'ville' || k === 'depart' || k === 'arrive'; }
  function title(e) { return isRide(e) ? place(e.from) + ' → ' + place(e.to) : kc(e) === 'chauf' ? place(e.from) : (e.label || place(e.from)); }
  /* Ce qui distingue le mieux la réservation dans un petit espace */
  function brief(e) { var k = kc(e); return k === 'arrive' ? place(e.to) : isRide(e) || k === 'chauf' ? place(e.from) : (e.label || ''); }

  /* ---------- Fiche d'une réservation ---------- */
  function row(k, v, l) { return v || v === 0 ? '<div><dt>' + esc(tr(k, l)) + '</dt><dd>' + v + '</dd></div>' : ''; }
  /* Chauffeur : toute la ligne s'ouvre d'un doigt quand la personne peut attribuer (o.assign) ; sinon, simple texte. Le serveur revérifie. */
  function whoRow(e, o, stay, l) {
    var can = typeof o.assign === 'function' ? o.assign(e) : o.assign;
    var v = e.who ? '<span class="svc-who" style="--w:' + esc(e.whoc || '#555') + '">' + esc(e.who) + '</span>' : stay && !can ? '' : '<span class="svc-un">' + esc(tr(e.end_how === 'third' ? 'third' : 'nowho', l)) + '</span>';
    return can ? '<div class="svc-wr"><dt>' + esc(tr('who', l)) + '</dt><dd><button type="button" class="svc-wb" data-act="assign">' + v + '<i aria-hidden="true">' + (e.who ? '···' : '+') + '</i></button></dd></div>' : row('who', v, l);
  }
  function card(e, o) {
    o = o || {}; var l = o.lang || 'fr', k = kc(e), stay = k === 'ci' || k === 'co', h;
    var when = e.date ? cap(fmt(e.date, l, { weekday: 'long', day: 'numeric', month: 'long' })) : '';
    h = '<article class="svc-card" style="--k:' + KINDS[k] + '"><header><span class="svc-tag">' + esc(tr(k, l)) + '</span>' + (e.ext ? '<span class="svc-dcr">' + esc(tr('ext', l)) + '</span>' : '')
      + (e.mod ? '<span class="svc-st st-' + esc(e.mod.st) + '">' + esc(e.mod.label || '') + '</span>' : e.state === 'doing' || e.state === 'done' ? '<span class="svc-st st-' + (e.state === 'done' ? 'done' : 'on') + '">' + esc(tr(e.end_how === 'third' ? 'third' : 's_' + e.state, l)) + '</span>' : '')
      + '<span class="svc-ref">' + esc(e.ref || '') + '</span></header>';
    if (e.ext) h += '<p class="svc-extb">' + esc(tr('extb', l)) + '</p>';
    h += ptnTag(e, l, 'p');
    h += '<div class="svc-when"><b' + (!e.time && e.slot ? ' class="tx"' : '') + '>' + esc(e.time || e.slot || tr('notime', l)) + '</b><span>' + esc(when) + '</span></div>';
    if (e.mod && e.mod.st === 'wait' && e.mod.ask && e.mod.ask.date) h += '<div class="svc-swap"><div><small>' + esc(tr('now', l)) + '</small><b>' + esc(cap(fmt(e.date, l, { weekday: 'short', day: 'numeric', month: 'short' }))) + '</b>' + (e.time ? '<b class="t">' + esc(e.time) + '</b>' : '') + '</div><i aria-hidden="true">→</i><div class="ask"><small>' + esc(tr('ask', l)) + '</small><b>' + esc(cap(fmt(e.mod.ask.date, l, { weekday: 'short', day: 'numeric', month: 'short' }))) + '</b>' + (e.mod.ask.time ? '<b class="t">' + esc(e.mod.ask.time) + '</b>' : '') + '</div></div>';
    if (isRide(e)) h += '<ol class="svc-route"><li>' + esc(e.from || '') + '</li><li>' + esc(e.to || '') + '</li></ol>';
    else if (k === 'chauf') h += '<ol class="svc-route one"><li>' + esc(e.from || '') + '</li></ol>' + (e.to ? '<p class="svc-sub">' + esc(String(e.to).replace(/^Chauffeur privé · /, '')) + '</p>' : '');
    else h += '<h3 class="svc-h">' + esc(e.label || '') + '</h3>';
    var a = typeof o.actions === 'function' ? o.actions(e) : (o.actions || ''), acts = a ? '<footer class="svc-acts">' + a + '</footer>' : '';
    if (o.top) h += acts;   // direction : les gestes tout de suite sous le trajet, le détail ensuite
    var tel = String(e.phone || '').replace(/[^\d+]/g, '');
    h += '<dl class="svc-dl">' + row('client', esc(e.client || ''), l) + row('pax', e.pax ? esc(e.pax) : '', l)
      + row('phone', tel ? '<a href="tel:' + esc(tel) + '" dir="ltr">' + esc(e.phone) + '</a>' : '', l) + row('email', e.email ? '<a href="mailto:' + esc(e.email) + '">' + esc(e.email) + '</a>' : '', l)
      + (stay ? row('nights', e.nights ? esc(e.nights) : '', l) : row('pick', k === 'exc' ? esc(e.hotel || '') : '', l) + row('slot', e.time ? esc(e.slot || '') : '', l) + row('vehicle', esc(e.vehicle || ''), l) + row('flight', esc(e.flight || ''), l) + row('seats', e.seats ? esc(e.seats) : '', l) + row('sign', esc(e.sign || ''), l))
      + row('lang', e.lang ? esc(String(e.lang).toUpperCase()) : '', l)
      + (o.who === false ? '' : whoRow(e, o, stay, l)) + '</dl>';
    if (e.total || e.paid || e.rest) h += '<dl class="svc-money">' + row('total', esc(e.total || ''), l) + row('paid', esc(e.paid || ''), l) + (e.rest ? '<div class="due"><dt>' + esc(tr('rest', l)) + '</dt><dd>' + esc(e.rest) + '</dd></div>' : '') + '</dl>';
    if (e.note) h += '<p class="svc-note"><small>' + esc(tr('note', l)) + '</small>' + esc(e.note) + '</p>';
    if ((e.log || []).length) h += '<section class="svc-log"><small>' + esc(tr('log', l)) + '</small><ul>' + e.log.map(function (x) { return '<li><b>' + esc(tr('l_' + x.f, l)) + '</b> ' + (x.old ? '<s>' + esc(x.old) + '</s> → ' : '') + '<em>' + esc(x.new) + '</em><span>' + esc(x.by || '') + (x.at ? ' · ' + esc(String(x.at).slice(8, 10) + '/' + String(x.at).slice(5, 7) + ' ' + String(x.at).slice(11, 16)) : '') + '</span></li>'; }).join('') + '</ul></section>';
    return h + (o.top ? '' : acts) + '</article>';
  }

  function ptnTag(e, l, el) { if (!e.ptn) return ''; var st = e.ptn.st, w = e.ptn.who ? ' · ' + esc(e.ptn.who) : ''; return '<' + el + ' class="svc-ptn ' + esc(st) + '">' + (st === 'no' ? esc(tr('ptn_no', l)) + w : esc(tr('ptn_d', l)) + w + ' · ' + esc(tr('ptn_' + st, l))) + '</' + el + '>'; }
  function stCls(e) { return (e.ext ? ' ext' : '') + (e.ptn ? ' ptn ptn-' + e.ptn.st : '') + (e.ghost ? ' ghost' : '') + (e.state === 'done' ? ' fin' : '') + (e.mod && e.mod.st === 'wait' ? ' wait' : '') + (e.dim ? ' dim' : ''); }
  /* Ligne de liste : heure, type, trajet, client ; à droite le chauffeur, ou un avis (o.chip) */
  function listItem(e, o, sel) {
    var l = o.lang || 'fr', k = kc(e), people = { en: 'people', ar: 'أشخاص' }[l] || 'pers.', chip = o.chip ? o.chip(e) : '';
    return '<button type="button" class="svc-i' + stCls(e) + (sel ? ' sel' : '') + '" data-ev="' + esc(e.id) + '" style="--k:' + KINDS[k] + '"><time>' + esc(e.time || '—') + '</time><span class="svc-im"><small>' + esc(tr(k, l)) + (e.ext ? '<i class="svc-dcr">' + esc(tr('ext', l)) + '</i>' : '') + (e.ghost ? '<i class="svc-dcr as">' + esc(tr('asked', l)) + '</i>' : '') + ptnTag(e, l, 'i') + chip + '</small><b>' + (isRide(e) ? '<u>' + esc(place(e.from)) + '</u><u class="to">' + esc(place(e.to)) + '</u>' : esc(title(e))) + '</b><span>' + esc([e.client, e.pax ? e.pax + ' ' + people : '', e.flight].filter(Boolean).join(' · ')) + '</span></span>'
      + (o.who === false ? '' : e.who ? '<span class="svc-av" style="--w:' + esc(e.whoc || '#555') + '" title="' + esc(e.who) + '">' + esc(e.who.charAt(0).toUpperCase()) + '</span>' : k === 'ci' || k === 'co' ? '' : '<span class="svc-av un" title="' + esc(tr('nowho', l)) + '">?</span>') + '</button>';
  }
  function calm() { return matchMedia('(prefers-reduced-motion: reduce)').matches; }

  /* ---------- Feuille : monte du bas sur téléphone, panneau latéral sur ordinateur ---------- */
  function sheet(host, o) {
    var w = document.createElement('div'), on = false, last = null, back = null, timer = 0; o = o || {};
    w.className = 'svc-ov' + (o.cls ? ' ' + o.cls : ''); w.hidden = true;
    w.innerHTML = '<div class="svc-bg" data-shx></div><aside class="svc-sh" role="dialog" aria-modal="true" tabindex="-1"><div class="svc-grab" aria-hidden="true"></div><button type="button" class="svc-x" data-shx aria-label="' + esc(tr('close', o.lang)) + '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button><div class="svc-in"></div></aside>';
    host.appendChild(w);
    var sh = w.querySelector('.svc-sh'), box = w.querySelector('.svc-in');
    function set(html, force) {
      if (last === html) return; var a = document.activeElement;
      if (!force && box.contains(a) && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName)) return;
      var t = sh.scrollTop; box.innerHTML = html; last = html; sh.scrollTop = t;
    }
    function show(html, label, from) {
      clearTimeout(timer); if (from) back = from; last = null; set(html, true); sh.scrollTop = 0; if (label) sh.setAttribute('aria-label', label);
      if (!on) { on = true; w.hidden = false; void w.offsetWidth; w.classList.add('on'); }
      try { sh.focus({ preventScroll: true }); } catch (x) {}
    }
    function hide(silent) {
      if (!on) return; on = false; w.classList.remove('on'); sh.style.transform = '';
      timer = setTimeout(function () { w.hidden = true; box.innerHTML = ''; last = null; }, 300);
      if (back && document.contains(back)) try { back.focus({ preventScroll: true }); } catch (x) {} back = null;
      if (!silent && o.onClose) o.onClose();
    }
    w.addEventListener('click', function (x) { if (x.target.closest('[data-shx]')) { x.stopPropagation(); hide(); } });
    function key(x) {
      if (!on || (document.querySelectorAll('.svc-ov.on').length > 1 && !o.top)) return;
      if (x.key === 'Escape') { x.stopImmediatePropagation(); hide(); return; }
      if (x.key !== 'Tab') return;
      var f = sh.querySelectorAll('a[href],button:not([disabled]),input,select,textarea'), a = f[0], z = f[f.length - 1], c = document.activeElement;
      if (x.shiftKey && (c === a || c === sh)) { x.preventDefault(); z.focus(); } else if (!x.shiftKey && c === z) { x.preventDefault(); a.focus(); }
    }
    document.addEventListener('keydown', key, true);
    /* au doigt : tirer la feuille vers le bas la ferme */
    var y0 = null, dy = 0;
    sh.addEventListener('touchstart', function (x) { y0 = sh.scrollTop <= 0 && !matchMedia('(min-width:900px)').matches && !x.target.closest('input,textarea,select') ? x.touches[0].clientY : null; dy = 0; }, { passive: true });
    sh.addEventListener('touchmove', function (x) { if (y0 === null) return; dy = x.touches[0].clientY - y0; if (dy > 0 && sh.scrollTop <= 0) { sh.style.transition = 'none'; sh.style.transform = 'translateY(' + dy + 'px)'; } }, { passive: true });
    function end() { if (y0 === null) return; y0 = null; sh.style.transition = ''; sh.style.transform = ''; if (dy > 90) hide(); }
    sh.addEventListener('touchend', end, { passive: true }); sh.addEventListener('touchcancel', function () { dy = 0; end(); }, { passive: true });
    return { show: show, set: set, hide: hide, box: box, get on() { return on; }, destroy: function () { clearTimeout(timer); document.removeEventListener('keydown', key, true); w.remove(); } };
  }

  /* ---------- Voies : réservations simultanées côte à côte ---------- */
  function lanes(list, cap) {
    var ev = list.map(function (e) { var a = mins(e.time); return { e: e, a: a, b: Math.min(1440, a + Math.max(30, +e.min || (kc(e) === 'exc' ? 120 : 45))) }; }).sort(function (x, y) { return x.a - y.a || y.b - x.b; });
    var out = [], grp = [], end = -1;
    function flush() {
      if (!grp.length) return; var ends = [];
      /* avec un filtre, les services éclairés prennent les premières colonnes : ils ne finissent jamais dans le « +N » avant les voilés */
      if (grp.some(function (x) { return x.e.dim; })) grp.sort(function (x, y) { return (x.e.dim ? 1 : 0) - (y.e.dim ? 1 : 0) || x.a - y.a; });
      grp.forEach(function (x) { var i = 0; while (ends[i] !== undefined && ends[i] > x.a) i++; ends[i] = x.b; x.l = i; });
      var n = ends.length;
      if (n > cap) { var hid = grp.filter(function (x) { return x.l >= cap - 1; }); grp = grp.filter(function (x) { return x.l < cap - 1; }); grp.push({ more: hid.length, a: Math.min.apply(null, hid.map(function (x) { return x.a; })), b: Math.max.apply(null, hid.map(function (x) { return x.b; })), l: cap - 1 }); n = cap; }
      grp.forEach(function (x) { x.n = n; out.push(x); }); grp = [];
    }
    ev.forEach(function (x) { if (x.a >= end) { flush(); end = -1; } grp.push(x); end = Math.max(end, x.b); });
    flush(); return out;
  }

  function mount(el, opt) {
    var o = Object.assign({ lang: 'fr', view: null, views: ['day', 'week', 'month'], fx: 'p', dh: 'b' }, opt), id = 'svc' + Math.random().toString(36).slice(2, 7);
    var S = { date: o.date || maNow().d, view: o.view || 'day', ev: [], cache: {}, only: {}, open: null, sig: '', err: false, seq: 0, dead: false };
    if (o.views.indexOf(S.view) < 0) S.view = o.views[0];
    var T = function (k) { return tr(k, o.lang); };
    el.classList.add('svc'); el.setAttribute('dir', o.lang === 'ar' ? 'rtl' : 'ltr');
    el.innerHTML = '<div class="svc-bar"></div><div class="svc-leg"></div><div class="svc-fb" hidden></div><div class="svc-fx" aria-hidden="true"></div><div class="svc-main" tabindex="-1"></div>';
    var $ = function (s) { return el.querySelector(s); }, bar = $('.svc-bar'), leg = $('.svc-leg'), main = $('.svc-main'), fxo = $('.svc-fx'), fb = $('.svc-fb');
    var sh = o.onSelect ? null : sheet(el, { lang: o.lang, onClose: function () { S.open = null; mark(); if (o.onClose) o.onClose(); } });
    var wide = function () { return el.clientWidth >= 720; };

    function span() {
      if (S.view === 'day') return [S.date, S.date];
      if (S.view === 'week') { var m = monday(S.date); return [m, add(m, 6)]; }
      var f = S.date.slice(0, 8) + '01', a = monday(f), b = new Date(Date.UTC(+S.date.slice(0, 4), +S.date.slice(5, 7), 0, 12)).toISOString().slice(0, 10);
      return [a, add(monday(b), 6)];
    }
    function put(node, html) { if (node._h !== html) { node.innerHTML = html; node._h = html; return true; } return false; }
    function pass(e) { return !o.filter || o.filter(e); }
    /* un filtre est-il posé ? couleurs de la légende (jamais en vue Jour) et, avec o.filterVeils, le filtre propre de la page (o.filter) */
    function active() { return S.view !== 'day' && (Object.keys(S.only).length > 0 || (!!o.filterVeils && S.ev.some(function (e) { return !pass(e); }))); }
    function clearAll() { S.only = {}; if (o.onClearFilters) o.onClearFilters(); paint(); }
    function vis() {
      var f = S.view === 'day' ? {} : S.only, on = Object.keys(f).filter(function (k) { return k !== 'ext'; }), veil = !!o.fx && active();
      /* avec un filtre, les services écartés restent à leur place, voilés : on voit ce qui manque. Ce que o.filter écarte disparaît, sauf si la page demande de le voiler aussi (o.filterVeils) */
      return S.ev.filter(function (e) {
        var okc = (!on.length || f[kc(e)]) && (!f.ext || e.ext), okp = pass(e);
        if (!veil) { e.dim = false; return okp && okc; }
        if (!okp && !o.filterVeils) { e.dim = false; return false; }
        e.dim = !(okc && okp); return true;
      });
    }
    /* une demande de changement en attente apparaît aussi à la date demandée */
    function onDay(list, d) {
      var r = []; list.forEach(function (e) { if (e.date === d) r.push(e); var q = e.mod && e.mod.st === 'wait' && e.mod.ask; if (q && q.date && (q.date !== e.date || (q.time && q.time !== e.time)) && q.date === d) r.push(Object.assign({}, e, { ghost: true, date: q.date, time: q.time || e.time })); });
      return r.sort(function (a, b) { return (a.time || '99').localeCompare(b.time || '99') || String(a.id).localeCompare(String(b.id)); });
    }
    function find(i) { return S.ev.filter(function (e) { return e.id === i; })[0]; }

    /* ---------- morceaux ---------- */
    function cls(e) { return stCls(e) + (S.open === e.id ? ' sel' : ''); }
    function label(e) { return (e.time || T('notime')) + ' · ' + T(kc(e)) + ' · ' + title(e) + (e.client ? ' · ' + e.client : '') + (e.ext ? ' · ' + T('ext') : ''); }
    function pill(e) { return '<button type="button" class="svc-p' + cls(e) + '" data-ev="' + esc(e.id) + '" style="--k:' + KINDS[kc(e)] + '" aria-label="' + esc(label(e)) + '"><b>' + esc(e.time || '·') + '</b><span>' + esc(brief(e)) + '</span></button>'; }
    function item(e) { return listItem(e, o, S.open === e.id); }
    function paintBar() {
      var s = span(), l = o.lang, ttl;
      if (S.view === 'month') ttl = cap(fmt(S.date, l, { month: 'long', year: 'numeric' }));
      else if (S.view === 'day') ttl = cap(fmt(S.date, l, wide() ? { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' } : { weekday: 'short', day: 'numeric', month: 'long' }));
      else ttl = s[0].slice(0, 7) === s[1].slice(0, 7) ? pd(s[0]).getUTCDate() + ' – ' + fmt(s[1], l, { day: 'numeric', month: 'long' }) : fmt(s[0], l, { day: 'numeric', month: 'short' }) + ' – ' + fmt(s[1], l, { day: 'numeric', month: 'short' });
      var now = maNow().d, isNow = now >= s[0] && now <= s[1] && (S.view !== 'month' || now.slice(0, 7) === S.date.slice(0, 7));
      var arrow = function (d) { return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + (d < 0 ? 'm15 5-7 7 7 7' : 'm9 5 7 7-7 7') + '"/></svg>'; };
      put(bar, '<h2 aria-live="polite">' + esc(ttl) + '</h2><div class="svc-nav"><button type="button" data-svc="p" aria-label="' + esc(T('prev')) + '">' + arrow(-1) + '</button><button type="button" class="svc-now' + (isNow ? ' on' : '') + '" data-svc="t">' + esc(T('today')) + '</button><button type="button" data-svc="n" aria-label="' + esc(T('next')) + '">' + arrow(1) + '</button></div>'
        + (o.views.length > 1 ? '<div class="svc-seg" role="tablist">' + o.views.map(function (v) { return '<button type="button" role="tab" aria-selected="' + (v === S.view) + '" data-view="' + v + '">' + esc(T(v)) + '</button>'; }).join('') + '</div>' : ''));
    }
    /* un filtre de couleur est actif (semaine et mois seulement) : toute la surface du calendrier change de matière */
    function paintFx() {
      vis(); /* met à jour les services voilés avant de compter */
      var on = active(), k = o.fx && on ? o.fx : '';
      if (k) el.setAttribute('data-fx', k); else el.removeAttribute('data-fx'); if (k && (wide() || !o.dh)) el.setAttribute('data-fxs', '1'); else el.removeAttribute('data-fxs'); if (o.dh) el.setAttribute('data-dh', o.dh); else el.removeAttribute('data-dh'); fb.hidden = !k;
      if (!k) { fb.innerHTML = ''; fb._h = null; fxo._h = null; fxo.innerHTML = ''; return; }
      var sp = span(), t = 0, n = 0; S.ev.forEach(function (e) { if ((!o.filterVeils && !pass(e)) || e.date < sp[0] || e.date > sp[1]) return; t++; if (!e.dim) n++; });
      var h = t - n, none = t > 0 && !n, l = o.lang, w = h === 1 ? 1 : 2;
      var msg = !t ? tr('fnone', l) : none ? tr('fzero', l).replace('%h', h) : tr('fcount', l).replace('%n', n).replace('%t', t).replace('%h', h).replace('%s', tr('fmask' + w, l));
      fb.className = 'svc-fb' + (none ? ' zero' : '');
      put(fb, '<span class="svc-fbd"></span><b>' + esc(msg) + '</b><button type="button" data-svc="x">' + esc(T('all')) + '</button>');
      put(fxo, '<span class="svc-fxg"><i></i><i></i><i></i></span>');
      fxo.style.top = main.offsetTop + 'px';
    }
    /* au premier filtre posé, la vue glisse vers le premier service éclairé (doucement, sauf si « réduire les animations ») */
    function reveal() {
      if (S.view !== 'week' && S.view !== 'month') return;
      var t = main.querySelector('.svc-ag .svc-i:not(.dim), .svc-e:not(.dim), .svc-m + .svc-ag .svc-i:not(.dim)'); if (!t) return;
      var a = t.closest('.svc-ag') || t, y = a.getBoundingClientRect().top - main.getBoundingClientRect().top + main.scrollTop;
      if (y < 8 || Math.abs(y - main.scrollTop) < 4) return;
      if (main.scrollTo) main.scrollTo({ top: y, behavior: calm() ? 'auto' : 'smooth' }); else main.scrollTop = y;
    }
    function paintLeg() {
      var c = {}, x = 0, s = span(); S.ev.forEach(function (e) { if (!pass(e) || e.date < s[0] || e.date > s[1]) return; c[kc(e)] = (c[kc(e)] || 0) + 1; if (e.ext) x++; });
      var ks = (o.kinds || ORDER).filter(function (k) { return ORDER.indexOf(k) >= 0; });
      var day = S.view === 'day'; leg.classList.toggle('info', day);
      put(leg, ks.map(function (k) { return '<button type="button" data-k="' + k + '"' + (day ? ' tabindex="-1" aria-disabled="true"' : '') + ' class="' + (c[k] ? '' : 'nil') + '" aria-pressed="' + (!day && !!S.only[k]) + '" style="--k:' + KINDS[k] + '"><i></i>' + esc(T(k)) + (c[k] ? '<em>' + c[k] + '</em>' : '') + '</button>'; }).join('')
        + '<button type="button" data-k="ext"' + (day ? ' tabindex="-1" aria-disabled="true"' : '') + ' class="xt' + (x ? '' : ' nil') + '" aria-pressed="' + (!day && !!S.only.ext) + '"><i></i>' + esc(T('ext')) + (x ? '<em>' + x + '</em>' : '') + '</button>');
    }

    /* ---------- vues ---------- */
    /* un jour de la liste : sans o.dh, le titre classique ; avec o.dh (a, b, c) une présentation éditoriale du jour */
    function dayAg(d, ev, now, cross, plain) {
      if (!o.dh) return '<section class="svc-ag' + (d === now ? ' now' : '') + '"><h3>' + esc(cap(fmt(d, o.lang, { weekday: 'long', day: 'numeric', month: 'long' }))) + (d === now ? '<em>' + esc(T('today')) + '</em>' : '') + '</h3>' + (ev.length ? ev.map(item).join('') : '<p class="svc-no">' + esc(T('none')) + '</p>') + '</section>';
      var t = ev.length, n = ev.filter(function (e) { return !e.dim; }).length, filt = !!o.fx && active();
      var wd = fmt(d, o.lang, { weekday: 'long' }), sh = fmt(d, o.lang, { weekday: 'short' }).replace(/\./g, '').toUpperCase().slice(0, o.lang === 'ar' ? 9 : 3), mo = cross || plain === 'm' ? fmt(d, o.lang, { month: 'short' }).replace(/\./g, '') : '';
      var cnt = !t ? '' : filt ? tr('fcount', o.lang).replace('%n', n).replace('%t', t).replace(' · %h %s', '') : t + ' ' + tr(t === 1 ? 'sv1' : 'sv2', o.lang);
      return '<section class="svc-ag dh' + (d === now ? ' now' : '') + '"><header' + (d === now ? ' aria-current="date"' : '') + '><small>' + esc(sh) + '</small><b>' + pd(d).getUTCDate() + '</b>' + (mo ? '<i>' + esc(mo) + '</i>' : '') + '<span>' + esc(cap(wd)) + (mo ? ' · ' + esc(mo) : '') + '</span><u>' + esc(cnt) + '</u></header><div class="dl">' + (ev.length ? ev.map(item).join('') : '<p class="svc-no">' + esc(T('none')) + '</p>') + '</div></section>';
    }
    function vMonth() {
      var s = span(), L = vis(), now = maNow().d, w = wide(), h = '<div class="svc-m"><div class="svc-wd">', d;
      for (d = 0; d < 7; d++) h += '<span>' + esc(fmt(add(s[0], d), o.lang, { weekday: w ? 'short' : 'narrow' })) + '</span>';
      h += '</div><div class="svc-mg">';
      for (d = s[0]; d <= s[1]; d = add(d, 1)) {
        var ev = onDay(L, d).sort(function (a, b) { return (a.dim ? 1 : 0) - (b.dim ? 1 : 0); }), out = d.slice(0, 7) !== S.date.slice(0, 7), max = 3, hd = ev.filter(function (e) { return e.dim; }).length, vl = hd ? '<u class="svc-vl" title="' + esc(tr('fmask' + (hd === 1 ? 1 : 2), o.lang)) + '">+' + hd + '</u>' : '';
        h += '<div class="svc-d' + (out ? ' out' : '') + (d === now ? ' now' : '') + (d === S.date ? ' sel' : '') + '" data-d="' + d + '"><button type="button" class="svc-dn" data-dn="' + d + '" aria-label="' + esc(fmt(d, o.lang, { weekday: 'long', day: 'numeric', month: 'long' }) + ', ' + ev.length) + '">' + pd(d).getUTCDate() + '</button>';
        if (w) { h += ev.slice(0, ev.length > max ? max - 1 : max).map(pill).join('') + (ev.length > max ? '<button type="button" class="svc-mo" data-dn="' + d + '">+ ' + (ev.length - max + 1) + ' ' + esc(T('more')) + '</button>' : '') + vl; }
        else { var lit = ev.filter(function (e) { return !e.dim; }); h += '<span class="svc-dots">' + lit.slice(0, lit.length > 4 ? 3 : 4).map(function (e) { return '<i class="' + (e.ext ? 'ext' : '') + '" style="--k:' + KINDS[kc(e)] + '"></i>'; }).join('') + (lit.length > 4 ? '<u>+' + (lit.length - 3) + '</u>' : '') + vl + '</span>'; }
        h += '</div>';
      }
      h += '</div></div>';
      if (!w) { var sel = onDay(L, S.date); h += o.dh ? dayAg(S.date, sel, maNow().d, false) : '<div class="svc-ag"><h3>' + esc(cap(fmt(S.date, o.lang, { weekday: 'long', day: 'numeric', month: 'long' }))) + '</h3>' + (sel.length ? sel.map(item).join('') : '<p class="svc-no">' + esc(T('none')) + '</p>') + '</div>'; }
      return h;
    }
    function vAgenda() {
      var s = span(), L = vis(), now = maNow().d, h = '', d;
      var cross = s[0].slice(0, 7) !== s[1].slice(0, 7);
      for (d = s[0]; d <= s[1]; d = add(d, 1)) { var ev = onDay(L, d); if (ev.length || d === now) h += dayAg(d, ev, now, cross); }
      return h || '<p class="svc-no big">' + esc(T('nonew')) + '</p>';
    }
    function vGrid() {
      var s = span(), L = vis(), now = maNow(), cols = [], d, PX = 52;
      if (S.view === 'week') for (d = s[0]; d <= s[1]; d = add(d, 1)) { (function (x) { cols.push({ d: x, ev: onDay(L, x), h: '<button type="button" data-dn="' + x + '" class="svc-ch' + (x === now.d ? ' now' : '') + '"><span>' + esc(fmt(x, o.lang, { weekday: 'short' })) + '</span><b>' + pd(x).getUTCDate() + '</b></button>' }); })(d); }
      else {
        var ev = onDay(L, S.date), ppl = o.people ? o.people() : null;
        if (ppl && ppl.length) {
          var names = ppl.map(function (p) { return p.name; });
          ppl.concat(ev.filter(function (e) { return e.who && names.indexOf(e.who) < 0; }).reduce(function (a, e) { if (!a.some(function (z) { return z.name === e.who; })) a.push({ name: e.who, color: e.whoc }); return a; }, [])).forEach(function (p) { cols.push({ d: S.date, ev: ev.filter(function (e) { return e.who === p.name; }), h: '<div class="svc-ch p"><i class="svc-av" style="--w:' + esc(p.color || '#555') + '">' + esc((p.name || '?').charAt(0).toUpperCase()) + '</i><span>' + esc(p.name) + '</span></div>' }); });
          var un = ev.filter(function (e) { return !e.who; });
          if (un.length) cols.unshift({ d: S.date, ev: un, h: '<div class="svc-ch p un"><i class="svc-av un">?</i><span>' + esc(T('nowho')) + '</span></div>' });
        } else cols.push({ d: S.date, ev: ev, h: null });
      }
      var lo = 0, hi = 1440, any = false; /* la journée entière, de 00:00 à 23:00 */
      cols.forEach(function (c) { c.t = c.ev.filter(function (e) { return mins(e.time) !== null; }); c.u = c.ev.filter(function (e) { return mins(e.time) === null; }); if (c.u.length) any = true; c.t.forEach(function (e) { var a = mins(e.time); lo = Math.min(lo, Math.floor(a / 60) * 60); hi = Math.max(hi, Math.min(1440, Math.ceil((a + (+e.min || 45)) / 60) * 60)); }); });
      if (cols.some(function (c) { return c.d === now.d; })) { lo = Math.min(lo, Math.floor(now.m / 60) * 60); hi = Math.max(hi, Math.min(1440, Math.floor(now.m / 60) * 60 + 60)); }
      var H = (hi - lo) / 60 * PX, y = function (m) { return (m - lo) / 60 * PX; }, multi = cols.length > 1;
      var cw = Math.max(0, el.clientWidth - 48) / cols.length, limit = multi ? Math.max(2, Math.floor(Math.max(cw, S.view === 'week' ? 0 : 130) / 58)) : 9;
      var h = '<div class="svc-g' + (multi ? '' : ' solo') + '" data-lo="' + lo + '" style="--n:' + cols.length + ';--min:' + (S.view === 'day' && multi ? '132px' : '0px') + '">';
      if (cols[0].h !== null) h += '<div class="svc-gh"><div class="svc-g0"></div>' + cols.map(function (c) { return c.h; }).join('') + '</div>';
      if (any) h += '<div class="svc-gu"><div class="svc-g0">' + esc(T('notime')) + '</div>' + cols.map(function (c) { return '<div>' + c.u.map(pill).join('') + '</div>'; }).join('') + '</div>';
      h += '<div class="svc-gb" style="height:' + H + 'px;--px:' + PX + 'px"><div class="svc-hr">';
      for (var m = lo; m < hi; m += 60) h += '<span' + (m === lo ? ' class="z"' : '') + ' style="top:' + y(m) + 'px">' + hm(m) + '</span>';
      h += '</div>';
      cols.forEach(function (c) {
        h += '<div class="svc-c' + (c.d === now.d ? ' now' : '') + '">';
        lanes(c.t, limit).forEach(function (x) {
          var pos = 'top:' + (y(x.a) + 1) + 'px;height:' + Math.max(24, y(x.b) - y(x.a) - 2) + 'px;inset-inline-start:calc(' + (x.l / x.n * 100) + '% + 2px);width:calc(' + (100 / x.n) + '% - 4px)';
          if (x.more) { h += '<button type="button" class="svc-e more" data-dn="' + c.d + '" style="' + pos + '">+' + x.more + '</button>'; return; }
          var e = x.e, big = y(x.b) - y(x.a) > 44;
          h += '<button type="button" class="svc-e' + cls(e) + (big ? ' big' : '') + '" data-ev="' + esc(e.id) + '" style="--k:' + KINDS[kc(e)] + ';' + pos + '" aria-label="' + esc(label(e)) + '"><b>' + esc(e.time) + (e.who && S.view === 'week' ? '<i class="svc-dot" style="--w:' + esc(e.whoc || '#555') + '"></i>' : '') + '</b><span>' + esc(multi ? brief(e) : title(e)) + '</span>' + (e.client ? '<small>' + esc(e.client) + (e.pax ? ' · ' + esc(e.pax) + ' p.' : '') + '</small>' : '') + '</button>';
        });
        if (c.d === now.d) h += '<div class="svc-nl" style="top:' + y(now.m) + 'px"></div>';
        h += '</div>';
      });
      return h + '</div></div>';
    }
    function scroller() { return main.scrollHeight > main.clientHeight + 4 && /auto|scroll/.test(getComputedStyle(main).overflowY) ? main : null; }
    /* la grille s'ouvre à la hauteur du premier service ; sans service, à l'heure qu'il est (aujourd'hui) ou à 8 h */
    function anchor() {
      var g = main.querySelector('.svc-g'); if (!g) return;
      var s = span(), ev = vis().filter(function (e) { return e.date >= s[0] && e.date <= s[1] && mins(e.time) !== null; }), n = maNow();
      var m = ev.length ? Math.min.apply(null, ev.map(function (e) { return mins(e.time); })) - 30 : n.d >= s[0] && n.d <= s[1] ? n.m - 60 : 8 * 60;
      main.scrollTop = Math.max(0, (m - +g.dataset.lo) / 60 * 52);
    }
    function paint(dir) {
      if (S.dead) return;
      paintBar(); paintLeg(); paintFx();
      var grid = S.view === 'day' || (S.view === 'week' && wide());
      var body = S.err && !S.ev.length ? '<div class="svc-no big">' + esc(T('err')) + '<button type="button" data-svc="r">' + esc(T('retry')) + '</button></div>' : S.view === 'month' ? vMonth() : grid ? vGrid() : vAgenda();
      var top = main.scrollTop, left = main.scrollLeft;
      if (put(main, body) && dir === undefined) { main.scrollTop = top; main.scrollLeft = left; }
      main.className = 'svc-main v-' + (grid ? 'grid' : S.view);
      if (dir !== undefined) {
        main.scrollLeft = 0; main.scrollTop = 0;
        if (grid) anchor();
        else if (S.view === 'week') { var t = main.querySelector('.svc-ag.now'); if (t && t.offsetTop > 40) main.scrollTop = t.offsetTop - main.offsetTop; }
        move(dir);
      }
    }
    /* transition courte, dans le sens de la navigation ; jamais lors d'une simple mise à jour */
    function move(dir) {
      if (!main.animate || calm()) return;
      var x = dir * (o.lang === 'ar' ? -1 : 1) * 18;
      main.animate([{ opacity: 0, transform: dir ? 'translateX(' + x + 'px)' : 'translateY(6px)' }, { opacity: 1, transform: 'none' }], { duration: 240, easing: 'cubic-bezier(.22,.8,.24,1)' });
    }

    /* ---------- données ---------- */
    function load(dir) {
      var s = span(), key = s.join(), n = ++S.seq, had = S.cache[key];
      if (had) S.ev = had; else if (dir !== undefined) S.ev = S.ev.filter(function (e) { return e.date >= s[0] && e.date <= s[1]; });
      S.pend = dir !== undefined && !had; if (dir !== undefined) paint(dir);
      el.classList.toggle('busy', !had);
      return Promise.resolve(o.load(s[0], s[1])).then(function (ev) {
        ev = ev || []; S.cache[key] = ev; var ks = Object.keys(S.cache); if (ks.length > 12) delete S.cache[ks[0]];
        if (S.dead || n !== S.seq) return;
        el.classList.remove('busy'); S.err = false; S.ev = ev; paint(); if (S.pend) { S.pend = false; anchor(); } repaint();
      }, function () { if (S.dead || n !== S.seq) return; el.classList.remove('busy'); S.err = true; paint(); });
    }

    /* ---------- fiche ---------- */
    function cardOf(e) { return card(e, { lang: o.lang, who: o.who, actions: o.actions, assign: o.assign }); }
    function repaint(force) { if (!S.open || !sh) return; var e = find(S.open); if (e) sh.set(cardOf(e), force); else sh.hide(); }
    function open(i, from) {
      var e = find(i); if (!e) return false;
      S.open = i; mark(); if (o.onSelect) { o.onSelect(e, from); return true; }
      sh.show(cardOf(e), label(e), from); if (o.onOpen) o.onOpen(e); return true;
    }
    function mark() { el.querySelectorAll('[data-ev]').forEach(function (n) { n.classList.toggle('sel', n.dataset.ev === S.open); }); main._h = null; }
    function close() { if (sh) sh.hide(); else { S.open = null; mark(); } }

    /* ---------- événements ---------- */
    function go(d, v, dir) { S.date = d; if (v && o.views.indexOf(v) >= 0) S.view = v; if (S.view === 'day') S.only = {}; if (o.onNav) o.onNav(S.date, S.view); load(dir === undefined ? 0 : dir); }
    function step(n) {
      if (S.view === 'day') return go(add(S.date, n), null, n);
      if (S.view === 'week') return go(add(S.date, 7 * n), null, n);
      var y = +S.date.slice(0, 4), m = +S.date.slice(5, 7) - 1 + n, first = new Date(Date.UTC(y, m, 1, 12)), now = maNow().d, f = first.toISOString().slice(0, 10);
      go(now.slice(0, 7) === f.slice(0, 7) ? now : f, null, n);
    }
    function click(x) {
      var b = x.target.closest('button,[data-d]'); if (!b || !el.contains(b)) return;
      if (sh && sh.box.contains(b)) { var e = find(S.open); if (b.dataset.act && e && o.onAction) o.onAction(b.dataset.act, e, b); return; }
      var a = b.dataset.svc;
      if (a === 'x') clearAll(); else if (a === 'p') step(-1); else if (a === 'n') step(1); else if (a === 'r') load(0);
      else if (a === 't') { var n = maNow().d; go(n, null, n > S.date ? 1 : n < S.date ? -1 : 0); }
      else if (b.dataset.view) { if (b.dataset.view !== S.view) go(S.date, b.dataset.view, 0); }
      else if (b.dataset.k) { if (S.view === 'day') return; var was = Object.keys(S.only).length; if (S.only[b.dataset.k]) delete S.only[b.dataset.k]; else S.only[b.dataset.k] = 1; paint(); if (!was && o.fx) reveal(); }
      else if (b.dataset.ev) { if (b.classList.contains('dim')) clearAll(); else open(b.dataset.ev, b); }
      else if (b.dataset.dn && (wide() || S.view !== 'month')) go(b.dataset.dn, 'day', 0);
      else { var d = b.dataset.dn || b.dataset.d; if (d && !wide() && S.view === 'month') { if (d.slice(0, 7) !== S.date.slice(0, 7)) go(d, null, d > S.date ? 1 : -1); else if (d !== S.date) { S.date = d; paint(); if (o.onNav) o.onNav(d, S.view); var ag = main.querySelector('.svc-ag'); if (ag && ag.animate && !calm()) ag.animate([{ opacity: 0, transform: 'translateY(6px)' }, { opacity: 1, transform: 'none' }], { duration: 200, easing: 'ease-out' }); } } }
    }
    function key(x) {
      if (S.dead || !document.contains(el)) return;
      if (document.querySelector('.svc-ov.on') || /^(INPUT|TEXTAREA|SELECT)$/.test((document.activeElement || {}).tagName) || x.metaKey || x.ctrlKey || x.altKey) return;
      if (x.key === 'ArrowLeft') step(o.lang === 'ar' ? 1 : -1); else if (x.key === 'ArrowRight') step(o.lang === 'ar' ? -1 : 1);
    }
    /* doigt : glisser à gauche / à droite change de période */
    var t0 = null;
    main.addEventListener('touchstart', function (x) { t0 = x.touches.length === 1 && S.view !== 'day' && !main.querySelector('.svc-g') ? [x.touches[0].clientX, x.touches[0].clientY] : null; }, { passive: true });
    main.addEventListener('touchend', function (x) { if (!t0) return; var dx = x.changedTouches[0].clientX - t0[0], dy = x.changedTouches[0].clientY - t0[1]; t0 = null; if (Math.abs(dx) > 60 && Math.abs(dx) > 2 * Math.abs(dy)) step((dx < 0 ? 1 : -1) * (o.lang === 'ar' ? -1 : 1)); }, { passive: true });
    el.addEventListener('click', click); document.addEventListener('keydown', key);
    var lw = wide(), ro = window.ResizeObserver ? new ResizeObserver(function () { var n = wide(); if (n !== lw) { lw = n; paint(0); } }) : null; if (ro) ro.observe(el);
    load(0);
    return {
      refresh: function () { return load(); }, repaint: repaint, go: go, open: function (i) { return open(i); }, close: close,
      get date() { return S.date; }, get view() { return S.view; }, get opened() { return S.open; }, get: find,
      set: function (n) { var l = o.lang; Object.assign(o, n); if (o.lang !== l) { el.setAttribute('dir', o.lang === 'ar' ? 'rtl' : 'ltr'); bar._h = leg._h = main._h = null; } paint(); repaint(); },
      destroy: function () { S.dead = true; document.removeEventListener('keydown', key); el.removeEventListener('click', click); if (ro) ro.disconnect(); if (sh) sh.destroy(); el.innerHTML = ''; el.classList.remove('svc', 'busy'); }
    };
  }
  window.SVCal = { mount: mount, card: card, item: listItem, sheet: sheet, title: title, KINDS: KINDS, ORDER: ORDER, label: function (k, l) { return tr(k, l || 'fr'); } };
})();
