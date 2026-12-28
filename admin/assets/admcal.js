/* Calendrier de l'administration : svcal.js (même fiche que l'application) + filtres service / personne / recherche + liste du jour.
   Les droits ne sont PAS décidés ici : le serveur n'envoie que ce que ce compte a le droit de voir (admcal.php). */
(function () {
  'use strict';
  var B = JSON.parse(document.getElementById('cdrd').textContent), root = document.getElementById('cdr-cal'), bar = document.getElementById('cdr-tools');
  if (!window.SVCal || !root) return;
  var L = (document.documentElement.lang || 'fr').slice(0, 2); if (['fr', 'en', 'es'].indexOf(L) < 0) L = 'fr';
  var X = {
    all: ['Tout', 'All', 'Todo'], tr: ['Transferts', 'Transfers', 'Transfers'], ac: ['Logements', 'Stays', 'Alojamientos'], ex: ['Excursions', 'Excursions', 'Excursiones'],
    who: ['Toute l\'équipe', 'Whole team', 'Todo el equipo'], none: ['À attribuer', 'To assign', 'Por asignar'], dr: ['Chauffeurs', 'Drivers', 'Chóferes'], ms: ['Gestionnaires de logements', 'Stay managers', 'Gestores de alojamientos'], mt: ['Gestionnaires d\'excursions', 'Tour managers', 'Gestores de excursiones'],
    q: ['Rechercher…', 'Search…', 'Buscar…'], plan: ['Planning', 'Schedule', 'Plan'], list: ['Liste', 'List', 'Lista'],
    byt: ['Par heure', 'By time', 'Por hora'], byp: ['Par personne', 'By person', 'Por persona'], on: ['Filtres actifs', 'Active filters', 'Filtros activos'], clear: ['Tout afficher', 'Show all', 'Mostrar todo'],
    of: ['sur', 'of', 'de'], res: ['réservations', 'bookings', 'reservas'], res1: ['réservation', 'booking', 'reserva'], open: ['Ouvrir la réservation', 'Open booking', 'Abrir la reserva'], mod: ['Voir la modification', 'See the change', 'Ver el cambio'],
    nx: ['Rien sur cette période. Prochaine réservation :', 'Nothing in this period. Next booking:', 'Nada en este periodo. Próxima reserva:'], pv: ['Dernière réservation :', 'Last booking:', 'Última reserva:'], go: ['Y aller', 'Go', 'Ir'],
    asg: ['Attribuer un chauffeur', 'Assign a driver', 'Asignar chófer'], chg: ['Changer de chauffeur', 'Change driver', 'Cambiar chófer'], asm: ['Attribuer un gestionnaire', 'Assign a manager', 'Asignar gestor'], chm: ['Changer de gestionnaire', 'Change manager', 'Cambiar gestor'],
    gain: ['Gain du chauffeur (MAD)', 'Driver earnings (MAD)', 'Ganancia del chófer (MAD)'], gainp: ['À fixer à la validation', 'Set at approval', 'Se fija al validar'],
    pkd: ['Choisir un chauffeur', 'Choose a driver', 'Elegir chófer'], pkm: ['Choisir un gestionnaire ou un chauffeur', 'Choose a manager or a driver', 'Elegir gestor o chófer'], rm: ['Retirer l\'attribution', 'Remove assignment', 'Quitar asignación'], cur: ['Actuel', 'Current', 'Actual'], saved: ['Enregistré', 'Saved', 'Guardado'], bad: ['Impossible d\'enregistrer. Réessayez.', 'Could not save. Try again.', 'No se pudo guardar. Inténtalo de nuevo.'], sm: ['Gestionnaires', 'Managers', 'Gestores'], dr1: ['Chauffeurs', 'Drivers', 'Chóferes'],
    load: ['Chargement…', 'Loading…', 'Cargando…'], empty: ['Aucune réservation ce jour avec ces filtres.', 'No bookings this day with these filters.', 'Ninguna reserva este día con estos filtros.'], svc: ['Service', 'Service', 'Servicio'], who2: ['Personne', 'Person', 'Persona'], day: ['Jour', 'Day', 'Día'], un: ['Sans personne attribuée', 'Nobody assigned', 'Sin asignar'],
    addb: ['+ Ajouter une tâche', '+ Add a task', '+ Añadir tarea'], addt: ['Ajouter une tâche', 'Add a task', 'Añadir tarea'], ktr: ['Trajet', 'Transfer', 'Trayecto'], kex: ['Excursion ou attraction', 'Excursion or attraction', 'Excursión o atracción'],
    nm: ['Client ou intitulé', 'Client or title', 'Cliente o título'], dt: ['Date', 'Date', 'Fecha'], tm: ['Heure', 'Time', 'Hora'], px: ['Personnes', 'People', 'Personas'], fr: ['Départ', 'From', 'Origen'], to: ['Arrivée', 'To', 'Destino'],
    ret: ['Ajouter un retour', 'Add a return', 'Añadir vuelta'], rdt: ['Date du retour', 'Return date', 'Fecha de vuelta'], rtm: ['Heure du retour', 'Return time', 'Hora de vuelta'], exs: ['Excursion ou attraction', 'Excursion or attraction', 'Excursión o atracción'], pk: ['Prise en charge (facultatif)', 'Pick-up (optional)', 'Recogida (opcional)'],
    drv: ['Chauffeur', 'Driver', 'Chófer'], drc: ['Choisir…', 'Choose…', 'Elegir…'], gn2: ['Gain du chauffeur (MAD) pour ce trajet', 'Driver earnings (MAD) for this job', 'Ganancia del chófer (MAD) por este servicio'], nt: ['Note pour l\'équipe', 'Note for the team', 'Nota para el equipo'],
    kac: ['Logement', 'Stay', 'Alojamiento'], lg: ['Appartement', 'Apartment', 'Apartamento'], ci: ['Arrivée', 'Check-in', 'Entrada'], co: ['Départ', 'Check-out', 'Salida'], ha: ['Heure d\'arrivée', 'Arrival time', 'Hora de llegada'],
    og: ['Réservé par', 'Booked through', 'Reservado por'], acn: ['Ces nuits seront fermées sur le site, et sur Airbnb et Booking à leur prochaine lecture.', 'These nights will be closed on the website, and on Airbnb and Booking at their next sync.', 'Estas noches quedarán cerradas en la web, y en Airbnb y Booking en su próxima lectura.'],
    cob: ['Le départ doit être après l\'arrivée.', 'Check-out must be after check-in.', 'La salida debe ser posterior a la entrada.'], acnone: ['Aucun logement enregistré.', 'No stay registered.', 'No hay alojamientos.'],
    oct: ['Occupation des logements', 'Stay occupancy', 'Ocupación de alojamientos'], ocf: ['Tous les logements sont libres sur cette période.', 'Every stay is free in this period.', 'Todos los alojamientos están libres en este periodo.'],
    ocl: ['libres', 'free', 'libres'], ocn: ['nuits fermées', 'nights closed', 'noches cerradas'], ocfree: ['Libre', 'Free', 'Libre'], occf: ['Deux origines en même temps', 'Two sources at once', 'Dos orígenes a la vez'],
    s_site: ['Réservé sur le site', 'Booked on the website', 'Reservado en la web'], s_ext: ['Réservation externe', 'External booking', 'Reserva externa'], s_manuel: ['Bloqué à la main', 'Blocked by hand', 'Bloqueado a mano'], s_airbnb: ['Airbnb', 'Airbnb', 'Airbnb'], s_booking: ['Booking.com', 'Booking.com', 'Booking.com'], s_autre: ['Autre plateforme', 'Other platform', 'Otra plataforma'],
    sv: ['Ajouter', 'Add', 'Añadir'], plc: ['Hôtel, riad, adresse ou aéroport', 'Hotel, riad, address or airport', 'Hotel, riad, dirección o aeropuerto'], gnote: ['Seul le propriétaire fixe le gain.', 'Only the owner sets the earnings.', 'Solo el propietario fija la ganancia.']
  };
  var li = { fr: 0, en: 1, es: 2 }[L], T = function (k) { return X[k][li]; };
  var GROUP = { tr: ['ville', 'depart', 'arrive', 'chauf'], ac: ['ci', 'co'], ex: ['exc'] };
  var F = { g: 'all', p: '', q: '' }, mode = null, by = 'time', all = {}, cal, loadedDay = null;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function norm(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
  function person() { var p = F.p; if (p === '' || p === '@none') return null; var k = p.charAt(0), n = p.slice(1); if (k === 'd') return { t: 'd', n: n }; return B.mgr.filter(function (m) { return m.name === n; })[0] ? { t: 'm', n: n, m: B.mgr.filter(function (m) { return m.name === n; })[0] } : null; }
  function pass(e) {
    var k = e.kc || 'ville';
    if (F.g !== 'all' && GROUP[F.g].indexOf(k) < 0) return false;
    if (F.p === '@none') { if (e.who || k === 'ci' || k === 'co') return false; }
    else if (F.p) {
      var p = person(); if (!p) return true;
      if (p.t === 'd') { if (e.who !== p.n) return false; }
      else {
        var dom = p.m.role === 'stays' ? ['ci', 'co'] : ['exc']; if (dom.indexOf(k) < 0) return false;
        if (p.m.scope.indexOf('*') < 0 && p.m.scope.indexOf(String(e.item || '')) < 0) return false;
      }
    }
    if (F.q) { var h = norm([e.client, e.ref, e.from, e.to, e.label, e.hotel, e.flight, e.phone, e.who].join(' ')); if (F.q.split(/\s+/).some(function (w) { return h.indexOf(w) < 0; })) return false; }
    return true;
  }
  function active() { return F.g !== 'all' || F.p !== '' || F.q !== ''; }
  function span() {
    var d = cal ? cal.date : B.today, v = cal ? cal.view : 'day';
    if (v === 'day') return [d, d];
    var D = function (s) { return new Date(s + 'T12:00:00Z'); }, S = function (x) { return x.toISOString().slice(0, 10); };
    if (v === 'week') { var m = D(d); m.setUTCDate(m.getUTCDate() - ((m.getUTCDay() + 6) % 7)); var z = new Date(m); z.setUTCDate(z.getUTCDate() + 6); return [S(m), S(z)]; }
    return [d.slice(0, 8) + '01', S(new Date(Date.UTC(+d.slice(0, 4), +d.slice(5, 7), 0, 12)))];
  }
  function inSpan() { var s = span(); return Object.keys(all).map(function (k) { return all[k]; }).filter(function (e) { return e.date >= s[0] && e.date <= s[1]; }); }

  /* ---------- barre d'outils ---------- */
  function opt(v, t, sel) { return '<option value="' + esc(v) + '"' + (sel ? ' selected' : '') + '>' + esc(t) + '</option>'; }
  function tools() {
    var g = ['all', 'tr', 'ac', 'ex'].map(function (k) { return '<button type="button" role="tab" aria-selected="' + (F.g === k) + '" data-g="' + k + '">' + esc(T(k)) + '</button>'; }).join('');
    var dr = B.drivers.map(function (d) { return opt('d' + d.name, d.name, F.p === 'd' + d.name); }).join(''), ms = B.mgr.filter(function (m) { return m.role === 'stays'; }), mt = B.mgr.filter(function (m) { return m.role === 'tours'; });
    var ml = function (a) { return a.map(function (m) { return opt('m' + m.name, m.name, F.p === 'm' + m.name); }).join(''); };
    var sel = '<select id="cdr-p" aria-label="' + esc(T('who2')) + '">' + opt('', T('who'), F.p === '') + opt('@none', T('none'), F.p === '@none')
      + (dr ? '<optgroup label="' + esc(T('dr')) + '">' + dr + '</optgroup>' : '') + (ms.length ? '<optgroup label="' + esc(T('ms')) + '">' + ml(ms) + '</optgroup>' : '') + (mt.length ? '<optgroup label="' + esc(T('mt')) + '">' + ml(mt) + '</optgroup>' : '') + '</select>';
    var todo = inSpan().filter(function (e) { return !e.who && e.kc !== 'ci' && e.kc !== 'co'; }).length;
    var h = '<div class="cdr-seg" role="tablist" aria-label="' + esc(T('svc')) + '">' + g + '</div>' + sel + (todo ? '<button type="button" class="cdr-todo' + (F.p === '@none' ? ' set' : '') + '" data-todo>' + esc(T('none')) + ' <b>' + todo + '</b></button>' : '')
      + '<input type="search" id="cdr-q" placeholder="' + esc(T('q')) + '" aria-label="' + esc(T('q')) + '" value="' + esc(F.q) + '" autocomplete="off" enterkeyhint="search">';
    if (bar._built !== h) { var q = document.getElementById('cdr-q'), had = q && document.activeElement === q; bar.innerHTML = h; bar._built = h; if (had) { var n = document.getElementById('cdr-q'); n.focus(); n.setSelectionRange(n.value.length, n.value.length); } }
  }
  /* L'avertissement de filtre (franja Proyector, « N sur T · X masquées », « Tout afficher ») vient du composant SVCal, comme dans l'application.
     Ici on marque seulement les réglages actifs de la barre d'outils. */
  function banner() {
    bar.classList.toggle('on', active());
    var q = document.getElementById('cdr-q'), p = document.getElementById('cdr-p');
    if (q) q.classList.toggle('set', F.q !== ''); if (p) p.classList.toggle('set', F.p !== '');
    Array.prototype.forEach.call(bar.querySelectorAll('[data-g]'), function (b) { b.classList.toggle('set', F.g !== 'all' && b.dataset.g === F.g); });
  }

  /* ---------- liste du jour : lisible même avec 100 réservations ---------- */
  var lb = document.createElement('div'), tb = document.createElement('div');
  function dayList() { var d = cal ? cal.date : B.today; return inSpan().filter(function (e) { return e.date === d && pass(e); }).sort(function (a, b) { return (a.time || '99').localeCompare(b.time || '99') || String(a.id).localeCompare(String(b.id)); }); }
  function auto() { var d = cal ? cal.date : B.today, n = inSpan().filter(function (e) { return e.date === d && pass(e); }).length; return n > 24 || root.clientWidth < 720 ? 'list' : 'plan'; }
  function curMode() { return cal && cal.view === 'day' ? (mode || auto()) : 'plan'; }
  function paintList() {
    var on = cal && cal.view === 'day' && curMode() === 'list';
    root.classList.toggle('cdr-listmode', on); lb.hidden = !on; tb.hidden = !(cal && cal.view === 'day');
    if (!(cal && cal.view === 'day')) return;
    var m = curMode(), t = '<div class="cdr-seg sm" role="tablist"><button type="button" role="tab" aria-selected="' + (m === 'plan') + '" data-m="plan">' + esc(T('plan')) + '</button><button type="button" role="tab" aria-selected="' + (m === 'list') + '" data-m="list">' + esc(T('list')) + '</button></div>'
      + (m === 'list' ? '<div class="cdr-seg sm" role="tablist"><button type="button" role="tab" aria-selected="' + (by === 'time') + '" data-by="time">' + esc(T('byt')) + '</button><button type="button" role="tab" aria-selected="' + (by === 'who') + '" data-by="who">' + esc(T('byp')) + '</button></div>' : '')
      + '<span class="cdr-cnt">' + (active() ? dayList().length + ' ' + esc(T('of')) + ' ' + inSpan().length : dayList().length) + ' ' + esc(dayList().length === 1 ? T('res1') : T('res')) + '</span>';
    if (tb._h !== t) { tb.innerHTML = t; tb._h = t; }
    if (!on) return;
    var ev = dayList(), h = '';
    if (loadedDay !== cal.date && !ev.length) h = '<p class="cdr-no">' + esc(T('load')) + '</p>';
    else if (!ev.length) h = '<p class="cdr-no">' + esc(T('empty')) + '</p>';
    else {
      var groups = [], idx = {}, key = function (e) { return by === 'who' ? (e.who || (e.kc === 'ci' || e.kc === 'co' ? '\u2063' : '')) : (e.time || '—').slice(0, 2); };
      ev.forEach(function (e) { var k = key(e); if (!(k in idx)) { idx[k] = groups.length; groups.push({ k: k, a: [] }); } groups[idx[k]].a.push(e); });
      if (by === 'who') groups.sort(function (a, b) { return (a.k === '' ? -1 : b.k === '' ? 1 : a.k === '\u2063' ? 1 : b.k === '\u2063' ? -1 : a.k.localeCompare(b.k)); });
      groups.forEach(function (g) {
        var ttl = by === 'who' ? (g.k === '' ? T('none') : g.k === '\u2063' ? T('ac') : g.k) : (g.k === '—' ? '—' : g.k + ':00');
        h += '<section class="cdr-g"><h3>' + esc(ttl) + '<em>' + g.a.length + '</em></h3>' + g.a.map(function (e) { return SVCal.item(e, { lang: L }, cal.opened === e.id); }).join('') + '</section>';
      });
    }
    if (lb._h !== h) { var top = lb.scrollTop; lb.innerHTML = h; lb._h = h; lb.scrollTop = top; }
  }
  /* période vide : dire où est la prochaine réservation (une date sans rien ne doit pas ressembler à une panne) */
  var nx = document.createElement('div'), nxKey = '';
  function hint() {
    var s = span(), key = s.join(), n = inSpan().length;
    if (n || loadedDay === null && cal.view === 'day' && !Object.keys(all).length && !loadedAny) { nx.hidden = true; return; }
    if (nxKey === key) return; nxKey = key; nx.hidden = true;
    fetch('/calendriers/next.json?after=' + s[0], { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (j) {
      if (nxKey !== key || inSpan().length) return;
      var d = j.next && j.next > s[1] ? j.next : j.prev ? j.prev : null; if (!d) return;
      var fut = d === j.next, lab = new Date(d + 'T12:00:00Z').toLocaleDateString({ fr: 'fr-FR', en: 'en-GB', es: 'es-ES' }[L], { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' }); lab = lab.charAt(0).toUpperCase() + lab.slice(1);
      nx.innerHTML = '<span>' + esc(fut ? T('nx') : T('pv')) + ' <b>' + esc(lab) + '</b></span><button type="button" data-goto="' + d + '">' + esc(T('go')) + ' →</button>'; nx.hidden = false;
    }).catch(function () {});
  }
  var loadedAny = false;
  function refresh() { tools(); banner(); paintList(); hint(); occ(); }

  /* ---------- occupation des logements : toutes les nuits fermées, quelle que soit l'origine (même calendrier que le site et l'iCal) ---------- */
  var ob = document.getElementById('cdr-occ'), oc = { key: '', data: null, stale: true, seq: 0 }, OS = ['site', 'ext', 'manuel', 'airbnb', 'booking', 'autre'];
  function addD(d, n) { var x = new Date(d + 'T12:00:00Z'); x.setUTCDate(x.getUTCDate() + n); return x.toISOString().slice(0, 10); }
  function occWin() {
    if (!cal) return null; var s = span();
    if (cal.view === 'month') { var f = cal.date.slice(0, 8) + '01'; return [f, new Date(Date.UTC(+f.slice(0, 4), +f.slice(5, 7), 0, 12)).toISOString().slice(0, 10)]; }
    return [s[0], addD(s[0], 13)];
  }
  function occ() {
    if (!ob) return; var w = occWin();
    if (!w || F.g === 'tr' || F.g === 'ex') { ob.hidden = true; return; }
    var key = w[0] + '|' + w[1];
    if (oc.key === key && !oc.stale) { occPaint(w); return; }
    oc.key = key; oc.stale = false; var my = ++oc.seq;
    fetch('/calendriers/occ.json?from=' + w[0] + '&to=' + w[1], { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { if (!r.ok) throw 0; return r.json(); })
      .then(function (j) { if (my !== oc.seq) return; oc.data = j; occPaint(w); }).catch(function () { if (my === oc.seq) { oc.stale = true; ob.hidden = true; } });
  }
  function occPaint(w) {
    var j = oc.data; if (!j || !j.units) { ob.hidden = true; return; }
    var days = [], d = w[0]; while (d <= w[1]) { days.push(d); d = addD(d, 1); }
    var by = {}; j.blocks.forEach(function (b) { (by[b.k] = by[b.k] || []).push(b); });
    var loc = { fr: 'fr-FR', en: 'en-GB', es: 'es-ES' }[L], fd = function (x) { return new Date(x + 'T12:00:00Z').toLocaleDateString(loc, { day: 'numeric', month: 'short', timeZone: 'UTC' }); };
    var tip = function (b) { return T('s_' + b.s) + (b.o ? ' · ' + b.o : '') + (b.t ? ' · ' + b.t : '') + (b.ref ? ' · ' + b.ref : '') + ' · ' + fd(b.a) + ' → ' + fd(b.b); };
    var busy = j.units.filter(function (x) { return by[x.k]; }), used = {};
    var rows = busy.map(function (x) {
      var n = 0, cells = days.map(function (s) {
        var c = by[x.k].filter(function (b) { return b.a <= s && s < b.b; }); if (!c.length) return '<i data-d="' + s + '" title="' + esc(fd(s) + ' : ' + T('ocfree')) + '"></i>';
        n++; var src = {}; c.forEach(function (b) { src[b.s] = 1; used[b.s] = 1; }); var conf = Object.keys(src).length > 1; if (conf) used.conf = 1;
        var ref = B.resa && c[0].ref ? ' data-ref="' + esc(c[0].ref) + '"' : '';
        return '<i class="' + (conf ? 'o-conf' : 'o-' + c[0].s) + (s === cal.date ? ' cur' : '') + '" data-d="' + s + '"' + ref + ' title="' + esc(fd(s) + ' : ' + c.map(tip).join(' + ')) + '"></i>';
      }).join('');
      return '<div class="cdr-or"><span class="cdr-on2" title="' + esc(x.n) + '">' + esc(x.n) + '</span><span class="cdr-os">' + cells + '</span><em>' + n + '</em></div>';
    }).join('');
    var head = '<div class="cdr-or cdr-oh"><span class="cdr-on2"></span><span class="cdr-os">' + days.map(function (s, i) { return '<i class="' + (s === cal.date ? 'cur' : '') + (s === B.today ? ' td' : '') + '">' + (days.length <= 16 || i % 2 === 0 || s === cal.date ? +s.slice(8) : '') + '</i>'; }).join('') + '</span><em></em></div>';
    var leg = OS.filter(function (k) { return used[k]; }).map(function (k) { return '<span><i class="o-' + k + '"></i>' + esc(T('s_' + k)) + '</span>'; }).join('') + (used.conf ? '<span><i class="o-conf"></i>' + esc(T('occf')) + '</span>' : '');
    var h = '<header><h2>' + esc(T('oct')) + '</h2><p>' + esc(fd(w[0]) + ' → ' + fd(w[1])) + ' · ' + (j.units.length - busy.length) + ' / ' + j.units.length + ' ' + esc(T('ocl')) + '</p></header>'
      + (busy.length ? '<div class="cdr-og">' + head + rows + '</div><p class="cdr-ol">' + leg + '</p>' : '<p class="cdr-oe">' + esc(T('ocf')) + '</p>');
    if (ob._h !== h) { ob.innerHTML = h; ob._h = h; } ob.hidden = false;
  }
  if (ob) ob.addEventListener('click', function (x) { var c = x.target.closest('i[data-d]'); if (!c) return; if (c.dataset.ref) { location.href = '/reservations/' + encodeURIComponent(c.dataset.ref); return; } cal.go(c.dataset.d, null, 0); });

  /* ---------- données ---------- */
  function load(from, to) {
    return fetch('/calendriers/cal.json?from=' + from + '&to=' + to, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); }).then(function (j) {
      Object.keys(all).forEach(function (k) { if (all[k].date >= from && all[k].date <= to) delete all[k]; });
      (j.ev || []).forEach(function (e) { all[e.id] = e; });
      if (from === to) loadedDay = from; else if (cal && cal.view === 'day') loadedDay = cal.date;
      loadedAny = true; nxKey = ''; oc.stale = true; setTimeout(refresh, 0); return j.ev || [];
    });
  }
  function isStay(e) { return e.kc === 'ci' || e.kc === 'co'; }
  function actions(e) {
    var a = ''; if (B.assign) a += '<button type="button" class="sv-btn cdr-asg" data-act="assign">' + esc(T(isStay(e) ? (e.who ? 'chm' : 'asm') : (e.who ? 'chg' : 'asg'))) + '</button>'; if (B.resa) a += '<button type="button" class="sv-btn" data-act="open">' + esc(T('open')) + '</button>';
    if (B.mods && e.mod && e.mod.st === 'wait') a += '<button type="button" class="sv-btn ghost" data-act="mod">' + esc(T('mod')) + '</button>'; return a;
  }
  cal = SVCal.mount(root, {
    lang: L, date: B.today, view: 'day', views: ['day', 'week', 'month'], load: load, filter: pass, filterVeils: true,
    onClearFilters: function () { F = { g: 'all', p: '', q: '' }; bar._built = null; setTimeout(function () { tools(); refresh(); }, 0); }, people: function () { var p = person(); return (F.g === 'all' || F.g === 'tr') && F.p !== '@none' && (!p || p.t === 'd') ? B.drivers.filter(function (d) { return !p || d.name === p.n; }) : null; },
    actions: actions, onAction: function (n, e) { if (n === 'assign') chooser(e); else if (n === 'open') location.href = '/reservations/' + encodeURIComponent(e.ref); else if (n === 'mod') location.href = '/modifications/' + encodeURIComponent(e.ref); },
    onNav: function () { nxKey = ''; setTimeout(refresh, 0); }, onClose: function () { setTimeout(paintList, 0); }
  });
  lb.className = 'cdr-lb'; lb.hidden = true; root.appendChild(lb);
  tb.className = 'cdr-lt'; tb.hidden = true; root.insertBefore(tb, root.querySelector('.svc-main'));
  nx.className = 'cdr-nx'; nx.hidden = true; root.insertBefore(nx, tb);
  /* ---------- attribuer : même serveur et mêmes avis que dans l'application ---------- */
  var pk = B.assign ? SVCal.sheet(root, { lang: L, cls: 'up', top: true }) : null, pkEv = null;
  function pkItem(n, c, cur) { return '<button type="button" class="cdr-pk-i' + (cur ? ' cur' : '') + '" data-pick="' + esc(n) + '"><i class="svc-av" style="--w:' + esc(c || '#555') + '">' + esc(n.charAt(0).toUpperCase()) + '</i><span>' + esc(n) + '</span>' + (cur ? '<em>' + esc(T('cur')) + '</em>' : '') + '</button>'; }
  function chooser(e) {
    pkEv = e; var h = '<div class="cdr-pk"><h3>' + esc(T(isStay(e) ? 'pkm' : 'pkd')) + '</h3><p>' + esc((e.time ? e.time + ' · ' : '') + SVCal.title(e)) + '</p>';
    if (isStay(e) && B.stays.length) h += '<h4>' + esc(T('sm')) + '</h4>' + B.stays.map(function (n) { return pkItem(n, '#8A6A2F', e.who === n); }).join('') + '<h4>' + esc(T('dr1')) + '</h4>';
    if (B.gain && !isStay(e)) h += '<label class="cdr-gn">' + esc(T('gain')) + '<input id="cdr-gain" inputmode="decimal" value="' + esc(e.gain != null ? String(e.gain / 100).replace('.', ',') : '') + '" placeholder="' + esc(T('gainp')) + '"></label>';
    h += B.drivers.map(function (d) { return pkItem(d.name, d.color, e.who === d.name); }).join('');
    if (e.who) h += '<button type="button" class="cdr-pk-rm" data-pick="">' + esc(T('rm')) + '</button>';
    h += '<p class="cdr-pk-m" role="status"></p></div>'; pk.show(h, T('pkd'));
  }
  function pick(who) {
    var e = pkEv, m = pk.box.querySelector('.cdr-pk-m'); if (!e) return; pk.box.classList.add('busy');
    fetch('/calendriers/assign', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify((function () { var o = { csrf: B.csrf, ev: e.id, who: who }, g = pk.box.querySelector('#cdr-gain'); if (g && who) o.gain = g.value; return o; })()) })
      .then(function (r) { return r.json().then(function (j) { return [r.ok, j]; }); })
      .then(function (z) {
        pk.box.classList.remove('busy'); if (!z[0] || !z[1].ok) { if (m) m.textContent = (z[1] && z[1].error) || T('bad'); return; }
        var cur = all[e.id]; if (cur) { cur.who = z[1].who; cur.whoc = z[1].whoc; } pk.hide(); pkEv = null; cal.repaint(true); refresh(); cal.refresh();
      }).catch(function () { pk.box.classList.remove('busy'); if (m) m.textContent = T('bad'); });
  }

  /* ---------- ajouter une tâche : trajet ou excursion, chauffeur et gain ---------- */
  var ad = B.add ? SVCal.sheet(root, { lang: L, cls: 'up', top: true }) : null, adKind = 'transfer';
  function fld(l, n, t, x, v) { return '<label class="sv-f"><span>' + esc(l) + '</span><input name="' + n + '" type="' + t + '" ' + (x || '') + (v != null ? ' value="' + esc(v) + '"' : '') + '></label>'; }
  function plc(l, n, need) { return '<div class="sv-f dc-pl full"><label for="cdr-' + n + '"><span>' + esc(l) + '</span></label><input id="cdr-' + n + '" type="text" role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="cdl-' + n + '" autocomplete="off" placeholder="' + esc(T('plc')) + '"' + (need ? ' required' : '') + '><input type="hidden" name="' + n + '" value=""><ul id="cdl-' + n + '" role="listbox" hidden></ul></div>'; }
  var adPre = null;
  function nextDay(d) { var x = new Date(d + 'T12:00:00Z'); x.setUTCDate(x.getUTCDate() + 1); return x.toISOString().slice(0, 10); }
  function addForm(pre) {
    if (pre !== undefined) adPre = pre;
    var d = (adPre && adPre.d) || (cal ? cal.date : B.today); if (d < B.today) d = B.today; var pt = adPre && adPre.t || '';
    var tr = adKind === 'transfer', ac = adKind === 'acc', seg = function (k, l) { return '<button type="button" role="tab" aria-selected="' + (adKind === k) + '" data-ak="' + k + '">' + esc(T(l)) + '</button>'; };
    var h = '<form class="cdr-add-f dc-f" novalidate><h3>' + esc(T('addt')) + '</h3><div class="cdr-seg" role="tablist">' + seg('transfer', 'ktr') + seg('exc', 'kex') + seg('acc', 'kac') + '</div>';
    if (ac) h += '<label class="sv-f full"><span>' + esc(T('lg')) + '</span><select name="acc" required><option value="">' + esc(B.accs.length ? T('drc') : T('acnone')) + '</option>' + B.accs.map(function (x) { return '<option value="' + esc(x.v) + '">' + esc(x.n) + '</option>'; }).join('') + '</select></label>'
      + fld(T('ci'), 'date', 'date', 'required min="' + B.today + '"', d) + fld(T('co'), 'end', 'date', 'required min="' + B.today + '"', nextDay(d))
      + '<label class="sv-f"><span>' + esc(T('og')) + '</span><select name="origin" required><option value="">' + esc(T('drc')) + '</option>' + Object.keys(B.origins).map(function (k) { return '<option value="' + esc(k) + '">' + esc(B.origins[k]) + '</option>'; }).join('') + '</select></label>'
      + fld(T('nm'), 'name', 'text', 'required maxlength="80" autocomplete="off"') + fld(T('px'), 'pax', 'number', 'min="1" max="20" required', '2') + fld(T('ha'), 'time', 'time', '', '15:00')
      + '<p class="cdr-gnote">' + esc(T('acn')) + '</p>';
    else h += fld(T('nm'), 'name', 'text', 'required maxlength="80" autocomplete="off"');
    if (tr) h += plc(T('fr'), 'from', true) + plc(T('to'), 'to', true) + fld(T('dt'), 'date', 'date', 'required min="' + B.today + '"', d) + fld(T('tm'), 'time', 'time', 'required', pt) + fld(T('px'), 'pax', 'number', 'min="1" max="30" required', '2')
      + '<details class="full dc-ret"><summary>' + esc(T('ret')) + '</summary><div class="dc-2">' + fld(T('rdt'), 'rdate', 'date', 'min="' + B.today + '"') + fld(T('rtm'), 'rtime', 'time') + '</div></details>';
    else if (!ac) h += '<label class="sv-f full"><span>' + esc(T('exs')) + '</span><select name="item" required><option value="">' + esc(T('drc')) + '</option>' + B.exc.map(function (x) { return '<option value="' + esc(x.id) + '">' + esc(x.n) + '</option>'; }).join('') + '</select></label>'
      + plc(T('pk'), 'hotel', false) + fld(T('dt'), 'date', 'date', 'required min="' + B.today + '"', d) + fld(T('tm'), 'time', 'time', '', pt) + fld(T('px'), 'pax', 'number', 'min="1" max="40" required', '2');
    if (!ac) h += '<label class="sv-f full"><span>' + esc(T('drv')) + '</span><select name="who" required><option value="">' + esc(T('drc')) + '</option>' + B.drivers.map(function (x) { return '<option>' + esc(x.name) + '</option>'; }).join('') + '</select></label>';
    if (!ac) h += B.gain ? fld(T('gn2'), 'gain', 'text', 'required inputmode="decimal" autocomplete="off"') : '<p class="cdr-gnote">' + esc(T('gnote')) + '</p>';
    h += '<label class="sv-f full"><span>' + esc(T('nt')) + '</span><textarea name="note" rows="2" maxlength="400"></textarea></label><p class="cdr-add-m" role="status"></p><button type="submit" class="sv-btn cdr-add-go">' + esc(T('sv')) + '</button></form>';
    ad.show(h, T('addt')); var f = ad.box.querySelector('form'); Array.prototype.forEach.call(f.querySelectorAll('.dc-pl'), function (b) { if (window.DcrPlaces) DcrPlaces.bind(b); });
  }
  function addSend(f) {
    var m = f.querySelector('.cdr-add-m'), o = { csrf: B.csrf, kind: adKind }, i, e;
    for (i = 0; i < f.elements.length; i++) { e = f.elements[i]; if (e.name && e.type !== 'submit') o[e.name] = e.value; }
    if (!f.checkValidity()) { f.reportValidity(); return; }
    if (adKind === 'transfer' && (!o.from || !o.to)) { m.textContent = T('plc'); return; }
    if (adKind === 'acc' && o.end <= o.date) { m.textContent = T('cob'); return; }
    f.classList.add('wait');
    fetch('/calendriers/add', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(o) })
      .then(function (r) { return r.json().then(function (j) { return [r.ok, j]; }); })
      .then(function (z) {
        f.classList.remove('wait'); if (!z[0] || !z[1].ok) { m.textContent = (z[1] && z[1].error) || T('bad'); return; }
        ad.hide(); cal.go(z[1].date, null, 0); cal.refresh();
      }).catch(function () { f.classList.remove('wait'); m.textContent = T('bad'); });
  }
  if (ad) {
    var ab = document.getElementById('cdr-add'); if (ab) ab.addEventListener('click', function () { adKind = 'transfer'; addForm(null); });

    /* clic sur le calendrier : un bouton rouge apparaît à l'endroit cliqué, avec le jour (et l'heure) déjà choisis */
    var fab = document.createElement('button'), fabT = 0; fab.type = 'button'; fab.className = 'cdr-fab'; fab.hidden = true; document.body.appendChild(fab);
    function fabHide() { fab.hidden = true; clearTimeout(fabT); }
    function spot(x) {
      var t = x.target, d = cal.date, tm = '', c = t.closest('.svc-c'), dd = t.closest('.svc-d[data-d]');
      if (dd) d = dd.dataset.d;
      else if (c) {
        var cs = Array.prototype.slice.call(c.parentNode.querySelectorAll(':scope > .svc-c')), hs = root.querySelectorAll('.svc-gh [data-dn]');
        if (cal.view === 'week' && hs.length === cs.length) d = hs[cs.indexOf(c)].dataset.dn;
        var g = c.closest('.svc-g'), r = c.getBoundingClientRect(), mn = Math.floor(((x.clientY - r.top) / 52 * 60 + (+g.dataset.lo || 0)) / 30) * 30;
        if (mn >= 0 && mn < 1440) tm = ('0' + Math.floor(mn / 60)).slice(-2) + ':' + ('0' + mn % 60).slice(-2);
      }
      return { d: d, t: tm };
    }
    root.addEventListener('click', function (x) {
      if (x.target.closest('.svc-ov, .svc-e, .svc-mo, .svc-pill, a, button, input, select, label, .cdr-lb, .cdr-lt') && !x.target.closest('.svc-d[data-d]')) return;
      if (x.target.closest('.svc-e, .svc-dn, .svc-mo, .svc-pill, [data-ev]')) return;
      if (!x.target.closest('.svc-d[data-d], .svc-c, .svc-ag, .svc-g')) return;
      var pre = spot(x); if (pre.d < B.today) { fabHide(); return; } fab.textContent = T('addb') + ' · ' + new Date(pre.d + 'T12:00:00Z').toLocaleDateString({ fr: 'fr-FR', en: 'en-GB', es: 'es-ES' }[L], { day: 'numeric', month: 'short', timeZone: 'UTC' }) + (pre.t ? ' ' + pre.t : '');
      fab._pre = pre; fab.hidden = false; var w = fab.offsetWidth; fab.style.left = Math.max(8, Math.min(innerWidth - w - 8, x.clientX - w / 2)) + 'px'; fab.style.top = Math.max(8, Math.min(innerHeight - 56, x.clientY + 10)) + 'px';
      clearTimeout(fabT); fabT = setTimeout(fabHide, 7000);
    });
    document.addEventListener('click', function (x) { if (!fab.hidden && !x.target.closest('.cdr-fab') && !root.contains(x.target)) fabHide(); });
    document.addEventListener('keydown', function (x) { if (x.key === 'Escape') fabHide(); });
    fab.addEventListener('click', function () { var pre = fab._pre; fabHide(); adKind = 'transfer'; addForm(pre); });
    ad.box.addEventListener('click', function (x) { var k = x.target.closest('[data-ak]'); if (k) { adKind = k.dataset.ak; addForm(); } });
    ad.box.addEventListener('submit', function (x) { x.preventDefault(); addSend(x.target); });
  }
  function apply() { cal.set({ filter: pass }); refresh(); }
  bar.addEventListener('click', function (x) { var td = x.target.closest('[data-todo]'); if (td) { F.p = F.p === '@none' ? '' : '@none'; bar._built = null; apply(); return; } var b = x.target.closest('[data-g]'); if (!b) return; F.g = b.dataset.g; apply(); });
  bar.addEventListener('change', function (x) { if (x.target.id === 'cdr-p') { F.p = x.target.value; apply(); } });
  var qt = 0; bar.addEventListener('input', function (x) { if (x.target.id !== 'cdr-q') return; clearTimeout(qt); var v = x.target.value; qt = setTimeout(function () { F.q = norm(v).trim(); apply(); }, 160); });
    root.addEventListener('click', function (x) {
    var mo = x.target.closest('.svc-e.more'); if (mo && cal.view === 'day') { mode = 'list'; paintList(); return; }
    var td = x.target.closest('[data-todo]'); if (td) { F.p = F.p === '@none' ? '' : '@none'; bar._built = null; apply(); return; }
    var gt = x.target.closest('[data-goto]'); if (gt) { nxKey = ''; cal.go(gt.dataset.goto, null, 0); return; }
    var m = x.target.closest('[data-m]'), by2 = x.target.closest('[data-by]'), it = x.target.closest('.cdr-lb [data-ev]');
    if (m) { mode = m.dataset.m; paintList(); }
    else if (by2) { by = by2.dataset.by; paintList(); }
    else if (it) { cal.open(it.dataset.ev); setTimeout(paintList, 0); }
  });
  /* la vue Mois et Semaine rafraîchissent aussi le bandeau */
  root.addEventListener('click', function (x) { var p = x.target.closest('[data-pick]'); if (p && pk && pk.box.contains(p)) { pick(p.dataset.pick); return; } setTimeout(refresh, 60); });
  tools(); banner();
  /* Temps réel léger : toutes les 3 s une empreinte minuscule ; le calendrier ne se recharge que si quelque chose a changé. Onglet en arrière-plan : pause. */
  var ver = null, busy = false;
  function tick() {
    if (document.hidden || busy) return; busy = true;
    fetch('/calendriers/ver.json', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.ok ? r.json() : null; }).then(function (j) {
      if (j && j.v) { if (ver !== null && j.v !== ver) cal.refresh(); ver = j.v; }
    }).catch(function () {}).then(function () { busy = false; });
  }
  setInterval(tick, 3000); document.addEventListener('visibilitychange', tick); tick();
})();
