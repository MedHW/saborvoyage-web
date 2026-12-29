/* Adresse de secours de l'application. À n'utiliser que si le domaine change : changer d'hébergeur en gardant saborvoyage.com ne demande rien ici.
     node native/adresse.mjs <dossier firma> <n> <nouvelle base du calendrier> [<nouvelle base, essai>]
   Exemple : node native/adresse.mjs …/firma 1 https://calendar.nouveau.com https://calendar-essai.nouveau.com
   n doit augmenter à chaque changement. Écrit native/adresse.json, signé avec la clé des paquets : les téléphones refusent tout autre fichier. */
import { execFileSync } from 'node:child_process';
import { createPrivateKey, sign } from 'node:crypto';
import { mkdtempSync, readFileSync, unlinkSync, rmdirSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
const [dir, n, real, essai] = process.argv.slice(2), ok = u => /^https:\/\/[a-z0-9-]+(\.[a-z0-9-]+)+$/.test(u || '');
if (!dir || !(+n > 0) || !ok(real) || (essai && !ok(essai))) { console.error('Uso: node native/adresse.mjs <carpeta firma> <n> https://calendar.dominio [https://calendar-essai.dominio]'); process.exit(1); }
const ks = Object.fromEntries(readFileSync(path.join(dir, 'keystore.properties'), 'utf8').split(/\r?\n/).filter(l => l.includes('=')).map(l => [l.slice(0, l.indexOf('=')).trim(), l.slice(l.indexOf('=') + 1).trim()]));
/* Conversion dans un dossier privé, effacé aussitôt : la clé ne reste nulle part et n'apparaît jamais à l'écran. */
const tmp = mkdtempSync(path.join(tmpdir(), 'sv-')), p12 = path.join(tmp, 'k.p12'), env = { PATH: process.env.PATH, SP: ks.storePassword, KP: ks.keyPassword };
let pem;
try {
  execFileSync('keytool', ['-importkeystore', '-srckeystore', path.join(dir, path.basename(ks.storeFile)), '-srcstorepass:env', 'SP', '-srcalias', ks.keyAlias, '-srckeypass:env', 'KP', '-destkeystore', p12, '-deststoretype', 'PKCS12', '-deststorepass:env', 'SP', '-destkeypass:env', 'SP', '-noprompt'], { env, stdio: 'ignore' });
  pem = execFileSync('openssl', ['pkcs12', '-in', p12, '-nocerts', '-nodes', '-passin', 'env:SP'], { env, stdio: ['ignore', 'pipe', 'ignore'] }).toString();
} catch { console.error('No se pudo leer la clave de firma.'); process.exitCode = 1; }
finally { try { unlinkSync(p12); } catch {} rmdirSync(tmp); }
if (!pem) process.exit(1);
const adm = u => [new URL(u).host.replace(/^calendar/, 'admin')], map = { 'https://calendar.saborvoyage.com': { base: real, hosts: adm(real) } };
if (essai) map['https://calendar-essai.saborvoyage.com'] = { base: essai, hosts: adm(essai) };
const p = JSON.stringify({ n: +n, map }), s = sign('sha256', Buffer.from(p), createPrivateKey(pem.slice(pem.indexOf('-----BEGIN')))).toString('base64');
writeFileSync(new URL('./adresse.json', import.meta.url), JSON.stringify({ p, s }) + '\n');
console.log('native/adresse.json', p);
