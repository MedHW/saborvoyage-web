<?php
declare(strict_types=1);
/* Huella / Face ID (WebAuthn ES256), dispositivo de confianza de 30 días y cuentas admin/admin2.
   Uso: SV_DSN=... SV_USER=... SV_PASS=... php admin/tests/passkey_test.php   (sin variables: SQLite temporal). */
ob_start();
$root = dirname(__DIR__);
$conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_pk_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret'], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify', 'teamcal', 'passkey'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.saborvoyage.com'; $_SERVER['HTTPS'] = 'on';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; fwrite(STDOUT, ($c ? '  ok  ' : ' FAIL ') . $w . "\n"); if (!$c) $fail++; }

create_schema(); pk_schema();
db()->exec("DELETE FROM users WHERE username IN ('admin','admin2')"); db()->exec('DELETE FROM adm_passkey'); db()->exec('DELETE FROM adm_trust'); try { db()->exec("DELETE FROM meta WHERE k='admin2_seed'"); } catch (Throwable $e) {}
q('INSERT INTO users (username,name,role,pass_hash,created_at) VALUES (?,?,?,?,?)', ['admin', '', 'owner', pw_hash('clave-de-prueba-1'), gmdate('Y-m-d H:i:s')]);
$u = q("SELECT * FROM users WHERE username='admin'")->fetch();

/* --- cuentas: admin2 con hash (nunca la clave), una sola vez; admin pasa a llamarse Badr --- */
pk_seed_admins();
$a2 = q("SELECT * FROM users WHERE username='admin2'")->fetch();
ok($a2 && $a2['role'] === 'owner' && password_get_info($a2['pass_hash'])['algoName'] === 'bcrypt' && str_starts_with($a2['pass_hash'], '$2y$12$'), 'admin2 creado (owner) con hash bcrypt; en el repositorio solo hay el hash');
ok(q("SELECT name FROM users WHERE username='admin'")->fetch()['name'] === 'Badr', 'admin se llama Badr');
db()->exec("DELETE FROM users WHERE username='admin2'"); pk_seed_admins(); // static: no se repite en la misma ejecución
ok(!q("SELECT 1 FROM users WHERE username='admin2'")->fetch(), 'la siembra no se repite');

/* --- CBOR + COSE --- */
function cb(int $mt, int $n): string { return $n < 24 ? chr(($mt << 5) | $n) : ($n < 256 ? chr(($mt << 5) | 24) . chr($n) : chr(($mt << 5) | 25) . pack('n', $n)); }
function cb_bytes(string $b): string { return cb(2, strlen($b)) . $b; }
function cb_text(string $t): string { return cb(3, strlen($t)) . $t; }
function cb_int(int $i): string { return $i >= 0 ? cb(0, $i) : cb(1, -1 - $i); }
$key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
$det = openssl_pkey_get_details($key)['ec'];
$cose = cb(5, 5) . cb_int(1) . cb_int(2) . cb_int(3) . cb_int(-7) . cb_int(-1) . cb_int(1) . cb_int(-2) . cb_bytes(str_pad($det['x'], 32, "\0", STR_PAD_LEFT)) . cb_int(-3) . cb_bytes(str_pad($det['y'], 32, "\0", STR_PAD_LEFT));
$o = 0; $m = cbor_dec($cose, $o); ok($o === strlen($cose) && $m[3] === -7 && $m[-1] === 1, 'CBOR: clave COSE leída entera');
$credId = random_bytes(32);
$rp = hash('sha256', 'admin.saborvoyage.com', true);
$origin = 'https://admin.saborvoyage.com';

