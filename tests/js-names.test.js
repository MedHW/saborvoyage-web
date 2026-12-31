/* Un même nom ne peut pas être à la fois une fonction et une variable dans un script : la variable écrase la fonction en silence.
   (30-dic : « busy » dans admcal.js bloquait « Attribuer un chauffeur ».)  Uso: node tests/js-names.test.js */
const fs = require('fs'), path = require('path'), root = path.join(__dirname, '..');
let bad = 0, n = 0;
for (const dir of ['admin/assets', 'calendar/assets', '.']) for (const f of fs.readdirSync(path.join(root, dir)).filter(x => x.endsWith('.js') && !/min|vendor|maplibre/.test(x))) {
  n++; const src = fs.readFileSync(path.join(root, dir, f), 'utf8').split('\n'), fn = {};
  let blk = 0;   // un bloc = un script de premier niveau : les noms d'un autre IIFE ne comptent pas
  src.forEach((l, i) => { if (/^\}/.test(l)) blk++; const m = /^( {0,2})(?:async )?function\*? (\w+)\s*\(/.exec(l); if (m) fn[blk + '|' + m[1].length + '|' + m[2]] = i + 1; });
  blk = 0;
  src.forEach((l, i) => { if (/^\}/.test(l)) blk++; const m = /^( {0,2})(?:var|let|const) (.*)$/.exec(l); if (!m) return;
    let d = 0, s = ''; for (const c of m[2]) { if ('([{'.includes(c)) d++; if (!d) s += c; if (')]}'.includes(c)) d--; if (c === ';' && !d) break; }
    for (const p of s.split(',')) { const k = /^\s*(\w+)\s*(?:=|;|$)/.exec(p); if (k && fn[blk + '|' + m[1].length + '|' + k[1]]) { bad++; console.log(` FAIL ${dir}/${f}:${i + 1} · « ${k[1]} » est aussi une fonction (ligne ${fn[blk + '|' + m[1].length + '|' + k[1]]})`); } } });
}
/* L'administration s'ouvre dans l'application, dans un cadre : confirm() y est bloqué en silence. Les questions passent par svAsk (nav.js) ;
   seuls restent les formulaires data-c et « return confirm(...) », que nav.js reprend. (30-dic : « Retirer » semblait mort.) */
for (const f of fs.readdirSync(path.join(root, 'admin/assets')).filter(x => x.endsWith('.js') && !['prix.js', 'quote.js', 'nav.js', 'tk.js'].includes(x))) if (/[^\w.]confirm\(/.test(fs.readFileSync(path.join(root, 'admin/assets', f), 'utf8'))) { bad++; console.log(` FAIL admin/assets/${f} · confirm() : utiliser svAsk()`); }
console.log(bad ? `${bad} problème(s)` : `  ok  ${n} scripts, aucun nom en double`); process.exit(bad ? 1 : 0);
