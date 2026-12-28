/* Monta native/www: la misma interfaz que /app, empaquetada dentro del APK.
   Los archivos y la página salen de admin/src/appshell, los mismos que usa el servidor (admin/src/appshell.php) para ofrecer a la app
   sus pantallas nuevas: con el mismo contenido, los dos calculan el mismo identificador (window.SV_ID). */
const fs = require('fs'), path = require('path'), { createHash } = require('crypto');
const root = path.join(__dirname, '..'), out = path.join(__dirname, 'www'), shell = path.join(root, 'admin/src/appshell');
/* SV_ESSAI=1 : paquet d'essai, relié au seul environnement de test (SV_BASE obligatoire). Il ne diffère que par un
   bandeau et une couleur, et sert à tous les comptes : ce que chacun voit est décidé par le serveur. */
const ESSAI = process.env.SV_ESSAI === '1';
const PROD = 'https://calendar.saborvoyage.com';
const BASE = process.env.SV_BASE || (ESSAI ? '' : PROD);
if (ESSAI && (!/^https:\/\//.test(BASE) || new URL(BASE).host === new URL(PROD).host)) throw new Error('Essai : donnez SV_BASE=https://… d\'un environnement de test, jamais la production');
const { css, js, extra } = JSON.parse(fs.readFileSync(path.join(shell, 'files.json'), 'utf8'));
const tpl = f => fs.readFileSync(path.join(shell, f), 'utf8').trim(), sha = b => createHash('sha256').update(b).digest('hex');
/* Cada archivo vive en calendar/assets o, si no, en admin/assets (como los sirve el servidor). */
const src = f => { for (const d of ['calendar/assets', 'admin/assets']) { const p = path.join(root, d, f); if (fs.existsSync(p)) return p; } throw new Error('Falta ' + f); };
fs.rmSync(out, { recursive: true, force: true });
fs.mkdirSync(path.join(out, 'assets'), { recursive: true });
for (const f of [...css, ...js, ...extra]) fs.cpSync(src(f), path.join(out, 'assets', f), { recursive: true });
const put = { '{{CSS}}': css.map(f => `<link rel="stylesheet" href="assets/${f}">`).join(''), '{{JS}}': js.map(f => `<script src="assets/${f}"></script>`).join(''), '{{BADGE}}': ESSAI ? tpl('essai.html') : '', '{{BASE}}': BASE };
const html = tpl('index.html').replace(/\{\{(CSS|JS|BADGE|BASE)\}\}/g, k => put[k]);
const files = fs.readdirSync(out, { recursive: true, withFileTypes: true }).filter(x => x.isFile()).map(x => path.relative(out, path.join(x.parentPath, x.name)).split(path.sep).join('/')).sort();
const ID = sha(sha(html) + '\n' + files.map(f => `${f}\0${sha(fs.readFileSync(path.join(out, f)))}\n`).join('')).slice(0, 16);
fs.writeFileSync(path.join(out, 'index.html'), html.replace('{{ID}}', ID));
console.log('www listo →', BASE, ID, '\n css:', css.join(' '), '\n js:', js.join(' '));
