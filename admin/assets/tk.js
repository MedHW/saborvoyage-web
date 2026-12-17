/* Onglet « Tâches » du calendrier. Liste partagée par les personnes autorisées dans Admin > Équipe. Interface en anglais, comme avant. */
(function () {
  'use strict';
  var B = window.TK, app = document.getElementById('app');
  var TERMS = { short: 'Short term', medium: 'Medium term', long: 'Long term' };
  var STATES = { todo: 'Not started', doing: 'In progress', done: 'Done' };
  var S = { tasks: [], term: 'all', state: 'all', by: 'all', edit: null };

  function api(a, body) {
    var o = { credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json' } };
    if (a) { o.method = 'POST'; var b = body || {}; b.a = a; b.csrf = B.csrf; o.body = JSON.stringify(b); }
    return fetch(B.api || '/api/tasks', o).then(function (r) { if (r.status === 401) { location.href = '/login'; throw 0; } return r.json().then(function (j) { j._s = r.status; return j; }); });
  }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function opts(map, sel) { return Object.keys(map).map(function (k) { return '<option value="' + k + '"' + (k === sel ? ' selected' : '') + '>' + map[k] + '</option>'; }).join(''); }
  function ago(t) { var d = Math.floor(Date.now() / 1000) - t; if (d < 60) return 'just now'; if (d < 3600) return Math.floor(d / 60) + ' min ago'; if (d < 86400) return Math.floor(d / 3600) + ' h ago'; return new Date(t * 1000).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }); }
  function load() { return api().then(function (j) { if (j._s !== 200) { app.innerHTML = '<p class="msg">Tasks unavailable.</p>'; return; } S.tasks = j.tasks; if (!S.edit) render(); }).catch(function () { }); }
  function count(fn) { return S.tasks.filter(fn).length; }
  function seg(name, map, cur, fn) {
    var h = '<div class="seg" role="group" aria-label="' + name + '"><button data-' + name + '="all" class="' + (cur === 'all' ? 'on' : '') + '">All<i>' + count(fn('all')) + '</i></button>';
    Object.keys(map).forEach(function (k) { h += '<button data-' + name + '="' + k + '" class="' + (cur === k ? 'on' : '') + '">' + map[k] + '<i>' + count(fn(k)) + '</i></button>'; });
    return h + '</div>';
  }
  function render() {
    var okB = function (t) { return S.by === 'all' || t.by === S.by; };
    var fT = function (k) { return function (t) { return (k === 'all' || t.term === k) && (S.state === 'all' || t.state === S.state) && okB(t); }; };
    var fS = function (k) { return function (t) { return (k === 'all' || t.state === k) && (S.term === 'all' || t.term === S.term) && okB(t); }; };
    var shown = S.tasks.filter(function (t) { return (S.term === 'all' || t.term === S.term) && (S.state === 'all' || t.state === S.state) && okB(t); });
    var names = []; S.tasks.forEach(function (t) { if (names.indexOf(t.by) < 0) names.push(t.by); });
    names.sort(function (a, b) { return a === 'Claude' ? 1 : b === 'Claude' ? -1 : a.localeCompare(b); });
    if (S.by !== 'all' && names.indexOf(S.by) < 0) S.by = 'all';
    var h = '<div class="wrapk"><p class="k">Sabor Voyages</p><h1>Task list</h1>'
      + '<form class="add" id="af"><input id="nt" maxlength="300" placeholder="Write a task…" autocomplete="off" aria-label="Task"><select id="nterm" aria-label="Term">' + opts(TERMS, localStorage.getItem('svtasks_t') || 'short') + '</select><button class="btn">Add</button></form>'
      + '<div class="flt">' + seg('term', TERMS, S.term, fT) + seg('state', STATES, S.state, fS)
      + '<div class="seg" role="group" aria-label="Created by"><button data-by="all" class="' + (S.by === 'all' ? 'on' : '') + '">Created by: All</button>' + names.map(function (n) { return '<button data-by="' + esc(n) + '" class="' + (S.by === n ? 'on' : '') + '">' + esc(n) + '<i>' + count(function (t) { return t.by === n && (S.term === 'all' || t.term === S.term) && (S.state === 'all' || t.state === S.state); }) + '</i></button>'; }).join('') + '</div></div><div class="list">';
    if (!shown.length) h += '<div class="empty">' + (S.tasks.length ? 'No task matches these filters.' : 'No tasks yet. Add the first one above.') + '</div>';
    shown.forEach(function (t) {
      h += '<div class="row ' + t.state + '" data-id="' + t.id + '"><button class="ic ' + t.state + '" data-cyc="' + t.id + '" aria-label="Change status" title="Click to change status"></button><div class="tx"><div class="t" data-edit="' + t.id + '">'
        + (S.edit === t.id ? '<input id="ei" maxlength="300" value="' + esc(t.text) + '">' : esc(t.text)) + '</div>'
        + '<div class="m"><span class="tag ' + t.term + '">' + TERMS[t.term] + '</span><span class="by ' + (t.by === 'Claude' ? 'claude' : '') + '">' + esc(t.by) + '</span><span>' + ago(t.at) + '</span></div></div>'
        + '<select class="st ' + t.state + '" data-st="' + t.id + '" aria-label="Status">' + opts(STATES, t.state) + '</select>'
        + '<button class="x" data-del="' + t.id + '" aria-label="Delete task" title="Delete">×</button></div>';
    });
    h += '</div><p class="hint">Click a task to edit it. Changes are shared with the team within seconds.</p></div>';
    var keep = app.scrollTop; app.innerHTML = h; app.scrollTop = keep;
    if (S.edit) {
      var ei = document.getElementById('ei'); ei.focus(); ei.setSelectionRange(ei.value.length, ei.value.length);
      var done = function (save) { var v = ei.value.trim(), id = S.edit; S.edit = null; if (save && v) api('upd', { id: id, text: v }).then(load); else render(); };
      ei.onkeydown = function (e) { if (e.key === 'Enter') done(true); if (e.key === 'Escape') done(false); };
      ei.onblur = function () { if (S.edit) done(true); };
    }
  }
  app.addEventListener('click', function (e) {
    var b = e.target.closest('button,[data-edit]'); if (!b) return;
    if (b.dataset.term) { S.term = b.dataset.term; render(); return; }
    if (b.dataset.by) { S.by = b.dataset.by; render(); return; }
    if (b.dataset.state) { S.state = b.dataset.state; render(); return; }
    if (b.dataset.cyc) { var tk = S.tasks.filter(function (x) { return x.id === b.dataset.cyc; })[0], o = ['todo', 'doing', 'done']; api('upd', { id: tk.id, state: o[(o.indexOf(tk.state) + 1) % 3] }).then(load); return; }
    if (b.dataset.del) { if (confirm('Delete this task?')) api('del', { id: b.dataset.del }).then(load); return; }
    if (b.dataset.edit && S.edit !== b.dataset.edit) { S.edit = b.dataset.edit; render(); }
  });
  app.addEventListener('change', function (e) {
    var s = e.target; if (s.dataset && s.dataset.st) api('upd', { id: s.dataset.st, state: s.value }).then(load);
    if (s.id === 'nterm') { try { localStorage.setItem('svtasks_t', s.value); } catch (x) { } }
  });
  app.addEventListener('submit', function (e) {
    if (e.target.id !== 'af') return; e.preventDefault();
    var i = document.getElementById('nt'), v = i.value.trim(); if (!v) { i.focus(); return; }
    e.target.querySelector('.btn').disabled = true;
    api('add', { text: v, term: document.getElementById('nterm').value }).then(load).then(function () { var n = document.getElementById('nt'); if (n) n.focus(); });
  });
  setInterval(function () { if (!S.edit && document.visibilityState === 'visible' && !(document.activeElement && document.activeElement.id === 'nt' && document.activeElement.value)) load(); }, B.poll || 8000);
  document.addEventListener('visibilitychange', function () { if (!S.edit && document.visibilityState === 'visible') load(); });
  load();
})();
