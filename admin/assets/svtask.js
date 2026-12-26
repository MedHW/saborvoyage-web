/* Sabor Voyage · dossier d'un service (application et administration) : ce que le chauffeur a envoyé, étape par étape, et la validation par la direction.
     SVTask.record(dossier, { lang, file(id) -> url })  la fiche en HTML
     SVTask.review(host, { lang, get(ev), act(ev, 'ok'|'back', texte, champs), file(id), onDone })  -> { open(ev, bouton), close() }
     SVTask.item(dossier, lang)  une ligne de liste
   Le serveur décide de ce que chacun reçoit (niveau full / own / car / stage) : rien n'est caché ici. */
(function () {
  'use strict';
  var LANGS = ['fr', 'en', 'es', 'ar'], LOC = { fr: 'fr-FR', en: 'en-GB', es: 'es-ES', ar: 'ar-MA-u-nu-latn' };
  var X = {
    run: ['En cours', 'In progress', 'En curso', 'جارية'], sent: ['À valider', 'To approve', 'Por validar', 'للموافقة'], ok: ['Validé', 'Approved', 'Validado', 'تمت الموافقة'], back: ['Renvoyé', 'Sent back', 'Devuelto', 'أُعيد'],
    docs: ['Documents des clients', 'Guest documents', 'Documentos de los clientes', 'مستندات العملاء'], guest: ['Personne %s', 'Guest %s', 'Persona %s', 'الشخص %s'], wed: ['Acte de mariage', 'Marriage certificate', 'Acta de matrimonio', 'عقد الزواج'], f_docs_gap: ['Document manquant : voir le motif', 'Missing document: see the reason', 'Falta un documento: ver el motivo', 'مستند ناقص: انظر السبب'], f_docs_legacy: ['Documents des clients non demandés (ancienne application)', 'Guest documents not asked (old app)', 'Documentos de clientes no pedidos (app antigua)', 'لم تُطلب مستندات العملاء (تطبيق قديم)'],
    manifest: ['Manifeste', 'Manifest', 'Manifiesto', 'بيان الركاب'], odo_start: ['Compteur au départ', 'Odometer at start', 'Kilometraje inicial', 'العداد عند الانطلاق'], odo_end: ['Compteur à l\'arrivée', 'Odometer at end', 'Kilometraje final', 'العداد عند الوصول'], car: ['Voiture', 'Car', 'Coche', 'السيارة'], road: ['En route', 'On the way', 'En ruta', 'في الطريق'], close: ['Clôture', 'Wrap-up', 'Cierre', 'الإغلاق'], stay: ['Sur place', 'On site', 'En el lugar', 'في المكان'],
    collab: ['Commission collaboration', 'Collaboration commission', 'Comisión de colaboración', 'عمولة التعاون'],
    pay: ['Paiement', 'Payment', 'Pago', 'الدفع'], pay_cash: ['Espèces', 'Cash', 'Efectivo', 'نقدًا'], pay_card: ['Carte (TPE)', 'Card terminal', 'Datáfono (tarjeta)', 'بطاقة (جهاز)'], pay_online: ['Déjà payé en ligne', 'Already paid online', 'Ya pagado online', 'مدفوع عبر الإنترنت'], pay_prior: ['Déjà encaissé', 'Already collected', 'Ya cobrado antes', 'حُصّل سابقًا'], pay_none: ['Rien à encaisser', 'Nothing to collect', 'Nada que cobrar', 'لا شيء للتحصيل'], pay_unpaid: ['Le client n\'a pas payé', 'The client did not pay', 'El cliente no ha pagado', 'لم يدفع العميل'], paydue: ['Il restait %s', '%s was due', 'Faltaban %s', 'كان المتبقي %s'],
    f_paymiss: ['Paiement non déclaré', 'Payment not declared', 'Pago sin declarar', 'لم يُصرَّح بالدفع'], f_unpaid: ['Le client n\'a pas payé', 'The client did not pay', 'El cliente no ha pagado', 'لم يدفع العميل'], f_payshort: ['Encaissé moins que prévu', 'Collected less than due', 'Cobrado menos de lo debido', 'حُصّل أقل من المستحق'],
    km: ['Kilomètres', 'Kilometres', 'Kilómetros', 'الكيلومترات'], exp: ['Frais', 'Expenses', 'Gastos', 'المصاريف'], tip: ['Pourboire', 'Tip', 'Propina', 'الإكرامية'], tipn: ['100 % pour le chauffeur', '100% for the driver', '100 % para el chófer', '100٪ للسائق'], rate: ['Client', 'Client', 'Cliente', 'العميل'], time: ['Durée', 'Duration', 'Duración', 'المدة'],
    oil: ['Huile', 'Oil', 'Aceite', 'الزيت'], battery: ['Batterie', 'Battery', 'Batería', 'البطارية'], brakes: ['Freins', 'Brakes', 'Frenos', 'الفرامل'], adblue: ['AdBlue', 'AdBlue', 'AdBlue', 'AdBlue'], washer: ['Lave-glace', 'Washer fluid', 'Agua del parabrisas', 'سائل الزجاج'], tyres: ['Pneus', 'Tyres', 'Neumáticos', 'الإطارات'], lights: ['Feux', 'Lights', 'Luces', 'الأضواء'],
    c0: ['Bon', 'Good', 'Bien', 'جيد'], c1: ['À surveiller', 'Watch', 'Vigilar', 'للمراقبة'], c2: ['Problème', 'Problem', 'Problema', 'مشكلة'], allgood: ['Tout est bon', 'All good', 'Todo bien', 'كل شيء جيد'],
    fuel: ['Carburant', 'Fuel', 'Combustible', 'الوقود'], parking: ['Parking', 'Parking', 'Parking', 'موقف'], toll: ['Péage', 'Toll', 'Peaje', 'الطريق السيار'], wash: ['Lavage', 'Car wash', 'Lavado', 'الغسيل'], other: ['Autre', 'Other', 'Otro', 'أخرى'],
    f_km_low: ['Compteur inférieur au dernier relevé', 'Lower than the last reading', 'Kilometraje inferior al último', 'العداد أقل من آخر قراءة'], f_km_high: ['Grand écart avec le dernier relevé', 'Big jump from the last reading', 'Gran salto desde el último', 'فرق كبير عن آخر قراءة'], f_km_short: ['Moins que la distance du trajet', 'Less than the trip distance', 'Menos que la distancia del trayecto', 'أقل من مسافة الرحلة'],
    f_km_long: ['Distance bien supérieure au trajet', 'Much longer than the trip', 'Muchos más km que el trayecto', 'مسافة أطول بكثير من الرحلة'], f_far: ['Terminé loin de la destination', 'Finished far from the destination', 'Terminado lejos del destino', 'انتهت بعيدًا عن الوجهة'], f_by_dir: ['Rempli par la direction', 'Filled in by management', 'Rellenado por la dirección', 'ملأته الإدارة'], self_review: ['Une autre personne de la direction doit valider ce service.', 'Another manager must approve this service.', 'Otra persona de la dirección debe validar este servicio.', 'يجب أن يوافق عليه مدير آخر.'], nodriver: ['Aucun chauffeur assigné.', 'No driver assigned.', 'Sin chófer asignado.', 'لا يوجد سائق معيّن.'], f_nopos: ['Position non vérifiée', 'Location not checked', 'Ubicación sin comprobar', 'لم يتم التحقق من الموقع'], f_car: ['Problème sur la voiture', 'Problem with the car', 'Problema en el coche', 'مشكلة في السيارة'], f_noticket: ['Frais sans justificatif', 'Expense without receipt', 'Gasto sin factura', 'مصروف بدون إيصال'], f_dup: ['Photo déjà utilisée', 'Photo already used', 'Foto ya usada', 'صورة مستعملة من قبل'],
    started: ['Commencé', 'Started', 'Comenzado', 'بدأت'], ended: ['Terminé', 'Finished', 'Terminado', 'انتهت'], sentat: ['Envoyé', 'Sent', 'Enviado', 'أُرسل'], late: ['reçu à %s', 'received at %s', 'recibido a las %s', 'وصل في %s'],
    approve: ['Valider le service', 'Approve service', 'Validar servicio', 'الموافقة على الخدمة'], ret: ['Renvoyer au chauffeur', 'Send back to driver', 'Devolver al chófer', 'إعادة إلى السائق'], retq: ['Que faut-il compléter ?', 'What needs completing?', '¿Qué hay que completar?', 'ما الذي يجب إكماله؟'], retgo: ['Renvoyer', 'Send back', 'Devolver', 'إعادة'], cancel: ['Annuler', 'Cancel', 'Cancelar', 'إلغاء'], final: ['La validation est définitive.', 'Approval is final.', 'La validación es definitiva.', 'الموافقة نهائية.'],
    done_ok: ['Service validé', 'Service approved', 'Servicio validado', 'تمت الموافقة'], done_back: ['Renvoyé au chauffeur', 'Sent back to the driver', 'Devuelto al chófer', 'أُعيد إلى السائق'], err: ['Action impossible. Réessayez.', 'Not possible. Try again.', 'No se ha podido. Inténtalo de nuevo.', 'تعذر ذلك. حاول مجددًا.'], loading: ['Chargement…', 'Loading…', 'Cargando…', 'جارٍ التحميل…'], locked: ['Déjà traité par une autre personne.', 'Already handled by someone else.', 'Ya lo ha tratado otra persona.', 'عالجها شخص آخر.'],
    bank_need: ['Indiquez ce que ce service rapporte au chauffeur (Gain du chauffeur, en MAD).', 'Enter what this service earns the driver (Driver earnings, in MAD).', 'Indique lo que gana el chófer con este servicio (Ganancia del chófer, en MAD).', 'أدخل ما تدرّه هذه الخدمة للسائق (ربح السائق بالدرهم).'], bank_bad: ['Montant invalide.', 'Invalid amount.', 'Importe no válido.', 'مبلغ غير صالح.'],
    photo: ['Photo', 'Photo', 'Foto', 'صورة'], pax: ['pers.', 'pax', 'pers.', 'أشخاص'], close_x: ['Fermer', 'Close', 'Cerrar', 'إغلاق'], map: ['Voir sur la carte', 'See on map', 'Ver en el mapa', 'عرض على الخريطة'], noticket: ['sans justificatif', 'no receipt', 'sin factura', 'بدون إيصال'], text: ['Indiquez le motif.', 'Give a reason.', 'Indica el motivo.', 'اذكر السبب.'], by: ['par %s', 'by %s', 'por %s', 'من طرف %s']
  };
  function T(k, l, a) { var r = X[k], i = LANGS.indexOf(l); r = r ? r[i < 0 ? 0 : i] : k; return a === undefined ? r : r.replace('%s', a); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function money(c, cur, l) { return (c / 100).toLocaleString(LOC[l] || LOC.fr, { minimumFractionDigits: c % 100 ? 2 : 0, maximumFractionDigits: 2 }) + ' ' + (cur || 'MAD'); }
  function num(n, l) { return Number(n).toLocaleString(LOC[l] || LOC.fr); }
  function d8(s) { return s ? new Date(s.replace(' ', 'T') + 'Z') : null; }
  function hm(s, l) { return s ? d8(s).toLocaleTimeString(LOC[l] || LOC.fr, { hour: '2-digit', minute: '2-digit', timeZone: 'Africa/Casablanca' }) : ''; }
  function day(s, l) { return new Date(s + 'T12:00:00Z').toLocaleDateString(LOC[l] || LOC.fr, { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' }); }
  function dur(a, b) { var m = Math.max(0, Math.round((d8(b) - d8(a)) / 60000)); return m >= 60 ? Math.floor(m / 60) + ' h ' + ('0' + m % 60).slice(-2) : m + ' min'; }
  function stars(n) { var h = ''; for (var i = 1; i <= 5; i++) h += '<i class="' + (i <= n ? 'on' : '') + '">★</i>'; return '<span class="svt-st" aria-label="' + n + ' / 5">' + h + '</span>'; }
  var last = function (a, k) { for (var i = a.length - 1; i >= 0; i--) if (a[i].kind === k) return a[i]; return null; };
  function title(t) { var s = t.snap || {}, r = t.kind === 'ville' || t.kind === 'depart' || t.kind === 'arrive'; return r ? (s.from || '') + ' → ' + (s.to || '') : t.kind === 'chauf' ? (s.from || '') : (s.label || s.from || ''); }
  function kcol(k) { return ((window.SVCal || {}).KINDS || {})[k] || '#4A4A4A'; }
  function klab(k, l) { return window.SVCal ? window.SVCal.label(k, l) : k; }
  function when(r, l) { return esc(hm(r.done || r.at, l)) + (r.done ? ' <em>' + esc(T('late', l, hm(r.at, l))) + '</em>' : ''); }

  function item(t, l) {
    var s = t.snap || {}, m = t.sum || {}, km = t.km_start != null && t.km_end != null ? num(t.km_end - t.km_start, l) + ' km' : '';
    return '<button type="button" class="svt-i" data-task="' + esc(t.ev) + '" style="--k:' + kcol(t.kind) + '"><span class="svt-w"><b>' + esc(s.time || '') + '</b><small>' + esc(day(t.day, l)) + '</small></span><span class="svt-m"><b>' + esc(title(t)) + '</b><small>' + esc([t.who, s.client, km, m.exp ? money(m.exp, 'MAD', l) : '', m.pay ? T('pay_' + m.pay, l) + (m.pay_c ? ' ' + money(m.pay_c, 'MAD', l) : '') : ''].filter(Boolean).join(' · ')) + '</small></span>'
      + ((t.flags || []).length ? '<em class="svt-fl" title="' + esc(t.flags.map(function (f) { return T('f_' + f, l); }).join(' · ')) + '">' + t.flags.length + '</em>' : '') + '</button>';
  }
  function record(t, o) {
    var l = o.lang || 'fr', s = t.snap || {}, R = t.recs || [], url = o.file, h, i;
    /* o.lazy : l'application charge chaque photo elle-même (img[data-fid]), avec sa session ; sinon l'adresse suffit */
    var pic = function (r, cap) { return r && r.file ? '<button type="button" class="svt-ph" data-zoom="' + (o.lazy ? '' : esc(url(r.file))) + '"><img ' + (o.lazy ? 'data-fid="' + r.file + '"' : 'src="' + esc(url(r.file)) + '" loading="lazy"') + ' alt="' + esc(cap) + '"></button>' : ''; };
    h = '<article class="svt" style="--k:' + kcol(t.kind) + '"><header><span class="svt-k">' + esc(klab(t.kind, l)) + '</span><span class="svt-s s-' + esc(t.status) + '">' + esc(T(t.status, l)) + '</span></header>'
      + '<h3>' + esc(title(t)) + '</h3><p class="svt-sub">' + esc([day(t.day, l), s.time, t.who, s.client, s.pax ? s.pax + ' ' + T('pax', l) : ''].filter(Boolean).join(' · ')) + '</p>';
    if (t.status === 'back' && t.note) h += '<p class="svt-note">' + esc(t.note) + '</p>';
    if (t.level === 'stage') return h + '<p class="svt-sub">' + esc(T(t.stage === 'road' && t.kind[0] === 'c' && t.kind !== 'chauf' ? 'stay' : t.stage, l)) + '</p></article>';
    var pays = R.filter(function (r) { return r.kind === 'pay'; }), arr = last(R, 'arrive'), exp = R.filter(function (r) { return r.kind === 'exp'; }), tips = R.filter(function (r) { return r.kind === 'tip'; }), rate = last(R, 'rate'), F = [];
    if (t.km_start != null) F.push([T('km', l), t.km_end != null ? num(t.km_end - t.km_start, l) + ' km' : num(t.km_start, l), t.km_end != null ? num(t.km_start, l) + ' → ' + num(t.km_end, l) : '']);
    if (t.started_at && (arr || t.sent_at)) F.push([T('time', l), dur(t.started_at, arr ? (arr.done || arr.at) : t.sent_at), hm(t.started_at, l) + ' → ' + hm(arr ? (arr.done || arr.at) : t.sent_at, l)]);
    if (exp.length) F.push([T('exp', l), money(exp.reduce(function (a, r) { return a + r.amount; }, 0), 'MAD', l), '']);
    R.filter(function (r) { return r.kind === 'collab'; }).forEach(function (r) { F.push([T('collab', l), money(r.amount, r.cur, l), r.body || '']); });
    pays.forEach(function (r) { var d = r.data || {}, sub = [d.due != null && (r.amount == null || r.amount < d.due) ? T('paydue', l, money(d.due, r.cur, l)) : '', r.body].filter(Boolean).join(' · '); F.push([T('pay', l), T('pay_' + r.cat, l) + (r.amount != null ? ' · ' + money(r.amount, r.cur, l) : ''), sub]); });
    if (tips.length) F.push([T('tip', l), tips.map(function (r) { return money(r.amount, r.cur, l); }).join(' + '), T('tipn', l)]);
    if (F.length) h += '<dl class="svt-f">' + F.map(function (f) { return '<div><dt>' + esc(f[0]) + '</dt><dd>' + esc(f[1]) + (f[2] ? '<small>' + esc(f[2]) + '</small>' : '') + '</dd></div>'; }).join('') + '</dl>';
    if ((t.flags || []).length) h += '<ul class="svt-w2">' + t.flags.map(function (f) { return '<li>' + esc(T('f_' + f, l)) + '</li>'; }).join('') + '</ul>';
    var docs = ['manifest', 'odo_start', 'odo_end'].map(function (k) { return R.filter(function (r) { return r.kind === k; }).map(function (r) { return '<figure>' + pic(r, T(k, l)) + '<figcaption>' + (k !== 'manifest' && t.car && t.car.emoji ? '<span class="svt-mo">' + esc(t.car.emoji) + '</span> ' : '') + esc(T(k, l)) + (r.num ? '<b>' + esc(num(r.num, l)) + ' km</b>' : '') + '<small>' + when(r, l) + '</small></figcaption></figure>'; }).join(''); }).join('');
    if (docs) h += '<div class="svt-g">' + docs + '</div>';
    var idr = {}; R.forEach(function (r) { if (r.kind === 'doc') idr[r.cat + r.num] = r; });   // la reprise la plus récente ; les anciennes restent enregistrées
    var idl = Object.keys(idr).map(function (k) { return idr[k]; }).sort(function (a, b) { return (a.cat === 'wed') - (b.cat === 'wed') || a.num - b.num; }), dg = last(R, 'docs');
    if (idl.length || dg) h += '<section><h4>' + esc(T('docs', l)) + (dg && dg.num ? ' <small>' + esc(num(dg.num, l)) + ' ' + esc(T('pax', l)) + '</small>' : '') + '</h4>' + (dg && dg.body ? '<p class="svt-note">' + esc(dg.body) + '</p>' : '') + (idl.length ? '<div class="svt-g">' + idl.map(function (r) { return '<figure>' + pic(r, T('docs', l)) + '<figcaption>' + esc(r.cat === 'wed' ? T('wed', l) : T('guest', l, r.num)) + '<small>' + when(r, l) + '</small></figcaption></figure>'; }).join('') + '</div>' : '') + '</section>';
    var car = last(R, 'car');
    if (car) { h += '<section><h4>' + esc(T('car', l)) + (t.car ? ' <small>' + esc([(t.car.emoji ? t.car.emoji + ' ' : '') + t.car.plate, t.car.label].filter(Boolean).join(' · ')) + '</small>' : '') + '</h4><ul class="svt-c">'; var bad = 0; for (i in car.data) if (car.data[i]) { bad++; h += '<li class="c' + car.data[i] + '">' + esc(T(i, l)) + '<b>' + esc(T('c' + car.data[i], l)) + '</b></li>'; } if (!bad) h += '<li class="c0">' + esc(T('allgood', l)) + '</li>'; h += '</ul>' + (car.body ? '<p>' + esc(car.body) + '</p>' : '') + pic(car, T('car', l)) + '</section>'; }
    var road = R.filter(function (r) { return /^(photo|comment|exp|rate|ok|back|start|arrive|sent)$/.test(r.kind); });
    if (road.length) h += '<section><h4>' + esc(T(t.kind === 'ci' || t.kind === 'co' ? 'stay' : 'road', l)) + '</h4><ol class="svt-t">' + road.map(function (r) {
      var b = r.kind === 'exp' ? '<b>' + esc(T(r.cat, l)) + ' · ' + esc(money(r.amount, r.cur, l)) + '</b>' + (r.file ? '' : ' <em>' + esc(T('noticket', l)) + '</em>') : r.kind === 'rate' ? '<b>' + esc(T('rate', l)) + '</b> ' + stars(r.num) : r.kind === 'photo' ? '<b>' + esc(T('photo', l)) + '</b>'
        : r.kind === 'start' ? '<b>' + esc(T('started', l)) + '</b>' : r.kind === 'arrive' ? '<b>' + esc(T('ended', l)) + '</b>' + (r.num != null ? ' <em>' + (r.num < 1000 ? r.num + ' m' : num(Math.round(r.num / 100) / 10, l) + ' km') + '</em>' : '') : r.kind === 'sent' ? '<b>' + esc(T('sentat', l)) + '</b>' : r.kind === 'ok' || r.kind === 'back' ? '<b>' + esc(T(r.kind, l)) + '</b> ' + esc(T('by', l, r.by)) : '';
      return '<li class="k-' + r.kind + '"><time>' + when(r, l) + '</time><div>' + b + (r.body ? '<p>' + esc(r.body) + '</p>' : '') + (r.lat ? '<a href="https://www.google.com/maps?q=' + r.lat + ',' + r.lng + '" target="_blank" rel="noopener">' + esc(T('map', l)) + '</a>' : '') + '</div>' + pic(r, T('photo', l)) + '</li>'; }).join('') + '</ol></section>';
    return h + '</article>';
  }
  /* photo en grand */
  function zoom(src, l) {
    var d = document.createElement('div'); d.className = 'svt-z'; d.innerHTML = '<img src="' + esc(src) + '" alt=""><button type="button" aria-label="' + esc(T('close_x', l)) + '">×</button>'; document.body.appendChild(d); void d.offsetWidth; d.classList.add('on');
    var back = document.activeElement, off = function (e) { if (e.type === 'keydown' && e.key !== 'Escape') return; if (e.stopImmediatePropagation) e.stopImmediatePropagation(); document.removeEventListener('keydown', off, true); d.classList.remove('on'); setTimeout(function () { d.remove(); }, 220); try { back.focus({ preventScroll: true }); } catch (x) {} };
    d.addEventListener('click', off); document.addEventListener('keydown', off, true); d.querySelector('button').focus();
  }
  document.addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('[data-zoom]'); if (b) { e.preventDefault(); var src = b.dataset.zoom || (b.querySelector('img') || {}).src; if (src) zoom(src, document.documentElement.lang); } });

  function review(host, o) {
    var l = function () { return typeof o.lang === 'function' ? o.lang() : o.lang || 'fr'; }, st = null, sh = window.SVCal.sheet(host, { lang: l(), top: true, onClose: function () { st = null; } });
    function paint() {
      if (!st) return; if (!st.t) { sh.set('<p class="svt-sub">' + esc(T('loading', l())) + '</p>', true); return; }
      var L = l(), t = st.t, f = '';
      if (t.level === 'full' && t.status === 'sent') f = st.ret
        ? '<form class="svt-a" data-ret><label>' + esc(T('retq', L)) + '<textarea name="t" rows="3" maxlength="500" required></textarea></label><p class="svt-e" role="alert">' + esc(st.err || '') + '</p><div><button type="button" class="svt-b" data-no>' + esc(T('cancel', L)) + '</button><button class="svt-b red">' + esc(T('retgo', L)) + '</button></div></form>'
        : '<form class="svt-a" data-ok>' + (t.field || '') + '<p class="svt-e" role="alert">' + esc(st.err || '') + '</p><div><button type="button" class="svt-b" data-back>' + esc(T('ret', L)) + '</button><button class="svt-b go">' + esc(T('approve', L)) + '</button></div><small>' + esc(T('final', L)) + '</small></form>';
      sh.set(record(t, { lang: L, file: o.file, lazy: o.lazy }) + f, true);
    }
    function send(act, text, fields) {
      if (st.busy) return; st.busy = true; sh.box.querySelectorAll('.svt-b').forEach(function (b) { b.disabled = true; }); var ev = st.t.ev;
      o.act(ev, act, text, fields).then(function () { if (st) { st.busy = false; sh.hide(); } if (o.onDone) o.onDone(ev, act, T('done_' + act, l())); })
        .catch(function (e) { if (!st) return; st.busy = false; var m = e && (e.msg || e.message); st.err = X[m] && m !== 'ok' ? T(m, l()) : (m && m.length > 12 ? m : T('err', l())); if (m === 'locked') o.get(ev).then(function (t) { if (st) { st.t = t; paint(); } }); else paint(); });
    }
    sh.box.addEventListener('click', function (e) { if (e.target.closest('[data-back]')) { st.ret = true; st.err = ''; paint(); var x = sh.box.querySelector('textarea'); if (x) x.focus(); } else if (e.target.closest('[data-no]')) { st.ret = false; st.err = ''; paint(); } });
    sh.box.addEventListener('submit', function (e) {
      e.preventDefault(); e.stopPropagation(); var f = e.target; if (f.matches('[data-ret]')) return send('back', f.t.value.trim(), {});
      var d = {}; new FormData(f).forEach(function (v, k) { if (typeof v === 'string') d[k] = v; }); send('ok', '', d);
    });
    return { open: function (ev, from) { st = { ev: ev }; sh.show('<p class="svt-sub">' + esc(T('loading', l())) + '</p>', T('sent', l()), from); o.get(ev).then(function (t) { if (st && st.ev === ev) { st.t = t; paint(); } }).catch(function () { if (st && st.ev === ev) sh.set('<p class="svt-sub">' + esc(T('err', l())) + '</p>', true); }); }, close: function () { sh.hide(true); st = null; }, destroy: function () { sh.destroy(); }, get on() { return sh.on; } };
  }
  window.SVTask = { record: record, item: item, review: review, title: title, stars: stars, money: money, num: num, hm: hm, T: T, kcol: kcol, klab: klab };
})();
