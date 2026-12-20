/* Ojo para ver la contraseña en todos los campos de contraseña (también los que se crean después). */
(function () {
  var css = '.pwx{position:relative;display:block;width:100%}.pwx>input{padding-right:48px!important;width:100%;box-sizing:border-box}.pwx>.pwe{position:absolute;right:4px;top:50%;transform:translateY(-50%);width:40px;height:40px;border:0!important;background:none!important;color:#6F655C;cursor:pointer;display:flex;align-items:center;justify-content:center;padding:0!important;margin:0!important;border-radius:8px;min-height:0!important}.pwx>.pwe:hover{color:#1C1B18}.pwx>.pwe svg{width:22px;height:22px;pointer-events:none}';
  var st = document.createElement('style'); st.textContent = css; (document.head || document.documentElement).appendChild(st);
  var EYE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
  var OFF = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3l18 18M10.6 5.1A10 10 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4.2M6.6 6.6A17 17 0 0 0 2 12s3.6 7 10 7a9.8 9.8 0 0 0 4-.8M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';
  function wrap(i) {
    if (i.dataset.pwx || !i.parentNode) return; i.dataset.pwx = '1';
    var w = document.createElement('span'); w.className = 'pwx'; i.parentNode.insertBefore(w, i); w.appendChild(i);
    var b = document.createElement('button'); b.type = 'button'; b.className = 'pwe'; b.tabIndex = -1; b.setAttribute('aria-label', 'Afficher / Mostrar / Show'); b.innerHTML = EYE;
    b.onmousedown = function (e) { e.preventDefault(); };
    b.onclick = function () { var show = i.type === 'password'; i.type = show ? 'text' : 'password'; b.innerHTML = show ? OFF : EYE; i.focus(); };
    w.appendChild(b);
  }
  function scan() { var l = document.querySelectorAll('input[type=password]'); for (var k = 0; k < l.length; k++) wrap(l[k]); }
  var t; function later() { clearTimeout(t); t = setTimeout(scan, 30); }
  scan(); document.addEventListener('DOMContentLoaded', scan);
  if (window.MutationObserver) new MutationObserver(later).observe(document.documentElement, { childList: true, subtree: true });
})();
