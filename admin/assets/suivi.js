/* Suivi des services (admin/src/suivi.php) : la liste et la fiche à valider. */
document.addEventListener('DOMContentLoaded', function () {
  'use strict';
  var B = JSON.parse(document.getElementById('suid').textContent), box = document.getElementById('sui'), L = document.documentElement.lang || 'fr';
  if (['fr', 'en', 'es', 'ar'].indexOf(L) < 0) L = 'fr';
  var esc = function (s) { var d = document.createElement('i'); d.textContent = s; return d.innerHTML; };
  box.innerHTML = B.tasks.length ? B.tasks.map(function (t) { return SVTask.item(t, L); }).join('') : '<p>' + esc(B.empty) + '</p>';
  var call = function (url, body) {
    return fetch(url, { method: body ? 'POST' : 'GET', credentials: 'same-origin', cache: 'no-store', headers: { 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) { var e = new Error(j.error || 'err'); e.msg = j.error; throw e; } return j.task; }); });
  };
  var rev = SVTask.review(document.getElementById('suih'), { lang: L, file: function (id) { return '/suivi/photo?id=' + id; },
    get: function (ev) { return call('/suivi/api?ev=' + encodeURIComponent(ev)).then(function (t) { if (!B.edit) t.level = 'read'; return t; }); },
    act: function (ev, a, text, f) { return call('/suivi/api', { csrf: B.csrf, ev: ev, act: a, text: text, f: f }); },
    onDone: function () { location.reload(); } });
  box.addEventListener('click', function (e) { var b = e.target.closest('[data-task]'); if (b) rev.open(b.dataset.task, b); });
});
