/* Monta native/www: la misma interfaz que /app, empaquetada dentro del APK.
   La lista de hojas de estilo y scripts se lee de calendar/index.php (la página /app), así que todo lo que se añada
   a la app web entra solo en la nativa. Solo cambia la base de la API: window.SV_BASE. */
const fs = require('fs'), path = require('path');
const root = path.join(__dirname, '..'), out = path.join(__dirname, 'www');
/* SV_ESSAI=driver|admin : paquet d'essai, relié au seul environnement de test (SV_BASE obligatoire). Le mode n'est qu'un bandeau
   et une couleur : ce que chacun voit est décidé par le serveur selon le compte. */
const MODES = { driver: { label: 'ESSAI · MODE DRIVER TEST', color: '#F2B705' }, admin: { label: 'ESSAI · MODE ADMIN TEST', color: '#FF6A00' } };
const ESSAI = process.env.SV_ESSAI || '';
if (ESSAI && !MODES[ESSAI]) throw new Error('SV_ESSAI : driver ou admin');
const PROD = 'https://calendar.saborvoyage.com';
const BASE = process.env.SV_BASE || (ESSAI ? '' : PROD);
if (ESSAI && (!/^https:\/\//.test(BASE) || new URL(BASE).host === new URL(PROD).host)) throw new Error('Essai : donnez SV_BASE=https://… d\'un environnement de test, jamais la production');
const badge = ESSAI ? `<style>body::before{content:"${MODES[ESSAI].label}";position:fixed;z-index:2147483647;left:0;right:0;top:0;padding:env(safe-area-inset-top) 0 0;height:22px;line-height:22px;text-align:center;font:700 12px/22px system-ui,sans-serif;letter-spacing:.1em;color:#1C1B18;background:${MODES[ESSAI].color};pointer-events:none}#root{top:calc(env(safe-area-inset-top) + 22px);height:calc(var(--appH,100dvh) - 22px - env(safe-area-inset-top))}</style>` : '';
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
