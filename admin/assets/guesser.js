/* Guesser : tout vient de /guesser/data (calculé et protégé par le serveur). Ici, seulement l'affichage : accueil (note de demain + 4 mosaïques) et 4 vues. */
(function () {
  var root = document.getElementById('gs'); if (!root) return;
  var HEAT = ['var(--h1)', 'var(--h2)', 'var(--h3)', 'var(--h4)', 'var(--h5)'];
  var PL = { all: ['Tout', 'var(--ink)'], air: ['Aéroport', 'var(--air)'], rail: ['Gare', 'var(--rail)'], city: ['Ville', 'var(--city)'] };
  var SRC = {
    vac: ['Vacances et fêtes', 'Maroc et France, les mêmes dates que pour les prix.'], own: ['Nos réservations', 'Réservations payées, jamais les essais.'],
    ev: ['Événements', 'La liste que vous tenez ici.'], season: ['Saison', 'Profil type par mois, à affiner avec une année de données.'],
    flights: ['Vols', 'Arrivées à Marrakech-Ménara, heure par heure.'], rail: ['Trains', 'Horaires ONCF vers Marrakech.'],
    weather: ['Météo', 'Prévision à 14 jours.'], traffic: ['Trafic', 'État des routes en direct.']
  };
  var T = function (s) { return window.ADM && ADM.t ? ADM.t(s) : s; };
  function el(tag, cls, txt) { var e = document.createElement(tag); if (cls) e.className = cls; if (txt != null) e.textContent = T(txt); return e; }
  function dt(d) { return new Date(d + 'T12:00:00'); }
  function lg() { return window.GS_LANG || (document.cookie.match(/(?:^|; )adm_lang=(fr|en|es)/) || [0, 'fr'])[1]; }
  function fmt(d, o) { try { return dt(d).toLocaleDateString(lg(), o); } catch (e) { return d; } }
  function long(d) { return fmt(d, { weekday: 'long', day: 'numeric', month: 'long' }); }
  function read(s) { return T(s <= 3 ? 'Journée calme' : s <= 6 ? 'Journée normale' : s <= 8 ? 'Journée chargée' : 'Journée très chargée'); }
  function why(x) {
    return x.w.map(function (w) { return w.k === 'own' ? w.n + ' ' + T(w.n === '1' ? 'réservation payée' : 'réservations payées') : w.n; }).join(' · ');
  }
  function trust(i) { return T(i < 15 ? 'Fiabilité haute' : i < 90 ? 'Fiabilité moyenne' : 'Estimation'); }
  function heat(s) { return HEAT[Math.min(4, Math.floor((s - 1) / 2))]; }
  function hh(h) { return (h < 10 ? '0' : '') + h + ' h'; }

  var D, sel = { all: true, air: false, rail: false, city: false }, hour = null, picked = null;

  function show() {
    var v = location.hash.slice(1); if (!root.querySelector('[data-v="' + v + '"]')) v = 'home';
    [].forEach.call(root.querySelectorAll('section[data-v]'), function (s) { s.hidden = s.getAttribute('data-v') !== v; });
    if (D && v === 'demain') demain();
    window.scrollTo(0, 0);
  }
  addEventListener('hashchange', show);
  var rz; addEventListener('resize', function () { clearTimeout(rz); rz = setTimeout(function () { if (D && location.hash === '#demain') demain(); }, 150); });

  function series(k) { return k === 'all' ? D.hours.air.map(function (v, h) { return v + D.hours.rail[h] + D.hours.city[h]; }) : D.hours[k]; }
  function peak(a) { var m = Math.max.apply(null, a); return m > 0 ? a.indexOf(m) : -1; }

  /* ---- Accueil ---- */
  function home() {
    var tm = D.days[1] || D.days[0], hero = document.getElementById('gs-hero'); hero.textContent = '';
    hero.appendChild(el('div', 'gs-hero-k', 'Demain')).appendChild(document.createTextNode(' · ' + long(tm.d)));
    var sc = hero.appendChild(el('div', 'gs-score')); sc.appendChild(el('b', '', String(tm.s))); sc.appendChild(el('i', '', 'sur 10'));
    hero.appendChild(el('p', 'gs-read')).textContent = read(tm.s);
    var w = why(tm); if (w) hero.appendChild(el('p', 'gs-why')).textContent = w;
    var st = hero.appendChild(el('div', 'gs-strip')); st.setAttribute('aria-label', T('Les 14 prochains jours'));
    D.days.slice(1, 15).forEach(function (x) {
      var c = st.appendChild(el('div')), u = c.appendChild(el('u')); u.style.height = (x.s * 10) + '%'; c.title = long(x.d) + ' · ' + x.s;
      c.appendChild(el('s')).textContent = fmt(x.d, { weekday: 'narrow' }).toUpperCase();
    });

    var tiles = document.getElementById('gs-tiles'); tiles.textContent = '';
    function tile(hash, pv, title, sub) { var a = tiles.appendChild(el('a', 'gs-tile')); a.href = '#' + hash; a.appendChild(pv); var b = a.appendChild(el('div')); b.appendChild(el('h3', '', title)); b.appendChild(el('p')).textContent = sub; }
    var all = series('all'), pk = peak(all), mx = Math.max.apply(null, all.concat(1)), p1 = el('div', 'pv');
    for (var h = 5; h < 24; h++) p1.appendChild(el('i')).style.height = Math.max(5, all[h] / mx * 100) + '%';
    tile('demain', p1, 'Heure par heure', pk < 0 ? T('Aucun transfert payé') : T('Pic à') + ' ' + hh(pk));
    var p2 = el('div', 'pv heat'), best = D.days.slice().sort(function (a, b) { return b.s - a.s || (a.d < b.d ? -1 : 1); })[0];
    for (var m = 0; m < 36; m++) { var seg = D.days.slice(Math.floor(m * D.days.length / 36), Math.floor((m + 1) * D.days.length / 36)); p2.appendChild(el('i')).style.background = heat(Math.round(seg.reduce(function (a, x) { return a + x.s; }, 0) / (seg.length || 1))); }
    tile('calendrier', p2, 'Calendrier', T('Prochain jour à 10 :') + ' ' + fmt(best.d, { day: 'numeric', month: 'long' }));
    var p3 = el('div', 'pv big'); p3.appendChild(el('b', '', String(D.events.length)));
    var nx = D.events.filter(function (e) { return e.d2 >= D.today; })[0];
    tile('evenements', p3, 'Événements', nx ? nx.title : T('Ajouter le premier'));
    var p4 = el('div', 'pv dots'), on = 0; D.sources.forEach(function (s) { var i = p4.appendChild(el('i')); if (s.on) { i.className = 'on'; on++; } });
    tile('sources', p4, 'Sources', on + ' ' + T('sur') + ' ' + D.sources.length + ' ' + T('branchées'));
  }

  /* ---- Demain ---- */
  function demain() {
    var box = document.getElementById('gs-dm'), tm = D.days[1] || D.days[0]; box.textContent = '';
    var h2 = box.appendChild(el('h2', '', 'Demain')); if (D.demo) h2.appendChild(el('span', 'gs-tag', 'Exemple'));
    box.appendChild(el('p', 'gs-sub')).textContent = long(tm.d) + ' · ' + T('note') + ' ' + tm.s + ' ' + T('sur 10') + (D.demo ? ' · ' + T('courbes d\'exemple, aucun transfert payé demain') : ' · ' + T('transferts payés par heure de prise en charge'));
    var seg = box.appendChild(el('div', 'gs-seg'));
    Object.keys(PL).forEach(function (k) {
      var b = seg.appendChild(el('button')); b.type = 'button'; b.setAttribute('aria-pressed', sel[k]); b.appendChild(el('i')).style.background = PL[k][1]; b.appendChild(document.createTextNode(T(PL[k][0])));
      b.onclick = function () { if (k === 'all') sel = { all: true, air: false, rail: false, city: false }; else { sel[k] = !sel[k]; sel.all = !(sel.air || sel.rail || sel.city); } demain(); };
    });
    var ks = Object.keys(PL).filter(function (k) { return sel[k]; }), S = {}; ks.forEach(function (k) { S[k] = series(k); });
    var all = series('all');
    if (!Math.max.apply(null, all)) { box.appendChild(el('p', 'gs-empty', 'Aucun transfert payé pour demain. Les courbes de l\'aéroport et de la gare arriveront avec les vols et les trains.')); return; }
    var W = Math.max(300, Math.min(812, (box.clientWidth || 720) - 2 * parseFloat(getComputedStyle(box).paddingLeft || 0))), H = Math.round(Math.max(230, Math.min(320, W * .62))), L = 30, R = 10, Tp = 14, B = 30, mx = Math.max.apply(null, ks.map(function (k) { return Math.max.apply(null, S[k]); }).concat(1)) * 1.12;
    var X = function (h) { return L + (W - L - R) * h / 23; }, Y = function (v) { return H - B - (H - B - Tp) * v / mx; };
    function path(a) { var d = 'M' + X(0) + ' ' + Y(a[0]); for (var i = 1; i < 24; i++) { var xm = (X(i - 1) + X(i)) / 2; d += ' C' + xm + ' ' + Y(a[i - 1]) + ' ' + xm + ' ' + Y(a[i]) + ' ' + X(i) + ' ' + Y(a[i]); } return d; }
    var o = '';
    for (var g = 0; g <= 3; g++) { var v = mx * g / 3; o += '<line x1="' + L + '" x2="' + (W - R) + '" y1="' + Y(v) + '" y2="' + Y(v) + '" stroke="#E1E4E8"/><text x="' + (L - 6) + '" y="' + (Y(v) + 4) + '" font-size="12" font-weight="600" text-anchor="end" fill="#4a4d55">' + Math.round(v) + '</text>'; }
    for (var t = 0; t < 24; t += 3) o += '<text x="' + X(t) + '" y="' + (H - 8) + '" font-size="12" font-weight="600" text-anchor="middle" fill="#4a4d55">' + t + '</text>';
    var css = getComputedStyle(root), col = function (k) { return k === 'all' ? '#0c0c0d' : css.getPropertyValue('--' + k).trim(); };
    ks.forEach(function (k) {
      var p = path(S[k]);
      if (ks.length === 1) o += '<path d="' + p + ' L' + X(23) + ' ' + Y(0) + ' L' + X(0) + ' ' + Y(0) + 'Z" fill="' + col(k) + '" opacity=".08"/>';
      o += '<path d="' + p + '" fill="none" stroke="' + col(k) + '" stroke-width="3" stroke-linecap="round"/>';
    });
    if (hour === null) hour = peak(all);
    o += '<line x1="' + X(hour) + '" x2="' + X(hour) + '" y1="' + Tp + '" y2="' + (H - B) + '" stroke="#0c0c0d" stroke-width="1.5"/>';
    ks.forEach(function (k) { o += '<circle cx="' + X(hour) + '" cy="' + Y(S[k][hour]) + '" r="6" fill="#fff" stroke="' + col(k) + '" stroke-width="3"/>'; });
    var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg'); svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H); svg.setAttribute('class', 'gs-chart'); svg.setAttribute('role', 'img'); svg.setAttribute('aria-label', T('Affluence par heure')); svg.innerHTML = o;
    function pick(ev) { var r = svg.getBoundingClientRect(), x = ((ev.touches ? ev.touches[0].clientX : ev.clientX) - r.left) / r.width * W, h = Math.max(0, Math.min(23, Math.round((x - L) / (W - L - R) * 23))); if (h !== hour) { hour = h; demain(); } }
    svg.addEventListener('click', pick); svg.addEventListener('touchmove', pick, { passive: true });
    box.appendChild(svg);
    var now = box.appendChild(el('div', 'gs-now')); now.appendChild(el('b')).textContent = hh(hour);
    now.appendChild(el('span')).textContent = ['air', 'rail', 'city'].map(function (k) { return T(PL[k][0]) + ' ' + D.hours[k][hour]; }).join(' · ');
    var ul = box.appendChild(el('ul', 'gs-peaks'));
    ['air', 'rail', 'city'].forEach(function (k) {
      var p = peak(D.hours[k]), li = ul.appendChild(el('li')); li.appendChild(el('i')).style.background = PL[k][1]; li.appendChild(document.createTextNode(T(PL[k][0])));
      li.appendChild(el('span')).textContent = p < 0 ? T('rien de prévu') : T('pic à') + ' ' + hh(p) + ' · ' + D.hours[k][p];
    });
  }

  /* ---- Calendrier ---- */
  function day(i) {
    var x = D.days[i], b = document.getElementById('gs-day'); picked = i; b.textContent = '';
    var l = b.appendChild(el('div')); l.appendChild(el('b')).textContent = fmt(x.d, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    l.appendChild(el('span')).textContent = [read(x.s), why(x), trust(i)].filter(Boolean).join(' · ');
    b.appendChild(el('strong', '', String(x.s)));
    [].forEach.call(document.querySelectorAll('#gs-y button'), function (q) { q.setAttribute('aria-pressed', q.dataset.i == i); });
  }
  function cal() {
    var box = document.getElementById('gs-y'), by = {}; box.textContent = '';
    D.days.forEach(function (x, i) { var m = x.d.slice(0, 7); (by[m] = by[m] || []).push([x, i]); });
    Object.keys(by).forEach(function (m) {
      var w = box.appendChild(el('div')), g; w.appendChild(el('h4')).textContent = fmt(m + '-01', { month: 'long', year: 'numeric' }).replace(/^./, function (c) { return c.toUpperCase(); });
      g = w.appendChild(el('div', 'g')); for (var k = (dt(by[m][0][0].d).getDay() + 6) % 7; k > 0; k--) g.appendChild(el('span'));
      by[m].forEach(function (p) {
        var x = p[0], b = g.appendChild(el('button', (x.s >= 7 ? 'd' : '') + (x.w.some(function (q) { return q.k !== 'own'; }) ? ' m' : ''))); b.type = 'button'; b.dataset.i = p[1];
        b.textContent = +x.d.slice(8); b.style.background = heat(x.s); b.setAttribute('aria-label', long(x.d) + ', ' + x.s); b.onclick = function () { day(p[1]); };
      });
    });
    var lg = box.parentNode.querySelector('.gs-leg') || box.parentNode.appendChild(el('div', 'gs-leg')); lg.textContent = '';
    lg.appendChild(document.createTextNode(T('Calme'))); HEAT.forEach(function (c) { lg.appendChild(el('i')).style.background = c; }); lg.appendChild(document.createTextNode(T('Chargé')));
    day(1);
  }

  function sources() {
    var ul = document.getElementById('gs-src'); ul.textContent = '';
    D.sources.forEach(function (s) {
      var li = ul.appendChild(el('li', s.on ? 'on' : '')); li.appendChild(el('i')); li.appendChild(el('b', '', SRC[s.k][0]));
      li.appendChild(el('em', '', s.on ? (s.est ? 'Estimation' : 'Branché') : 'À brancher')); li.appendChild(el('span', '', SRC[s.k][1]));
    });
  }

  function boot(d) { D = d; home(); demain(); cal(); sources(); show(); }
  window.GS_BOOT = boot;   // l'aperçu (hors admin) relance l'affichage quand la langue change
  if (window.GS_DATA) boot(window.GS_DATA);
  else fetch('/guesser/data', { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw 0; return r.json(); }).then(boot).catch(function () { document.getElementById('gs-hero').textContent = T('Impossible de charger les données. Rechargez la page.'); });
})();
