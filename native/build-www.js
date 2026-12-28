/* Monta native/www: la misma interfaz que /app, empaquetada dentro del APK.
   La lista de hojas de estilo y scripts se lee de calendar/index.php (la página /app), así que todo lo que se añada
   a la app web entra solo en la nativa. Solo cambia la base de la API: window.SV_BASE. */
const fs = require('fs'), path = require('path');
const root = path.join(__dirname, '..'), out = path.join(__dirname, 'www');
/* SV_ESSAI=1 : paquet d'essai, relié au seul environnement de test (SV_BASE obligatoire). Il ne diffère que par un
   bandeau et une couleur, et sert à tous les comptes : ce que chacun voit est décidé par le serveur. */
const ESSAI = process.env.SV_ESSAI === '1';
const PROD = 'https://calendar.saborvoyage.com';
const BASE = process.env.SV_BASE || (ESSAI ? '' : PROD);
if (ESSAI && (!/^https:\/\//.test(BASE) || new URL(BASE).host === new URL(PROD).host)) throw new Error('Essai : donnez SV_BASE=https://… d\'un environnement de test, jamais la production');
/* Bandeau fin (14 px). La zone de l'heure et de la batterie est comptée une seule fois, par le bandeau : l'en-tête ne la rajoute plus (elle comptait deux fois). */
const badge = ESSAI ? `<style>body::before{content:"ESSAI · MODE TEST";position:fixed;z-index:2147483647;left:0;right:0;top:0;padding:env(safe-area-inset-top) 0 0;height:14px;text-align:center;font:700 9.5px/14px system-ui,sans-serif;letter-spacing:.12em;color:#1C1B18;background:#F2B705;pointer-events:none}#root{top:calc(env(safe-area-inset-top) + 14px);height:calc(var(--appH,100dvh) - 14px - env(safe-area-inset-top))}#root .hd{min-height:44px;padding-block:4px}#root .hd img{height:26px}#root .hd .bell{width:36px;height:36px}#root .hd .who{min-height:36px}</style>` : '';
const php = fs.readFileSync(path.join(root, 'calendar/index.php'), 'utf8');
const i = php.indexOf("if ($path === '/app' || $path === '/app/')"); if (i < 0) throw new Error('No encuentro la página /app en calendar/index.php');
const page = php.slice(i, php.indexOf('exit;', i));
const css = [...page.matchAll(/rel="stylesheet" href="\/assets\/([\w.-]+)/g)].map(m => m[1]);
const js = [...page.matchAll(/<script src="\/assets\/([\w.-]+)/g)].map(m => m[1]);
if (!js.includes('app.js')) throw new Error('La página /app ya no carga app.js: revisar build-www.js');
/* Cada archivo vive en calendar/assets o, si no, en admin/assets (como los sirve el servidor). */
const src = f => { for (const d of ['calendar/assets', 'admin/assets']) { const p = path.join(root, d, f); if (fs.existsSync(p)) return p; } throw new Error('Falta ' + f); };
fs.rmSync(out, { recursive: true, force: true });
fs.mkdirSync(path.join(out, 'assets'), { recursive: true });
for (const f of [...css, ...js, 'logo-v2.png', 'app-192.png', 'app-512.png', 'maplibre', 'fonts']) fs.cpSync(src(f), path.join(out, 'assets', f), { recursive: true });
fs.writeFileSync(path.join(out, 'index.html'), `<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#1C1B18"><title>Sabor Voyage · Équipe</title>
${css.map(f => `<link rel="stylesheet" href="assets/${f}">`).join('')}${badge}</head><body><div id="root"></div>
<script>window.SV_BASE=${JSON.stringify(BASE)};window.SV_NATIVE=true;</script>
${js.map(f => `<script src="assets/${f}"></script>`).join('')}</body></html>`);
console.log('www listo →', BASE, '\n css:', css.join(' '), '\n js:', js.join(' '));
