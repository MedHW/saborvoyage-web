/* Guesser : dessine la courbe d'hier-demain et le calendrier à partir de /guesser/data (rien n'est calculé dans le navigateur). */
(function () {
  var ramp = ['#efe4cf', '#e3c9a2', '#d4a475', '#c47a4c', '#a8482a'], MN = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];
  var WHY = { vac: 'vacances ou fête', ev: 'événement', own: 'nos réservations' };
  function el(t, c, x) { var e = document.createElement(t); if (c) e.className = c; if (x != null) e.textContent = x; return e; }
  fetch('/guesser/data', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
    var tm = d.days.filter(function (x) { return x.d === d.tomorrow; })[0];
    document.getElementById('gs-tm').textContent = '· Magic Score ' + (tm ? tm.s : '—') + ' / 10';
    var H = d.hours, mx = Math.max(1, Math.max.apply(null, H)), s = document.getElementById('gs-h'), o = '';
    H.forEach(function (v, h) { var bh = 150 * v / mx, x = 20 + h * 29; o += '<rect x="' + x + '" y="' + (170 - bh) + '" width="22" height="' + bh + '" fill="#b2552f"/><text x="' + (x + 11) + '" y="190" font-size="10" text-anchor="middle" fill="#7a7164">' + (h % 3 ? '' : h) + '</text>'; });
    s.innerHTML = o;
    var by = {}; d.days.forEach(function (x) { var m = x.d.slice(0, 7); (by[m] = by[m] || []).push(x); });
    var box = document.getElementById('gs-y'), tip = document.getElementById('gs-t');
    Object.keys(by).forEach(function (m) {
      var w = el('div'), g = el('div'); g.style.cssText = 'display:grid;grid-template-columns:repeat(7,1fr);gap:2px';
      w.appendChild(el('b', '', MN[+m.slice(5) - 1] + ' ' + m.slice(0, 4))); var first = (new Date(by[m][0].d + 'T12:00:00').getDay() + 6) % 7;
      for (var i = 0; i < first; i++) g.appendChild(el('span'));
      by[m].forEach(function (x) {
        var b = el('button', '', +x.d.slice(8)); b.type = 'button'; b.style.cssText = 'border:0;font-size:10px;aspect-ratio:1;border-radius:2px;color:#1f1b16;background:' + ramp[Math.min(4, Math.floor((x.s - 1) / 2))];
        b.onclick = function () { tip.textContent = x.d + ' · note ' + x.s + '/10' + (x.w.length ? ' · ' + x.w.map(function (k) { return WHY[k]; }).join(', ') : '') + (x.o ? ' · ' + x.o + ' réservation(s) payée(s)' : ''); };
        g.appendChild(b);
      });
      w.appendChild(g); box.appendChild(w);
    });
  });
})();
