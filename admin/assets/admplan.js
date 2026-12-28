/* Planning du calendrier de l'administration : une ligne par appartement, une colonne par jour, les trajets et excursions de chaque jour en tête.
   Ne décide d'aucun droit : il affiche ce que le serveur lui donne (/calendriers/occ.json) et demande au serveur chaque blocage. Voir admcal.js pour le branchement. */
(function () {
  'use strict';
  var X = {
    svc: ['Trajets et excursions', 'Transfers and tours', 'Trayectos y excursiones'], today: ["Aujourd'hui", 'Today', 'Hoy'], prev: ['Jours précédents', 'Previous days', 'Días anteriores'], next: ['Jours suivants', 'Next days', 'Días siguientes'],
    occ: ['occupés ce soir', 'occupied tonight', 'ocupados esta noche'], of: ['sur', 'of', 'de'], free: ['Libre', 'Free', 'Libre'], blocked: ['Bloqué', 'Blocked', 'Bloqueado'],
    site: ['Réservé sur le site', 'Booked on the website', 'Reservado en la web'], ext: ['Réservation externe', 'External booking', 'Reserva externa'], manuel: ['Bloqué à la main', 'Blocked by hand', 'Bloqueado a mano'], airbnb: ['Airbnb', 'Airbnb', 'Airbnb'], booking: ['Booking.com', 'Booking.com', 'Booking.com'], autre: ['Autre plateforme', 'Other platform', 'Otra plataforma'],
    inn: ['Arrivée', 'Check-in', 'Entrada'], out: ['Départ', 'Check-out', 'Salida'], nights: ['Nuits', 'Nights', 'Noches'], origin: ['Origine', 'Source', 'Origen'],
    add: ['Ajouter une réservation', 'Add a booking', 'Añadir reserva'], block: ['Bloquer ces dates', 'Block these dates', 'Bloquear estas fechas'], unblock: ['Retirer le blocage', 'Remove the block', 'Quitar el bloqueo'], open: ['Ouvrir la réservation', 'Open the booking', 'Abrir la reserva'], close: ['Fermer', 'Close', 'Cerrar'],
    until: ["Bloqué jusqu'au matin du", 'Blocked until the morning of', 'Bloqueado hasta la mañana del'], note: ['Note (facultatif)', 'Note (optional)', 'Nota (opcional)'], sync: ['Cette date vient de la plateforme : elle se retire là-bas.', 'This date comes from the platform: remove it there.', 'Esta fecha viene de la plataforma: se quita allí.'],
    bad: ["Impossible d'enregistrer. Réessayez.", 'Could not save. Try again.', 'No se pudo guardar. Inténtalo de nuevo.'], none: ['Aucun appartement à afficher.', 'No apartment to show.', 'Ningún apartamento que mostrar.'], load: ['Chargement…', 'Loading…', 'Cargando…'], err: ['Le planning ne se charge pas. Réessayez.', 'The planning will not load. Try again.', 'El planning no se carga. Inténtalo de nuevo.'], retry: ['Réessayer', 'Try again', 'Reintentar'],
    conf: ['Deux origines en même temps sur ces dates', 'Two sources at once on these dates', 'Dos orígenes a la vez en estas fechas'],
    past: ['Jour passé', 'Past day', 'Día pasado'], seeDay: ['Voir la journée', 'See the day', 'Ver el día']
  };
  var KC = { ville: '#2F6FB0', depart: '#2E8B57', arrive: '#C0392B', chauf: '#4A4A4A', exc: '#7A4FA3' }, LOC = { fr: 'fr-FR', en: 'en-GB', es: 'es-ES' };
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function D(s) { return new Date(s + 'T12:00:00Z'); }
  function S(x) { return x.toISOString().slice(0, 10); }
  function plus(s, n) { var x = D(s); x.setUTCDate(x.getUTCDate() + n); return S(x); }
  function diff(a, b) { return Math.round((D(b) - D(a)) / 864e5); }

  function mount(root, o) {
    var li = { fr: 0, en: 1, es: 2 }[o.lang] || 0, T = function (k) { return X[k][li]; }, loc = LOC[o.lang] || 'fr-FR', can = o.can || {};
    var N = 42, from = plus(o.today, -1), data = null, state = 'load', CW = 46, NW = 124, sx = null, seq = 0;
    var fmt = function (s, opt) { opt.timeZone = 'UTC'; return new Intl.DateTimeFormat(loc, opt).format(D(s)); };
    var ov = document.createElement('div'); ov.className = 'apl-ov'; ov.hidden = true; ov.innerHTML = '<div class="apl-pn" role="dialog" aria-modal="true"></div>'; document.body.appendChild(ov);
    var pn = ov.firstChild, back = null;
    function openP(h) { back = document.activeElement; pn.innerHTML = h; ov.hidden = false; var b = pn.querySelector('button,a,input'); if (b) b.focus({ preventScroll: true }); }
    function shut() { if (ov.hidden) return; ov.hidden = true; if (back && back.focus && document.contains(back)) back.focus({ preventScroll: true }); }
    function srcLabel(b) { return b.s === 'ext' && b.o ? b.o : (X[b.s] ? T(b.s) : T('autre')); }
    function isExt(b) { return b.s === 'ext' || b.s === 'airbnb' || b.s === 'booking' || b.s === 'autre' || !!b.x; }
    function label(b) { var n = b.ref && o.name ? o.name(b.ref) : ''; return n || (b.s === 'manuel' ? (b.t || T('blocked')) : srcLabel(b)); }
    function at(k, d) { var a = data.blocks; for (var i = 0; i < a.length; i++) if (a[i].k === k && a[i].a <= d && d < a[i].b) return a[i]; return null; }
    function occN(d) { var n = 0; data.units.forEach(function (u) { if (at(u.k, d)) n++; }); return n; }
    function split(n) { var p = String(n).split(' · '); return p.length > 1 ? [p[0], p.slice(1).join(' · ')] : [n, '']; }

    function size() { var w = root.clientWidth || 360; NW = w < 720 ? 124 : 210; CW = Math.max(44, Math.min(64, Math.floor((w - NW) / 21))); }
    function paint() {
      var keep = root.querySelector('.apl-sc'); if (keep) sx = keep.scrollLeft;
      size();
      var to = plus(from, N - 1), h = '<div class="apl-hd"><h2>' + esc(fmt(from, { day: 'numeric', month: 'short' })) + ' – ' + esc(fmt(to, { day: 'numeric', month: 'short', year: 'numeric' })) + (data && from <= o.today && o.today <= to && data.units.length ? '<small><b>' + occN(o.today) + '</b> ' + T('of') + ' ' + data.units.length + ' ' + T('occ') + '</small>' : '') + '</h2>'
        + '<div class="apl-nav"><button type="button" data-go="-14" aria-label="' + esc(T('prev')) + '">‹</button><button type="button" data-go="0">' + esc(T('today')) + '</button><button type="button" data-go="14" aria-label="' + esc(T('next')) + '">›</button></div></div>';
      if (state === 'load' && !data) { root.innerHTML = h + '<p class="apl-msg">' + T('load') + '</p>'; return; }
      if (state === 'err' && !data) { root.innerHTML = h + '<p class="apl-msg">' + T('err') + ' <button type="button" data-go="r">' + T('retry') + '</button></p>'; return; }
      if (!data.units.length) { root.innerHTML = h + '<p class="apl-msg">' + T('none') + '</p>'; return; }
      var W = N * CW, days = [], i, tIdx = diff(from, o.today);
      for (i = 0; i < N; i++) days.push(plus(from, i));
      h += '<div class="apl-sc' + (state === 'load' ? ' busy' : '') + '" style="--cw:' + CW + 'px;--nw:' + NW + 'px"><div class="apl-in">';
      if (tIdx >= 0 && tIdx < N) h += '<div class="apl-now" style="left:' + (NW + tIdx * CW) + 'px"></div>';
      h += '<div class="apl-r h"><div class="apl-n"></div><div class="apl-t" style="width:' + W + 'px">';
      days.forEach(function (d, j) { var w = D(d).getUTCDay(), m1 = d.slice(8) === '01' || j === 0; h += '<span class="apl-d' + (w === 0 || w === 6 ? ' we' : '') + (d === o.today ? ' now' : '') + '" style="left:' + j * CW + 'px"><small>' + esc(m1 ? fmt(d, { month: 'short' }) : fmt(d, { weekday: 'short' })).replace('.', '') + '</small>' + (+d.slice(8)) + '</span>'; });
      h += '</div></div><div class="apl-r"><div class="apl-n">' + esc(T('svc')) + '</div><div class="apl-t" style="width:' + W + 'px">';
      days.forEach(function (d, j) {
        var k = o.services ? o.services(d) : [], seen = {}, dots = '';
        k.forEach(function (c) { if (!seen[c] && KC[c] && Object.keys(seen).length < 4) { seen[c] = 1; dots += '<i style="background:' + KC[c] + '"></i>'; } });
        h += '<button type="button" class="apl-s' + (k.length ? '' : ' z') + '" data-day="' + d + '" style="left:' + j * CW + 'px" aria-label="' + esc(fmt(d, { weekday: 'long', day: 'numeric', month: 'long' }) + ' · ' + k.length + ' · ' + T('seeDay')) + '">' + (k.length || '') + '<span>' + dots + '</span></button>';
      });
      h += '</div></div>';
      var g = null;
      data.units.forEach(function (u, ui) {
        var nm = split(u.n);
        if (nm[0] !== g) { g = nm[0]; h += '<div class="apl-r g"><div class="apl-n">' + esc(g) + '</div></div>'; }
        h += '<div class="apl-r"><div class="apl-n" title="' + esc(u.n) + '"><span>' + esc(nm[1] || nm[0]) + '</span></div><div class="apl-t" style="width:' + W + 'px">';
        days.forEach(function (d, j) { if (!at(u.k, d)) h += '<button type="button" class="apl-c' + (d < o.today ? ' p' : '') + '" data-free="' + ui + ',' + d + '" style="left:' + j * CW + 'px" aria-label="' + esc(u.n + ' · ' + fmt(d, { day: 'numeric', month: 'long' }) + ' · ' + T('free')) + '"></button>'; });
        data.blocks.forEach(function (b, bi) {
          if (b.k !== u.k) return;
          var x0 = Math.max(0, diff(from, b.a) * CW + CW / 2 + 1), x1 = Math.min(W, diff(from, b.b) * CW + CW / 2 - 1); if (x1 - x0 < 6) return;
          var cf = data.blocks.some(function (c) { return c !== b && c.k === b.k && c.a < b.b && b.a < c.b; });
          h += '<button type="button" class="apl-b s-' + esc(b.s) + (isExt(b) ? ' ext' : '') + (cf ? ' cf' : '') + '"' + (cf ? ' title="' + esc(T('conf')) + '"' : '') + ' data-b="' + bi + '" style="left:' + x0 + 'px;width:' + (x1 - x0) + 'px">' + esc(label(b)) + '</button>';
        });
        h += '</div></div>';
      });
      root.innerHTML = h + '</div></div>';
      var sc = root.querySelector('.apl-sc'); if (sx != null) sc.scrollLeft = sx;
    }
    function load() {
      var my = ++seq; state = 'load'; if (!data) paint();
      return o.fetchOcc(from, plus(from, N - 1)).then(function (j) { if (my !== seq) return; data = { units: j.units || [], blocks: j.blocks || [] }; state = 'ok'; paint(); })
        .catch(function () { if (my !== seq) return; state = 'err'; paint(); });
    }
    function dl(rows) { return '<dl class="apl-f">' + rows.map(function (r) { return '<div><dt>' + esc(r[0]) + '</dt><dd>' + esc(r[1]) + (r[2] ? '<small>' + esc(r[2]) + '</small>' : '') + '</dd></div>'; }).join('') + '</dl>'; }
    function long(d) { return fmt(d, { weekday: 'long', day: 'numeric', month: 'long' }); }
    function sd(d) { return fmt(d, { day: 'numeric', month: 'short' }); }
    function unitName(k) { var u = data.units.filter(function (x) { return x.k === k; })[0]; return u ? u.n : k; }
    function pBlock(b) {
      var man = b.s === 'manuel', nm = b.ref && o.name ? o.name(b.ref) : '', acts = '';
      if (b.ref && o.onOpen) acts += '<button type="button" class="apl-btn dk" data-open="' + esc(b.ref) + '">' + T('open') + '</button>';
      if (man && can.block) acts += '<button type="button" class="apl-btn dk" data-unb="' + data.blocks.indexOf(b) + '">' + T('unblock') + '</button>';
      openP('<span class="apl-tag' + (isExt(b) ? ' ext' : '') + (man ? ' x' : '') + '">' + esc(srcLabel(b)) + '</span><h3>' + esc(nm || (man ? (b.t || T('blocked')) : srcLabel(b))) + '</h3><p>' + esc(unitName(b.k)) + '</p>'
        + dl([[T('inn'), sd(b.a)], [T('out'), sd(b.b)], [T('nights'), String(diff(b.a, b.b))], [T('origin'), srcLabel(b)]])
        + (data.blocks.some(function (c) { return c !== b && c.k === b.k && c.a < b.b && b.a < c.b; }) ? '<p class="apl-e">' + T('conf') + '.</p>' : '')
        + (!man && !b.ref && (b.s === 'airbnb' || b.s === 'booking' || b.s === 'autre') ? '<p class="apl-hint">' + T('sync') + '</p>' : '')
        + '<p class="apl-e" role="alert"></p><div class="apl-acts">' + acts + '<button type="button" class="apl-btn" data-x>' + T('close') + '</button></div>');
    }
    function pFree(u, d) {
      var past = d < o.today, nb = null; data.blocks.forEach(function (b) { if (b.k === u.k && b.a > d && (!nb || b.a < nb)) nb = b.a; });
      var h = '<span class="apl-tag f">' + (past ? T('past') : T('free')) + '</span><h3>' + esc(long(d)) + '</h3><p>' + esc(u.n) + '</p>';
      if (!past && can.add && o.onAdd) h += '<div class="apl-acts"><button type="button" class="apl-btn go" data-add="' + esc(u.k) + ',' + d + '">' + T('add') + '</button></div>';
      if (!past && can.block) h += '<form class="apl-fm" data-k="' + esc(u.k) + '" data-a="' + d + '"><label><span>' + T('until') + '</span><input type="date" name="b" required min="' + plus(d, 1) + '"' + (nb ? ' max="' + nb + '"' : '') + ' value="' + plus(d, 1) + '"></label><label><span>' + T('note') + '</span><input type="text" name="t" maxlength="80" autocomplete="off"></label><p class="apl-e" role="alert"></p><button type="submit" class="apl-btn dk">' + T('block') + '</button></form>';
      openP(h + '<div class="apl-acts"><button type="button" class="apl-btn" data-x>' + T('close') + '</button></div>');
    }
    function fail(m) { var e = pn.querySelector('.apl-e'); pn.classList.remove('busy'); if (e) e.textContent = m || T('bad'); }
    function done() { pn.classList.remove('busy'); shut(); load(); }

    root.addEventListener('click', function (x) {
      var t = x.target.closest('button'); if (!t || !root.contains(t)) return; var a = t.dataset;
      if (a.go != null) { if (a.go === 'r') { load(); return; } from = a.go === '0' ? plus(o.today, -1) : plus(from, +a.go); sx = 0; data = null; load(); return; }
      if (a.day) { if (o.onDay) o.onDay(a.day); return; }
      if (a.b != null) { pBlock(data.blocks[+a.b]); return; }
      if (a.free) { var p = a.free.split(','); pFree(data.units[+p[0]], p[1]); }
    });
    ov.addEventListener('click', function (x) {
      if (x.target === ov) { shut(); return; }
      var t = x.target.closest('button'); if (!t) return; var a = t.dataset;
      if ('x' in a) { shut(); return; }
      if (a.open) { o.onOpen(a.open); return; }
      if (a.add) { var p = a.add.split(','); shut(); o.onAdd(p[0], p[1]); return; }
      if (a.unb != null) { var b = data.blocks[+a.unb]; pn.classList.add('busy'); o.unblock(b.k, b.a, b.b).then(done, function (e) { fail(e && e.message); }); }
    });
    ov.addEventListener('submit', function (x) {
      x.preventDefault(); var f = x.target; if (pn.classList.contains('busy')) return; pn.classList.add('busy');
      o.block(f.dataset.k, f.dataset.a, f.elements.b.value, f.elements.t.value.trim()).then(done, function (e) { fail(e && e.message); });
    });
    document.addEventListener('keydown', function (x) { if (x.key === 'Escape') shut(); });
    var rz = 0; window.addEventListener('resize', function () { clearTimeout(rz); rz = setTimeout(function () { if (root.offsetParent && data) paint(); }, 150); });
    load();
    return { reload: load, repaint: function () { if (data) paint(); }, go: function (d) { from = plus(d, -1); data = null; return load(); } };
  }
  window.AdmPlan = { mount: mount };
})();
