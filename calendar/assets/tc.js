/* Calendrier d'équipe sur le web. « Calendrier » : la pièce commune svcal.js (mêmes données et mêmes fiches que l'application).
   « Occupation » : une ligne par appartement, d'un seul coup d'œil. */
(function () {
  'use strict';
  var B = window.TC, app = document.getElementById('app'), K = SVCal.KINDS;
  var S = { drivers: [], json: '' }, state = { id: '', txt: '', ko: false }, cal = null;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function get(url) {
    return fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) {
      if (r.status === 401) { location.href = '/login'; throw new Error('auth'); }
      if (!r.ok) throw new Error('http ' + r.status); return r.json();
    });
  }
  function pd(s) { return new Date(s + 'T12:00:00Z'); }
  function add(s, n) { var d = pd(s); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); }
  function monday(s) { return add(s, -((pd(s).getUTCDay() + 6) % 7)); }
  function diff(a, b) { return Math.round((pd(b) - pd(a)) / 864e5); }
  function fmt(s, o) { return pd(s).toLocaleDateString('fr-FR', Object.assign({ timeZone: 'UTC' }, o)); }

  /* ---------- fiche : contacter, voir l'itinéraire, attribuer ---------- */
  function actions(e) {
    var n = String(e.phone || '').replace(/\D/g, ''), stay = e.kc === 'ci' || e.kc === 'co';
    var lk = (n ? '<a href="https://wa.me/' + n + '" target="_blank" rel="noopener">WhatsApp</a>' : '') + (e.map ? '<a href="' + esc(e.map) + '" target="_blank" rel="noopener">Itinéraire</a>' : '');
    var h = lk ? '<div class="lks">' + lk + '</div>' : '';
    /* un chauffeur par service ; pour un logement, un pour le check-in et un pour le check-out */
    var pick = function (title, who, sfx) {
      var ds = S.drivers.filter(function (d) { return !d.legacy || d.name === who; });
      return '<h4>' + title + '</h4>' + (ds.length ? '<div class="dvs" role="group" aria-label="' + title + '">' + ds.map(function (d) {
        var on = d.name === who; return '<button type="button" class="dv' + (on ? ' on' : '') + '" data-act="who" data-x="' + sfx + '" data-n="' + esc(d.name) + '" style="--c:' + esc(d.color) + '" aria-pressed="' + on + '"><span class="dvi">' + (d.photo ? '<img src="/assets/ph/' + esc(d.photo) + '.jpg" alt="">' : esc((d.name || '?').charAt(0).toUpperCase())) + '</span><b>' + esc(d.name) + '</b></button>';
      }).join('') + '</div>' : '<p class="msg">Ajoutez un chauffeur dans Admin, Équipe.</p>') + (who ? '<button type="button" class="rmv" data-act="who" data-x="' + sfx + '" data-n="">Retirer l\'attribution</button>' : '');
    };
    if (B.edit && e.state !== 'done') h += (stay ? pick('Check-in', e.who, '') + pick('Check-out', e.who_co, '-co') : pick('Chauffeur', e.who, '')) + '<p class="asg' + (state.ko ? ' ko' : '') + '" role="status">' + esc(state.id === e.id ? state.txt : '') + '</p>';
    return h;
  }
  var busy = false;
  function assign(e, who, sfx, redraw) {
    sfx = sfx || ''; if (busy || who === (sfx ? e.who_co : e.who)) return; busy = true;
    var say = function (t, ko) { state = { id: e.id, txt: t, ko: !!ko }; redraw ? redraw() : cal.repaint(true); };
    say('Enregistrement…');
    fetch('/api/assign', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ev: e.id + sfx, who: who, csrf: B.csrf }) })
      .then(function (r) { return r.json().then(function (j) { return [r.ok, j]; }); })
      .then(function (x) { if (!x[0]) return say(x[1].error || 'Échec.', 1); S.drivers = x[1].drivers || S.drivers; state = { id: e.id, txt: who ? 'Attribué à ' + who + '.' : 'Attribution retirée.', ko: false }; return redraw ? redraw(1) : cal.refresh(); })
      .catch(function () { say('Connexion impossible.', 1); }).then(function () { busy = false; });
  }

  var h = (location.hash || '').slice(1).split('/'), day = /^\d{4}-\d{2}-\d{2}$/.test(h[0]) ? h[0] : B.today;
  function hash(d, v) { history.replaceState(null, '', '#' + d + (v ? '/' + v : '')); }

  function mountCal() {
    app.classList.add('cal');
    cal = SVCal.mount(app, {
      lang: 'fr', date: day, view: h[1] || undefined, kinds: B.kinds, who: B.driver ? false : undefined,
      load: function (a, b) { return get('/api/range?from=' + a + '&to=' + b).then(function (j) { S.drivers = j.drivers || []; return j.events; }); },
      people: B.edit ? function () { return S.drivers.filter(function (d) { return !d.legacy; }); } : null,
      actions: actions, assign: function (e) { return B.edit && e.state !== 'done'; }, onAction: function (n, e, b) { if (n === 'who') assign(e, b.dataset.n); else if (n === 'assign') { var g = app.querySelector('.svc-acts .dvs') || app.querySelector('.svc-acts'); if (g) { g.scrollIntoView({ block: 'center', behavior: 'smooth' }); var f = g.querySelector('button'); if (f) f.focus({ preventScroll: true }); } } }, onNav: hash, onClose: function () { state = { id: '', txt: '', ko: false }; }
    });
    return function () { cal.refresh(); };
  }

  /* ---------- occupation des logements ---------- */
  function mountOcc() {
    app.classList.add('svc');
    var from = monday(day), n = 14, ev = [], rows = [], sel = null, seq = 0;
    var sh = SVCal.sheet(app, { lang: 'fr', onClose: function () { sel = null; paint(); } });
    var top = document.createElement('div'); top.style.cssText = 'display:contents'; app.insertBefore(top, app.firstChild);
    function paint() {
      var end = add(from, n - 1), now = B.today, all = rows.slice(), g = top.querySelector('.og'), sx = g ? g.scrollLeft : 0, sy = g ? g.scrollTop : 0;
      ev.forEach(function (e) { if (!all.some(function (r) { return r.key === e.row; })) all.push({ key: e.row, label: e.label, unit: '' }); });
      var t = '<div class="ob"><h1>' + esc(fmt(from, { day: 'numeric', month: from.slice(0, 7) === end.slice(0, 7) ? undefined : 'long' }) + ' – ' + fmt(end, { day: 'numeric', month: 'long', year: 'numeric' })) + '</h1><div class="svc-nav"><button type="button" data-o="-7" aria-label="Précédent"><svg viewBox="0 0 24 24"><path d="m15 5-7 7 7 7"/></svg></button><button type="button" class="svc-now' + (now >= from && now <= end ? ' on' : '') + '" data-o="0">Aujourd\'hui</button><button type="button" data-o="7" aria-label="Suivant"><svg viewBox="0 0 24 24"><path d="m9 5 7 7-7 7"/></svg></button></div></div>'
        + '<div class="og"><div class="ot" style="--n:' + n + ';--lw:' + (innerWidth < 640 ? 124 : 210) + 'px;--dw:' + (innerWidth < 640 ? 56 : 68) + 'px"><div class="oh l">Logement</div>';
      for (var i = 0; i < n; i++) { var d = add(from, i); t += '<div class="oh' + (d === now ? ' now' : '') + '">' + esc(fmt(d, { weekday: 'short' })) + '<b>' + pd(d).getUTCDate() + '</b></div>'; }
      if (!all.length) t += '<p class="msg" style="grid-column:1/-1">Aucun logement dans le catalogue.</p>';
      all.forEach(function (r) {
        t += '<div class="ol">' + esc(r.label) + (r.unit ? '<small>' + esc(r.unit) + '</small>' : '') + '</div><div class="or">';
        var ti = diff(from, now); if (ti >= 0 && ti < n) t += '<div class="td" style="left:' + ti / n * 100 + '%;width:' + 100 / n + '%"></div>';
        ev.filter(function (e) { return e.row === r.key; }).forEach(function (e) {
          var a = diff(from, e.date) + .55, b = diff(from, e.end) + .45; if (b <= 0 || a >= n) return;
          var x = Math.max(a, 0), y = Math.min(b, n);
          t += '<button type="button" class="oe' + (e.ext ? ' ext' : '') + (a < 0 ? ' cl' : '') + (b > n ? ' cr' : '') + (sel === e.id ? ' sel' : '') + '" data-e="' + esc(e.id) + '" style="left:' + x / n * 100 + '%;width:' + (y - x) / n * 100 + '%" title="' + esc(e.client) + '"><b>' + esc(e.client) + '</b><span>' + e.nights + (e.nights > 1 ? ' nuits' : ' nuit') + (e.pax ? ' · ' + e.pax + ' pers.' : '') + '</span></button>';
        });
        t += '</div>';
      });
      t += '</div></div>'; if (top._h === t) return; top._h = t; top.innerHTML = t; g = top.querySelector('.og'); g.scrollLeft = sx; g.scrollTop = sy;
    }
    function card(e) { return SVCal.card(Object.assign({}, e, { kc: 'ci', time: e.arr || '' }), { lang: 'fr', who: false, actions: actions(Object.assign({ kc: 'ci' }, e)) }); }
    function load() {
      var k = ++seq;
      return get('/api/events?c=ac&from=' + from + '&to=' + add(from, n - 1)).then(function (j) { if (k !== seq) return; ev = j.events; rows = j.rows || []; S.drivers = j.drivers || S.drivers; paint(); }, function () { if (k === seq && !rows.length) top.innerHTML = '<p class="msg">Impossible de charger le calendrier. Vérifiez la connexion.</p>'; });
    }
    function go(d, dir) { from = d; hash(d); paint(); load(); var g = top.querySelector('.or') && top.querySelector('.ot'); if (g && g.animate && !matchMedia('(prefers-reduced-motion: reduce)').matches) g.animate([{ opacity: .2, transform: 'translateX(' + dir * 18 + 'px)' }, { opacity: 1, transform: 'none' }], { duration: 240, easing: 'cubic-bezier(.22,.8,.24,1)' }); }
    app.addEventListener('click', function (x) {
      var b = x.target.closest('button'); if (!b) return;
      if (b.dataset.o) { var s = +b.dataset.o, d = s ? add(from, s) : monday(B.today); go(d, s ? (s > 0 ? 1 : -1) : d > from ? 1 : d < from ? -1 : 0); }
      else if (b.dataset.e) { var e = ev.filter(function (v) { return v.id === b.dataset.e; })[0]; if (!e) return; sel = e.id; state = { id: '', txt: '', ko: false }; paint(); sh.show(card(e), e.client); }
      else if (b.dataset.act === 'who' && sel) { var cur = ev.filter(function (v) { return v.id === sel; })[0]; if (cur) assign(cur, b.dataset.n, b.dataset.x, function (re) { var show = function () { var c = ev.filter(function (v) { return v.id === sel; })[0]; if (c && sh.on) sh.set(card(c), true); }; return re ? load().then(show) : show(); }); }
    });
    paint(); load(); return load;
  }

  var tick = B.mode === 'ac' ? mountOcc() : mountCal();
  setInterval(function () { if (!document.hidden && !busy) tick(); }, 60000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden && !busy) tick(); });
})();
