/* Prix : ouvrir la fiche d'un service, régler son prix par petits pas. La fourchette est vérifiée par le serveur. */
(function () {
  var d = document, m = d.querySelector('.prx'), g = d.createElement('dialog'); if (!m) return; g.className = 'dy-d prx'; d.body.appendChild(g);
  m.addEventListener('click', function (e) { var b = e.target.closest('[data-o]'); if (!b) return; [].forEach.call(m.querySelectorAll('template'), function (t) { if (t.dataset.f === b.dataset.o) { g.textContent = ''; g.appendChild(t.content.cloneNode(true)); } }); g.showModal(); g.scrollTop = 0; });
  g.addEventListener('click', function (e) {
    if (e.target === g) return g.close(); var b = e.target.closest('button'); if (!b) return; if ('x' in b.dataset) return g.close();
    if (b.dataset.d) { var i = b.parentNode.querySelector('input'); i.value = Math.max(+i.min, Math.min(+i.max, (+i.value || 0) + +b.dataset.d)); }
  });
  d.addEventListener('submit', function (e) { var c = e.target.dataset.c; if (c && !confirm(window.ADM && ADM.t ? ADM.t(c) : c)) e.preventDefault(); });
})();
