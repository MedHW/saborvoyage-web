/* Équipe : clé d'accès. La clé actuelle ne se montre jamais (elle n'existe qu'en empreinte) ; on la change dans une fenêtre, on valide avec OK,
   et la clé neuve s'affiche UNE fois, avec l'utilisateur, pour la copier. Rien n'est gardé en clair côté serveur. */
(function () {
  var AL = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
  function gen() { var a = new Uint32Array(10), o = ''; (window.crypto || window.msCrypto).getRandomValues(a); for (var i = 0; i < 10; i++) o += AL[a[i] % AL.length]; return o; }
  function $(s, r) { return (r || document).querySelector(s); }
  function esc(t) { return String(t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function copy(btn, text) {
    var done = function () { var o = btn.textContent; btn.textContent = 'Copié'; setTimeout(function () { btn.textContent = o; }, 1600); };
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(text).then(done, done);
    else { var t = document.createElement('textarea'); t.value = text; document.body.appendChild(t); t.select(); try { document.execCommand('copy'); } catch (e) {} t.remove(); done(); }
  }
  function send(form, ok, ko) {
    fetch(location.pathname + location.search, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { 'X-Fetch': '1', 'Accept': 'application/json' } })
      .then(function (r) { return r.json().catch(function () { return { ok: false, msg: 'Session expirée : rechargez la page.' }; }); })
      .then(function (j) { j && j.ok ? ok(j) : ko((j && j.msg) || 'Échec.'); }, function () { ko('Connexion impossible. Réessayez.'); });
  }
  function card(user, pass, title, extra) {
    return '<div class="sv-pwdone"><h3>' + esc(title) + '</h3><dl><dt>Utilisateur</dt><dd>' + esc(user) + '</dd><dt>Mot de passe</dt><dd><code>' + esc(pass) + '</code></dd></dl>' +
      '<p class="hint">Notez-le ou copiez-le maintenant : il ne s\'affichera plus.</p><div class="acts"><button type="button" class="sv-btn ghost" data-pw-copy>Copier</button>' + (extra || '') + '</div></div>';
  }
  /* fiche d'une personne : fenêtre « Changer le mot de passe » */
  var dlg = $('[data-pw-dlg]');
  if (dlg) {
    var form = $('[data-pw-form]', dlg), inp = form.elements.password, err = $('[data-pw-err]', dlg), done = $('[data-pw-done]', dlg), user = dlg.getAttribute('data-user') || '';
    document.addEventListener('click', function (e) {
      var t = e.target.closest ? e.target.closest('[data-pw-open],[data-pw-cancel],[data-pw-gen],[data-pw-copy],[data-pw-close]') : null; if (!t) return;
      if (t.hasAttribute('data-pw-open')) { inp.value = ''; inp.type = 'password'; err.hidden = true; form.hidden = false; done.hidden = true; if (dlg.showModal) dlg.showModal(); else dlg.setAttribute('open', ''); inp.focus(); }
      else if (t.hasAttribute('data-pw-cancel')) { dlg.close ? dlg.close() : dlg.removeAttribute('open'); }
      else if (t.hasAttribute('data-pw-gen')) { inp.value = gen(); inp.type = 'text'; inp.focus(); }
      else if (t.hasAttribute('data-pw-copy')) { copy(t, 'Utilisateur : ' + user + '\nMot de passe : ' + (dlg.getAttribute('data-last') || '')); }
      else if (t.hasAttribute('data-pw-close')) { location.reload(); }
    });
    form.addEventListener('submit', function (e) {
      e.preventDefault(); err.hidden = true; var pw = inp.value, b = form.querySelector('button:not([type=button])'); b.disabled = true;
      send(form, function () { dlg.setAttribute('data-last', pw); form.hidden = true; done.hidden = false; done.innerHTML = card(user, pw, 'Mot de passe enregistré', '<button type="button" class="sv-btn" data-pw-close>Fermer</button>'); b.disabled = false; },
        function (m) { err.textContent = m; err.hidden = false; b.disabled = false; });
    });
    dlg.addEventListener('cancel', function () { if (!done.hidden) location.reload(); });
  }
  /* alta d'une personne : la fiche s'ouvre ensuite ; l'utilisateur et la clé restent affichés pour les transmettre */
  var cf = $('form[data-create]');
  if (cf) cf.addEventListener('submit', function (e) {
    e.preventDefault(); var b = cf.querySelector('button.sv-btn'), box = $('[data-create-msg]'); if (b) b.disabled = true; box.hidden = true;
    var un = cf.elements.username ? cf.elements.username.value.trim().toLowerCase() : '', pw = cf.elements.password ? cf.elements.password.value.trim() : '';
    send(cf, function (j) {
      var host = document.createElement('div'); host.innerHTML = un && pw ? card(un, pw, 'Compte créé', '<a class="sv-btn" href="' + esc(j.to || '/users') + '">Ouvrir la fiche</a>') : '<div class="sv-pwdone"><h3>Compte créé</h3><div class="acts"><a class="sv-btn" href="' + esc(j.to || '/users') + '">Ouvrir la fiche</a></div></div>';
      cf.replaceWith(host); host.addEventListener('click', function (ev) { var c = ev.target.closest('[data-pw-copy]'); if (c) copy(c, 'Utilisateur : ' + un + '\nMot de passe : ' + pw); });
    }, function (m) { box.textContent = m; box.hidden = false; if (b) b.disabled = false; });
  });
})();
