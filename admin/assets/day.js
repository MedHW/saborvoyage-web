/* « Aujourd'hui » : ouvrir une fiche, choisir la personne, filtrer sur téléphone. Le serveur décide de tout ; la page se relit après chaque geste. */
(function () {
  var d = document, main = d.querySelector('main.pn'), dlg = d.createElement('dialog'), cur = '', flt = '', bar = null, tm; if (!main) return;
  dlg.className = 'dy-d'; dlg.setAttribute('aria-label', 'Fiche'); d.body.appendChild(dlg);
  var root = function () { return main.querySelector('.dy'); }, tr = function (s) { return window.ADM && ADM.t ? ADM.t(s) : s; };
  function fill() { var t = [].filter.call(main.querySelectorAll('template[data-f]'), function (x) { return x.dataset.f === cur; })[0]; if (!t) { if (dlg.open) dlg.close(); return false; } dlg.textContent = ''; dlg.appendChild(t.content.cloneNode(true)); return true; }
  function filter() { var r = root(); r.dataset.flt = flt; r.querySelectorAll('[data-flt]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.flt === flt)); }); }
  function reload() {
    return fetch(location.href, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { if (!r.ok || r.redirected) throw 0; return r.text(); }).then(function (t) {
      var n = new DOMParser().parseFromString(t, 'text/html').querySelector('main.pn'); if (!n) throw 0; main.innerHTML = n.innerHTML; filter(); if (dlg.open) fill();
    }).catch(function () { location.reload(); });
  }
  function say(a, b, undo) {
    if (bar) bar.remove(); clearTimeout(tm); bar = d.createElement('div'); bar.className = 'dy-t'; bar.setAttribute('role', 'status'); var s = d.createElement('span');
    if (a) { var n = d.createElement('b'); n.className = 'notranslate'; n.textContent = a + ' '; s.appendChild(n); } var m = d.createElement('span'); m.textContent = tr(b); s.appendChild(m); bar.appendChild(s);
    if (undo) { var u = d.createElement('button'); u.type = 'button'; u.textContent = tr('Annuler'); u.onclick = undo; bar.appendChild(u); }
    (dlg.open ? dlg : d.body).appendChild(bar); tm = setTimeout(function () { if (bar) bar.remove(); bar = null; }, 5000);
  }
  function assign(ref, ev, who, old, back, own) {
    dlg.classList.add('w');
    return fetch('/reservations/' + ref + '/chauffeur', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ csrf: root().dataset.csrf, ev: ev, who: who, back: own ? 1 : 0 }) }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j.ok) return say('', j.error || 'Erreur'); return reload().then(function () { back ? say('', 'Changement annulé') : say(who, who ? 'est prévenu' : 'Chauffeur retiré', function () { assign(ref, ev, old, who, true); }); });
    }).catch(function () { say('', 'Pas de réseau. Réessayez.'); }).then(function () { dlg.classList.remove('w'); });
  }
  function post(url, o, ok) {
    var f = new FormData(); f.append('csrf', root().dataset.csrf); Object.keys(o).forEach(function (k) { f.append(k, o[k]); }); dlg.classList.add('w');
    return fetch(url, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams(f) }).then(function (r) { if (!r.ok) throw 0; return reload(); }).then(function () { say('', ok); }).catch(function () { say('', 'Pas enregistré. Réessayez.'); }).then(function () { dlg.classList.remove('w'); });
  }
  function third(ref, act, how) {
    dlg.classList.add('w');
    return fetch('/reservations/' + ref + '/tiers', { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ csrf: root().dataset.csrf, j: '1', 'do': act, how: how || '' }) }).then(function (r) { return r.json(); }).then(function (j) {
      return reload().then(function () { say('', j.ok || j.error || 'Erreur', j.ok && act === 'set' ? function () { third(ref, 'undo'); } : null); });
    }).catch(function () { say('', 'Pas de réseau. Réessayez.'); }).then(function () { dlg.classList.remove('w'); });
  }
  d.addEventListener('sv:repaint', filter);
  main.addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return;
    if (b.dataset.flt) { flt = flt === b.dataset.flt ? '' : b.dataset.flt; filter(); }
    else if (b.dataset.o) { cur = b.dataset.o; if (fill() && !dlg.open) dlg.showModal(); dlg.scrollTop = 0; }
  });
  dlg.addEventListener('click', function (e) {
    if (e.target === dlg) return dlg.close(); var b = e.target.closest('button'); if (!b || dlg.classList.contains('w')) return; var s = b.dataset;
    if ('x' in s) dlg.close();
    else if ('ask' in s) { var p = b.nextElementSibling; p.hidden = !p.hidden; b.setAttribute('aria-expanded', String(!p.hidden)); if (!p.hidden) p.scrollIntoView({ block: 'end' }); }
    else if (s.th) third(s.ref, s.th, s.how);
    else if (s.ev) { if (s.who !== s.old) assign(s.ref, s.ev, s.who, s.old, false, s.back); }
    else if (s.uid) post('/appartements/tache', { 'do': 'assign', id: s.task, uid: s.uid }, 'Ménage attribué');
    else if (s.clean) post('/appartements/fiche?k=' + encodeURIComponent(s.clean), { 'do': 'mark_ready' }, 'Appartement propre');
  });
})();
