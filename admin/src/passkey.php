<?php
/* Acceso al admin con huella / Face ID (WebAuthn, «passkeys») + dispositivo de confianza 30 días (la verificación en 2 pasos solo una vez al mes).
   Sin librerías: CBOR mínimo, clave pública ES256 (P-256) y verificación con OpenSSL. Las claves públicas se guardan en adm_passkey; nunca hay secretos. */
const PK_TRUST_DAYS = 30;     // el código de 2 pasos se pide una vez cada 30 días por dispositivo
const PK_LONG_IDLE = 2592000; // sesión larga (30 días de inactividad) para dispositivos de confianza o con huella
const PK_COOKIE = 'svtr';

function pk_schema(): void {
    static $done = false; if ($done) return; $done = true;
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $p = db();
    $p->exec("CREATE TABLE IF NOT EXISTS adm_passkey (id $ai, user_id INT NOT NULL, cred_id VARCHAR(400) NOT NULL UNIQUE, pubkey TEXT NOT NULL, sign_count BIGINT NOT NULL DEFAULT 0, name VARCHAR(60) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL, last_used VARCHAR(19) NULL)$eng");
    $p->exec("CREATE TABLE IF NOT EXISTS adm_trust (id $ai, user_id INT NOT NULL, tok_hash VARCHAR(64) NOT NULL UNIQUE, created_at VARCHAR(19) NOT NULL, expires_at VARCHAR(19) NOT NULL, ua VARCHAR(120) NOT NULL DEFAULT '')$eng");
}

