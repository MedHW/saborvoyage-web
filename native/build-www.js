/* Monta native/www: la misma interfaz que /app (calendar/assets + admin/assets), empaquetada dentro del APK.
   Solo cambia la base de la API: window.SV_BASE. Nada de la web se carga desde internet salvo los datos. */
const fs = require('fs'), path = require('path');
const root = path.join(__dirname, '..'), out = path.join(__dirname, 'www');
const BASE = process.env.SV_BASE || 'https://calendar.saborvoyage.com';
fs.rmSync(out, { recursive: true, force: true });
fs.mkdirSync(path.join(out, 'assets'), { recursive: true });
const cp = (from, to) => fs.cpSync(path.join(root, from), path.join(out, 'assets', to), { recursive: true });
['app.css', 'app.js', 'app-outbox.js', 'pwtoggle.js', 'app-192.png', 'app-512.png', 'maplibre'].forEach(f => cp('calendar/assets/' + f, f));
['svcal.css', 'svcal.js', 'logo-v2.png'].forEach(f => cp('admin/assets/' + f, f));
fs.writeFileSync(path.join(out, 'index.html'), `<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#1C1B18"><title>Sabor Voyage · Équipe</title>
<link rel="stylesheet" href="assets/svcal.css"><link rel="stylesheet" href="assets/app.css"></head><body><div id="root"></div>
<script>window.SV_BASE=${JSON.stringify(BASE)};window.SV_NATIVE=true;</script>
<script src="assets/pwtoggle.js"></script><script src="assets/svcal.js"></script><script src="assets/app-outbox.js"></script><script src="assets/app.js"></script></body></html>`);
console.log('www listo →', BASE);
