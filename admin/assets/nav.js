/* Menu de l'administration : panneau « Menu », recherche rapide (touche /), compte, et annonce d'un nouveau paiement (propriétaire). Aucun droit ne se décide ici. */
/* Demander avant d'agir. Dans l'application, l'administration est dans un cadre d'une autre adresse : le navigateur y bloque confirm() sans rien dire,
   et le bouton semblait mort. La question est donc posée dans la page, pour tout formulaire data-c ou « return confirm(...) ». */
(function () {
  var d = document, tr = function (s) { return window.ADM && ADM.t ? ADM.t(s) : s; };
  window.svAsk = function (msg, yes) {
    return new Promise(function (ok) {
      var g = d.createElement('dialog'), p = d.createElement('p'), r = d.createElement('div'), n = d.createElement('button'), y = d.createElement('button'), res = false;
      g.className = 'n3-ask'; p.textContent = tr(msg); n.type = y.type = 'button'; n.textContent = tr('Retour'); y.textContent = tr(yes || 'Confirmer'); y.className = 'y';
      n.onclick = function () { g.close(); }; y.onclick = function () { res = true; g.close(); }; g.addEventListener('close', function () { g.remove(); ok(res); });
      r.append(n, y); g.append(p, r); d.body.appendChild(g); g.showModal(); y.focus();
    });
  };
  var msgOf = function (x, at) { var c = x.getAttribute('data-c'), m; if (at === 'onsubmit' && c) return c; m = /^\s*return confirm\('((?:[^'\\]|\\.)*)'\);?\s*$/.exec(x.getAttribute(at) || ''); return m ? m[1].replace(/\\(.)/g, '$1') : ''; };
  function gate(e, x, at, go) {
    if (x._ok) return; var m = msgOf(x, at); if (!m) return;
    e.preventDefault(); e.stopImmediatePropagation(); if (x._ask) return; x._ask = 1;
    var b = e.submitter || x, lbl = b.tagName === 'BUTTON' ? b.textContent.trim() : '';
    svAsk(m, lbl.length > 1 && lbl.length < 32 ? lbl : '').then(function (r) {
      x._ask = 0; if (!r) return; var c = x.getAttribute('data-c'), h = x.getAttribute(at); x._ok = 1; x.removeAttribute('data-c'); x.removeAttribute(at);
      try { go(b); } finally { x._ok = 0; if (c !== null) x.setAttribute('data-c', c); if (h !== null) x.setAttribute(at, h); }
    });
  }
  addEventListener('submit', function (e) { var f = e.target; gate(e, f, 'onsubmit', function (b) { if (b !== f && b.form === f) f.requestSubmit(b); else f.requestSubmit(); }); }, true);
  addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('[onclick*="return confirm("]'); if (b) gate(e, b, 'onclick', function () { b.click(); }); }, true);
})();
(function () {
  var d = document, $ = function (s, r) { return (r || d).querySelector(s); }, me = d.currentScript;
  ['pagereveal', 'pageswap'].forEach(function (n) { addEventListener(n, function (e) { var t = e.viewTransition; if (t) [t.ready, t.finished, t.updateCallbackDone].forEach(function (q) { if (q) q.catch(function () {}); }); }); });
  var menu = $('#n3-menu'), find = $('#n3-find'), inp = $('input', find), list = $('.n3-fl', find);
  var norm = function (s) { return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); };
  function links() {
    var q = norm(inp.value.trim()), seen = {}; list.textContent = '';
    menu.querySelectorAll('a[href]').forEach(function (a) {
      var h = a.getAttribute('href'), t = $('span', a).textContent; if (seen[h] || (q && norm(t).indexOf(q) < 0)) return; seen[h] = 1;
      var x = d.createElement('a'); x.href = h; x.textContent = t; list.appendChild(x);
    });
    list.hidden = !list.children.length;
  }
  function open(x) { if (menu.open) menu.close(); if (!x.open) x.showModal(); if (x === find) { inp.value = ''; links(); inp.focus(); } }
  inp.addEventListener('input', links);
  d.addEventListener('click', function (e) {
    var t = e.target; if (!t.closest) return;
    if (t.closest('[data-n3menu]')) return open(menu);
    if (t.closest('[data-n3find]')) return open(find);
    if (t.closest('[data-n3close]')) return t.closest('dialog').close();
    if (t === menu || t === find) return t.close();
    var w = $('.n3-w'); if (w && w.open && !t.closest('.n3-w')) w.open = false;
  });
  d.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { document.querySelectorAll('dialog[open].n3-find,dialog[open].n3-menu').forEach(function (x) { x.close(); }); var w = $('.n3-w'); if (w) w.open = false; }
    if ((e.key === '/' && !/^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName) && !e.target.isContentEditable) || (e.key === 'k' && (e.ctrlKey || e.metaKey))) { e.preventDefault(); open(find); }
  });
  /* la pastille active reste visible dans les rangées qui défilent */
  ['.n3-g', '.n3-s', '.n3-t>div'].forEach(function (s) { var r = $(s), a = r && $('.on', r); if (a) r.scrollLeft = a.offsetLeft - (r.clientWidth - a.offsetWidth) / 2; });
  /* hauteur réelle de l'en-tête : tout ce qui colle en haut des pages s'aligne dessous */
  var hd = $('.n3'); function top() { d.body.style.setProperty('--top', Math.round(hd.getBoundingClientRect().height + (parseFloat(getComputedStyle(d.body).getPropertyValue('--e0')) || 0)) + 'px'); }
  top(); addEventListener('resize', top);

  /* ---------- Nouveau paiement : son et bandeau, propriétaire seulement (le serveur refuse les autres) ---------- */
  if (!me || !me.dataset.own) return;
  var last = null, snd = new Audio('/assets/paiement.mp3'); snd.preload = 'none';
  function badge(n) { var b = $('#n3-bell'), m = $('em', b); if (!n) { if (m) m.remove(); return; } if (!m) { m = d.createElement('em'); b.appendChild(m); } m.textContent = n > 99 ? '99+' : n; }
  function show(p) {
    var o = $('.n3-push'); if (o) o.remove(); var a = d.createElement('a'), i = d.createElement('i'), s = d.createElement('span'), b = d.createElement('b'), m = d.createElement('small');
    a.className = 'n3-push notranslate'; a.href = '/reservations/' + p.ref; b.textContent = p.amount; m.textContent = p.who + ' · ' + p.what; s.append(b, m); a.append(i, s); i.className = p.acc; d.body.appendChild(a); setTimeout(function () { a.remove(); }, 9000);
  }
  function tick() {
    if (d.hidden && last !== null && Date.now() - tick.t < 55000) return; tick.t = Date.now();
    fetch('/notifications/new.json', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.ok && !r.redirected ? r.json() : null; }).then(function (j) {
      if (!j) return; badge(j.unseen); var isNew = last !== null && j.last && j.last.id !== last; last = j.last ? j.last.id : '';
      if (isNew) { show(j.last); try { snd.currentTime = 0; } catch (e) {} var p = snd.play(); if (p) p.catch(function () {}); }
    }).catch(function () {});
  }
  tick(); setInterval(tick, 15000);
})();
