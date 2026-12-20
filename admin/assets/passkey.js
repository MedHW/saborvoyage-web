/* Huella / Face ID (WebAuthn) para el admin. Sin dependencias. */
(function () {
  function dec(s) { s = s.replace(/-/g, '+').replace(/_/g, '/'); while (s.length % 4) s += '='; var r = atob(s), a = new Uint8Array(r.length); for (var i = 0; i < r.length; i++) a[i] = r.charCodeAt(i); return a.buffer; }
  function enc(b) { var a = new Uint8Array(b), s = ''; for (var i = 0; i < a.length; i++) s += String.fromCharCode(a[i]); return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }
  function post(url, body, csrf) {
    return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': csrf || '' }, body: JSON.stringify(body || {}), credentials: 'same-origin' })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; }); });
  }
  var ok = !!(window.PublicKeyCredential && navigator.credentials && navigator.credentials.create);
  window.SVPK = {
    supported: ok,
    login: function () {
      return post('/passkey/login/options').then(function (o) {
        var p = o.j; p.challenge = dec(p.challenge);
        return navigator.credentials.get({ publicKey: p });
      }).then(function (c) {
        var r = c.response;
        return post('/passkey/login/verify', { id: c.id, response: { clientDataJSON: enc(r.clientDataJSON), authenticatorData: enc(r.authenticatorData), signature: enc(r.signature), userHandle: r.userHandle ? enc(r.userHandle) : '' } });
      }).then(function (v) { if (!v.ok) throw new Error(v.j.error || 'Échec'); return true; });
    },
    register: function (csrf, name) {
      return post('/passkey/reg/options', {}, csrf).then(function (o) {
        if (!o.ok) throw new Error(o.j.error || 'Échec');
        var p = o.j; p.challenge = dec(p.challenge); p.user.id = dec(p.user.id);
        p.excludeCredentials = (p.excludeCredentials || []).map(function (x) { return { type: x.type, id: dec(x.id) }; });
        return navigator.credentials.create({ publicKey: p });
      }).then(function (c) {
        var r = c.response;
        return post('/passkey/reg/verify', { id: c.id, name: name || '', response: { clientDataJSON: enc(r.clientDataJSON), attestationObject: enc(r.attestationObject) } }, csrf);
      }).then(function (v) { if (!v.ok) throw new Error(v.j.error || 'Échec'); return true; });
    },
    remove: function (csrf, id) { return post('/passkey/delete', { id: id }, csrf); }
  };
})();
