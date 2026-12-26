/* node --test native/play.test.mjs : servidores de Google y GitHub simulados, ninguna clave real. */
import test from 'node:test';
import assert from 'node:assert/strict';
import http from 'node:http';
import { spawn } from 'node:child_process';
import { mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { guard, plan, relName, verName } from './play.mjs';

const RULES = ['pull_request', 'required_status_checks', 'non_fast_forward', 'deletion'].map(type => ({ type })), ENV = { deployment_branch_policy: { custom_branch_policies: true } }, MAIN = [{ name: 'main', type: 'branch' }];
const script = fileURLToPath(new URL('./play.mjs', import.meta.url));

test('solo publica con main protegido y el entorno limitado a main', () => {
  assert.deepEqual(guard(RULES, ENV, MAIN), []);
  assert.equal(guard([], ENV, MAIN).length, 4);
  for (const p of [[], [{ name: '*' }], [{ name: 'main' }, { name: 'essai' }], [{ name: 'main', type: 'tag' }]]) assert.equal(guard(RULES, ENV, p).length, 1);
  assert.equal(guard(RULES, { deployment_branch_policy: null }, MAIN).length, 1);
});
test('número siguiente y misma app', () => {
  const t = [{ track: 'internal', releases: [{ name: '1.0', versionCodes: ['15'] }] }, { track: 'production' }];
  assert.deepEqual(plan(t, [{ versionCode: 14 }, { versionCode: 17 }], 'abc'), { track: 'internal', vc: 18, same: false });
  t[0].releases[0].name = relName('abc', 16); assert.equal(plan(t, [], 'abc').same, true);
  assert.throws(() => plan([], [], 'abc'));
  assert.ok(relName('a'.repeat(12), 99999).length <= 50);
});

test('nombre visible: 9.1, 9.2… y 10 al cambiar de versión grande', () => {
  const v = { major: 9, base: 15 }; assert.deepEqual([16, 17, '25'].map(n => verName(n, v)), ['9.1', '9.2', '9.10']);
  assert.deepEqual([30, 31].map(n => verName(n, { major: 10, base: 30 })), ['10', '10.1']); assert.throws(() => verName(14, v));
});

async function run(cmd, { draft = false, rules = RULES, sha = 'S', vc = 16, name = '1.0' } = {}) {
  const log = []; let status = '';
  const srv = http.createServer((q, r) => { const d = []; q.on('data', x => d.push(x)); q.on('end', () => {
    const body = Buffer.concat(d), u = q.url.split('?')[0], k = `${q.method} ${u}`; log.push(k);
    const js = (o, c = 200) => { r.writeHead(c, { 'content-type': 'application/json' }); r.end(JSON.stringify(o)); };
    if (u === '/id') return js({ value: 'jwt' });
    if (u === '/v1/token') return js({ access_token: 'fed' });
    if (u.endsWith(':generateAccessToken')) return js({ accessToken: 'tok' });
    if (u.endsWith('/rules/branches/main')) return js(rules);
    if (u.endsWith('/environments/google-play')) return js(ENV);
    if (u.endsWith('/deployment-branch-policies')) return js({ branch_policies: MAIN });
    if (u.endsWith('/commits/main')) return js({ sha: 'S' });
    if (q.headers.authorization !== 'Bearer tok') return js({ error: { message: 'auth' } }, 401);
    if (u.endsWith('/edits')) return js({ id: 'E' });
    if (k === 'GET /androidpublisher/v3/applications/com.saborvoyage.equipe/edits/E/tracks') return js({ tracks: [{ track: 'internal', releases: [{ name, versionCodes: ['15'] }] }] });
    if (q.method === 'GET' && u.endsWith('/bundles')) return js({ bundles: [{ versionCode: 15 }] });
    if (u.startsWith('/upload/')) return js({ versionCode: vc });
    if (q.method === 'PUT') { status = JSON.parse(body).releases[0].status; return js({}); }
    if (u.endsWith(':commit')) return draft && status !== 'draft' ? js({ error: { message: 'Only releases with status draft may be created on draft app.' } }, 400) : js({});
    if (q.method === 'DELETE') return js({});
    js({ error: { message: 'inesperado ' + k } }, 404); }); });
  await new Promise(ok => srv.listen(0, '127.0.0.1', ok));
  const b = `http://127.0.0.1:${srv.address().port}`, dir = mkdtempSync(path.join(tmpdir(), 'play-')), out = path.join(dir, 'out'), aab = path.join(dir, 'a.aab'); writeFileSync(out, ''); writeFileSync(aab, 'x');
  const p = spawn(process.execPath, [script, cmd, aab], { env: { PATH: process.env.PATH, PLAY_API: b, STS_API: b, IAM_API: b, GITHUB_API_URL: b, GITHUB_REPOSITORY: 'o/r', GITHUB_OUTPUT: out, GH_TOKEN: 'g', SHA: sha, VC: '16', HASH: 'abcabcabcabc',
    ACTIONS_ID_TOKEN_REQUEST_URL: b + '/id?x=1', ACTIONS_ID_TOKEN_REQUEST_TOKEN: 't', GCP_PROVIDER: 'projects/1/p', GCP_SERVICE_ACCOUNT: 'sa@x' } });
  let txt = ''; p.stdout.on('data', x => txt += x); p.stderr.on('data', x => txt += x);
  const code = await new Promise(ok => p.on('close', ok)); srv.close();
  return { code, txt, log, status, out: readFileSync(out, 'utf8') };
}
test('check: app nueva → versión 16; misma huella → nada', async () => {
  const a = await run('check'); assert.equal(a.code, 0, a.txt); assert.match(a.out, /go=yes\nvc=16\nhash=[0-9a-f]{12}/);
  assert.ok(!a.log.some(x => x.endsWith(':commit')), 'consultar no publica');
  const b = await run('check', { name: relName(a.out.match(/hash=(\w+)/)[1], 16) }); assert.equal(b.out, 'go=no\n');
});
test('check: main sin proteger → se niega sin llegar a Google; commit viejo → nada', async () => {
  const a = await run('check', { rules: [] }); assert.equal(a.code, 1); assert.match(a.txt, /No publico/); assert.ok(!a.log.includes('POST /v1/token'));
  assert.equal((await run('check', { sha: 'viejo' })).out, 'go=no\n');
});
test('publish: disponible, número distinto rechazado, app aún en borrador', async () => {
  const a = await run('publish'); assert.equal(a.code, 0, a.txt); assert.equal(a.status, 'completed'); assert.ok(a.log.at(-1).endsWith(':commit'));
  const b = await run('publish', { vc: 9 }); assert.equal(b.code, 1); assert.ok(!b.log.some(x => x.endsWith(':commit')));
  const c = await run('publish', { draft: true }); assert.equal(c.code, 1); assert.equal(c.status, 'draft'); assert.match(c.txt, /Enregistrer et publier/);
});
