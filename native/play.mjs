/* Publicación en la prueba interna de Google Play. Lo usa .github/workflows/play.yml ; sin dependencias a propósito,
   porque corre junto a las claves.
     check    ¿main está protegido y la app ha cambiado desde la última versión de Play? → go, vc, hash
     sign     firma el .aab con la clave de subida (UPLOAD_KEY) y comprueba que es la de siempre
     publish  lo sube y lo deja disponible para los testeurs internes
   A Google se entra con la identidad de la propia acción (Workload Identity Federation): no existe ninguna clave de Google. */
import { createHash } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { appendFileSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

export const PKG = 'com.saborvoyage.equipe';
export const CERT = 'ce8bcfea77d07ad8c57e2364fdc26f11622070ee85d9447bd63a460ebb66f1b2';   // huella pública de la clave de subida
const NATIVE = path.dirname(fileURLToPath(import.meta.url)), ROOT = path.dirname(NATIVE);
const API = process.env.PLAY_API || 'https://androidpublisher.googleapis.com';
const APP = `/androidpublisher/v3/applications/${PKG}/edits`;

async function http(url, opt = {}) {
  const r = await fetch(url, opt), t = await r.text(); let d = {};
  try { d = t ? JSON.parse(t) : {}; } catch { /* respuesta no JSON */ }
  if (!r.ok) throw Object.assign(new Error(`${opt.method || 'GET'} ${new URL(url).pathname} → ${r.status} ${d.error?.message || d.error_description || d.message || ''}`), { status: r.status });
  return d;
}
const post = (body, headers = {}) => ({ method: 'POST', headers: { 'content-type': 'application/json', ...headers }, body: JSON.stringify(body) });

/* ---------- Google : identidad de la acción → cuenta de servicio, por una hora ---------- */
async function token() {
  const e = process.env, sa = e.GCP_SERVICE_ACCOUNT, prov = e.GCP_PROVIDER;
  if (!sa || !prov) throw new Error('Faltan GCP_PROVIDER o GCP_SERVICE_ACCOUNT en el entorno google-play.');
  const aud = `//iam.googleapis.com/${prov}`;
  const id = await http(`${e.ACTIONS_ID_TOKEN_REQUEST_URL}&audience=${encodeURIComponent('https:' + aud)}`, { headers: { authorization: `bearer ${e.ACTIONS_ID_TOKEN_REQUEST_TOKEN}` } });
  const fed = await http((e.STS_API || 'https://sts.googleapis.com') + '/v1/token', post({ audience: aud, grantType: 'urn:ietf:params:oauth:grant-type:token-exchange', requestedTokenType: 'urn:ietf:params:oauth:token-type:access_token',
    scope: 'https://www.googleapis.com/auth/cloud-platform', subjectTokenType: 'urn:ietf:params:oauth:token-type:jwt', subjectToken: id.value }));
  const t = await http(`${e.IAM_API || 'https://iamcredentials.googleapis.com'}/v1/projects/-/serviceAccounts/${sa}:generateAccessToken`, post({ scope: ['https://www.googleapis.com/auth/androidpublisher'] }, { authorization: `Bearer ${fed.access_token}` }));
  if (e.GITHUB_ACTIONS) console.log('::add-mask::' + t.accessToken);
  return { authorization: `Bearer ${t.accessToken}` };
}

/* ---------- main protegido y entorno limitado a main : si no, no se publica ---------- */
export function guard(rules, env, policies) {
  const has = t => rules.some(r => r.type === t), bad = [];
  for (const t of ['pull_request', 'required_status_checks', 'non_fast_forward', 'deletion']) if (!has(t)) bad.push(`main sin la regla «${t}»`);
  if (!env?.deployment_branch_policy?.custom_branch_policies) bad.push('el entorno google-play no está limitado a ramas elegidas');
  else if (policies.length !== 1 || policies[0].name !== 'main' || (policies[0].type || 'branch') !== 'branch') bad.push('el entorno google-play admite algo más que main');
  return bad;
}
/* ---------- Huella de lo que va dentro de la app : si no cambia, no hay versión nueva ---------- */
export function appHash(root = ROOT) {
  const h = createHash('sha256'), add = (n, f) => h.update(n + '\0').update(createHash('sha256').update(readFileSync(f)).digest('hex'));
  const www = path.join(root, 'native/www');
  for (const f of readdirSync(www, { recursive: true, withFileTypes: true }).filter(x => x.isFile()).map(x => path.relative(www, path.join(x.parentPath, x.name))).sort()) add('www/' + f, path.join(www, f));
  const skip = /^native\/(README\.md|\.htaccess|play(\.test)?\.mjs)$|\/src\/(essai|androidTest|test)\//;
  for (const f of execFileSync('git', ['ls-files', '-z', 'native'], { cwd: root, encoding: 'utf8' }).split('\0').filter(f => f && !skip.test(f)).sort()) add(f, path.join(root, f));
  return h.digest('hex').slice(0, 12);
}
/** Nombre visible, la misma cuenta que android/app/build.gradle : 9.1, 9.2… y «10» a secas al cambiar de versión grande. */
export function verName(vc, v = JSON.parse(readFileSync(path.join(NATIVE, 'version.json'), 'utf8'))) {
  if (vc < v.base) throw new Error(`El número ${vc} es menor que la base ${v.base} de version.json.`);
  return Number(vc) === v.base ? `${v.major}` : `${v.major}.${vc - v.base}`;
}
export const relName = (hash, vc) => `${verName(vc)} · ${hash}`;
/** De las pistas y paquetes que ya tiene Play: siguiente número y si la huella ya está en la prueba interna. */
export function plan(tracks, bundles, hash) {
  const it = tracks.find(t => t.track === 'internal' || t.track === 'qa');
  const used = [...tracks.flatMap(t => (t.releases || []).flatMap(r => r.versionCodes || [])), ...bundles.map(b => b.versionCode)].map(Number);
  if (!used.length) throw new Error('Play no devuelve ninguna versión: no invento el número.');
  return { track: it?.track || 'internal', vc: Math.max(...used) + 1, same: (it?.releases || []).some(r => (r.name || '').endsWith(hash)) };
}
async function openEdit(H) { return (await http(API + APP, { ...post({}, H) })).id; }
async function state(H, id) { return [(await http(`${API}${APP}/${id}/tracks`, { headers: H })).tracks || [], (await http(`${API}${APP}/${id}/bundles`, { headers: H })).bundles || []]; }

async function check() {
  const e = process.env, gh = p => http(`${e.GITHUB_API_URL || 'https://api.github.com'}/repos/${e.GITHUB_REPOSITORY}${p}`, { headers: { authorization: `Bearer ${e.GH_TOKEN}`, accept: 'application/vnd.github+json' } });
  const out = o => { for (const [k, v] of Object.entries(o)) appendFileSync(e.GITHUB_OUTPUT, `${k}=${v}\n`); };
  const bad = guard(await gh('/rules/branches/main'), await gh('/environments/google-play'), (await gh('/environments/google-play/deployment-branch-policies')).branch_policies || []);
  if (bad.length) throw new Error('No publico: ' + bad.join('; ') + '.');
  if ((await gh('/commits/main')).sha !== e.SHA) { console.log('Ya hay algo más nuevo en main: publicará esa versión.'); return out({ go: 'no' }); }
  execFileSync(process.execPath, [path.join(NATIVE, 'build-www.js')], { stdio: 'inherit', env: { PATH: e.PATH } });
  const hash = appHash(), H = await token(), id = await openEdit(H);
  const p = plan(...await state(H, id), hash);
  await http(`${API}${APP}/${id}`, { method: 'DELETE', headers: H });
  console.log(p.same ? `La app no ha cambiado (${hash}): nada que publicar.` : `La app ha cambiado (${hash}): versión ${verName(p.vc)} (${p.vc}).`);
  out(p.same ? { go: 'no' } : { go: 'yes', vc: p.vc, hash });
}

function sign(aab) {
  const k = JSON.parse(Buffer.from(process.env.UPLOAD_KEY || '', 'base64').toString('utf8') || '{}');
  if (!k.jks) throw new Error('Falta el secreto UPLOAD_KEY en el entorno google-play.');
  const d = mkdtempSync(path.join(tmpdir(), 'k-')), f = path.join(d, 'u.jks');
  try {
    writeFileSync(f, Buffer.from(k.jks, 'base64'), { mode: 0o600 });
    execFileSync('jarsigner', ['-keystore', f, '-storepass:env', 'SP', '-keypass:env', 'KP', '-sigalg', 'SHA256withRSA', '-digestalg', 'SHA-256', aab, k.alias], { stdio: ['ignore', 'ignore', 'inherit'], env: { PATH: process.env.PATH, SP: k.storePassword, KP: k.keyPassword } });
  } finally { rmSync(d, { recursive: true, force: true }); }
  const c = execFileSync('keytool', ['-printcert', '-jarfile', aab], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] });
  const fp = (c.match(/SHA256:\s*([0-9A-F:]{95})/) || [])[1]?.replaceAll(':', '').toLowerCase();
  if (fp !== CERT) throw new Error('La firma no es la de siempre: Play rechazaría el paquete.');
  console.log('Firmado con la clave de subida.');
}

