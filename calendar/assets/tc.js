/* Calendrier d'équipe : trajets (grille horaire par quarts d'heure, regroupement en bandes), excursions (blocs par excursion), logements (barres par appartement).
   Clic sur une bande → panneau à droite avec ses réservations ; clic sur une réservation → second panneau, relié à elle par un trait. */
(function () {
  'use strict';
  var B = window.TC, app = document.getElementById('app');
  var MQ = window.matchMedia('(max-width:899px)');
  var DJ = ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'], DL = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
  var MO = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
  var PAL = ['#A8512D', '#3E6B4E', '#2F5D7C', '#8C6212', '#6B4A7A', '#4F6B6B', '#7A3A4A', '#566B2F'];
  var LBL = { tr: { one: 'trajet', many: 'trajets', who: 'Chauffeur', empty: 'Aucun trajet ce jour' }, ex: { one: 'excursion', many: 'excursions', who: 'Guide / chauffeur', empty: 'Aucune excursion ce jour' }, ac: { one: 'séjour', many: 'séjours', who: 'Qui s\'en occupe', empty: '' } };
  var L = LBL[B.cal];
  var S = { drivers: [], colors: {}, photos: {}, week: monday(B.today), day: B.today, ev: [], rows: [], people: [], bands: [], b1: null, e2: null, json: '', anim: true, loaded: '' };

  /* ---------- dates ---------- */
  function pd(s) { var p = s.split('-'); return new Date(Date.UTC(+p[0], +p[1] - 1, +p[2])); }
  function fd(d) { return d.toISOString().slice(0, 10); }
  function add(s, n) { var d = pd(s); d.setUTCDate(d.getUTCDate() + n); return fd(d); }
  function monday(s) { var d = pd(s), w = (d.getUTCDay() + 6) % 7; return add(s, -w); }
  function dow(s) { return pd(s).getUTCDay(); }
  function short(s) { var d = pd(s); return DJ[d.getUTCDay()] + ' ' + d.getUTCDate() + ' ' + MO[d.getUTCMonth()]; }
  function long(s) { var d = pd(s); return DL[d.getUTCDay()] + ' ' + d.getUTCDate() + ' ' + MO[d.getUTCMonth()] + ' ' + d.getUTCFullYear(); }
  function tm(s) { return +s.slice(0, 2) * 60 + +s.slice(3, 5); }
  function hm(m) { m = Math.max(0, Math.min(1440, m)); return ('0' + Math.floor(m / 60) % 24).slice(-2) + ':' + ('0' + m % 60).slice(-2); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function plural(n, k) { return n + ' ' + (n === 1 ? L.one : L.many); }
  function days() { return MQ.matches ? [S.day] : [0, 1, 2, 3, 4, 5, 6].map(function (i) { return add(S.week, i); }); }
  function col(name) { if (!name) return null; if (S.colors[name]) return S.colors[name]; var h = 0; for (var i = 0; i < name.length; i++) h = (h * 31 + name.charCodeAt(i)) >>> 0; return PAL[h % PAL.length]; }
  function evOn(d) { return S.ev.filter(function (e) { return e.date === d; }); }

  /* ---------- données ---------- */
  function load(silent) {
    var a = S.week, b = add(S.week, 6), key = a;
    return fetch('/api/events?c=' + B.cal + '&from=' + a + '&to=' + b, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) {
      if (r.status === 401) { location.href = '/login'; throw 0; }
      if (!r.ok) throw new Error('http ' + r.status);
      return r.json();
    }).then(function (j) {
      if (key !== S.week) return;
      var js = JSON.stringify([j.events, j.rows]);
      S.people = j.people || []; S.drivers = j.drivers || S.drivers; S.colors = j.colors || S.colors; S.photos = j.photos || S.photos; S.rows = j.rows || [];
      if (silent && js === S.json) return;
      S.json = js; S.ev = j.events; S.loaded = key;
      render(silent);
    }).catch(function (e) { if (e && !silent) { app.innerHTML = '<p class="msg">Impossible de charger le calendrier. Vérifiez la connexion puis rechargez.</p>'; } });
  }

  /* ---------- regroupement en bandes ---------- */
  function lanes(bands) {
    bands.sort(function (a, b) { return a.s - b.s || a.e - b.e; });
    var cl = [], end = -1, max = 0;
    function done() { if (!cl.length) return; var ln = []; cl.forEach(function (b) { var i = -1; for (var k = 0; k < ln.length; k++) if (ln[k] <= b.s) { i = k; break; } if (i < 0) { i = ln.length; ln.push(0); } ln[i] = b.e; b.lane = i; }); cl.forEach(function (b) { b.n = ln.length; }); max = Math.max(max, ln.length); cl = []; end = -1; }
    bands.forEach(function (b) { if (cl.length && b.s >= end) done(); cl.push(b); end = Math.max(end, b.e); });
    done(); return max;
  }
  function bandsFor(evs, cap) {
    var items = evs.map(function (e) { var s = tm(e.time); return { s: s, e: s + e.min, list: [e] }; });
    [0, 15, 30, 60].forEach(function () { });
    var gs = [0, 15, 30, 60];
    for (var g = 0; g < gs.length; g++) {
      var bands;
      if (!gs[g]) bands = items.map(function (x) { return { s: x.s, e: x.e, list: x.list }; });
      else { var m = {}; bands = []; items.forEach(function (x) { var k = Math.floor(x.s / gs[g]); if (!m[k]) { m[k] = { s: x.s, e: x.e, list: [] }; bands.push(m[k]); } m[k].s = Math.min(m[k].s, x.s); m[k].e = Math.max(m[k].e, x.e); m[k].list.push(x.list[0]); }); }
      if (lanes(bands) <= cap) return bands;
    }
    /* dernier recours : une bande par ensemble de trajets qui se chevauchent */
    items.sort(function (a, b) { return a.s - b.s || a.e - b.e; });
    var out = [], cur = null;
    items.forEach(function (x) { if (cur && x.s < cur.e) { cur.e = Math.max(cur.e, x.e); cur.list.push(x.list[0]); } else { cur = { s: x.s, e: x.e, list: [x.list[0]] }; out.push(cur); } });
    lanes(out); return out;
  }
  function bandColor(list) {
    var w = list.map(function (e) { return e.who; }), n = w.filter(Boolean).length;
    if (!n) return { c: null, un: list.length };
    var u = {}; w.forEach(function (x) { if (x) u[x] = 1; });
    var names = Object.keys(u);
    return { c: names.length === 1 && n === list.length ? col(names[0]) : '#6A665C', un: list.length - n };
  }

  /* ---------- rendu ---------- */
  function render(keep) {
    var st = app.querySelector('.cal'), sx = st ? st.scrollLeft : 0, sy = st ? st.scrollTop : 0, first = !st;
    var ds = days(), wk = S.week, we = add(wk, 6);
    var tot = S.ev.length, un = S.ev.filter(function (e) { return !e.who; }).length;
    var d0 = pd(ds[0]), d1 = pd(ds[ds.length - 1]);
    var title = ds.length === 1 ? long(ds[0]) : d0.getUTCDate() + (d0.getUTCMonth() !== d1.getUTCMonth() ? ' ' + MO[d0.getUTCMonth()] : '') + ' – ' + d1.getUTCDate() + ' ' + MO[d1.getUTCMonth()] + ' ' + d1.getUTCFullYear();
    var sub = tot ? plural(tot, 'x') + (un ? ' · <span style="color:var(--clay)">' + un + ' sans attribution</span>' : ' · tout est attribué') + ' cette semaine' : 'Rien cette semaine';
    var strip = '';
    for (var i = 0; i < 7; i++) { var d = add(wk, i), n = evOn(d).length; strip += '<button data-d="' + d + '" class="' + (d === S.day ? 'on ' : '') + (d === B.today ? 'today' : '') + '"><span>' + DJ[dow(d)] + '</span><b>' + pd(d).getUTCDate() + '</b><i>' + (n || '') + '</i></button>'; }
    var open1 = S.b1 ? ' on' : '', open2 = S.e2 ? ' on' : '';
    var html = '<div class="bar"><h1>' + esc(title) + '<small>' + sub + '</small></h1><div class="nav"><button data-a="prev" aria-label="Précédent">‹</button><button data-a="today">Aujourd\'hui</button><button data-a="next" aria-label="Suivant">›</button></div></div><div class="strip">' + strip + '</div>'
      + '<div class="wrap"><div class="cal" id="cal">' + body(ds) + '</div><aside class="pan p1' + open1 + '" id="p1" aria-live="polite"></aside><aside class="pan p2' + open2 + '" id="p2"></aside><svg class="link" id="lk"></svg></div><div class="bg' + (S.b1 || S.e2 ? ' on' : '') + '" id="bg"></div>';
    app.innerHTML = html;
    var cal = document.getElementById('cal');
    if (first || !keep) { cal.scrollLeft = 0; cal.scrollTop = firstScroll(); } else { cal.scrollLeft = sx; cal.scrollTop = sy; }
    S.anim = false;
    paintPanels(true);
    var sd = app.querySelector('.strip .on'); if (sd && sd.scrollIntoView) { try { sd.scrollIntoView({ inline: 'center', block: 'nearest' }); } catch (e) { } }
  }
  function firstScroll() {
    if (B.cal !== 'tr') return 0;
    var ev = days().reduce(function (a, d) { return a.concat(evOn(d)); }, []);
    var lo = range().lo;
    var early = ev.map(function (e) { return tm(e.time); }).filter(function (x) { return x >= 360; });
    var all = ev.map(function (e) { return tm(e.time); });
    var m = early.length ? Math.min.apply(null, early) : all.length ? Math.min.apply(null, all) : 8 * 60;
    return Math.max(0, (Math.max(m, lo) - lo) / 15 * ROW() - 70);
  }
  function ROW() { return MQ.matches ? 22 : 20; }
  function range() {
    var ev = days().reduce(function (a, d) { return a.concat(evOn(d)); }, []);
    var lo = 360, hi = 1380;
    ev.forEach(function (e) { var s = tm(e.time); lo = Math.min(lo, Math.floor(s / 60) * 60); hi = Math.max(hi, Math.ceil((s + e.min) / 60) * 60); });
    return { lo: lo, hi: Math.min(1440, hi) };
  }
  function body(ds) { return B.cal === 'tr' ? gridTr(ds) : B.cal === 'ex' ? gridEx(ds) : gridAc(ds); }
  function head(d, k) {
    var n = evOn(d).length;
    return '<div class="gh' + (d === B.today ? ' today' : '') + (k === 0 ? ' g0' : '') + '"><span>' + DJ[dow(d)] + '</span> <b>' + pd(d).getUTCDate() + ' ' + MO[pd(d).getUTCMonth()] + '</b>' + (n ? '<i>' + n + '</i>' : '') + '</div>';
  }

  /* --- trajets --- */
  function gridTr(ds) {
    var r = range(), R = ROW(), rows = (r.hi - r.lo) / 15, H = rows * R;
    var cap = MQ.matches ? 3 : (window.innerWidth > 1500 ? 4 : window.innerWidth > 1100 ? 3 : 2);
    S.bands = [];
    var h = '<div class="grid" style="--n:' + ds.length + ';--row:' + R + 'px"><div class="gh g0"></div>';
    ds.forEach(function (d, k) { h += head(d, k); });
    h += '<div class="hrs" style="height:' + H + 'px">';
    for (var m = r.lo; m < r.hi; m += 60) h += '<span style="top:' + ((m - r.lo) / 15 * R + (m === r.lo ? 8 : 0)) + 'px">' + hm(m) + '</span>';
    h += '</div>';
    ds.forEach(function (d) {
      var bands = bandsFor(evOn(d), cap), idx0 = S.bands.length;
      h += '<div class="col' + (d === B.today ? ' today' : '') + '" style="height:' + H + 'px">';
      if (d === B.today) { var nm = nowMin(); if (nm >= r.lo && nm <= r.hi) h += '<div class="now" style="top:' + ((nm - r.lo) / 15 * R) + 'px"></div>'; }
      bands.forEach(function (b, i) {
        b.day = d; b.id = S.bands.length; b.key = key; S.bands.push(b);
        var top = (b.s - r.lo) / 15 * R, hh = Math.max(R, (b.e - b.s) / 15 * R) - 2, w = 100 / b.n, c = bandColor(b.list), one = b.list.length === 1, e0 = b.list[0];
        var inner;
        if (one) inner = '<b>' + e0.time + (hh > 30 ? ' · ' + esc(e0.client) : '') + '</b>' + (hh > 26 ? '<span>' + esc(e0.from) + ' → ' + esc(e0.to) + '</span>' : '');
        else inner = '<span class="n">' + b.list.length + '</span><b>' + hm(b.s) + '–' + hm(b.e) + '</b>' + (hh > 24 ? '<span>' + b.list.length + ' trajets</span>' : '') + (hh > 40 && c.un ? '<em>' + c.un + ' à attribuer</em>' : '');
        h += '<button type="button" class="bd' + (one ? '' : ' multi') + (c.c ? '' : ' un') + (S.b1 === b.key() ? ' sel' : '') + '" data-b="' + b.id + '" style="--i:' + Math.min(i, 30) + ';top:' + top + 'px;height:' + hh + 'px;left:calc(' + (b.lane * w) + '% + 2px);width:calc(' + w + '% - 4px);' + (c.c ? '--c:' + c.c : '') + '" aria-label="' + esc(hm(b.s) + ' ' + plural(b.list.length, 'x')) + '">' + inner + '</button>';
      });
      h += '</div>';
    });
    return h + '</div>';
  }
  function nowMin() { var p = new Intl.DateTimeFormat('fr-FR', { timeZone: 'Africa/Casablanca', hour: '2-digit', minute: '2-digit', hour12: false }).format(new Date()).split(':'); return +p[0] * 60 + +p[1]; }

  /* --- excursions --- */
  function gridEx(ds) {
    S.bands = [];
    var h = '<div class="exg" style="--n:' + ds.length + '">';
    ds.forEach(function (d) {
      var evs = evOn(d), g = {}, ord = [];
      evs.forEach(function (e) { var k = e.item || e.label; if (!g[k]) { g[k] = []; ord.push(k); } g[k].push(e); });
      h += '<div class="exc' + (d === B.today ? ' today' : '') + '">' + head(d, 0) + '<div class="exb">';
      if (!ord.length) h += '<p class="vide">' + L.empty + '</p>';
      ord.forEach(function (k, i) {
        var list = g[k], b = { s: 0, e: 0, list: list, day: d, id: S.bands.length, label: list[0].label, key: key }; S.bands.push(b);
        var c = bandColor(list), ppl = list.reduce(function (a, e) { return a + (e.pax || 0); }, 0), cc = c.c && c.c !== '#1C1B18' ? c.c : col(k);
        h += '<button type="button" class="xb' + (S.b1 === b.key() ? ' sel' : '') + '" data-b="' + b.id + '" style="--c:' + cc + ';--i:' + i + '"><b>' + esc(list[0].label) + '</b><span>' + list.length + ' rés.' + ' · ' + ppl + ' pers.</span>' + (c.un ? '<em>' + c.un + ' à attribuer</em>' : '<span>Tout est attribué</span>') + '</button>';
      });
      h += '</div></div>';
    });
    return h + '</div>';
  }

  /* --- logements --- */
  function gridAc(ds) {
    S.bands = [];
    var n = ds.length, lw = MQ.matches ? '104px' : '170px', rows = S.rows.slice();
    S.ev.forEach(function (e) { if (!rows.some(function (r) { return r.key === e.row; })) rows.push({ key: e.row, label: e.label, unit: '' }); });
    var h = '<div class="ag" style="--n:' + n + ';--lw:' + lw + '"><div class="gh lb g0"><span>Logement</span></div>';
    ds.forEach(function (d, k) { h += head(d, 1); });
    if (!rows.length) h += '<p class="msg" style="grid-column:1/-1">Aucun logement dans le catalogue.</p>';
    rows.forEach(function (r) {
      h += '<div class="rl"><b>' + esc(r.label) + '</b>' + (r.unit ? '<small>' + esc(r.unit) + '</small>' : '') + '</div><div class="rw">';
      var ti = ds.indexOf(B.today); if (ti >= 0) h += '<div class="tdy" style="left:' + (ti / n * 100) + '%;width:' + (100 / n) + '%"></div>';
      S.ev.filter(function (e) { return e.row === r.key; }).forEach(function (e, i) {
        var a = (diff(ds[0], e.date) + .5), b = (diff(ds[0], e.end) + .5);
        if (b <= 0 || a >= n) return;
        var ca = Math.max(a, 0), cb = Math.min(b, n), c = col(e.who);
        var bd = { s: 0, e: 0, list: [e], day: e.date, id: S.bands.length, key: key }; S.bands.push(bd);
        h += '<button type="button" class="sb' + (c ? '' : ' un') + (S.b1 === bd.key() ? ' sel' : '') + '" data-b="' + bd.id + '" style="--i:' + i + ';left:calc(' + (ca / n * 100) + '% + 1px);width:calc(' + ((cb - ca) / n * 100) + '% - 2px);' + (c ? '--c:' + c : '') + '"><b>' + esc(e.client) + '</b><span>' + (a < 0 ? '← ' : '') + e.nights + ' nuit' + (e.nights > 1 ? 's' : '') + (e.pax ? ' · ' + e.pax + ' pers.' : '') + (b > n ? ' →' : '') + '</span></button>';
      });
      h += '</div>';
    });
    return h + '</div>';
  }
  function diff(a, b) { return Math.round((pd(b) - pd(a)) / 864e5); }

  /* identifiant stable d'une bande (pour garder la sélection après une mise à jour) */
  function key() { return this.day + '|' + this.list.map(function (e) { return e.id; }).join(','); }

  /* ---------- panneaux ---------- */
  function who(e) { var c = col(e.who), ph = S.photos[e.who]; return e.who ? '<span class="chip" style="--c:' + c + '">' + (ph ? '<img src="/assets/ph/' + esc(ph) + '.jpg" alt="" width="18" height="18">' : '') + esc(e.who) + '</span>' : '<span class="chip un">À attribuer</span>'; }
  function findBand() { return S.bands.filter(function (b) { return b.key() === S.b1; })[0]; }
  function findEv(id) { return S.ev.filter(function (e) { return e.id === id; })[0]; }
  function paintPanels(quiet) {
    var p1 = document.getElementById('p1'), p2 = document.getElementById('p2'); if (!p1) return;
    var b = S.b1 ? findBand() : null, e = S.e2 ? findEv(S.e2) : null;
    if (S.b1 && !b) { S.b1 = null; S.e2 = null; }
    var direct = b && b.list.length === 1;
    if (b && !direct) {
      var u = b.list.filter(function (x) { return !x.who; }).length;
      var sorted = b.list.slice().sort(function (x, y) { return (x.time || '').localeCompare(y.time || '') || x.client.localeCompare(y.client); });
      var ttl = B.cal === 'tr' ? long(b.day).replace(/^\w/, function (c) { return c.toUpperCase(); }) : (b.label || '');
      var sb = B.cal === 'tr' ? hm(b.s) + '–' + hm(b.e) + ' · ' : B.cal === 'ex' ? long(b.day) + ' · ' : '';
      p1.innerHTML = '<div class="in"><div class="ph"><div><h2>' + esc(ttl) + '</h2><p>' + sb + plural(b.list.length, 'x') + (u ? ' · <span style="color:var(--clay)">' + u + ' à attribuer</span>' : '') + '</p></div><button class="x" data-a="close1" aria-label="Fermer">×</button></div><div class="pb"><ul class="rows">'
        + sorted.map(function (x, i) { return '<li><button type="button" class="rw2' + (S.e2 === x.id ? ' sel' : '') + '" data-e="' + x.id + '" style="--i:' + Math.min(i, 20) + '"><span class="t">' + (x.time || x.pax + 'p') + '</span><span class="m">' + esc(B.cal === 'tr' ? x.from + ' → ' + x.to : x.client) + '<span>' + esc(B.cal === 'tr' ? x.client + (x.pax ? ' · ' + x.pax + ' pers.' : '') : (x.pax || 0) + ' pers.' + (x.hotel ? ' · ' + x.hotel : '')) + '</span></span>' + who(x) + '</button></li>'; }).join('') + '</ul></div></div>';
      p1.classList.add('on');
    } else if (direct) { p1.innerHTML = detail(b.list[0], false); wire(p1, b.list[0]); p1.classList.add('on'); }
    else { p1.classList.remove('on'); }
    if (e && !direct) { p2.innerHTML = detail(e, true); wire(p2, e); p2.classList.add('on'); } else p2.classList.remove('on');
    document.getElementById('bg').classList.toggle('on', !!(S.b1));
    var lk = document.getElementById('lk'); if (lk) lk.innerHTML = ''; /* el trazo se quita al instante; solo se dibuja de nuevo cuando el panel ya está abierto */
    clearTimeout(S.lt); S.lt = setTimeout(link, quiet ? 40 : 330);
  }
  function detail(e, back) {
    var tr = B.cal === 'tr', ac = B.cal === 'ac', ex = B.cal === 'ex';
    var ttl = tr ? esc(e.from) + ' → ' + esc(e.to) : esc(e.label);
    var when = tr ? long(e.date) + ' · ' + e.time + ' (≈ ' + Math.floor(e.min / 60) + ' h ' + ('0' + e.min % 60).slice(-2) + ')' : ac ? 'Du ' + short(e.date) + ' au ' + short(e.end) + ' · ' + e.nights + ' nuit' + (e.nights > 1 ? 's' : '') : long(e.date);
    var tel = e.phone ? '<a href="tel:' + esc(e.phone.replace(/[^\d+]/g, '')) + '">' + esc(e.phone) + '</a>' : '—';
    var rows = [['Client', esc(e.client)], ['Téléphone', tel]];
    if (e.pax) rows.push([ac ? 'Voyageurs' : 'Personnes', e.pax]);
    if (tr) { if (e.vehicle) rows.push(['Véhicule', esc(e.vehicle)]); if (e.flight) rows.push(['Vol', esc(e.flight)]); if (e.seats) rows.push(['Sièges enfant', e.seats]); if (e.km) rows.push(['Distance', '≈ ' + e.km + ' km']); }
    if (ex && e.hotel) rows.push(['Prise en charge', esc(e.hotel)]);
    if (e.paid) rows.push(['Payé en ligne', esc(e.paid)]); if (e.rest) rows.push(['À encaisser', '<span class="due">' + esc(e.rest) + ' sur place</span>']);
    rows.push(['Réservation', esc(e.ref)]);
    if (e.note) rows.push(['Note', esc(e.note)]);
    var wa = e.phone ? 'https://wa.me/' + e.phone.replace(/\D/g, '') : '';
    var lk = (wa ? '<a href="' + wa + '" target="_blank" rel="noopener">WhatsApp</a>' : '') + (e.map ? '<a href="' + esc(e.map) + '" target="_blank" rel="noopener">Itinéraire</a>' : '') + (e.email ? '<a href="mailto:' + esc(e.email) + '">E-mail</a>' : '');
    var asg = '<div class="as"><h3>' + L.who + '</h3>' + (B.edit ? picker(e) + '<div class="ok" role="status"></div>'
      : '<div>' + who(e) + '</div>' + (B.restricted ? '' : '<p class="hint" style="margin:0;color:var(--mute);font-size:13px">Votre compte est en lecture seule.</p>')) + '</div>';
    return '<div class="in"><div class="ph">' + (back ? '<button class="x back" data-a="back" aria-label="Retour">‹</button>' : '') + '<div><h2>' + ttl + (e.back ? '<span class="tag">Retour</span>' : '') + '</h2><p>' + when + '</p></div><button class="x" data-a="' + (back ? 'close2' : 'close1') + '" aria-label="Fermer">×</button></div>'
      + '<div class="pb"><div class="dt"><dl>' + rows.map(function (r) { return '<dt>' + r[0] + '</dt><dd>' + r[1] + '</dd>'; }).join('') + '</dl>' + (lk ? '<div class="lk">' + lk + '</div>' : '') + asg + '</div></div></div>';
  }
  /* Liste des chauffeurs : photo, nom, couleur. Un appui attribue ; l'attribution actuelle est entourée. */
  function dvBtn(d, e) {
    var ini = esc((d.name || '?').charAt(0).toUpperCase());
    return '<button type="button" class="dv' + (d.name === e.who ? ' on' : '') + '" data-a="pick" data-n="' + esc(d.name) + '" style="--c:' + esc(d.color) + '" aria-pressed="' + (d.name === e.who) + '"><span class="dvi">' + (d.photo ? '<img src="/assets/ph/' + esc(d.photo) + '.jpg" alt="" width="40" height="40">' : '<i>' + ini + '</i>') + '</span><b>' + esc(d.name) + '</b></button>';
  }
  function picker(e) {
    var ds = S.drivers.slice();
    if (e.who && !ds.some(function (d) { return d.name === e.who; })) ds.push({ name: e.who, photo: '', color: col(e.who) });
    if (!ds.length) return '<p class="hint" style="margin:0;color:var(--mute);font-size:13px">Aucun chauffeur dans la liste. Ajoutez-en dans Admin &gt; Équipe.</p>';
    return '<div class="dvs" role="group" aria-label="Choisir un chauffeur">' + ds.map(function (d) { return dvBtn(d, e); }).join('') + '</div>' + (e.who ? '<div class="row"><button class="bt sm ghost" data-a="clear">Retirer l\'attribution</button></div>' : '');
  }
  function wire(p, e) {
    var ok = p.querySelector('.ok');
    p.onclick = function (ev) {
      var t = ev.target.closest('[data-a]'); if (!t || !ok) return; var a = t.getAttribute('data-a');
      if (a === 'pick') save(e, t.getAttribute('data-n'), ok);
      else if (a === 'clear') save(e, '', ok);
    };
  }
  function save(e, v, ok) {
    ok.className = 'ok'; ok.textContent = 'Enregistrement…';
    fetch('/api/assign', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ev: e.id, who: v, csrf: B.csrf }) })
      .then(function (r) { return r.json().then(function (j) { return [r.ok, j]; }); })
      .then(function (x) { if (!x[0]) { ok.className = 'ko'; ok.textContent = x[1].error || 'Échec.'; return; } e.who = x[1].who; S.people = x[1].people || S.people; S.drivers = x[1].drivers || S.drivers; S.colors = x[1].colors || S.colors; S.json = ''; refresh(true); var o = document.querySelector('.pan.on .ok'); if (o) o.textContent = e.who ? 'Attribué à ' + e.who + '.' : 'Attribution retirée.'; })
      .catch(function () { ok.className = 'ko'; ok.textContent = 'Connexion impossible.'; });
  }
  function refresh(keep) { render(true); }

  /* ---------- trait de liaison (bureau) ---------- */
  function link() {
    var svg = document.getElementById('lk'); if (!svg) return; svg.innerHTML = '';
    if (MQ.matches) return;
    var wrap = svg.parentNode.getBoundingClientRect(), cal = document.getElementById('cal').getBoundingClientRect();
    function pt(el, side) { var r = el.getBoundingClientRect(); return { x: (side === 'r' ? r.right : r.left) - wrap.left, y: r.top + Math.min(r.height / 2, 24) - wrap.top, vis: r.bottom > cal.top && r.top < cal.bottom }; }
    function path(a, b) { var dx = Math.max(24, (b.x - a.x) / 2), d = 'M' + a.x + ' ' + a.y + ' C' + (a.x + dx) + ' ' + a.y + ' ' + (b.x - dx) + ' ' + b.y + ' ' + b.x + ' ' + b.y; var p = document.createElementNS('http://www.w3.org/2000/svg', 'path'); p.setAttribute('d', d); var len = Math.hypot(b.x - a.x, b.y - a.y) * 1.3 + 20; p.style.setProperty('--len', len); svg.appendChild(p); var c = document.createElementNS('http://www.w3.org/2000/svg', 'circle'); c.setAttribute('cx', a.x); c.setAttribute('cy', a.y); c.setAttribute('r', 3.5); svg.appendChild(c); }
    var b = S.b1 && document.querySelector('[data-b].sel'), p1 = document.getElementById('p1'), p2 = document.getElementById('p2');
    if (b && p1.classList.contains('on')) { var a = pt(b, 'r'), t = pt(p1, 'l'); t.y = p1.getBoundingClientRect().top - wrap.top + 38; if (a.vis) path(a, t); }
    var r = S.e2 && p1.querySelector('.rw2.sel');
    if (r && p2.classList.contains('on')) { var a2 = pt(r, 'r'), t2 = pt(p2, 'l'); t2.y = p2.getBoundingClientRect().top - wrap.top + 38; var rb = r.getBoundingClientRect(), pb = p1.querySelector('.pb').getBoundingClientRect(); if (rb.bottom > pb.top && rb.top < pb.bottom) path(a2, t2); }
  }

  /* ---------- événements ---------- */
  function go(week, day) {
    S.week = week; S.day = day; S.b1 = null; S.e2 = null; S.json = ''; S.anim = true;
    history.replaceState(null, '', '#' + day);
    if (S.loaded !== week) load(false); else render(false);
  }
  app.addEventListener('click', function (ev) {
    var t = ev.target.closest('button'); if (!t) return;
    var a = t.getAttribute('data-a'), narrow = MQ.matches;
    if (a === 'prev') { if (narrow) { var d = add(S.day, -1); go(monday(d), d); } else go(add(S.week, -7), add(S.day, -7)); }
    else if (a === 'next') { if (narrow) { var d2 = add(S.day, 1); go(monday(d2), d2); } else go(add(S.week, 7), add(S.day, 7)); }
    else if (a === 'today') go(monday(B.today), B.today);
    else if (a === 'close1') { S.b1 = null; S.e2 = null; render(true); }
    else if (a === 'close2' || a === 'back') { S.e2 = null; paintPanels(); app.querySelectorAll('.rw2.sel').forEach(function (x) { x.classList.remove('sel'); }); }
    else if (t.hasAttribute('data-d')) { S.day = t.getAttribute('data-d'); S.b1 = null; S.e2 = null; history.replaceState(null, '', '#' + S.day); render(false); }
    else if (t.hasAttribute('data-b')) { var b = S.bands[+t.getAttribute('data-b')]; var k = b.key(); S.b1 = S.b1 === k ? null : k; S.e2 = null; if (S.b1) { document.querySelectorAll('.sel').forEach(function (x) { x.classList.remove('sel'); }); t.classList.add('sel'); } else t.classList.remove('sel'); paintPanels(); }
    else if (t.hasAttribute('data-e')) { S.e2 = t.getAttribute('data-e'); app.querySelectorAll('.rw2').forEach(function (x) { x.classList.toggle('sel', x === t); }); paintPanels(); }
  });
  document.addEventListener('keydown', function (e) {
    if (/^(INPUT|TEXTAREA|SELECT)$/.test((document.activeElement || {}).tagName)) return;
    if (e.key === 'Escape') { if (S.e2) { S.e2 = null; paintPanels(); } else if (S.b1) { S.b1 = null; render(true); } }
    else if (e.key === 'ArrowLeft') { var b = app.querySelector('[data-a=prev]'); if (b) b.click(); }
    else if (e.key === 'ArrowRight') { var n = app.querySelector('[data-a=next]'); if (n) n.click(); }
  });
  window.addEventListener('resize', function () { clearTimeout(S.rt); S.rt = setTimeout(function () { render(true); }, 150); });
  MQ.addEventListener && MQ.addEventListener('change', function () { render(false); });
  app.addEventListener('click', function (e) { if (e.target.id === 'bg') { if (S.e2) { S.e2 = null; paintPanels(); } else { S.b1 = null; render(true); } } });
  app.addEventListener('scroll', function (e) { if (e.target.id === 'cal' || e.target.classList.contains('pb')) link(); }, true);
  setInterval(function () { if (!document.hidden && !document.activeElement.classList.contains("wi")) load(true); }, 90000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) load(true); });

  var h = (location.hash || '').slice(1);
  if (/^\d{4}-\d{2}-\d{2}$/.test(h)) { S.day = h; S.week = monday(h); }
  app.innerHTML = '<p class="msg">Chargement…</p>';
  load(false);
})();
