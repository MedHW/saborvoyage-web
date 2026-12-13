/* Lecteur d'avis Booking.com — s'exécute DANS le navigateur de l'équipe, sur la page d'un logement Booking (marque-page).
   Booking bloque les robots côté serveur (mur anti-bot) : seul un vrai navigateur ouvert par une personne peut lire la page.
   Ce script ne contourne rien : il lit ce que la page affiche déjà (comme un copier-coller), page par page, puis l'envoie à l'admin.
   Il ne modifie ni ne traduit aucun texte. reviews.js le transforme en marque-page : String(BK_READER) + appel avec {u, t}.
   Utilisation : bkRead({u:'https://admin…/api/avis/import', t:'jeton'}) */
window.BK_READER = async function (cfg) {
  const $ = (s, r) => (r || document).querySelector(s), $$ = (s, r) => [...(r || document).querySelectorAll(s)];
  const wait = ms => new Promise(r => setTimeout(r, ms));
  const old = document.getElementById('sv-bk'); if (old) old.remove();
  const box = document.createElement('div'); box.id = 'sv-bk';
  box.style.cssText = 'position:fixed;z-index:2147483647;right:16px;bottom:16px;max-width:340px;background:#1b1a17;color:#fff;font:14px/1.45 system-ui,sans-serif;padding:14px 16px;border-radius:10px;box-shadow:0 8px 30px rgba(0,0,0,.35)';
  document.body.appendChild(box);
  const say = (t, end) => { box.textContent = t; if (end) { const b = document.createElement('button'); b.textContent = 'Fermer'; b.style.cssText = 'display:block;margin-top:10px;padding:6px 12px;border:0;border-radius:6px;cursor:pointer'; b.onclick = () => box.remove(); box.appendChild(b); } };
  try {
    if (!/booking\.com$/.test(location.hostname) || !/\/hotel\//.test(location.pathname)) return say('Ouvrez d\'abord la page de l\'appartement sur Booking.com (adresse en /hotel/…), puis cliquez de nouveau sur le marque-page.', 1);
    say('Sabor Voyages : lecture des avis…');
    let score = null, count = null;
    for (const s of $$('script[type="application/ld+json"]')) {
      try { const j = JSON.parse(s.textContent); const a = j.aggregateRating; if (a) { score = +a.ratingValue; count = +a.reviewCount; break; } } catch (e) {}
    }
    const txt = (e, sel) => { const x = sel ? $(sel, e) : e; return x ? x.innerText.replace(/\s+/g, ' ').trim() : ''; };
    /* Booking affiche d'abord des cartes vides (chargement) avec le même identifiant : on ne compte que les cartes remplies */
    const cards = () => $$('[data-testid="review-card"]').filter(c => c.innerText.trim().length > 20 && $('[data-testid="review-score"], [data-testid="review-title"]', c));
    const open = () => cards().length > 0;
    for (let i = 0; i < 20 && !open(); i++) await wait(250);
    if (!open()) {
      /* un seul bouton à la fois : cliquer deux fois referme la fenêtre */
      const cands = ['[data-testid="fr-read-all-reviews"]', '[data-testid="review-score-read-all-actionable"]', '[data-testid="review-score-read-all"]'].map(s => $(s)).filter(Boolean);
      if (!cands.length) return say('Cette page n\'affiche pas d\'avis (pas encore de commentaire ?).', 1);
      for (const b of cands) { b.click(); for (let i = 0; i < 60 && !open(); i++) await wait(250); if (open()) break; }
    }
    if (!open()) return say('Les avis ne se sont pas ouverts. Cliquez sur « Lire tous les commentaires », puis relancez le marque-page.', 1);
    const items = [], seen = new Set();
    const read = () => cards().forEach(c => {
      const g = t => txt(c, '[data-testid="' + t + '"]');
      const sc = g('review-score').match(/(\d+(?:[.,]\d+)?)\s*$/);
      const o = {
        name: txt(c, '[data-testid="review-avatar"] h4'),
        country: txt(c, '[data-testid="review-avatar"] h4') ? (() => { const h = $('[data-testid="review-avatar"] h4', c); const s = h && h.parentElement && h.parentElement.parentElement ? $('span', h.parentElement.parentElement) : null; return s ? s.innerText.trim() : ''; })() : '',
        room: g('review-room-name'), stay: g('review-stay-date'), nights: g('review-num-nights').replace(/[^\d]/g, ''), type: g('review-traveler-type'),
        d: g('review-date'), title: g('review-title'), score: sc ? sc[1] : '', pos: g('review-positive-text'), neg: g('review-negative-text')
      };
      const k = [o.name, o.d, o.pos, o.neg].join('|');
      if (!seen.has(k)) { seen.add(k); items.push(o); }
    });
    const numbers = () => $$('button').filter(b => /^\d{1,3}$/.test(b.innerText.trim()) && b.getAttribute('aria-label'));
    const nextBtn = () => {
      const nb = numbers(), cur = nb.find(b => b.getAttribute('aria-current') === 'page'); if (!cur) return null;
      const li = cur.closest('li'), sib = li && li.nextElementSibling, n1 = sib && $('button', sib); if (n1) return n1;
      let a = cur; while (a && a.querySelectorAll('button').length < nb.length + 2) a = a.parentElement;
      const l = a && [...a.querySelectorAll('button')].pop();
      return l && !/^\d+$/.test(l.innerText.trim()) && !l.disabled && l.getAttribute('aria-disabled') !== 'true' ? l : null;
    };
    let page = 1, guard = 0;
    for (;;) {
      read(); say('Sabor Voyages : page ' + page + ' lue · ' + items.length + ' avis' + (count ? ' sur ' + count : '') + '…');
      let next = nextBtn();
      /* la barre de pages arrive parfois après les avis : on lui laisse un peu de temps tant qu'il en manque */
      for (let i = 0; i < 16 && !next && count && items.length < count * 0.9; i++) { await wait(250); next = nextBtn(); }
      if (!next) break;
      const first = txt(cards()[0]);
      next.click();
      let ch = false;
      for (let i = 0; i < 40; i++) { await wait(250); if (txt(cards()[0]) !== first) { ch = true; break; } }
      if (!ch || ++page > 80 || ++guard > 80) break;
      let sig = '';
      for (let i = 0; i < 20; i++) { await wait(300); const n = cards().map(c => c.innerText).join('¦'); if (n === sig) break; sig = n; }
    }
    const url = (($('link[rel="canonical"]') || {}).href || (location.origin + location.pathname)).split('?')[0];
    const payload = { t: cfg.t, url, score, count, lang: document.documentElement.lang, items };
    say('Sabor Voyages : envoi de ' + items.length + ' avis…');
    try {
      const r = await fetch(cfg.u, { method: 'POST', headers: { 'Content-Type': 'text/plain;charset=UTF-8' }, body: JSON.stringify(payload) });
      const j = await r.json().catch(() => ({}));
      if (r.ok && j.ok) return say('✓ ' + j.msg, 1);
      if (j.error === 'unknown') return say('Ce logement n\'est relié à aucun appartement : dans l\'admin, onglet Avis, collez ce lien Booking sur l\'appartement concerné, puis relancez.', 1);
      throw new Error(j.error || r.status);
    } catch (e) {
      /* repli : copie dans le presse-papiers, à coller dans l'admin (onglet Avis > Coller) */
      let ok = false; try { await navigator.clipboard.writeText(JSON.stringify(payload)); ok = true; } catch (e2) {}
      say(ok ? 'L\'envoi direct a échoué (' + (e.message || e) + '). Les ' + items.length + ' avis sont copiés : ouvrez l\'admin > Avis > « Coller les avis » et faites Ctrl+V.' : 'L\'envoi a échoué : ' + (e.message || e), 1);
    }
  } catch (e) { say('Erreur : ' + (e && e.message || e), 1); }
};