async function publish(aab) {
  const { VC, HASH } = process.env, H = await token(), id = await openEdit(H);
  const p = plan(...await state(H, id), HASH);
  if (p.same) return console.log('Esta misma app ya está publicada.');
  const b = await http(`${API}/upload${APP}/${id}/bundles?uploadType=media`, { method: 'POST', headers: { ...H, 'content-type': 'application/octet-stream' }, body: readFileSync(aab) });
  if (Number(b.versionCode) !== Number(VC)) throw new Error(`El paquete lleva el número ${b.versionCode}, esperaba ${VC}.`);
  const put = status => http(`${API}${APP}/${id}/tracks/${p.track}`, { ...post({ track: p.track, releases: [{ name: relName(HASH, VC), versionCodes: [String(VC)], status }] }, H), method: 'PUT' });
  const commit = () => http(`${API}${APP}/${id}:commit`, { method: 'POST', headers: H });
  try { await put('completed'); await commit(); console.log(`Versión ${verName(VC)} (${VC}) disponible en la prueba interna.`); }
  catch (e) {
    if (!/draft app/i.test(e.message)) throw e;
    /* mientras Google considere la app un borrador, su API solo admite versiones en borrador */
    await put('draft'); await commit();
    throw new Error(`Google aún trata la app como borrador: la versión ${VC} está subida, falta pulsar «Enregistrer et publier» en Play Console.`);
  }
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const [, , cmd, arg] = process.argv;
  try { await ({ check, sign: () => sign(arg), publish: () => publish(arg) }[cmd])(); }
  catch (e) { console.error(`::error::${e.message}`); process.exitCode = 1; }
}
