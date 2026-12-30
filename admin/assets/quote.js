/* Trajet sur mesure : copier le lien et confirmer un retrait. */
(function () {
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]'); if (!b) return; var u = b.dataset.copy, w = b.textContent;
    var ok = function () { b.textContent = window.ADM && ADM.t ? ADM.t('Lien copié') : 'Lien copié'; setTimeout(function () { b.textContent = w; }, 1800); };
    var old = function () { var i = document.createElement('textarea'); i.value = u; i.style.cssText = 'position:fixed;opacity:0'; document.body.appendChild(i); i.select(); try { if (document.execCommand('copy')) ok(); } catch (x) {} i.remove(); };
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(u).then(ok, old); else old();
  });
  document.addEventListener('submit', function (e) { var c = e.target.dataset.c; if (c && !confirm(window.ADM && ADM.t ? ADM.t(c) : c)) e.preventDefault(); });
})();
