/* Délégations en direct (direction et gestion) : toutes les 4 s, une question minuscule au serveur. Un partenaire accepte, refuse ou laisse passer son délai :
   un avis s'affiche sur la page ouverte, et la fiche de la réservation se relit seule. Rien pendant une saisie ou une confirmation ; onglet en arrière-plan : pause. */
(function () {
  var d = document, K = 'sv_ptn_ev', Q = 'sv_ptn_toast', busy = false, rev = null, box = null;
  var TX = { acc: 'a accepté la délégation', dec: 'ne peut pas assurer le service', exp: 'n\'a pas répondu à temps' };
  function tr(s) { return window.ADM && ADM.t ? ADM.t(s) : s; }
  function get(k, f) { try { var v = JSON.parse(sessionStorage.getItem(k) || localStorage.getItem(k) || 'null'); return v === null ? f : v; } catch (e) { return f; } }
  function hold() { var a = d.activeElement, m = d.querySelector('main.pn'); return (m && m._dirty) || !!d.querySelector('dialog[open]') || (a && /^(INPUT|SELECT|TEXTAREA)$/.test(a.tagName)); }
  function paint() {
    var now = Date.now(), l = get(Q, []).filter(function (t) { return t.u > now; }); try { sessionStorage.setItem(Q, JSON.stringify(l)); } catch (e) {}
    if (!box) { box = d.createElement('div'); box.className = 'ptn-live'; box.setAttribute('role', 'status'); box.setAttribute('aria-live', 'polite'); d.body.appendChild(box); }
    box.textContent = '';
    l.forEach(function (t) {
      var a = d.createElement('a'), b = d.createElement('b'), s = d.createElement('span'), w = d.createElement('span'); a.href = '/reservations/' + t.ref; a.className = 'k-' + t.k;
      w.className = 'notranslate'; w.textContent = t.who || tr('Un partenaire'); b.appendChild(w); b.appendChild(d.createTextNode(' ' + tr(TX[t.k] || '')));
      s.className = 'notranslate'; s.textContent = [t.client, t.ref].filter(Boolean).join(' · '); a.appendChild(b); a.appendChild(s); box.appendChild(a);
    });
    if (l.length) setTimeout(paint, 2000);
  }
  function fiche() {   // la fiche ouverte a-t-elle changé ? On compare son empreinte, on ne relit que si elle diffère.
    var m = d.getElementById('ptn-v'); if (!m) return;
    fetch(location.href, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.ok && !r.redirected ? r.text() : ''; }).then(function (t) {
      var n = t && new DOMParser().parseFromString(t, 'text/html').getElementById('ptn-v'); if (!n || n.dataset.v === m.dataset.v) return;
      if (!hold()) location.reload();
    }).catch(function () {});
  }
  function tick() {
    if (d.hidden || busy) return; busy = true; var since = get(K, -1);
    fetch('/reservations/delegations.json?since=' + encodeURIComponent(since), { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.ok && !r.redirected ? r.json() : null; }).then(function (j) {
      if (!j || typeof j.v !== 'number') return;
      if (j.ev && j.ev.length) { var l = get(Q, []), u = Date.now() + 20000; j.ev.forEach(function (e) { l.push({ ref: e.ref, k: e.k, who: e.who, client: e.client, u: u }); }); try { sessionStorage.setItem(Q, JSON.stringify(l.slice(-4))); } catch (e) {} paint(); }
      try { localStorage.setItem(K, JSON.stringify(j.v)); } catch (e) {}
      if (rev !== null && j.rev !== rev) fiche(); rev = j.rev;
    }).catch(function () {}).then(function () { busy = false; });
  }
  paint(); setInterval(tick, 4000); d.addEventListener('visibilitychange', tick); tick();
})();
