/* Réservations externes : choix d'un lieu (catalogue du site, puis Google par /api/lieux) et confirmation d'une annulation. */
(function () {
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var MSG = { pick: { fr: 'Choisissez un lieu dans la liste.', en: 'Choose a place from the list.', es: 'Elija un lugar de la lista.' }, none: { fr: 'Aucun lieu trouvé. Essayez le quartier ou la ville.', en: 'No place found. Try the area or the city.', es: 'Ningún lugar. Pruebe con el barrio o la ciudad.' }, off: { fr: 'Recherche Google indisponible pour le moment : seule la liste du site s\'affiche.', en: 'Google search is unavailable right now: only the site list is shown.', es: 'La búsqueda de Google no está disponible ahora: solo se muestra la lista del sitio.' }, wait: { fr: 'Recherche…', en: 'Searching…', es: 'Buscando…' } };
  var lang = function () { var l = (document.documentElement.lang || 'fr').slice(0, 2); return MSG.pick[l] ? l : 'fr'; }, t = function (k) { return MSG[k][lang()]; };
  var ses = Math.random().toString(36).slice(2) + Date.now().toString(36);

  /* Minimap du trajet : sous les champs de lieu, dès qu'un lieu est choisi (une seule carte, tracé routier si les deux sont choisis) */
  function pt(f, n) { var h = f.elements[n]; if (!h || !h.value) return null; try { var p = JSON.parse(h.value); return p && p.lat != null && p.lng != null ? p : null; } catch (e) { return null; } }
  function mapUpdate(f) {
    var slot = f.querySelector('[data-map]'); if (!slot || !window.Route) return;
    var ks = slot.getAttribute('data-map').split(','), a = pt(f, ks[0]), b = ks[1] ? pt(f, ks[1]) : null, key = (a ? a.lat + ',' + a.lng : '') + '>' + (b ? b.lat + ',' + b.lng : '');
    slot._k = key; var m = Route.live(slot);
    if (!(a && b)) return m.set(a || null, b || null);
    m.set(a, b);
    Route.drive(a, b).then(function (r) {
      if (slot._k !== key || !r || !r.exact || !(r.min > 0)) return;
      var mn = Math.round(r.min); m.set(a, b, { time: mn >= 60 ? Math.floor(mn / 60) + ' h ' + String(mn % 60).padStart(2, '0') : mn + ' min', km: Math.round(r.km) + ' km' });
    }, function () {});
  }
  function bindPlace(box) {
    if (box._dcp) return; box._dcp = 1;
    var form = box.closest('form'), map = function () { if (form) mapUpdate(form); };
    var inp = box.querySelector('[role=combobox]'), hid = box.querySelector('input[type=hidden]'), ul = box.querySelector('ul'), list = [], at = -1, timer = 0, turn = 0;
    function mark() { inp.classList.toggle('ok', !!hid.value); inp.setCustomValidity(inp.value.trim() && !hid.value ? t('pick') : ''); }
    function close() { ul.hidden = true; at = -1; inp.setAttribute('aria-expanded', 'false'); inp.removeAttribute('aria-activedescendant'); }
    var down = false;
    function draw(busy) {
      ul.innerHTML = list.map(function (p, i) { return '<li role="option" id="' + ul.id + '-' + i + '" data-i="' + i + '" aria-selected="' + (i === at) + '"><span><b>' + esc(p.name) + '</b><small>' + esc(p.sub || p.city || '') + '</small></span><small>' + esc(p.tag || '') + '</small></li>'; }).join('') + (busy ? '<li class="no">' + t('wait') + '</li>' : (down ? '<li class="no">' + t('off') + '</li>' : '') + (list.length || down ? '' : '<li class="no">' + t('none') + '</li>'));
      ul.hidden = false; inp.setAttribute('aria-expanded', 'true');
      if (at > -1) { inp.setAttribute('aria-activedescendant', ul.id + '-' + at); ul.children[at].scrollIntoView({ block: 'nearest' }); }
    }
    function local(q) { return window.Loc ? Loc.search(q, '', '').slice(0, 5).map(function (l) { return { id: l.id, name: l.name, city: l.city, type: l.type, lat: l.lat, lng: l.lng, tag: Loc.LABEL[l.type] || '' }; }) : []; }
    function search() {
      var q = inp.value.trim(), me = ++turn; clearTimeout(timer); at = -1;
      if (q.length < 2) return close();
      list = local(q); if (q.length < 3) return draw(false); draw(true);
      timer = setTimeout(function () {
        fetch('/api/lieux?' + new URLSearchParams({ q: q, s: ses, l: lang() })).then(function (r) { return r.ok ? r.json() : { r: [], off: 1 }; }, function () { return { r: [], off: 1 }; }).then(function (d) {
          if (me !== turn) return; down = !!d.off;
          var g = (d.r || []).map(function (p) { return { id: 'g:' + String(p.id).replace(/^g:/, ''), name: p.name, city: p.city || '', sub: p.sub || '', type: p.type || 'addr', tag: p.kind || p.label || '' }; });
          list = local(q).slice(0, g.length ? 3 : 5).concat(g).slice(0, 8); draw(false);
        });
      }, 260);
    }
    function choose(p) {
      turn++; clearTimeout(timer); inp.value = p.name; close();
      var set = function (x) { hid.value = JSON.stringify({ id: p.id, name: p.name, city: x.city || p.city || '', type: p.type, lat: x.lat, lng: x.lng }); mark(); map(); };
      if (p.lat) return set(p);
      set({}); var me = turn;   // le serveur retrouve lui-même les coordonnées ; ici on les garde au cas où Google ne répondrait pas
      fetch('/api/lieux?' + new URLSearchParams({ id: p.id.slice(2), s: ses, l: lang() })).then(function (r) { return r.ok ? r.json() : null; }).then(function (x) { if (x && me === turn) set(x); }, function () {});
      ses = Math.random().toString(36).slice(2) + Date.now().toString(36);
    }
    inp.addEventListener('input', function () { hid.value = ''; mark(); map(); search(); });
    inp.addEventListener('focus', function () { if (inp.value && !hid.value) search(); });
    inp.addEventListener('blur', function () { setTimeout(close, 150); });
    inp.addEventListener('keydown', function (e) {
      if (ul.hidden) return;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); if (list.length) { at = (at + (e.key === 'ArrowDown' ? 1 : -1) + list.length) % list.length; draw(false); } }
      else if (e.key === 'Enter') { e.preventDefault(); if (list.length) choose(list[Math.max(0, at)]); }
      else if (e.key === 'Escape') close();
    });
    ul.addEventListener('pointerdown', function (e) { e.preventDefault(); });
    ul.addEventListener('click', function (e) { var li = e.target.closest('[data-i]'); if (li) choose(list[+li.dataset.i]); });
    mark();
  }
  document.querySelectorAll('.dc-pl').forEach(bindPlace);
  window.DcrPlaces = { bind: bindPlace };

  var f = document.querySelector('.dc-f'); if (f) {
    f.addEventListener('submit', function () { f.classList.add('wait'); });
    window.addEventListener('pageshow', function () { f.classList.remove('wait'); });
    var a = f.elements.date, b = f.elements.end || f.elements.rdate;
    if (a && b) a.addEventListener('change', function () { if (!a.value) return; var d = new Date(a.value + 'T12:00:00Z'); if (f.elements.end) d.setUTCDate(d.getUTCDate() + 1); b.min = d.toISOString().slice(0, 10); if (b.value && b.value < b.min) b.value = b.min; });
  }
  /* Payer sur place ou par lien : un seul formulaire, ce qui est déjà saisi reste. Les champs de l'autre choix sont coupés, pas seulement cachés. */
  var pays = f ? f.querySelectorAll('[name=pay][type=radio]') : [];
  function pay() {
    var m = 'place'; pays.forEach(function (r) { if (r.checked) m = r.value; });
    f.querySelectorAll('[data-pay]').forEach(function (x) { var on = x.dataset.pay === m; x.hidden = !on; x.querySelectorAll('input,select,textarea').forEach(function (i) { i.disabled = !on; }); });
    f.elements.price.required = m === 'lien';
    var b = f.querySelector('button[data-lien]'), w = b && b.dataset[m]; if (b) b.textContent = window.ADM && ADM.t ? ADM.t(w) : w;
  }
  if (pays.length) { pays.forEach(function (r) { r.addEventListener('change', pay); }); pay(); window.addEventListener('pageshow', pay); }
  /* une annulation se confirme toujours dans une fenêtre */
  var dlg = document.querySelector('.dc-d'), cur = null;
  document.addEventListener('submit', function (e) {
    var x = e.target.closest('.dc-x'); if (!x || !dlg) return; e.preventDefault(); cur = x;
    dlg.querySelector('p b').textContent = x.dataset.n; dlg.querySelector('p span').textContent = x.dataset.l; dlg.showModal();
  });
  if (dlg) dlg.addEventListener('click', function (e) { var v = e.target.value; if (e.target === dlg || v === 'no') dlg.close(); else if (v === 'yes') { e.target.disabled = true; cur.submit(); } });

})();