/* --- registro --- */
$opt = pk_reg_options($u); ok($opt['rp']['id'] === 'admin.saborvoyage.com' && $opt['authenticatorSelection']['userVerification'] === 'required' && $opt['attestation'] === 'none', 'opciones de registro: UV obligatorio, sin attestation');
$ad = $rp . chr(0x45) . pack('N', 0) . str_repeat("\0", 16) . pack('n', 32) . $credId . $cose;   // UP + UV + AT
$att = cb(5, 3) . cb_text('fmt') . cb_text('none') . cb_text('attStmt') . cb(5, 0) . cb_text('authData') . cb_bytes($ad);
$cdj = json_encode(['type' => 'webauthn.create', 'challenge' => $opt['challenge'], 'origin' => $origin]);
$e = pk_reg_verify($u, ['name' => 'iPhone de prueba', 'response' => ['clientDataJSON' => pk_b64u($cdj), 'attestationObject' => pk_b64u($att)]]);
ok($e === null, 'registro válido guardado' . ($e ? ' (' . $e . ')' : ''));
$opt2 = pk_reg_options($u); $cdjBad = json_encode(['type' => 'webauthn.create', 'challenge' => $opt2['challenge'], 'origin' => 'https://evil.example']);
ok(pk_reg_verify($u, ['response' => ['clientDataJSON' => pk_b64u($cdjBad), 'attestationObject' => pk_b64u($att)]]) !== null, 'registro con otro origen rechazado');
$opt3 = pk_reg_options($u); $adNoUv = $rp . chr(0x41) . pack('N', 0) . str_repeat("\0", 16) . pack('n', 32) . random_bytes(32) . $cose;
$attNo = cb(5, 3) . cb_text('fmt') . cb_text('none') . cb_text('attStmt') . cb(5, 0) . cb_text('authData') . cb_bytes($adNoUv);
ok(pk_reg_verify($u, ['response' => ['clientDataJSON' => pk_b64u(json_encode(['type' => 'webauthn.create', 'challenge' => $opt3['challenge'], 'origin' => $origin])), 'attestationObject' => pk_b64u($attNo)]]) !== null, 'registro sin huella (UV) rechazado');

/* --- inicio de sesión con huella --- */
function assertion(string $ch, string $origin, string $rp, $key, int $count, string $type = 'webauthn.get'): array {
    $cdj = json_encode(['type' => $type, 'challenge' => $ch, 'origin' => $origin]);
    $ad = $rp . chr(0x05) . pack('N', $count);
    openssl_sign($ad . hash('sha256', $cdj, true), $sig, $key, OPENSSL_ALGO_SHA256);
    return ['clientDataJSON' => pk_b64u($cdj), 'authenticatorData' => pk_b64u($ad), 'signature' => pk_b64u($sig)];
}
$lo = pk_login_options(); ok($lo['userVerification'] === 'required' && $lo['allowCredentials'] === [], 'opciones de login: sin usuario (clave residente) y con UV');
[$pu, $err] = pk_login_verify(['id' => pk_b64u($credId), 'response' => assertion($lo['challenge'], $origin, $rp, $key, 1)]);
ok($pu && $pu['username'] === 'admin', 'login con huella válido' . ($err ? ' (' . $err . ')' : ''));
$lo = pk_login_options(); [$pu] = pk_login_verify(['id' => pk_b64u($credId), 'response' => assertion($lo['challenge'], $origin, $rp, $key, 1)]);
ok($pu === null, 'contador repetido (clave copiada o respuesta reutilizada) rechazado');
$lo = pk_login_options(); [$pu] = pk_login_verify(['id' => pk_b64u($credId), 'response' => assertion($lo['challenge'], $origin, $rp, $key, 2)]);
ok($pu !== null, 'contador creciente aceptado');
$other = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
$lo = pk_login_options(); [$pu] = pk_login_verify(['id' => pk_b64u($credId), 'response' => assertion($lo['challenge'], $origin, $rp, $other, 3)]);
ok($pu === null, 'firma de otra clave rechazada');
$lo = pk_login_options(); [$pu] = pk_login_verify(['id' => pk_b64u($credId), 'response' => assertion($lo['challenge'], 'https://evil.example', $rp, $key, 4)]);
ok($pu === null, 'login con origen falso rechazado');
[$pu] = pk_login_verify(['id' => pk_b64u($credId), 'response' => assertion('retoViejo', $origin, $rp, $key, 5)]);
ok($pu === null, 'login sin desafío vigente rechazado');

/* --- dispositivo de confianza --- */
$_COOKIE = [];
ok(!pk_trusted($u), 'sin cookie no hay confianza');
$tok = bin2hex(random_bytes(32));
q('INSERT INTO adm_trust (user_id,tok_hash,created_at,expires_at) VALUES (?,?,?,?)', [$u['id'], hash('sha256', $tok), gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s', time() + 86400)]);
$_COOKIE[PK_COOKIE] = $tok; ok(pk_trusted($u), 'cookie vigente = dispositivo de confianza');
$_COOKIE[PK_COOKIE] = str_repeat('a', 64); ok(!pk_trusted($u), 'cookie desconocida no vale');
q('UPDATE adm_trust SET expires_at=?', [gmdate('Y-m-d H:i:s', time() - 5)]); $_COOKIE[PK_COOKIE] = $tok; ok(!pk_trusted($u), 'caducada a los 30 días: vuelve a pedir el código');
ok(PK_TRUST_DAYS === 30, 'el código de 2 pasos se pide cada 30 días');

echo $fail ? "\n$fail FALLOS\n" : "\nTodo correcto.\n";
ob_end_flush();
exit($fail ? 1 : 0);
