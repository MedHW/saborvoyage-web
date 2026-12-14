/* Éditeur Bureaucratie : aperçu en direct (PDF = SVG fidèle, e-mail = iframe sans script), variables colorées, enregistrement protégé. */
(function () {
  'use strict';
  var root = document.querySelector('.ed'); if (!root) return;
  var kind = root.dataset.kind, form = document.getElementById('ed-form'), stage = root.querySelector('.ed-stage');
  var langSel = document.getElementById('ed-lang'), typeSel = document.getElementById('ed-t'), hl = document.getElementById('ed-hl');
  var saveBar = root.querySelector('.ed-save'), dirty = false, timer = 0, seq = 0, last = null;
  var VARS = {}; root.querySelectorAll('.ed-chip').forEach(function (c) { VARS[c.dataset.var] = 1; });

  /* --- mobile : Modifier / Aperçu --- */
  function pane(n) { root.dataset.pane = n; root.querySelectorAll('.ed-tabs button').forEach(function (b) { b.classList.toggle('on', b.dataset.pane === n); }); if (n === 'view') refresh(); window.scrollTo(0, 0); }
  root.querySelectorAll('.ed-tabs button').forEach(function (b) { b.addEventListener('click', function () { pane(b.dataset.pane); }); });
  root.dataset.pane = 'form';

  /* --- aperçu --- */
  function refresh() {
    var my = ++seq, fd = new FormData(form);
    fd.set('csrf', root.dataset.csrf); fd.set('kind', kind); fd.set('lang', langSel.value); fd.set('t', typeSel ? typeSel.value : ''); if (hl.checked) fd.set('hl', '1'); else fd.delete('hl');
    fd.delete('do');
    stage.classList.add('busy');
    fetch(root.dataset.live, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) {
      if (!r.ok) return r.text().then(function (t) { throw new Error(t || 'Erreur'); });
      return r.text();
    }).then(function (txt) {
      if (my !== seq) return;
      stage.classList.remove('busy'); stage.textContent = '';
      if (kind === 'pdf') {
        var img = new Image(); img.alt = 'Aperçu de la facture'; img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(txt); img.title = 'Toucher pour agrandir'; img.addEventListener('click', function () { img.classList.toggle('zoom'); }); stage.appendChild(img);
      } else {
        var f = document.createElement('iframe'); f.setAttribute('sandbox', ''); f.title = 'Aperçu de l\'e-mail'; f.srcdoc = txt; stage.appendChild(f);
      }
    }).catch(function (e) {
      if (my !== seq) return; stage.classList.remove('busy'); stage.innerHTML = ''; var p = document.createElement('p'); p.className = 'ed-load'; p.textContent = e.message || 'Aperçu indisponible.'; stage.appendChild(p);
    });
  }
  function later() { clearTimeout(timer); timer = setTimeout(refresh, 350); }

  /* --- variables colorées dans les textes --- */
  function paint(ta) {
    var bd = ta.parentNode.querySelector('.tx-bd'); if (!bd) return;
    bd.textContent = ''; var s = ta.value, re = /\{([a-z_]{1,20})\}/g, pos = 0, m;
    while ((m = re.exec(s))) {
      bd.appendChild(document.createTextNode(s.slice(pos, m.index)));
      var mk = document.createElement('mark'); mk.textContent = m[0]; if (!VARS[m[1]]) mk.className = 'bad'; bd.appendChild(mk); pos = m.index + m[0].length;
    }
    bd.appendChild(document.createTextNode(s.slice(pos) + '\n'));
    bd.scrollTop = ta.scrollTop;
    var rs = ta.closest('.sv-f').querySelector('.ed-reset'); if (rs) rs.hidden = ta.value === ta.dataset.def;
  }
  var focused = null;
  root.querySelectorAll('textarea[data-def]').forEach(function (ta) {
    paint(ta);
    ta.addEventListener('input', function () { paint(ta); });
    ta.addEventListener('scroll', function () { ta.parentNode.querySelector('.tx-bd').scrollTop = ta.scrollTop; });
    ta.addEventListener('focus', function () {
      focused = ta; var sec = ta.closest('[data-t]'); if (sec && typeSel && typeSel.value !== sec.dataset.t && kind === 'mail') { typeSel.value = sec.dataset.t; later(); }
    });
  });
  root.querySelectorAll('.ed-reset').forEach(function (b) { b.addEventListener('click', function () { var ta = b.closest('.sv-f').querySelector('textarea'); ta.value = ta.dataset.def; paint(ta); mark(); later(); }); });
  root.querySelectorAll('.ed-chip').forEach(function (c) {
    c.addEventListener('mousedown', function (e) { e.preventDefault(); });
    c.addEventListener('click', function () {
      var ta = focused && !focused.disabled && focused.offsetParent ? focused : root.querySelector('.ed-lang:not([hidden]) textarea:not([disabled])'); if (!ta) return;
      var t = '{' + c.dataset.var + '}', a = ta.selectionStart == null ? ta.value.length : ta.selectionStart, b = ta.selectionEnd == null ? a : ta.selectionEnd;
      ta.value = ta.value.slice(0, a) + t + ta.value.slice(b); ta.focus(); ta.selectionStart = ta.selectionEnd = a + t.length; paint(ta); mark(); later();
    });
  });

  /* --- langue, type, surlignage --- */
  function showLang() { root.querySelectorAll('.ed-lang').forEach(function (p) { p.hidden = p.dataset.lang !== langSel.value; }); var l = document.getElementById('ed-pdf'); if (l) l.href = '/bureaucratie/apercu-facture.pdf?lang=' + langSel.value; }
  langSel.addEventListener('change', function () { showLang(); focused = null; refresh(); });
  if (typeSel) typeSel.addEventListener('change', refresh);
  hl.addEventListener('change', refresh);
  showLang();

  /* --- modifications non enregistrées --- */
  function mark() { if (dirty) return; dirty = true; if (saveBar) saveBar.hidden = false; }
  form.addEventListener('input', function () { mark(); later(); });
  form.addEventListener('change', function () { mark(); later(); });
  form.addEventListener('submit', function () { dirty = false; });
  window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  var done = form.parentNode.querySelector('.sv-ok'); if (done) dirty = false;
  refresh();
})();