/* ---------- utilidades ---------- */
function pk_b64u(string $b): string { return rtrim(strtr(base64_encode($b), '+/', '-_'), '='); }
function pk_unb64u(string $s): string { return (string)base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true); }
function pk_rp_id(): string { return strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'))); }
function pk_origin(): string { return (is_https() ? 'https' : 'http') . '://' . strtolower((string)($_SERVER['HTTP_HOST'] ?? 'localhost')); }

/** CBOR mínimo (tipos 0-5 y 7). Devuelve el valor y avanza $o. */
function cbor_dec(string $d, int &$o) {
    if ($o >= strlen($d)) throw new RuntimeException('cbor');
    $ib = ord($d[$o++]); $mt = $ib >> 5; $ai = $ib & 31;
    if ($mt === 7) { return $ai === 20 ? false : ($ai === 21 ? true : null); }
    if ($ai < 24) $n = $ai;
    elseif ($ai === 24) { $n = ord($d[$o]); $o += 1; }
    elseif ($ai === 25) { $n = unpack('n', substr($d, $o, 2))[1]; $o += 2; }
    elseif ($ai === 26) { $n = unpack('N', substr($d, $o, 4))[1]; $o += 4; }
    elseif ($ai === 27) { $n = unpack('J', substr($d, $o, 8))[1]; $o += 8; }
    else throw new RuntimeException('cbor');
    switch ($mt) {
        case 0: return $n;
        case 1: return -1 - $n;
        case 2: case 3: if ($o + $n > strlen($d)) throw new RuntimeException('cbor'); $v = substr($d, $o, $n); $o += $n; return $v;
        case 4: $a = []; for ($i = 0; $i < $n; $i++) $a[] = cbor_dec($d, $o); return $a;
        case 5: $m = []; for ($i = 0; $i < $n; $i++) { $k = cbor_dec($d, $o); $m[$k] = cbor_dec($d, $o); } return $m;
    }
    throw new RuntimeException('cbor');
}
/** Clave COSE ES256 (kty 2, alg -7, crv 1) → PEM SubjectPublicKeyInfo. */
function pk_cose_to_pem(array $k): string {
    if (($k[1] ?? null) !== 2 || ($k[3] ?? null) !== -7 || ($k[-1] ?? null) !== 1 || strlen((string)($k[-2] ?? '')) !== 32 || strlen((string)($k[-3] ?? '')) !== 32) throw new RuntimeException('Clé non prise en charge (ES256 attendu).');
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $k[-2] . $k[-3];
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/* ---------- desafíos (ligados a la sesión, un solo uso, 5 min) ---------- */
function pk_challenge(string $kind): string {
    start_session(); $c = random_bytes(32);
    $_SESSION['pk_' . $kind] = ['c' => pk_b64u($c), 't' => time()];
    return pk_b64u($c);
}
function pk_take_challenge(string $kind): ?string {
    start_session(); $x = $_SESSION['pk_' . $kind] ?? null; unset($_SESSION['pk_' . $kind]);
    return ($x && time() - (int)$x['t'] < 300) ? (string)$x['c'] : null;
}
function pk_client_ok(string $cdj, string $type, string $challenge): bool {
    $c = json_decode($cdj, true);
    return is_array($c) && ($c['type'] ?? '') === $type && hash_equals($challenge, (string)($c['challenge'] ?? '')) && ($c['origin'] ?? '') === pk_origin();
}

/* ---------- registro ---------- */
function pk_reg_options(array $u): array {
    pk_schema();
    $ex = array_map(fn($r) => ['type' => 'public-key', 'id' => $r['cred_id']], q('SELECT cred_id FROM adm_passkey WHERE user_id=?', [$u['id']])->fetchAll());
    return ['challenge' => pk_challenge('reg'), 'rp' => ['name' => 'Sabor Voyage', 'id' => pk_rp_id()],
        'user' => ['id' => pk_b64u('u' . $u['id']), 'name' => $u['username'], 'displayName' => ($u['name'] ?: $u['username'])],
        'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7]], 'timeout' => 60000, 'attestation' => 'none',
        'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required'],
        'excludeCredentials' => $ex];
}
/** Valida el registro y guarda la clave pública. Devuelve null si va bien, o el mensaje de error. */
function pk_reg_verify(array $u, array $in): ?string {
    pk_schema();
    $ch = pk_take_challenge('reg'); if (!$ch) return 'Demande expirée, réessayez.';
    try {
        $cdj = pk_unb64u((string)($in['response']['clientDataJSON'] ?? '')); $att = pk_unb64u((string)($in['response']['attestationObject'] ?? ''));
        if (!pk_client_ok($cdj, 'webauthn.create', $ch)) return 'Vérification refusée (origine ou défi incorrect).';
        $o = 0; $a = cbor_dec($att, $o); $ad = (string)($a['authData'] ?? '');
        if (strlen($ad) < 55 || !hash_equals(hash('sha256', pk_rp_id(), true), substr($ad, 0, 32))) return 'Vérification refusée (domaine).';
        $fl = ord($ad[32]); if (!($fl & 1) || !($fl & 4) || !($fl & 64)) return 'Empreinte ou Face ID obligatoire.';
        $len = unpack('n', substr($ad, 53, 2))[1]; $cid = substr($ad, 55, $len); $o = 55 + $len;
        $key = cbor_dec($ad, $o); $pem = pk_cose_to_pem($key);
        $id = pk_b64u($cid);
        if (q('SELECT 1 FROM adm_passkey WHERE cred_id=?', [$id])->fetch()) return 'Cet appareil est déjà enregistré.';
        $name = mb_substr(trim((string)($in['name'] ?? '')) ?: 'Appareil', 0, 60);
        q('INSERT INTO adm_passkey (user_id,cred_id,pubkey,sign_count,name,created_at) VALUES (?,?,?,?,?,?)', [$u['id'], $id, $pem, unpack('N', substr($ad, 33, 4))[1], $name, gmdate('Y-m-d H:i:s')]);
        audit('passkey_ajoutee', $u, 'user', (string)$u['username'], $name);
        return null;
    } catch (Throwable $e) { return 'Clé non reconnue.'; }
}

/* ---------- inicio de sesión ---------- */
function pk_login_options(): array {
    return ['challenge' => pk_challenge('login'), 'rpId' => pk_rp_id(), 'timeout' => 60000, 'userVerification' => 'required', 'allowCredentials' => []];
}
/** Devuelve [usuario|null, error]. No toca la sesión: lo hace quien llama. */
function pk_login_verify(array $in): array {
    pk_schema();
    $ch = pk_take_challenge('login'); if (!$ch) return [null, 'Demande expirée, réessayez.'];
    try {
        $id = (string)($in['id'] ?? ''); $r = $in['response'] ?? [];
        $row = q('SELECT * FROM adm_passkey WHERE cred_id=?', [$id])->fetch();
        if (!$row) return [null, 'Appareil non reconnu.'];
        $cdjRaw = pk_unb64u((string)($r['clientDataJSON'] ?? '')); $ad = pk_unb64u((string)($r['authenticatorData'] ?? '')); $sig = pk_unb64u((string)($r['signature'] ?? ''));
        if (!pk_client_ok($cdjRaw, 'webauthn.get', $ch)) return [null, 'Vérification refusée.'];
        if (strlen($ad) < 37 || !hash_equals(hash('sha256', pk_rp_id(), true), substr($ad, 0, 32))) return [null, 'Vérification refusée (domaine).'];
        $fl = ord($ad[32]); if (!($fl & 1) || !($fl & 4)) return [null, 'Empreinte ou Face ID obligatoire.'];
        if (openssl_verify($ad . hash('sha256', $cdjRaw, true), $sig, (string)$row['pubkey'], OPENSSL_ALGO_SHA256) !== 1) return [null, 'Signature incorrecte.'];
        $cnt = unpack('N', substr($ad, 33, 4))[1];
        if ($cnt !== 0 && $cnt <= (int)$row['sign_count']) return [null, 'Clé copiée ou rejouée : refusée.'];
        q('UPDATE adm_passkey SET sign_count=?, last_used=? WHERE id=?', [$cnt, gmdate('Y-m-d H:i:s'), $row['id']]);
        $u = q('SELECT * FROM users WHERE id=? AND active=1', [$row['user_id']])->fetch();
        return $u ? [$u, ''] : [null, 'Compte désactivé.'];
    } catch (Throwable $e) { return [null, 'Clé non reconnue.']; }
}

/* ---------- dispositivo de confianza (2FA una vez al mes) y sesión larga ---------- */
function pk_trust_set(array $u): void {
    pk_schema();
    $tok = bin2hex(random_bytes(32)); $exp = time() + PK_TRUST_DAYS * 86400;
    q('DELETE FROM adm_trust WHERE expires_at<?', [gmdate('Y-m-d H:i:s')]);
    q('INSERT INTO adm_trust (user_id,tok_hash,created_at,expires_at,ua) VALUES (?,?,?,?,?)', [$u['id'], hash('sha256', $tok), gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s', $exp), mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120)]);
    setcookie(PK_COOKIE, $tok, ['expires' => $exp, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Strict']);
}
function pk_trusted(array $u): bool {
    $t = (string)($_COOKIE[PK_COOKIE] ?? ''); if (!preg_match('/^[a-f0-9]{64}$/', $t)) return false;
    pk_schema();
    return (bool)q('SELECT 1 FROM adm_trust WHERE user_id=? AND tok_hash=? AND expires_at>?', [$u['id'], hash('sha256', $t), gmdate('Y-m-d H:i:s')])->fetch();
}
/** Compte repris en main par le propriétaire (mot de passe, 2FA, rôle, désactivation) : plus aucun appareil de confiance ; $keys : retire aussi empreintes et Face ID. */
function pk_forget(int $uid, bool $keys): void { pk_schema(); q('DELETE FROM adm_trust WHERE user_id=?', [$uid]); if ($keys) q('DELETE FROM adm_passkey WHERE user_id=?', [$uid]); }
function pk_trust_clear(array $u): void {
    pk_schema(); q('DELETE FROM adm_trust WHERE user_id=?', [$u['id']]);
    setcookie(PK_COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Strict']);
}
/** Abre la sesión completa (tras contraseña+código, contraseña en dispositivo de confianza, o huella). $long = sesión larga. */
function pk_open_session(array $u, bool $long): void {
    session_regenerate_id(true);
    unset($_SESSION['pre'], $_SESSION['app_dev'], $_SESSION['view_as']);
    $_SESSION['uid'] = (int)$u['id']; $_SESSION['full'] = 1; $_SESSION['pv'] = pw_mark($u); $_SESSION['seen'] = time(); $_SESSION['long'] = $long ? 1 : 0;
    q('UPDATE users SET last_login=? WHERE id=?', [gmdate('Y-m-d H:i:s'), $u['id']]);
}

/* ---------- cuentas de dirección: «admin» (Badr) y «admin2» (Mohamed). Solo hash, nunca la clave. Una sola vez. ---------- */
const PK_ADMIN2_HASH = '$2y$12$DcDCdyzR0O.zswvlCv4u8uJcDCgMxznsI6f2aEH.EBRPs0pwFUBom';
function pk_seed_admins(): void {
    static $done = false; if ($done) return; $done = true;
    try {
        $txt = is_mysql() ? 'MEDIUMTEXT' : 'TEXT';
        db()->exec("CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v $txt NOT NULL)" . (is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : ''));
        if (q('SELECT 1 FROM meta WHERE k=?', ['admin2_seed'])->fetch()) return;
        if (!q("SELECT 1 FROM users WHERE username='admin'")->fetch()) return;   // admin aún no instalado: se vuelve a mirar
        if (!q("SELECT 1 FROM users WHERE username='admin2'")->fetch())
            q('INSERT INTO users (username,name,role,pass_hash,created_at) VALUES (?,?,?,?,?)', ['admin2', 'Mohamed', 'owner', PK_ADMIN2_HASH, gmdate('Y-m-d H:i:s')]);
        q("UPDATE users SET name='Badr' WHERE username='admin' AND name=''");
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['admin2_seed', gmdate('Y-m-d H:i:s')]);
    } catch (Throwable $e) { error_log('pk_seed_admins: ' . $e->getMessage()); }
}

/* ---------- tarjeta de «Mon compte» ---------- */
function pk_account_card(array $u): string {
    pk_schema();
    $rows = q('SELECT * FROM adm_passkey WHERE user_id=? ORDER BY id', [$u['id']])->fetchAll();
    $li = '';
    foreach ($rows as $r) $li .= '<li class="pk-i"><span><b>' . h($r['name']) . '</b><small> · ajouté le ' . h(substr((string)$r['created_at'], 0, 10)) . ($r['last_used'] ? ' · utilisé le ' . h(substr((string)$r['last_used'], 0, 10)) : '') . '</small></span><button type="button" class="sv-btn ghost" data-pkdel="' . (int)$r['id'] . '">Retirer</button></li>';
    return '<section class="sv-card flat" id="pk"><h2>Empreinte / Face ID</h2><p class="hint">Entrez dans l\'administration d\'un geste, sans mot de passe ni code, depuis ce téléphone. La session reste ouverte 30 jours. Sans empreinte, le code à 6 chiffres n\'est demandé qu\'une fois par mois.</p>'
      . ($li ? '<ul class="pk-l">' . $li . '</ul>' : '<p class="hint">Aucun appareil enregistré.</p>')
      . '<div class="pk-add"><input id="pk-name" placeholder="Nom de l\'appareil (ex. iPhone de Mohamed)" maxlength="60"><button type="button" class="sv-btn" id="pk-add" hidden>Ajouter cet appareil</button></div><p class="sv-err" id="pk-e" hidden></p>'
      . '<script src="/assets/passkey.js?v=' . av('passkey.js') . '"></script><script>(function(){var C=' . json_encode(csrf()) . ',a=document.getElementById("pk-add"),e=document.getElementById("pk-e");function er(x){e.textContent=x;e.hidden=false}'
      . 'if(window.SVPK&&SVPK.supported){a.hidden=false;a.onclick=function(){e.hidden=true;a.disabled=true;SVPK.register(C,document.getElementById("pk-name").value).then(function(){location.reload()}).catch(function(x){a.disabled=false;if(x&&x.name==="NotAllowedError")return;er((x&&x.message)||"Échec")})}}else{er("Ce navigateur ne gère pas l\'empreinte.")}'
      . 'document.querySelectorAll("[data-pkdel]").forEach(function(b){b.onclick=function(){SVPK.remove(C,b.dataset.pkdel).then(function(){location.reload()})}})})()</script></section>';
}

/** « admin.khadija » → « khadija » (demande de Mohamed) : renomme l'accès administration et l'accès application, sans toucher aux mots de passe. */
function rcp_rename_khadija(): void {
    try {
        $r = q("SELECT id FROM users WHERE username='admin.khadija' AND role='reception'")->fetch();
        if ($r && !q("SELECT 1 FROM users WHERE username='khadija'")->fetch()) { q("UPDATE users SET username='khadija' WHERE id=?", [$r['id']]); audit('user_renomme', null, 'user', 'khadija', 'admin.khadija → khadija'); }
        $c = q("SELECT id FROM cal_users WHERE username='admin.khadija.app'")->fetch();
        if ($c && !q("SELECT 1 FROM cal_users WHERE username='khadija.app'")->fetch()) { q("UPDATE cal_users SET username='khadija.app' WHERE id=?", [$c['id']]); app_revoke_all((int)$c['id']); }
    } catch (Throwable $e) { error_log('rcp_rename_khadija: ' . $e->getMessage()); }
}
