/* Guesser : affichage seulement. Les données viennent du serveur (admin : /guesser/data ; app : /app/api/guesser), qui décide aussi qui a le droit de les voir.
   Même fichier dans admin/assets et calendar/assets (gardez-les identiques). SVGuesser.mount(racine, données, options) dessine l'accueil
   (note de demain + 4 mosaïques) et les 4 vues. options : lang() -> 'fr'|'en'|'es', hash (vues dans l'adresse), event(action, données) -> Promise(données à jour). */
(function () {
  var DICT = {"Journée calme": ["Quiet day", "Día tranquilo"], "Journée normale": ["Normal day", "Día normal"], "Journée chargée": ["Busy day", "Día cargado"], "Journée très chargée": ["Very busy day", "Día muy cargado"], "Demain": ["Tomorrow", "Mañana"], "sur 10": ["out of 10", "sobre 10"], "Heure par heure": ["Hour by hour", "Hora por hora"], "Calendrier": ["Calendar", "Calendario"], "Événements": ["Events", "Eventos"], "Sources": ["Sources", "Fuentes"], "Pic à": ["Peak at", "Pico a las"], "pic à": ["peak at", "pico a las"], "Aucun transfert payé": ["No paid transfer", "Ningún traslado pagado"], "Prochain jour à 10 :": ["Next day at 10:", "Próximo día de 10:"], "Ajouter le premier": ["Add the first one", "Añadir el primero"], "sur": ["of", "de"], "branchées": ["connected", "conectadas"], "Exemple": ["Example", "Ejemplo"], "note": ["score", "nota"], "courbes d'exemple, aucun transfert payé demain": ["example curves, no paid transfer tomorrow", "curvas de ejemplo, ningún traslado pagado mañana"], "transferts payés par heure de prise en charge": ["paid transfers by pick-up hour", "traslados pagados por hora de recogida"], "Tout": ["All", "Todo"], "Aéroport": ["Airport", "Aeropuerto"], "Gare": ["Station", "Estación"], "Ville": ["City", "Ciudad"], "rien de prévu": ["nothing planned", "nada previsto"], "Fiabilité haute": ["High reliability", "Fiabilidad alta"], "Fiabilité moyenne": ["Medium reliability", "Fiabilidad media"], "Estimation": ["Estimate", "Estimación"], "Calme": ["Quiet", "Tranquilo"], "Chargé": ["Busy", "Cargado"], "Branché": ["Connected", "Conectado"], "À brancher": ["Not connected", "Por conectar"], "Vacances et fêtes": ["Holidays", "Vacaciones y fiestas"], "Maroc et France, les mêmes dates que pour les prix.": ["Morocco and France, the same dates used for prices.", "Marruecos y Francia, las mismas fechas que para los precios."], "Nos réservations": ["Our bookings", "Nuestras reservas"], "Réservations payées, jamais les essais.": ["Paid bookings, never tests.", "Reservas pagadas, nunca las de prueba."], "La liste que vous tenez ici.": ["The list you keep here.", "La lista que lleváis aquí."], "Saison": ["Season", "Temporada"], "Profil type par mois, à affiner avec une année de données.": ["Typical monthly profile, to refine with a year of data.", "Perfil típico por mes, por afinar con un año de datos."], "Vols": ["Flights", "Vuelos"], "Arrivées à Marrakech-Ménara, heure par heure.": ["Arrivals at Marrakech-Menara, hour by hour.", "Llegadas a Marrakech-Menara, hora por hora."], "Trains": ["Trains", "Trenes"], "Horaires ONCF vers Marrakech.": ["ONCF timetables to Marrakech.", "Horarios de ONCF hacia Marrakech."], "Météo": ["Weather", "Tiempo"], "Prévision à 14 jours.": ["14-day forecast.", "Previsión a 14 días."], "Trafic": ["Traffic", "Tráfico"], "État des routes en direct.": ["Live road conditions.", "Estado de las carreteras en directo."], "Marathon, festival, congrès, grève : ce que vous ajoutez ici pousse la note de ces jours.": ["Marathon, festival, congress, strike: what you add here raises the score of those days.", "Maratón, festival, congreso, huelga: lo que añadís aquí sube la nota de esos días."], "Aucun événement pour le moment.": ["No events yet.", "Ningún evento por ahora."], "Titre": ["Title", "Título"], "Du": ["From", "Del"], "Au": ["To", "Al"], "Poids": ["Weight", "Peso"], "Léger": ["Light", "Ligero"], "Moyen": ["Medium", "Medio"], "Fort": ["Strong", "Fuerte"], "Très fort": ["Very strong", "Muy fuerte"], "Ce qui entre dans la note aujourd'hui, et ce qui reste à brancher. Plus la date est lointaine, plus la note est une estimation.": ["What feeds the score today, and what is still to connect. The further the date, the more the score is an estimate.", "Lo que entra hoy en la nota y lo que falta por conectar. Cuanto más lejana la fecha, más es una estimación."], "Aucun transfert payé pour demain. Les courbes de l'aéroport et de la gare arriveront avec les vols et les trains.": ["No paid transfer for tomorrow. Airport and station curves will come with flights and trains.", "Ningún traslado pagado para mañana. Las curvas de aeropuerto y estación llegarán con los vuelos y los trenes."], "Impossible de charger les données. Rechargez la page.": ["Could not load the data. Reload the page.", "No se han podido cargar los datos. Recargad la página."], "Événement ajouté.": ["Event added.", "Evento añadido."], "Événement supprimé.": ["Event deleted.", "Evento eliminado."], "réservation payée": ["paid booking", "reserva pagada"], "réservations payées": ["paid bookings", "reservas pagadas"], "Supprimer": ["Delete", "Eliminar"], "Ajouter": ["Add", "Añadir"], "Les 14 prochains jours": ["The next 14 days", "Los próximos 14 días"], "Affluence par heure": ["Arrivals by hour", "Afluencia por hora"], "poids": ["weight", "peso"], "Dates ou titre invalides.": ["Invalid dates or title.", "Fechas o título no válidos."],
    "Pluie": ["Rain", "Lluvia"], "Soleil": ["Sunny", "Sol"], "Nuageux": ["Cloudy", "Nublado"], "Aéroport → centre": ["Airport → centre", "Aeropuerto → centro"], "Fluide": ["Clear", "Fluido"], "Dense": ["Busy", "Denso"], "Très dense": ["Very busy", "Muy denso"],
    "arrivées prévues, heure par heure": ["expected arrivals, hour by hour", "llegadas previstas, hora por hora"], "vols": ["flights", "vuelos"], "trains": ["trains", "trenes"], "transferts": ["transfers", "traslados"], "exemple": ["example", "ejemplo"], "vol": ["flight", "vuelo"], "train": ["train", "tren"], "transfert": ["transfer", "traslado"],
    "vols annulés": ["cancelled flights", "vuelos cancelados"], "Vols annulés": ["Cancelled flights", "Vuelos cancelados"], "Horaire type vers Marrakech, sans les retards.": ["Standard timetable to Marrakech, without delays.", "Horario tipo hacia Marrakech, sin los retrasos."],
    "Prévision à 9 jours. Données MET Norway.": ["9-day forecast. Data from MET Norway.", "Previsión a 9 días. Datos de MET Norway."], "Aéroport → centre, en direct. Google.": ["Airport → centre, live. Google.", "Aeropuerto → centro, en directo. Google."],
    "Horaire type": ["Standard timetable", "Horario tipo"], "Il manque la clé du service sur le serveur.": ["The service key is missing on the server.", "Falta la clave del servicio en el servidor."], "Le service ne répond pas pour le moment.": ["The service is not answering right now.", "El servicio no responde por ahora."]};
  var HEAT = ['var(--h1)', 'var(--h2)', 'var(--h3)', 'var(--h4)', 'var(--h5)'];
  var PL = { all: ['Tout', 'var(--ink)'], air: ['Aéroport', 'var(--air)'], rail: ['Gare', 'var(--rail)'], city: ['Ville', 'var(--city)'] };
  var SRC = {
    vac: ['Vacances et fêtes', 'Maroc et France, les mêmes dates que pour les prix.'], own: ['Nos réservations', 'Réservations payées, jamais les essais.'],
    ev: ['Événements', 'La liste que vous tenez ici.'], season: ['Saison', 'Profil type par mois, à affiner avec une année de données.'],
    flights: ['Vols', 'Arrivées à Marrakech-Ménara, heure par heure.'], rail: ['Trains', 'Horaire type vers Marrakech, sans les retards.'],
    weather: ['Météo', 'Prévision à 9 jours. Données MET Norway.'], traffic: ['Trafic', 'Aéroport → centre, en direct. Google.']
  };
  var VIEWS = ['home', 'demain', 'calendrier', 'evenements', 'sources'];
  function mount(root, data, O) {
  O = O || {};
  var lg = function () { var l = O.lang ? O.lang() : 'fr'; return l === 'en' || l === 'es' ? l : 'fr'; };
  var T = function (s) { var l = lg(), v = DICT[s]; return l === 'fr' || !v ? s : v[l === 'en' ? 0 : 1]; };
  var $ = function (q) { return root.querySelector(q); };
  function el(tag, cls, txt) { var e = document.createElement(tag); if (cls) e.className = cls; if (txt != null) e.textContent = T(txt); return e; }
  function dt(d) { return new Date(d + 'T12:00:00'); }
  function fmt(d, o) { try { return dt(d).toLocaleDateString(lg(), o); } catch (e) { return d; } }
  function long(d) { return fmt(d, { weekday: 'long', day: 'numeric', month: 'long' }); }
  function read(s) { return T(s <= 3 ? 'Journée calme' : s <= 6 ? 'Journée normale' : s <= 8 ? 'Journée chargée' : 'Journée très chargée'); }
  function why(x) {
    return x.w.map(function (w) { return w.k === 'own' ? w.n + ' ' + T(w.n === '1' ? 'réservation payée' : 'réservations payées') : w.k === 'wx' ? T(w.n) : w.n; }).join(' · ');
  }
  function trust(i) { return T(i < 15 ? 'Fiabilité haute' : i < 90 ? 'Fiabilité moyenne' : 'Estimation'); }
  function heat(s) { return HEAT[Math.min(4, Math.floor((s - 1) / 2))]; }
  var SKY = { sun: 'Soleil', cloud: 'Nuageux', rain: 'Pluie' }, UN = { fl: 'vols', tn: 'trains', tr: 'transferts' };
  function wx(d) { var w = D.wx && D.wx[d]; return w ? w.hi + '° / ' + w.lo + '° · ' + T(SKY[w.sky] || 'Soleil') : ''; }
  function unit(k, n) { var u = UN[(D.units || {})[k]] || 'transferts'; return T(n === 1 ? u.slice(0, -1) : u); }
  function isEx(k) { return (D.ex || []).indexOf(k) >= 0; }
  function hh(h) { return (h < 10 ? '0' : '') + h + ' h'; }

  /* squelette : une section par vue */
  root.textContent = ''; root.classList.add('gs');
  function sec(v, inner) { var s = root.appendChild(el('section')); s.setAttribute('data-v', v); if (v !== 'home') { s.hidden = true; var a = s.appendChild(el('a', 'gs-back', 'Guesser')); a.href = '#'; } inner(s); return s; }
  function lit(s, id, title, sub) { var d = s.appendChild(el('div', 'gs-lit')); if (title) d.appendChild(el('h2', '', title)); if (sub) d.appendChild(el('p', 'gs-sub', sub)); var b = d.appendChild(el('div')); b.id = id; return b; }
  sec('home', function (s) { var h = s.appendChild(el('header', 'gs-top')); h.appendChild(el('h1', '', 'Guesser')); h.appendChild(el('span', '', 'Marrakech')); s.appendChild(el('div', 'gs-lit')).id = 'gs-hero'; s.appendChild(el('nav', 'gs-tiles')).id = 'gs-tiles'; });
  sec('demain', function (s) { s.appendChild(el('div', 'gs-lit')).id = 'gs-dm'; });
  sec('calendrier', function (s) { var b = lit(s, 'gs-cal', 'Calendrier'); b.appendChild(el('div', 'gs-day')).id = 'gs-day'; b.appendChild(el('div', 'gs-y')).id = 'gs-y'; });
  sec('evenements', function (s) { lit(s, 'gs-evx', 'Événements', 'Marathon, festival, congrès, grève : ce que vous ajoutez ici pousse la note de ces jours.'); });
  sec('sources', function (s) { lit(s, 'gs-srcw', 'Sources', 'Ce qui entre dans la note aujourd\'hui, et ce qui reste à brancher. Plus la date est lointaine, plus la note est une estimation.').appendChild(el('ul', 'gs-src')).id = 'gs-src'; });

  var view = 'home';
  function show() {
    [].forEach.call(root.querySelectorAll('section[data-v]'), function (s) { s.hidden = s.getAttribute('data-v') !== view; });
    if (view === 'demain') demain();
    (O.scroller || window).scrollTo(0, 0);
  }
  function go(v) { view = VIEWS.indexOf(v) < 0 ? 'home' : v; if (O.hash && location.hash.slice(1) !== (view === 'home' ? '' : view)) { location.hash = view === 'home' ? '' : view; return; } show(); }
  root.onclick = function (e) { var a = e.target.closest ? e.target.closest('a[href^="#"]') : null; if (a && root.contains(a)) { e.preventDefault(); go(a.getAttribute('href').slice(1)); } };
  if (O.hash) { view = VIEWS.indexOf(location.hash.slice(1)) < 0 ? 'home' : location.hash.slice(1); window.onhashchange = function () { view = VIEWS.indexOf(location.hash.slice(1)) < 0 ? 'home' : location.hash.slice(1); show(); }; }
  var rz; window.addEventListener('resize', function () { clearTimeout(rz); rz = setTimeout(function () { if (view === 'demain' && root.isConnected) demain(); }, 150); });

  function series(k) { return k === 'all' ? D.hours.air.map(function (v, h) { return v + D.hours.rail[h] + D.hours.city[h]; }) : D.hours[k]; }
  function peak(a) { var m = Math.max.apply(null, a); return m > 0 ? a.indexOf(m) : -1; }

  /* ---- Accueil ---- */
  function home() {
    var tm = D.days[1] || D.days[0], hero = $('#gs-hero'); hero.textContent = '';
    hero.appendChild(el('div', 'gs-hero-k', 'Demain')).appendChild(document.createTextNode(' · ' + long(tm.d)));
    var sc = hero.appendChild(el('div', 'gs-score')); sc.appendChild(el('b', '', String(tm.s))); sc.appendChild(el('i', '', 'sur 10'));
    hero.appendChild(el('p', 'gs-read')).textContent = read(tm.s);
    var w = why(tm); if (w) hero.appendChild(el('p', 'gs-why')).textContent = w;
    var lv = el('div', 'gs-live'), w1 = wx(tm.d);
    if (w1) { var c1 = lv.appendChild(el('span')); c1.appendChild(el('b', '', 'Météo')); c1.appendChild(document.createTextNode(w1)); }
    if (D.traffic) { var c2 = lv.appendChild(el('span')); c2.appendChild(el('b', '', 'Aéroport → centre')); c2.appendChild(document.createTextNode(D.traffic.min + ' min · ' + T(['Fluide', 'Dense', 'Très dense'][D.traffic.lvl] || 'Fluide'))); }
    if (lv.firstChild) hero.appendChild(lv);
    var st = hero.appendChild(el('div', 'gs-strip')); st.setAttribute('aria-label', T('Les 14 prochains jours'));
    D.days.slice(1, 15).forEach(function (x) {
      var c = st.appendChild(el('div')), u = c.appendChild(el('u')); u.style.height = (x.s * 10) + '%'; c.title = long(x.d) + ' · ' + x.s;
      c.appendChild(el('s')).textContent = fmt(x.d, { weekday: 'narrow' }).toUpperCase();
    });

    var tiles = $('#gs-tiles'); tiles.textContent = '';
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
    var box = $('#gs-dm'), tm = D.days[1] || D.days[0]; box.textContent = '';
    var allEx = D.demo && (!D.ex || D.ex.length === 3), h2 = box.appendChild(el('h2', '', 'Demain')); if (allEx) h2.appendChild(el('span', 'gs-tag', 'Exemple'));
    box.appendChild(el('p', 'gs-sub')).textContent = long(tm.d) + ' · ' + T('note') + ' ' + tm.s + ' ' + T('sur 10') + ' · ' + T(allEx ? 'courbes d\'exemple, aucun transfert payé demain' : D.units ? 'arrivées prévues, heure par heure' : 'transferts payés par heure de prise en charge');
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
    var css = getComputedStyle(root), cv = function (k) { return css.getPropertyValue('--' + k).trim(); }, col = function (k) { return cv(k === 'all' ? 'ink' : k); };
    var o = '';
    for (var g = 0; g <= 3; g++) { var v = mx * g / 3; o += '<line x1="' + L + '" x2="' + (W - R) + '" y1="' + Y(v) + '" y2="' + Y(v) + '" stroke="' + cv('line') + '"/><text x="' + (L - 6) + '" y="' + (Y(v) + 4) + '" font-size="12" font-weight="600" text-anchor="end" fill="' + cv('mute') + '">' + Math.round(v) + '</text>'; }
    for (var t = 0; t < 24; t += 3) o += '<text x="' + X(t) + '" y="' + (H - 8) + '" font-size="12" font-weight="600" text-anchor="middle" fill="' + cv('mute') + '">' + t + '</text>';
    ks.forEach(function (k) {
      var p = path(S[k]);
      if (ks.length === 1) o += '<path d="' + p + ' L' + X(23) + ' ' + Y(0) + ' L' + X(0) + ' ' + Y(0) + 'Z" fill="' + col(k) + '" opacity=".08"/>';
      o += '<path d="' + p + '" fill="none" stroke="' + col(k) + '" stroke-width="3" stroke-linecap="round"/>';
    });
    if (hour === null) hour = peak(all);
    o += '<line x1="' + X(hour) + '" x2="' + X(hour) + '" y1="' + Tp + '" y2="' + (H - B) + '" stroke="' + cv('ink') + '" stroke-width="1.5"/>';
    ks.forEach(function (k) { o += '<circle cx="' + X(hour) + '" cy="' + Y(S[k][hour]) + '" r="6" fill="' + cv('lit') + '" stroke="' + col(k) + '" stroke-width="3"/>'; });
    var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg'); svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H); svg.setAttribute('class', 'gs-chart'); svg.setAttribute('role', 'img'); svg.setAttribute('aria-label', T('Affluence par heure')); svg.innerHTML = o;
    function pick(ev) { var r = svg.getBoundingClientRect(), x = ((ev.touches ? ev.touches[0].clientX : ev.clientX) - r.left) / r.width * W, h = Math.max(0, Math.min(23, Math.round((x - L) / (W - L - R) * 23))); if (h !== hour) { hour = h; demain(); } }
    svg.addEventListener('click', pick); svg.addEventListener('touchmove', pick, { passive: true });
    box.appendChild(svg);
    var now = box.appendChild(el('div', 'gs-now')); now.appendChild(el('b')).textContent = hh(hour);
    now.appendChild(el('span')).textContent = ['air', 'rail', 'city'].map(function (k) { return T(PL[k][0]) + ' ' + D.hours[k][hour] + (D.units ? ' ' + unit(k, D.hours[k][hour]) : ''); }).join(' · ');
    var ul = box.appendChild(el('ul', 'gs-peaks'));
    ['air', 'rail', 'city'].forEach(function (k) {
      var p = peak(D.hours[k]), li = ul.appendChild(el('li')); li.appendChild(el('i')).style.background = PL[k][1]; li.appendChild(document.createTextNode(T(PL[k][0])));
      li.appendChild(el('span')).textContent = p < 0 ? T('rien de prévu') : T('pic à') + ' ' + hh(p) + ' · ' + D.hours[k][p] + (D.units ? ' ' + unit(k, D.hours[k][p]) : '') + (isEx(k) && !allEx ? ' · ' + T('exemple') : '');
    });
    if (D.cancel) { var lc = ul.appendChild(el('li')); lc.appendChild(el('i')).style.background = 'var(--mute)'; lc.appendChild(document.createTextNode(T('Vols annulés'))); lc.appendChild(el('span')).textContent = String(D.cancel); }
  }

  /* ---- Calendrier ---- */
  function day(i) {
    var x = D.days[i], b = $('#gs-day'); picked = i; b.textContent = '';
    var l = b.appendChild(el('div')); l.appendChild(el('b')).textContent = fmt(x.d, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    l.appendChild(el('span')).textContent = [read(x.s), why(x), wx(x.d), trust(i)].filter(Boolean).join(' · ');
    b.appendChild(el('strong', '', String(x.s)));
    [].forEach.call(root.querySelectorAll('#gs-y button'), function (q) { q.setAttribute('aria-pressed', q.dataset.i == i); });
  }
  function cal() {
    var box = $('#gs-y'), by = {}; box.textContent = '';
    D.days.forEach(function (x, i) { var m = x.d.slice(0, 7); (by[m] = by[m] || []).push([x, i]); });
    Object.keys(by).forEach(function (m) {
      var w = box.appendChild(el('div')), g; w.appendChild(el('h4')).textContent = fmt(m + '-01', { month: 'long', year: 'numeric' }).replace(/^./, function (c) { return c.toUpperCase(); });
      g = w.appendChild(el('div', 'g')); for (var k = (dt(by[m][0][0].d).getDay() + 6) % 7; k > 0; k--) g.appendChild(el('span'));
      by[m].forEach(function (p) {
        var x = p[0], b = g.appendChild(el('button', (x.s >= 7 ? 'd' : '') + (x.w.some(function (q) { return q.k !== 'own'; }) ? ' m' : ''))); b.type = 'button'; b.dataset.i = p[1];
        b.textContent = +x.d.slice(8); b.style.background = heat(x.s); b.setAttribute('aria-label', long(x.d) + ', ' + x.s); b.onclick = function () { day(p[1]); };
      });
    });
    var leg = box.parentNode.querySelector('.gs-leg') || box.parentNode.appendChild(el('div', 'gs-leg')); leg.textContent = '';
    leg.appendChild(document.createTextNode(T('Calme'))); HEAT.forEach(function (c) { leg.appendChild(el('i')).style.background = c; }); leg.appendChild(document.createTextNode(T('Chargé')));
    day(1);
  }

  function sources() {
    var ul = $('#gs-src'); ul.textContent = '';
    D.sources.forEach(function (s) {
      var li = ul.appendChild(el('li', s.on ? 'on' : '')); li.appendChild(el('i')); li.appendChild(el('b', '', SRC[s.k][0]));
      li.appendChild(el('em', '', s.on ? (s.est ? (s.k === 'rail' ? 'Horaire type' : 'Estimation') : 'Branché') : 'À brancher'));
      li.appendChild(el('span', '', s.why === 'key' ? 'Il manque la clé du service sur le serveur.' : s.why === 'err' ? 'Le service ne répond pas pour le moment.' : SRC[s.k][1]));
    });
  }

  /* ---- Événements : la liste et le formulaire ; le serveur enregistre et renvoie les données à jour ---- */
  function events(msg, bad) {
    var box = $('#gs-evx'); box.textContent = '';
    if (msg) box.appendChild(el('p', 'gs-msg' + (bad ? ' err' : ''), msg));
    var ul = box.appendChild(el('ul', 'gs-ev'));
    if (!D.events.length) ul.appendChild(el('li', 'none', 'Aucun événement pour le moment.'));
    D.events.forEach(function (e) {
      var li = ul.appendChild(el('li')), d = li.appendChild(el('div')), f = function (x) { return fmt(x, { day: 'numeric', month: 'short', year: 'numeric' }); };
      d.appendChild(el('b')).textContent = e.title; d.appendChild(el('span')).textContent = f(e.d1) + (e.d2 !== e.d1 ? ' → ' + f(e.d2) : '') + ' · ' + T('poids') + ' ' + e.boost;
      if (O.event) { var x = li.appendChild(el('button', 'gs-x', 'Supprimer')); x.type = 'button'; x.onclick = function () { x.disabled = true; send('del', { id: e.id }, 'Événement supprimé.'); }; }
    });
    if (!O.event) return;
    var fm = box.appendChild(el('form', 'gs-form')), F = {};
    function fld(k, label, node) { var l = fm.appendChild(el('label')); l.appendChild(el('span', '', label)); F[k] = l.appendChild(node); }
    var ti = el('input'); ti.maxLength = 80; ti.required = true; ti.placeholder = 'Marathon de Marrakech'; fld('title', 'Titre', ti);
    var d1 = el('input'); d1.type = 'date'; d1.required = true; d1.min = D.today; fld('d1', 'Du', d1);
    var d2 = el('input'); d2.type = 'date'; d2.min = D.today; fld('d2', 'Au', d2);
    var sl = el('select'); ['Léger', 'Moyen', 'Fort', 'Très fort'].forEach(function (n, i) { var o = sl.appendChild(el('option', '', n)); o.value = i + 1; if (i === 1) o.selected = true; }); fld('boost', 'Poids', sl);
    var bt = fm.appendChild(el('button', 'gs-btn', 'Ajouter'));
    fm.onsubmit = function (ev) { ev.preventDefault(); bt.disabled = true; send('add', { title: F.title.value, d1: F.d1.value, d2: F.d2.value, boost: +F.boost.value }, 'Événement ajouté.'); };
  }
  function send(act, payload, okMsg) {
    O.event(act, payload).then(function (d) { D = d; home(); cal(); sources(); events(okMsg); }, function (e) { events(e && e.gs ? e.gs : 'Impossible de charger les données. Rechargez la page.', true); });
  }

  var D = data, sel = { all: true, air: false, rail: false, city: false }, hour = null, picked = null;
  home(); demain(); cal(); sources(); events(); show();
  return { go: go, set: function (d) { D = d; hour = null; home(); demain(); cal(); sources(); events(); show(); } };
  }
  window.SVGuesser = { mount: mount };

  /* Administration : la page /guesser porte <div id="gs" data-csrf>. */
  var adm = document.getElementById('gs');
  if (adm && adm.hasAttribute('data-csrf')) {
    var lang = function () { return (document.cookie.match(/(?:^|; )adm_lang=(fr|en|es)/) || [0, 'fr'])[1]; };
    var call = function (url, body) {
      return fetch(url, body ? { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF': adm.getAttribute('data-csrf') }, body: JSON.stringify(body) } : { credentials: 'same-origin' })
        .then(function (r) { return r.json().then(function (j) { if (!r.ok) { var e = new Error('gs'); e.gs = j && j.error; throw e; } return j; }); });
    };
    call('/guesser/data').then(function (d) { adm.setAttribute('translate', 'no'); mount(adm, d, { lang: lang, hash: true, event: function (a, p) { p.do = a; return call('/guesser/event', p); } }); })
      .catch(function () { adm.textContent = 'Impossible de charger les données. Rechargez la page.'; });
  }
})();
