/* Accueil et Réservations en direct : toutes les 3 s une empreinte minuscule (aucune donnée) ; la page n'est relue que si quelque chose a changé.
   On ne touche à rien pendant une saisie, une sélection ou une confirmation ; onglet en arrière-plan : pause. */
(function () {
  var main = document.querySelector('main.pn'), ver = null, busy = false; if (!main) return;
  main.addEventListener('input', function () { main._dirty = true; });
  function hold() { var a = document.activeElement, s = window.getSelection && String(window.getSelection()); return main._dirty || !!document.querySelector('dialog[open]') || !!s || (a && main.contains(a) && /^(INPUT|SELECT|TEXTAREA)$/.test(a.tagName)); }
  function repaint() {
    return fetch(location.href, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.ok && !r.redirected ? r.text() : ''; }).then(function (t) {
      var n = t && new DOMParser().parseFromString(t, 'text/html').querySelector('main.pn'); if (!n || hold()) return false;
      var open = [].map.call(main.querySelectorAll('details'), function (d) { return d.open; }), y = window.scrollY;
      main.innerHTML = n.innerHTML; [].forEach.call(main.querySelectorAll('details'), function (d, i) { if (open[i]) d.open = true; }); window.scrollTo(0, y); document.dispatchEvent(new Event('sv:repaint')); return true;
    });
  }
  function tick() {
    if (document.hidden || busy) return; busy = true;
    fetch('/live.json', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.ok && !r.redirected ? r.json() : null; }).then(function (j) {
      if (!j || !j.v) return; if (ver === null) { ver = j.v; return; }
      if (j.v !== ver && !hold()) return repaint().then(function (ok) { if (ok) ver = j.v; });
    }).catch(function () {}).then(function () { busy = false; });
  }
  setInterval(tick, 3000); document.addEventListener('visibilitychange', tick); tick();
})();
