<?php
declare(strict_types=1);

const ROLES = ['owner' => 'Propriétaire', 'manager' => 'Gestionnaire', 'viewer' => 'Lecture seule', 'reception' => 'Réception', 'gestion' => 'Coordination'];
const KINDS = ['acc', 'exc', 'fleet', 'loc', 'tarif', 'cal', 'px', 'site', 'txt', 'rev', 'sg', 'flash', 'crew'];

function root_dir(): string { return dirname(__DIR__); }

function cfg(): array {
    static $c = null;
    if ($c === null) {
        $f = conf_file();
        $c = is_file($f) ? (require $f) : [];
        if (essai_host() || !empty($c['essai_env'])) $c = essai_overrides($c);
    }
    return $c;
}
/** Entorno de PRUEBAS (essai.saborvoyage.com, admin-essai.…, calendar-essai.…): se reconoce por el nombre del sitio, sin depender de ninguna configuración, para que no pueda confundirse con lo real. */
function essai_host(): bool { return (bool)preg_match('/^(admin-|calendar-)?essai\./i', (string)($_SERVER['HTTP_HOST'] ?? '')); }
/** En el entorno de pruebas: pasarela simulada (nunca Payzone), ningún correo sale, sin Telegram, fotos en su propia carpeta y todo apunta a los sitios de prueba. */
function essai_overrides(array $c): array {
    $c['essai_env'] = true; $c['mail_off'] = true; $c['smtp'] = null; $c['telegram'] = []; $c['telegram_off'] = true; $c['files_local'] = true;
    $c['payments'] = ['gateway' => 'sandbox', 'payzone' => []] + (is_array($c['payments'] ?? null) ? $c['payments'] : []);
    $c['payments']['gateway'] = 'sandbox'; $c['payments']['payzone'] = [];
    if (essai_host()) { $c['public_url'] = 'https://essai.saborvoyage.com/'; $c['cors'] = 'https://essai.saborvoyage.com'; unset($c['admin_url'], $c['calendar_url']); }
    return $c;
}
/** Archivo de configuración: el del sitio real, o el del entorno de pruebas (otra base de datos; nunca se carga config.local.php desde un sitio de pruebas). */
function conf_file(): string { return root_dir() . '/' . (essai_host() ? 'config.essai.php' : 'config.local.php'); }
function essai_env(): bool { return !empty(cfg()['essai_env']); }

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = cfg();
    if (!$c) { http_response_code(503); exit('Installation requise.'); }
    $opt = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
    /* rowCount() = filas ENCONTRADAS (como SQLite). Sin esto MariaDB cuenta solo las filas que CAMBIAN y un UPDATE idempotente parece «no hizo nada» */
    if (str_starts_with($c['dsn'], 'mysql') && defined('PDO::MYSQL_ATTR_FOUND_ROWS')) $opt[PDO::MYSQL_ATTR_FOUND_ROWS] = true;
    $pdo = new PDO($c['dsn'], $c['user'] ?? null, $c['pass'] ?? null, $opt);
    if (str_starts_with($c['dsn'], 'mysql')) $pdo->exec("SET NAMES utf8mb4");
    return $pdo;
}
function is_mysql(): bool { return str_starts_with(cfg()['dsn'] ?? 'mysql', 'mysql'); }

function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/* IP du visiteur. Derrière un proxy/CDN (Cloudflare…), REMOTE_ADDR serait toujours celle du proxy : tous les clients partageraient les mêmes limites.
   Si config.local.php contient 'real_ip_header' => 'HTTP_CF_CONNECTING_IP' (ou HTTP_X_FORWARDED_FOR), on lit cet en-tête, mais seulement s'il contient une IP valide. */
function client_ip(): string {
    $h = (string)(cfg()['real_ip_header'] ?? '');
    if ($h !== '' && preg_match('/^HTTP_[A-Z_]+$/', $h) && !empty($_SERVER[$h])) {
        $v = trim(explode(',', (string)$_SERVER[$h])[0]);
        if (filter_var($v, FILTER_VALIDATE_IP)) return substr($v, 0, 45);
    }
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

/** Appareil de l'équipe : dès qu'une personne ouvre une session (admin, calendrier ou application), son navigateur reçoit un témoin sans aucune donnée,
 *  lisible par le site public : track.js n'envoie alors plus rien. Les visiteurs ne reçoivent jamais ce témoin. Il ne donne aucun droit. */
const TEAM_COOKIE = 'sv_team';
function team_cookie_domain(string $host, string $public): string {
    $host = strtolower(explode(':', $host)[0]); $d = preg_replace('/^www\./', '', strtolower((string)parse_url($public, PHP_URL_HOST)));
    return $d !== '' && str_contains($d, '.') && !filter_var($d, FILTER_VALIDATE_IP) && ($host === $d || str_ends_with($host, '.' . $d)) ? $d : '';
}
function team_cookie(): void {
    if (headers_sent() || (int)($_COOKIE[TEAM_COOKIE] ?? 0) > time() + 300 * 86400) return;   // renouvelé seulement quand il approche de sa fin
    $exp = time() + 390 * 86400;
    $o = ['expires' => $exp, 'path' => '/', 'secure' => is_https(), 'httponly' => false, 'samesite' => 'Lax'];
    if ($d = team_cookie_domain((string)($_SERVER['HTTP_HOST'] ?? ''), (string)(cfg()['public_url'] ?? 'https://saborvoyage.com/'))) $o['domain'] = $d;
    setcookie(TEAM_COOKIE, (string)$exp, $o);
}

function is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

/* ---------- Sesion ---------- */
function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('svadm');
    session_set_cookie_params([
        'lifetime' => 2592000, 'path' => '/', 'secure' => is_https(),
        'httponly' => true, 'samesite' => 'Strict',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', '2592000');   // la sesión larga (dispositivo de confianza / huella) dura 30 días de inactividad; la normal sigue caducando a las 8 h (ver me())
    session_start();
}
function csrf(): string {
    start_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24));
    return $_SESSION['csrf'];
}
function csrf_ok(?string $t): bool { start_session(); return $t && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t); }

function me(): ?array {
    start_session();
    if (empty($_SESSION['uid']) || empty($_SESSION['full'])) return null;
    if (time() - ($_SESSION['seen'] ?? 0) > (!empty($_SESSION['long']) ? 2592000 : 28800)) { session_destroy(); return null; }
    $u = q('SELECT * FROM users WHERE id=? AND active=1', [$_SESSION['uid']])->fetch();
    if (!$u || !sess_pw_ok('pv', $u)) { if ($u) { $_SESSION = []; session_destroy(); } return null; }
    if (!empty($_SESSION['app_dev']) && !sess_app_ok((string)$_SESSION['app_dev'])) { $_SESSION = []; session_destroy(); return null; }
    $_SESSION['seen'] = time();
    /* « Voir comme Gestion » (30-déc) : seulement un propriétaire, seulement pour regarder. Le rôle devient Gestion, donc les MÊMES barrières que pour Khadija et Yassine s'appliquent ;
       on ne gagne jamais un droit. view_real n'est posé que ici, jamais lu d'une requête. */
    if (($u['role'] ?? '') === 'owner' && ($_SESSION['view_as'] ?? '') === 'gestion') { $u['view_real'] = 'owner'; $u['role'] = 'gestion'; }
    return $u;
}
/** Administration ouverte depuis l'application : elle vit et meurt avec l'accès de l'application sur cet appareil.
 *  « Se déconnecter », autre personne qui entre, appareil coupé dans Équipe, mot de passe changé ou compte désactivé : elle se ferme aussi. */
function sess_app_ok(string $tokHash): bool {
    $d = q('SELECT d.seen_at, d.keep FROM app_dev d JOIN cal_users c ON c.id=d.user_id WHERE d.tok=? AND c.active=1', [$tokHash])->fetch();
    return $d && ((int)$d['keep'] === 1 || strtotime($d['seen_at'] . ' UTC') >= time() - 12 * 3600);
}
/** Une session ouverte ne survit pas à un changement de mot de passe : son empreinte est comparée à chaque requête. */
function pw_mark(array $u): string { return substr(hash('sha256', 'pv|' . (string)$u['pass_hash']), 0, 16); }
function sess_pw_ok(string $k, array $u): bool {
    if (!isset($_SESSION[$k])) { $_SESSION[$k] = pw_mark($u); return true; }   // sessions ouvertes avant cette version
    return hash_equals((string)$_SESSION[$k], pw_mark($u));
}
/** Droit d'agir sur l'argent et les documents (renvoi, avoir, encaissement, annulation) : tout compte qui modifie, SAUF Gestion (30-déc). */
function can_edit_money(array $u): bool { return can_edit($u) && ($u['role'] ?? '') !== 'gestion'; }
function can_edit(array $u): bool { return in_array($u['role'], ['owner', 'manager', 'reception', 'gestion'], true); }

/* ---------- Registro de actividad ---------- */
function audit(string $action, ?array $u, string $kind = '', string $ref = '', string $detail = ''): void {
    try {
        q('INSERT INTO audit (ts,user_id,username,ip,action,kind,ref,detail) VALUES (?,?,?,?,?,?,?,?)', [
            gmdate('Y-m-d H:i:s'), $u['id'] ?? null, $u['username'] ?? '', client_ip(), $action, $kind, $ref, mb_substr($detail, 0, 4000),
        ]);
    } catch (Throwable $e) {}
}
function flat($v, string $p = ''): array {
    $o = [];
    if (is_object($v)) $v = (array)$v;   // px_clean() renvoie les prix par jour sous forme d'objet
    if (is_array($v)) {
        $isList = array_is_list($v);
        if ($isList && $v && is_array($v[0]) && isset($v[0]['id'])) {
            foreach ($v as $x) $o += flat($x, $p . '[' . $x['id'] . ']');
        } elseif ($isList) {
            $o[$p] = implode(' | ', array_map(fn($x) => is_scalar($x) ? (string)$x : json_encode($x, JSON_UNESCAPED_UNICODE), $v));
        } else {
            foreach ($v as $k => $x) $o += flat($x, $p === '' ? (string)$k : "$p.$k");
        }
    } else $o[$p] = (string)$v;
    return $o;
}
function diff_summary(?array $old, ?array $new): string {
    if ($old === null) return 'Création';
    if ($new === null) return 'Suppression';
    $a = flat($old); $b = flat($new); $out = [];
    foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $k) {
        $x = $a[$k] ?? null; $y = $b[$k] ?? null;
        if ($x === $y) continue;
        $cut = fn($s) => $s === null ? '∅' : (mb_strlen($s) > 70 ? mb_substr($s, 0, 70) . '…' : $s);
        $out[] = "$k : " . $cut($x) . ' → ' . $cut($y);
        if (count($out) >= 14) { $out[] = '…'; break; }
    }
    return $out ? implode("\n", $out) : 'Aucun changement';
}

/* ---------- Contrasenas, intentos y TOTP ---------- */
function pw_hash(string $p): string {
    return password_hash($p, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
}
/** Rôles qui entrent dans l'administration avec identifiant et mot de passe seulement, sans code à 6 chiffres.
 *  Réception : depuis toujours. Coordination (« gestion ») : « de momento », décision de Mohamed du 1-janv. — pour le rétablir, retirer 'gestion' d'ici ; rien d'autre à toucher. */
const NO_2FA_ROLES = ['reception', 'gestion'];
const PW_MIN = 10;
/** Vérifie un mot de passe en tolérant les espaces ou sauts de ligne copiés en trop au début ou à la fin (clé collée depuis un message) : seule la version exacte OU la version rognée peut valoir. */
function pw_ok(string $pw, string $hash): bool {
    if (password_verify($pw, $hash)) return true;
    $t = trim($pw); return $t !== $pw && $t !== '' && password_verify($t, $hash);
}
function pw_strong(string $p): ?string {
    if (mb_strlen($p) < PW_MIN) return 'Le mot de passe doit contenir au moins ' . PW_MIN . ' caractères.';
    return null;
}
/** Clé d'accès générée par nous : 10 caractères au hasard, sans signes qui se confondent (0/O, 1/l/I). */
function pw_gen(): string {
    $a = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789'; $o = '';
    for ($i = 0; $i < PW_MIN; $i++) $o .= $a[random_int(0, strlen($a) - 1)];
    return $o;
}
function throttled(string $user): bool {
    $since = gmdate('Y-m-d H:i:s', time() - 300);   // ventana de 5 minutos
    $ip = (int)q('SELECT COUNT(*) c FROM attempts WHERE ok=0 AND ts>? AND ip=?', [$since, client_ip()])->fetch()['c'];
    $us = (int)q('SELECT COUNT(*) c FROM attempts WHERE ok=0 AND ts>? AND username=?', [$since, $user])->fetch()['c'];
    return $ip >= 20 || $us >= 10;
}
function note_attempt(string $user, bool $ok): void {
    q('INSERT INTO attempts (ts,ip,username,ok) VALUES (?,?,?,?)', [gmdate('Y-m-d H:i:s'), client_ip(), $user, $ok ? 1 : 0]);
    q('DELETE FROM attempts WHERE ts<?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
}
/** Aviso a Telegram (una vez por hora y IP) cuando un inicio de sesion se bloquea por demasiados intentos. Nunca rompe el login. */
function login_alert(string $user): void {
    try {
        if (!function_exists('tg_ready') || !tg_ready()) return;
        $ip = client_ip();
        if (!nt_claim('la:' . substr(sha1($ip), 0, 12) . ':' . gmdate('YmdH'))) return;
        tg_send('🔐 <b>Login admin bloqué</b> : trop de tentatives pour « ' . tg_h(mb_substr($user, 0, 40)) . ' » depuis ' . tg_h($ip) . '.', 'tot');
    } catch (Throwable $e) {}
}
const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
function b32_enc(string $b): string {
    $bits = ''; foreach (str_split($b) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    $o = ''; foreach (str_split($bits, 5) as $ch) $o .= B32[bindec(str_pad($ch, 5, '0'))];
    return $o;
}
function b32_dec(string $s): string {
    $bits = ''; foreach (str_split(strtoupper($s)) as $c) { $i = strpos(B32, $c); if ($i !== false) $bits .= str_pad(decbin($i), 5, '0', STR_PAD_LEFT); }
    $o = ''; foreach (str_split($bits, 8) as $ch) if (strlen($ch) === 8) $o .= chr(bindec($ch));
    return $o;
}
function totp_code(string $secret, int $step): string {
    $h = hash_hmac('sha1', pack('N2', 0, $step), b32_dec($secret), true);
    $o = ord($h[19]) & 15;
    $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
}
/** Devuelve el paso valido o null. Impide reutilizar un codigo. */
function totp_check(string $secret, string $code, int $last): ?int {
    $code = preg_replace('/\D/', '', $code);
    $now = intdiv(time(), 30);
    for ($d = -1; $d <= 1; $d++) {
        $s = $now + $d;
        if ($s > $last && hash_equals(totp_code($secret, $s), $code)) return $s;
    }
    return null;
}


/* ---------- Freno de peticiones (APIs publicas) ----------
   Cuenta golpes por IP y cubo en la base; pasado el maximo responde 429. Si la base falla, deja pasar (nunca bloquea al cliente por un fallo nuestro). */
function rate_limit(string $bucket, int $max, int $window): void {
    if (!empty(cfg()['rate_limit_off'])) return;   // solo para pruebas automaticas
    try {
        $ip = client_ip(); $now = time();
        $k = substr($bucket . ':' . $ip, 0, 64);
        $run = function () use ($k, $now, $window, $max) {
            $n = (int)q('SELECT COUNT(*) c FROM rl_hits WHERE k=? AND ts>?', [$k, $now - $window])->fetch()['c'];
            if ($n >= $max) return false;
            q('INSERT INTO rl_hits (k,ts) VALUES (?,?)', [$k, $now]);
            if (mt_rand(1, 50) === 1) q('DELETE FROM rl_hits WHERE ts<?', [$now - 3600]);
            return true;
        };
        try { $ok = $run(); }
        catch (Throwable $e) {
            $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
            db()->exec("CREATE TABLE IF NOT EXISTS rl_hits (id $ai, k VARCHAR(64) NOT NULL, ts INT NOT NULL)" . (is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : ''));
            try { db()->exec('CREATE INDEX rl_hits_k ON rl_hits (k, ts)'); } catch (Throwable $e2) {}
            $ok = $run();
        }
    } catch (Throwable $e) { return; }
    if (!$ok) { header('Retry-After: ' . $window); json_out(['error' => 'Trop de requêtes, réessayez dans un instant.'], 429); }
}

/* ---------- Esquema ---------- */
function create_schema(): void {
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $txt = is_mysql() ? 'MEDIUMTEXT' : 'TEXT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $p = db();
    $p->exec("CREATE TABLE IF NOT EXISTS users (id $ai, username VARCHAR(40) NOT NULL UNIQUE, name VARCHAR(80) NOT NULL DEFAULT '', role VARCHAR(16) NOT NULL, pass_hash VARCHAR(255) NOT NULL, totp_secret VARCHAR(64) NOT NULL DEFAULT '', totp_ok TINYINT NOT NULL DEFAULT 0, totp_last BIGINT NOT NULL DEFAULT 0, active TINYINT NOT NULL DEFAULT 1, created_at VARCHAR(19) NOT NULL, last_login VARCHAR(19) NULL)$eng");
    $p->exec("CREATE TABLE IF NOT EXISTS docs (kind VARCHAR(16) NOT NULL, id VARCHAR(64) NOT NULL, ord INT NOT NULL DEFAULT 0, data $txt NOT NULL, updated_at VARCHAR(19) NOT NULL, updated_by VARCHAR(40) NOT NULL DEFAULT '', PRIMARY KEY (kind,id))$eng");
    $p->exec("CREATE TABLE IF NOT EXISTS attempts (id $ai, ts VARCHAR(19) NOT NULL, ip VARCHAR(45) NOT NULL, username VARCHAR(40) NOT NULL, ok TINYINT NOT NULL)$eng");
    $p->exec("CREATE TABLE IF NOT EXISTS audit (id $ai, ts VARCHAR(19) NOT NULL, user_id INT NULL, username VARCHAR(40) NOT NULL DEFAULT '', ip VARCHAR(45) NOT NULL DEFAULT '', action VARCHAR(40) NOT NULL, kind VARCHAR(16) NOT NULL DEFAULT '', ref VARCHAR(80) NOT NULL DEFAULT '', detail $txt)$eng");
    create_booking_schema();
    if (function_exists('create_bureau_schema')) create_bureau_schema();
}

/* ---------- Monnaie de base : le dirham ----------
   Avant, les prix des fiches étaient saisis en euros. Une seule fois (marqueur « base_mad » dans la table meta), on les convertit en MAD
   au taux eur_mad, arrondis proprement (5 MAD sous 100, 10 MAD au-dessus). Tout est conservé : l'ancien contenu des fiches est copié
   dans meta (« mad_backup ») avant de convertir. Même règle que dans le script qui a converti seed.json et data.js. */
function mad_round(float $x): float { return $x >= 100 ? round($x / 10) * 10 : round($x / 5) * 5; }
function mad_mark(): void {
    $ai = is_mysql() ? 'MEDIUMTEXT' : 'TEXT';
    db()->exec("CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v $ai NOT NULL)" . (is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : ''));
    if (!q('SELECT 1 FROM meta WHERE k=?', ['base_mad'])->fetch()) q('INSERT INTO meta (k,v) VALUES (?,?)', ['base_mad', gmdate('Y-m-d H:i:s')]);
}
function mad_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $ai = is_mysql() ? 'MEDIUMTEXT' : 'TEXT';
        db()->exec("CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v $ai NOT NULL)" . (is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : ''));
        if (q('SELECT 1 FROM meta WHERE k=?', ['base_mad'])->fetch()) return;
        if (!q("SELECT 1 FROM docs WHERE kind IN ('acc','exc','tarif','px') LIMIT 1")->fetch()) return; // rien à convertir : l'installation fournira le marqueur
        $rate = (float)(cfg()['payments']['eur_mad'] ?? 10.8); if ($rate <= 0) $rate = 10.8;
        $rows = q("SELECT kind,id,ord,data FROM docs WHERE kind IN ('acc','exc','tarif','px')")->fetchAll();
        $pdo = db(); $pdo->beginTransaction();
        try {
            q('INSERT INTO meta (k,v) VALUES (?,?)', ['mad_backup', json_encode($rows, JSON_UNESCAPED_UNICODE)]);
            $c = fn($v) => is_numeric($v) && (float)$v > 0 ? mad_round((float)$v * $rate) : $v;
            foreach ($rows as $r) {
                $d = json_decode($r['data'], true); if (!is_array($d)) continue;
                if ($r['kind'] === 'acc') foreach ($d['units'] ?? [] as $i => $u) { if (isset($u['p'])) $d['units'][$i]['p'] = $c($u['p']); }
                elseif ($r['kind'] === 'exc') { if (isset($d['p'])) $d['p'] = $c($d['p']); }
                elseif ($r['kind'] === 'tarif') {
                    foreach ($d['bands'] ?? [] as $i => $b) foreach ($b['p'] ?? [] as $k => $v) $d['bands'][$i]['p'][$k] = $c($v);
                    foreach ($d['extra'] ?? [] as $k => $v) $d['extra'][$k] = is_numeric($v) ? round((float)$v * $rate * 2) / 2 : $v;
                } else { // px : prix par jour, par saison, historique
                    foreach ($d['days'] ?? [] as $k => $v) $d['days'][$k] = $c($v);
                    foreach ($d['seasons'] ?? [] as $i => $s) if (isset($s['p'])) $d['seasons'][$i]['p'] = $c($s['p']);
                    foreach ($d['hist'] ?? [] as $i => $h) foreach (['from', 'to'] as $k) if (isset($h[$k])) $d['hist'][$i][$k] = $c($h[$k]);
                }
                q('UPDATE docs SET data=?, updated_at=?, updated_by=? WHERE kind=? AND id=?', [json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), gmdate('Y-m-d H:i:s'), 'conversion MAD', $r['kind'], $r['id']]);
            }
            q('INSERT INTO meta (k,v) VALUES (?,?)', ['base_mad', gmdate('Y-m-d H:i:s')]);
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    } catch (Throwable $e) { error_log('mad_migrate: ' . $e->getMessage()); }
}

/* ---------- Correo oficial ----------
   « contact@sabor.voyage » n'a jamais existé. Une seule fois (marqueur « mail_fix » dans meta), on le remplace par saborvoyage@gmail.com
   dans les fiches (docs) et les réglages Bureaucratie déjà enregistrés. Sans effet si rien ne correspond ; jamais bloquant. */
function mail_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $ai = is_mysql() ? 'MEDIUMTEXT' : 'TEXT';
        db()->exec("CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v $ai NOT NULL)" . (is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : ''));
        if (q('SELECT 1 FROM meta WHERE k=?', ['mail_fix'])->fetch()) return;
        $old = 'contact@sabor.voyage'; $new = 'saborvoyage@gmail.com'; $n = 0;
        foreach (['docs' => ['kind', 'id'], 'bureau_cfg' => ['k']] as $t => $keys) {
            try {
                $rows = q("SELECT " . implode(',', $keys) . ", data FROM $t WHERE data LIKE ?", ['%' . $old . '%'])->fetchAll();
                foreach ($rows as $r) {
                    $where = implode(' AND ', array_map(fn($k) => "$k=?", $keys));
                    q("UPDATE $t SET data=? WHERE $where", array_merge([str_ireplace($old, $new, $r['data'])], array_map(fn($k) => $r[$k], $keys)));
                    $n++;
                }
            } catch (Throwable $e) { /* table absente : rien à faire */ }
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['mail_fix', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
    } catch (Throwable $e) { error_log('mail_migrate: ' . $e->getMessage()); }
}

/* ---------- Marque : « Sabor Voyages » -> « Sabor Voyage » ----------
   Une seule fois (marqueur « brand_sv » dans meta). Parcourt les fiches (docs) et les réglages Bureaucratie (bureau_cfg), uniquement
   dans les textes, et ne touche JAMAIS à la raison sociale (clé « raison », nom juridique). Un texte sans l'ancienne marque reste intact. */
function brand_fix($v, string $key = '', int &$n = 0) {
    if (is_array($v)) { foreach ($v as $k => $x) { if ($k === 'raison') continue; $v[$k] = brand_fix($x, (string)$k, $n); } return $v; }
    if (is_string($v)) { $r = preg_replace('/\b(sabor[ -]voyage)s\b/i', '$1', $v, -1, $c); if ($c) { $n += $c; return $r; } }
    return $v;
}
function brand_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $ai = is_mysql() ? 'MEDIUMTEXT' : 'TEXT';
        db()->exec("CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v $ai NOT NULL)" . (is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : ''));
        if (q('SELECT 1 FROM meta WHERE k=?', ['brand_sv'])->fetch()) return;
        $n = 0;
        foreach (['docs' => ['kind', 'id'], 'bureau_cfg' => ['k']] as $t => $keys) {
            try {
                $rows = q("SELECT " . implode(',', $keys) . ", data FROM $t WHERE data LIKE ?", ['%oyages%'])->fetchAll();
                foreach ($rows as $r) {
                    $d = json_decode($r['data'], true);
                    if (!is_array($d)) continue;
                    $c = 0; $d2 = brand_fix($d, '', $c);
                    if (!$c) continue;
                    $where = implode(' AND ', array_map(fn($k) => "$k=?", $keys));
                    q("UPDATE $t SET data=? WHERE $where", array_merge([json_encode($d2, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)], array_map(fn($k) => $r[$k], $keys)));
                    $n++;
                }
            } catch (Throwable $e) { /* table absente */ }
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['brand_sv', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
    } catch (Throwable $e) { error_log('brand_migrate: ' . $e->getMessage()); }
}

/* Excursions : une description trop longue pour la carte (plus de 150 caractères) est mise en forme une seule fois (marqueur « exc_short_v1 »).
   Les trois fiches connues reçoivent un texte court rédigé à partir de leur propre contenu ; toute autre est découpée par exc_split().
   Leur programme, aussi long, est ramené à une ligne par étape, aux mêmes heures. Prix, photos et promotions ne changent pas ;
   un texte déjà court n'est jamais touché ; la fiche d'origine complète reste dans meta (bak_exc_<id>, JSON). */
function exc_split(string $t): array {
    $len = fn(string $x): int => function_exists('mb_strlen') ? mb_strlen($x) : strlen($x);
    $o = ['s' => '', 'more' => '', 'ninc' => ''];
    if (preg_match('/^(.*?)\bNon (?:compris|inclus)(?: dans le (?:prix|tarif))?\s*:\s*(.+)$/isu', $t, $m)) {
        $t = $m[1];
        $o['ninc'] = implode("\n", array_values(array_filter(array_map(fn($x) => trim($x, " \t\r\n.•-–"), preg_split('/\R+|\.\s+/u', $m[2])))));
    }
    $t = preg_replace('/\bInformations pratiques\s*:.*$/isu', '', $t);
    $l = preg_split('/\R+/u', trim($t));
    while (count($l) > 1 && !preg_match('/[.!?…]\s*$/u', $l[0])) array_shift($l); // titres collés en tête
    $sent = preg_split('/(?<=[.!?…])\s+/u', trim(implode(' ', $l)), -1, PREG_SPLIT_NO_EMPTY);
    foreach ($sent as $k => $x) if (str_ends_with(rtrim($x), '?') && count($sent) > 1) unset($sent[$k]); // questions d'accroche
    $sent = array_values($sent);
    $s = (string)array_shift($sent);
    if ($len($s) > 150) {
        $w = ''; foreach (preg_split('/\s+/u', $s) as $x) { if ($len($w . ' ' . $x) > 148) break; $w = trim($w . ' ' . $x); }
        $sent = array_merge([$s], $sent); $s = rtrim($w, ' ,;:–-') . '…';
    } elseif ($sent && $len($s . ' ' . $sent[0]) <= 150) $s .= ' ' . array_shift($sent);
    foreach ($sent as $x) { if ($len($o['more'] . ' ' . $x) > 420) break; $o['more'] = trim($o['more'] . ' ' . $x); }
    $o['s'] = $s;
    return $o;
}
/** 28-12 (décision de Mohamed) : toutes les activités qui ont une formule privée ET un prix en groupe passent en privé à prix fixe :
 *  900 MAD pour 1 à 2 personnes, puis 200 MAD par voyageur supplémentaire. Une seule fois ; ensuite l'équipe règle chaque fiche
 *  dans « Paramètres de prix ». Les prix privés d'avant (par personne) restent dans meta `bak_exc_fix900` (JSON id → prix). */
function exc_fix900_migrate(bool $again = false): void {
    static $done = false;
    if ($done && !$again) return;
    $done = true;
    try {
        if (!q("SELECT 1 FROM docs WHERE kind='exc' LIMIT 1")->fetch()) return;
        if (q('SELECT 1 FROM meta WHERE k=?', ['exc_fix900_v1'])->fetch()) return;
        $old = [];
        foreach (q("SELECT id FROM docs WHERE kind='exc'")->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $id = (string)$id; $d = doc_get('exc', $id);
            if (!$d || (float)($d['g'] ?? 0) <= 0 || (float)($d['p'] ?? 0) <= 0 || isset($d['pe'])) continue;
            $old[$id] = $d['p'];
            $d['p'] = 900; $d['pn'] = 2; $d['pe'] = 200;
            doc_put('exc', $id, $d, 'migration');
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['bak_exc_fix900', json_encode($old, JSON_UNESCAPED_UNICODE)]);
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_fix900_v1', gmdate('Y-m-d H:i:s') . ' · ' . count($old)]);
    } catch (Throwable $e) { error_log('exc_fix900_migrate: ' . $e->getMessage()); }
}
/** 29-12 (Mohamed) : les attractions reprennent leurs prix d'avant ; le 900 + 200 reste pour les excursions seulement.
 *  Une attraction que exc_fix900_migrate() a passée à 900 / 2 / 200 et que personne n'a retouchée depuis retrouve son prix privé
 *  par personne (meta `bak_exc_fix900`). Le prix en groupe n'a jamais changé. Une seule fois. */
function exc_fix900_att_migrate(bool $again = false): void {
    static $done = false;
    if ($done && !$again) return;
    $done = true;
    try {
        if (q('SELECT 1 FROM meta WHERE k=?', ['exc_fix900_att_v1'])->fetch()) return;
        $r = q('SELECT v FROM meta WHERE k=?', ['bak_exc_fix900'])->fetch();
        if (!$r) return;   // le passage à 900 n'a pas encore eu lieu sur cette base : on réessaiera
        $old = json_decode((string)$r['v'], true) ?: []; $n = 0;
        foreach ($old as $id => $p) {
            $d = doc_get('exc', (string)$id);
            if (!$d || ($d['t'] ?? 'exc') !== 'att' || (float)$p <= 0) continue;
            if ((float)($d['p'] ?? 0) != 900 || (int)($d['pn'] ?? 0) !== 2 || !isset($d['pe']) || (float)$d['pe'] != 200) continue;
            $d['p'] = $p; unset($d['pn'], $d['pe']);
            doc_put('exc', (string)$id, $d, 'migration'); $n++;
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_fix900_att_v1', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
    } catch (Throwable $e) { error_log('exc_fix900_att_migrate: ' . $e->getMessage()); }
}
/* 31-12-2026 : nouvelle fiche d'excursion (points forts, à emporter, carte). Une seule fois, remplit seulement les champs VIDES
   avec ce que la fiche disait déjà (jamais de prix, d'offre, de photo ni d'ordre). L'équipe garde la main dans Admin > Contenu. */
function exc_fiche_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (q('SELECT 1 FROM meta WHERE k=?', ['exc_fiche_1231'])->fetch()) return;
        $ag = '31.4300, -8.2000';
        $k = [
            'essaouira' => ['31.5085, -9.7595', ["Le port et les remparts", "Une coopérative d'huile d'argan", "Temps libre dans la médina blanche"], []],
            'ouzoud' => ['32.0147, -6.7189', ["Les plus hautes chutes du Maroc", "Descente au pied des chutes avec un guide local", "Déjeuner face aux cascades", "Les singes magots"], ["Chaussures confortables", "Eau", "Protection solaire"]],
            'ourika' => ['31.2333, -7.6833', ["Un village berbère et son panorama", "Une maison rurale, terrasse sur la vallée", "Déjeuner au bord de la rivière"], []],
            'aitbenhaddou' => ['31.0472, -7.1292', ["Le col du Tichka, à 2 260 m", "Le ksar classé à l'Unesco", "La route vers Ouarzazate"], []],
            'chefchaouen' => ['35.1688, -5.2636', ["La médina bleue", "La place Outa el Hammam", "La source de Ras El Maa"], []],
            'agafay' => [$ag, ["Quad sur les pistes du désert", "Déjeuner marocain sous la tente", "Balade à dromadaire"], []],
            'agafay-sunset' => [$ag, ["Quad et dromadaire à la tombée du jour", "Dîner marocain sous la tente", "Musique et danses autour du feu"], []],
            'montgolfiere-agafay' => [$ag, ["Un vol au lever du soleil", "Le désert d'Agafay et l'Atlas à l'horizon", "Prise en charge et retour à votre hébergement"], []],
            'kik' => ['', ["Pistes de montagne en 4×4", "Villages berbères", "Panorama sur le Haut Atlas"], []],
            'trois-vallees' => ['', ["Trois vallées de l'Atlas", "Un village berbère", "Déjeuner en chemin"], []],
            'cooking-class' => ['', ["Le thé à la menthe, versé de haut", "Un tajine préparé de vos mains", "Vous mangez ce que vous avez cuisiné"], []],
            'merzouga' => ['31.0996, -4.0126', ["Les dunes de l'Erg Chebbi", "Une nuit sous la tente", "Les gorges du Todra", "Aït-Ben-Haddou"], []],
            'quad-palmeraie' => ['', ["Un circuit en quad dans la Palmeraie", "Briefing, casque et consignes de sécurité", "Avec un guide"], []],
            'chameau-palmeraie' => ['', ["Une balade à dromadaire entre les palmiers", "Thé d'accueil"], []],
        ];
        $n = 0;
        foreach ($k as $id => [$geo, $hl, $take]) {
            $d = doc_get('exc', $id);
            if (!$d) continue;
            $ch = false;
            if ($geo !== '' && trim((string)($d['geo'] ?? '')) === '' && ($d['t'] ?? 'exc') !== 'att') { $d['geo'] = $geo; $ch = true; }
            if ($hl && trim((string)($d['hl'] ?? '')) === '') { $d['hl'] = implode("\n", $hl); $ch = true; }
            if ($take && trim((string)($d['take'] ?? '')) === '') { $d['take'] = implode("\n", $take); $ch = true; }
            if ($ch) { doc_put('exc', $id, $d, 'migration'); $n++; }
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_fiche_1231', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
    } catch (Throwable $e) { error_log('exc_fiche_migrate: ' . $e->getMessage()); }
}

/* 31-12-2026 : courte description (champ « more ») pour les excursions qui n'en ont pas, écrite à partir de ce que leur fiche disait déjà.
   Une seule fois, seulement si le champ est VIDE ; ne touche ni aux prix, ni aux offres, ni aux photos. Les fiches Trois Vallées, cooking class et Merzouga ne sont pas concernées. */
function exc_more_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (q('SELECT 1 FROM meta WHERE k=?', ['exc_more_1231'])->fetch()) return;
        $k = [
            'agafay' => "Un désert de pierre et de lumière à quarante minutes de Marrakech. Quad sur les pistes, thé au campement, déjeuner marocain sous la tente, puis dromadaire en fin de journée.",
            'essaouira' => "Une journée au bord de l'Atlantique : le port, les remparts et la médina blanche, avec un arrêt dans une coopérative d'huile d'argan sur la route. Temps libre pour flâner.",
            'ourika' => "Une journée dans la vallée, au pied de l'Atlas : un village berbère vu des hauteurs, une pause dans une maison rurale dont la terrasse domine la vallée, puis le déjeuner au bord de la rivière.",
            'aitbenhaddou' => "Par le col du Tichka, à 2 260 mètres, jusqu'au ksar d'Aït-Ben-Haddou, village de terre classé à l'Unesco. Déjeuner, puis route vers Ouarzazate avant le retour à Marrakech.",
            'chefchaouen' => "La ville bleue du Rif : une médina aux ruelles bleues, la place Outa el Hammam et la source de Ras El Maa, avec du temps libre dans l'après-midi.",
            'chameau-palmeraie' => "Une balade à dromadaire entre les palmiers de la Palmeraie, au coucher du soleil, après un thé d'accueil.",
            'kik' => "Pistes de montagne en 4×4, arrêts dans les villages berbères et panorama sur le Haut Atlas depuis le plateau du Kik. Une sortie privée avec chauffeur, prise en charge et retour à votre hôtel.",
            'agafay-sunset' => "Le désert d'Agafay à la lumière du soir : quad et dromadaire, puis dîner marocain sous la tente et spectacle de musique et de danses autour du feu. Retour à votre hôtel entre 21 h et 22 h.",
            'montgolfiere-agafay' => "Un vol au-dessus du désert d'Agafay, avec l'Atlas à l'horizon. Nous vous prenons à l'adresse de votre hébergement et vous y ramenons.",
        ];
        $n = 0;
        foreach ($k as $id => $t) {
            $d = doc_get('exc', $id);
            if (!$d || trim((string)($d['more'] ?? '')) !== '') continue;
            $d['more'] = $t; doc_put('exc', $id, $d, 'migration'); $n++;
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_more_1231', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
    } catch (Throwable $e) { error_log('exc_more_migrate: ' . $e->getMessage()); }
}

/* 31-12-2026 : le déjeuner (réponse de Mohamed). Compris : Ourika, Aït-Ben-Haddou, Les Trois Vallées (Agafay le disait déjà).
   Non compris : Chefchaouen, Essaouira. Une seule fois, et seulement si le texte est encore celui d'origine : une fiche corrigée à la main n'est pas touchée. Rien d'autre ne change (prix, offres, photos, ordre). */
function exc_lunch_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (q('SELECT 1 FROM meta WHERE k=?', ['exc_lunch_1231'])->fetch()) return;
        $g = 'Transport aller-retour climatisé, chauffeur, guide local.';
        $n = 0;
        foreach (['ourika', 'aitbenhaddou', 'trois-vallees'] as $id) {
            $d = doc_get('exc', $id);
            if (!$d) continue;
            $ch = false;
            if (trim((string)($d['inc'] ?? '')) === $g) { $d['inc'] = 'Transport aller-retour climatisé, chauffeur, guide local et déjeuner.'; $ch = true; }
            if ($id === 'trois-vallees' && trim((string)($d['ninc'] ?? '')) === 'Déjeuner, boissons et pourboires.') { $d['ninc'] = 'Boissons et pourboires.'; $ch = true; }
            if ($ch) { doc_put('exc', $id, $d, 'migration'); $n++; }
        }
        foreach (['chefchaouen', 'essaouira'] as $id) {
            $d = doc_get('exc', $id);
            if (!$d || trim((string)($d['ninc'] ?? '')) !== '') continue;
            $d['ninc'] = 'Déjeuner'; doc_put('exc', $id, $d, 'migration'); $n++;
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_lunch_1231', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
    } catch (Throwable $e) { error_log('exc_lunch_migrate: ' . $e->getMessage()); }
}

/* 31-12-2026 (Mohamed) : Ourika retrouve les photos d'avant (p172 et u_ourika) : celles de #336 étaient de la sortie Trois Vallées,
   le prix en groupe passe à 300 MAD par personne, et la formule privée à 800 MAD pour 2 (+200 par personne, de 2 à 17). Une seule fois ; la liste de photos d'avant est gardée dans meta (bak_exc_ourika_ph).
   Rien d'autre ne change (offres, ordre, fiche Les Trois Vallées). */
function exc_ourika_fix_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (q('SELECT 1 FROM meta WHERE k=?', ['exc_ourika_1231'])->fetch()) return;
        $d = doc_get('exc', 'ourika'); $n = 0;
        if (is_array($d)) {
            $new = ['u_ourika_village', 'u_ourika_dar_terrasse', 'u_ourika_dar_salon', 'u_ourika_dar_vue', 'u_ourika_riviere_haut'];
            if (($d['ph'] ?? []) === $new) {
                if (!q('SELECT 1 FROM meta WHERE k=?', ['bak_exc_ourika_ph'])->fetch()) q('INSERT INTO meta (k,v) VALUES (?,?)', ['bak_exc_ourika_ph', json_encode($d['ph'])]);
                $d['ph'] = ['p172', 'u_ourika']; $n++;
            }
            if ((float)($d['g'] ?? 0) === 290.0) { $d['g'] = 300; $n++; }
            /* privée (confirmé par Mohamed) : 800 MAD pour 2 personnes, +200 par personne en plus, de 2 à 17 */
            if ((float)($d['p'] ?? 0) === 900.0 && (int)($d['pn'] ?? 0) === 2 && (float)($d['pe'] ?? -1) === 200.0) { $d['p'] = 800; $d['pmin'] = 2; $d['pmax'] = 17; if ((int)($d['min'] ?? 0) === 2) unset($d['min']); $n++; }   // le minimum de 2 ne vaut plus que pour la privée

            if ($n) doc_put('exc', 'ourika', $d, 'migration');
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_ourika_1231', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
    } catch (Throwable $e) { error_log('exc_ourika_fix_migrate: ' . $e->getMessage()); }
}

function exc_short_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $known = [
        'ouzoud' => ['Partez à la découverte des majestueuses cascades', [
            's' => 'Les plus hautes chutes du Maroc, la descente à pied et les singes magots.',
            'more' => "Une journée au pied de chutes de 110 mètres, dans un paysage verdoyant. Prévoyez des chaussures confortables, de l'eau et une protection solaire. Les horaires varient selon la route et la météo.",
            'prog' => [["8 h", "Prise en charge à votre hôtel ou riad"], ["11 h", "Arrivée, descente au pied des chutes avec un guide local"], ["12 h", "Singes magots et, selon les conditions, promenade en barque"], ["13 h", "Déjeuner libre face aux cascades"], ["14 h 30", "Temps libre et boutiques artisanales"], ["16 h", "Retour vers Marrakech"], ["19 h", "Dépose à votre hôtel ou riad"]]]],
        'quad-palmeraie' => ['Vivez une aventure inoubliable', [
            's' => 'Une sortie en quad sur les pistes de la Palmeraie, avec un guide.',
            'more' => 'Pistes désertiques, oasis de palmiers, pauses photos et thé à la menthe. Accessible aux débutants comme aux conducteurs confirmés.',
            'prog' => [["Accueil", "Rendez-vous au centre de quad de la Palmeraie"], ["Préparation", "Équipement, consignes de sécurité et initiation"], ["Départ", "Pistes désertiques avec votre guide"], ["Exploration", "Oasis de palmiers et environs de Marrakech"], ["Pause", "Photos et thé à la menthe"], ["Retour", "Retour au point de départ"]]]],
        'chez-ali-fantasia' => ['Fantasia', [
            's' => 'Dîner-spectacle sous des tentes berbères : méchoui, folklore marocain et Tbourida.',
            'more' => 'Une soirée dans la Palmeraie de Marrakech, transfert offert.',
            'inc' => "Dîner-spectacle\nTransfert",
            'prog' => [["20 h", "Départ de votre hôtel ou riad"], ["20 h 45", "Accueil en musique sous les tentes caïdales"], ["21 h", "Dîner marocain : harira, méchoui ou tajine, pâtisseries"], ["22 h", "Cavaliers, voltige équestre et tirs de baroud"], ["23 h", "Parade finale, puis retour vers Marrakech"]]]],
    ];
    try {
        if (!q("SELECT 1 FROM docs WHERE kind='exc' LIMIT 1")->fetch()) return;
        if (q('SELECT 1 FROM meta WHERE k=?', ['exc_short_v1'])->fetch()) return;
        $n = 0;
        /* horaires de la montgolfière abîmés par un ancien enregistrement de l'admin (« h1,h1,Au lever… » en un seul choix) */
        $b = doc_get('exc', 'montgolfiere-agafay');
        if ($b && count($b['slots'] ?? []) === 1 && preg_match('/^(h\d,)+Au lever du soleil/u', (string)($b['slots'][0][1] ?? ''))) {
            $b['slots'] = [['h1', 'Au lever du soleil'], ['h2', 'Deux heures après le lever du soleil']]; doc_put('exc', 'montgolfiere-agafay', $b, 'migration');
        }
        foreach (q("SELECT id FROM docs WHERE kind='exc'")->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $id = (string)$id; $d = doc_get('exc', $id);
            $t = trim((string)($d['s'] ?? ''));
            if (!$d || (function_exists('mb_strlen') ? mb_strlen($t) : strlen($t)) <= 150) continue;
            $new = exc_split($t);
            if (isset($known[$id]) && str_starts_with($t, $known[$id][0])) $new = array_merge($new, $known[$id][1]);
            $bk = 'bak_exc_' . (strlen($id) > 30 ? substr(md5($id), 0, 12) : $id); // meta.k : 40 caractères
            if (!q('SELECT 1 FROM meta WHERE k=?', [$bk])->fetch()) q('INSERT INTO meta (k,v) VALUES (?,?)', [$bk, json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            $d['s'] = $new['s'];
            foreach (['more', 'ninc', 'inc'] as $f) if (($new[$f] ?? '') !== '' && trim((string)($d[$f] ?? '')) === '') $d[$f] = $new[$f];
            $long = array_filter((array)($d['prog'] ?? []), fn($x) => strlen((string)($x[1] ?? '')) > 70);
            if (isset($new['prog']) && $long) $d['prog'] = $new['prog'];
            doc_put('exc', $id, $d, 'migration'); $n++;
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_short_v1', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
    } catch (Throwable $e) { error_log('exc_short_migrate: ' . $e->getMessage()); }
}

/* Descriptions : une seule fois, remplace la longue fiche collée de « Anas Majorelle » (plus de 400 caractères) par le texte court,
   et la liste d'équipements de Villa Targa par une ligne. Un texte déjà court (modifié à la main) n'est jamais touché ; l'ancien est gardé dans meta. */
function desc_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (!q("SELECT 1 FROM docs WHERE kind='acc' LIMIT 1")->fetch()) return;
        if (q('SELECT 1 FROM meta WHERE k=?', ['desc_short_v1'])->fetch()) return;
        $len = fn($t) => function_exists('mb_strlen') ? mb_strlen($t) : strlen($t);
        $m = doc_get('acc', 'majorelle');
        if ($m && $len((string)($m['about'] ?? '')) > 400) {
            q('INSERT INTO meta (k,v) VALUES (?,?)', ['bak_about_majorelle', (string)$m['about']]);
            $m['about'] = "À deux pas du Jardin Majorelle, au cœur de Guéliz, une petite résidence d'appartements meublés, du studio au duplex. Décor contemporain aux touches marocaines, et la médina à quelques minutes en voiture.";
            doc_put('acc', 'majorelle', $m, 'migration');
        }
        $old = 'Piscine extérieure Connexion Wi-Fi gratuite Navette aéroport Chambres familiales Chambres non-fumeurs Terrasse Jardin Chauffage Climatisation';
        $v = doc_get('acc', 'villa');
        if ($v) {
            $ch = false;
            foreach ($v['units'] ?? [] as $i => $u) if (trim((string)($u['b'] ?? '')) === $old) { $v['units'][$i]['b'] = 'Piscine extérieure, jardin et terrasse'; $ch = true; }
            if ($ch) doc_put('acc', 'villa', $v, 'migration');
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['desc_short_v1', gmdate('Y-m-d H:i:s')]);
    } catch (Throwable $e) { error_log('desc_migrate: ' . $e->getMessage()); }
}

/* ---------- Excursions et attractions ----------
   Une seule fois (marqueur « exc_att » dans meta) : on ajoute à la base les fiches de départ de la section « Excursions et attractions »
   (Plateau du Kik, quad et chameau dans la Palmeraie) si elles n'existent pas. Rien n'est écrasé ; jamais bloquant. */
function exc_att_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $ai = is_mysql() ? 'MEDIUMTEXT' : 'TEXT';
        db()->exec("CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v $ai NOT NULL)" . (is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : ''));
        if (q('SELECT 1 FROM meta WHERE k=?', ['exc_att'])->fetch()) return;
        if (!q("SELECT 1 FROM docs WHERE kind='exc' LIMIT 1")->fetch()) return; // base neuve : l'installation sème tout
        $seed = json_decode((string)@file_get_contents(__DIR__ . '/seed.json'), true);
        $o = (int)(q("SELECT MAX(ord) m FROM docs WHERE kind='exc'")->fetch()['m'] ?? 0);
        $n = 0;
        foreach ($seed['exc'] ?? [] as $d) {
            if (!in_array($d['id'] ?? '', ['kik', 'quad-palmeraie', 'chameau-palmeraie'], true)) continue;
            if (doc_get('exc', $d['id']) !== null) continue;
            $id = $d['id']; unset($d['id']); $d['o'] = ++$o;
            doc_put('exc', $id, $d, 'migration'); $n++;
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_att', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
    } catch (Throwable $e) { error_log('exc_att_migrate: ' . $e->getMessage()); }
}

/* Dîner et spectacle à Agafay : même principe que ci-dessus, une seule fois (marqueur « exc_diner »). */
function exc_diner_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (!q('SELECT 1 FROM meta WHERE k=?', ['exc_att'])->fetch()) return; // base neuve ou migration précédente pas encore faite
        if (q('SELECT 1 FROM meta WHERE k=?', ['exc_diner'])->fetch()) return;
        if (!q("SELECT 1 FROM docs WHERE kind='exc' LIMIT 1")->fetch()) return;
        $seed = json_decode((string)@file_get_contents(__DIR__ . '/seed.json'), true);
        $o = (int)(q("SELECT MAX(ord) m FROM docs WHERE kind='exc'")->fetch()['m'] ?? 0);
        $n = 0;
        foreach ($seed['exc'] ?? [] as $d) {
            if (($d['id'] ?? '') !== 'agafay-diner' || doc_get('exc', 'agafay-diner') !== null) continue;
            unset($d['id']); $d['o'] = ++$o;
            doc_put('exc', 'agafay-diner', $d, 'migration'); $n++;
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_diner', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
    } catch (Throwable $e) { error_log('exc_diner_migrate: ' . $e->getMessage()); }
}

/* Plateau du Kik : minimum 2 personnes (champ « min »), posé une seule fois sur la fiche existante sans toucher au reste (marqueur « kik_min »). */
/* Trajet spécial demandé le 28-12 : Essaouira (toute la ville) → Le Domaine Limoune (Agadir, lieu Google), 1500 MAD, tous véhicules, sens aller. Posé une seule fois (meta « sp_limoune »). */
function sp_limoune_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (q('SELECT 1 FROM meta WHERE k=?', ['sp_limoune'])->fetch()) return;
        $c = doc_get('tarif', 'conf') ?? [];
        $list = is_array($c['special'] ?? null) ? $c['special'] : [['from' => ['t' => 'city', 'v' => 'Taghazout'], 'to' => ['t' => 'place', 'v' => 'aga'], 'price' => 300, 'both' => true, 'on' => true]];
        $list[] = ['from' => ['t' => 'city', 'v' => 'Essaouira'], 'to' => ['t' => 'gid', 'v' => 'ChIJlxJY89bZsw0R0bBGBcF3FA4', 'n' => 'Le Domaine Limoune'], 'price' => 1500, 'both' => false, 'on' => true];
        $c['special'] = $list; doc_put('tarif', 'conf', $c, 'migration');
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['sp_limoune', gmdate('Y-m-d H:i:s')]);
    } catch (Throwable $e) { error_log('sp_limoune_migrate: ' . $e->getMessage()); }
}
/* Essaouira → Limoune : 1500 seulement pour la berline, les autres véhicules plus chers (29-12). Une seule fois (meta « sp_limoune_pv »). */
function sp_limoune_pv_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (q('SELECT 1 FROM meta WHERE k=?', ['sp_limoune_pv'])->fetch()) return;
        $c = doc_get('tarif', 'conf') ?? [];
        if (is_array($c['special'] ?? null)) {
            foreach ($c['special'] as &$r) if (is_array($r['to'] ?? null) && ($r['to']['t'] ?? '') === 'gid' && ($r['to']['v'] ?? '') === 'ChIJlxJY89bZsw0R0bBGBcF3FA4') $r['pv'] = ['berline' => 1500, 'minivan' => 1700, 'classev' => 1900, 'landcruiser' => 2200];
            unset($r); doc_put('tarif', 'conf', $c, 'migration');
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['sp_limoune_pv', gmdate('Y-m-d H:i:s')]);
    } catch (Throwable $e) { error_log('sp_limoune_pv_migrate: ' . $e->getMessage()); }
}
/* Essaouira → Limoune : pendant 50 h (jusqu'au 31-12-2026 03:20 UTC) seule la berline est proposée, à 1500 ; ensuite retour aux quatre véhicules (1500 / 1700 / 1900 / 2200). Une seule fois (meta « sp_limoune_ov »). */
function sp_limoune_ov_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (q('SELECT 1 FROM meta WHERE k=?', ['sp_limoune_ov'])->fetch()) return;
        $c = doc_get('tarif', 'conf') ?? [];
        if (is_array($c['special'] ?? null)) {
            foreach ($c['special'] as &$r) if (is_array($r['to'] ?? null) && ($r['to']['t'] ?? '') === 'gid' && ($r['to']['v'] ?? '') === 'ChIJlxJY89bZsw0R0bBGBcF3FA4') { $r['pv'] = ['berline' => 1500, 'minivan' => 1700, 'classev' => 1900, 'landcruiser' => 2200]; unset($r['ov']); $r['tmp'] = ['pv' => ['berline' => 1500], 'until' => '2026-12-31T03:20:00Z']; }
            unset($r); doc_put('tarif', 'conf', $c, 'migration');
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['sp_limoune_ov', gmdate('Y-m-d H:i:s')]);
    } catch (Throwable $e) { error_log('sp_limoune_ov_migrate: ' . $e->getMessage()); }
}
function exc_kikmin_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (!q('SELECT 1 FROM meta WHERE k=?', ['exc_att'])->fetch()) return;
        if (q('SELECT 1 FROM meta WHERE k=?', ['kik_min'])->fetch()) return;
        $d = doc_get('exc', 'kik');
        $n = 0;
        if ($d !== null && empty($d['min'])) { $d['min'] = 2; doc_put('exc', 'kik', $d, 'migration'); $n = 1; }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['kik_min', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
    } catch (Throwable $e) { error_log('exc_kikmin_migrate: ' . $e->getMessage()); }
}

/* Positions des résidences données par l'agence (liens Google Maps, 25-12-2026). Chacune n'est posée qu'une fois (marqueur « geo_seed_<id> »)
   et seulement si la fiche n'a pas encore de position : ce qui est saisi dans l'admin n'est jamais écrasé. */
const GEO_SEED = ['majorelle' => [31.6371109, -8.0028041], 'villa' => [31.676872, -8.052919], 'cycas' => [31.5546738, -7.9784015], 'dar' => [35.4049171, -5.0589431],
    'coralia' => [31.581613, -7.993174], 'prestigia-luxury-golf-pool-view-residenc' => [31.5959961, -8.0078606],
    'luxury' => [31.5959961, -8.0078606]]; // Luxury Golf est dans la résidence Prestigia
/* meta.k tient 40 caractères (MariaDB refuse au-delà) : un identifiant long est remplacé par son empreinte */
function geo_seed_key(string $id): string { $k = 'geo_seed_' . $id; return strlen($k) <= 40 ? $k : 'geo_seed_' . substr(md5($id), 0, 16); }
function geo_seed_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    geo_seed_again();
}
function geo_seed_again(): void {
    try {
        if (!function_exists('geo_clean') || !q("SELECT 1 FROM docs WHERE kind='acc' LIMIT 1")->fetch()) return;
        foreach (GEO_SEED as $id => [$lat, $lng]) {
            if (q('SELECT 1 FROM meta WHERE k=?', [geo_seed_key($id)])->fetch()) continue;
            $d = doc_get('acc', $id);
            if ($d === null) continue; // fiche absente : on réessaiera
            $n = 0;
            if (geo_clean($d['geo'] ?? null) === null) {
                $d['geo'] = geo_clean(['lat' => $lat, 'lng' => $lng, 'url' => 'https://www.google.com/maps/search/?api=1&query=' . $lat . ',' . $lng]);
                doc_put('acc', $id, $d, 'migration'); $n = 1;
            }
            q('INSERT INTO meta (k,v) VALUES (?,?)', [geo_seed_key($id), gmdate('Y-m-d H:i:s') . ' · ' . $n]);
        }
        /* Cycas Villa Targa : l'agence a précisé le point (une centaine de mètres). On ne corrige que la position posée par la première passe, jamais une position saisie depuis. */
        if (!q('SELECT 1 FROM meta WHERE k=?', ['geo_seed_villa_2'])->fetch() && q('SELECT 1 FROM meta WHERE k=?', ['geo_seed_villa'])->fetch()) {
            $d = doc_get('acc', 'villa'); $g = $d ? geo_clean($d['geo'] ?? null) : null; $n = 0;
            if ($g && abs($g['lat'] - 31.676809) < 2e-6 && abs($g['lng'] + 8.054059) < 2e-6) {
                $d['geo'] = geo_clean(['lat' => 31.676872, 'lng' => -8.052919, 'url' => 'https://www.google.com/maps/search/?api=1&query=31.676872,-8.052919']);
                doc_put('acc', 'villa', $d, 'migration'); $n = 1;
            }
            q('INSERT INTO meta (k,v) VALUES (?,?)', ['geo_seed_villa_2', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
        }
    } catch (Throwable $e) { error_log('geo_seed_migrate: ' . $e->getMessage()); }
}

/* Agafay au coucher du soleil : même principe que ci-dessus, une seule fois (marqueur « exc_sunset »). */
function exc_sunset_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (!q('SELECT 1 FROM meta WHERE k=?', ['exc_att'])->fetch()) return; // base neuve ou migration précédente pas encore faite
        if (q('SELECT 1 FROM meta WHERE k=?', ['exc_sunset'])->fetch()) return;
        if (!q("SELECT 1 FROM docs WHERE kind='exc' LIMIT 1")->fetch()) return;
        $seed = json_decode((string)@file_get_contents(__DIR__ . '/seed.json'), true);
        $o = (int)(q("SELECT MAX(ord) m FROM docs WHERE kind='exc'")->fetch()['m'] ?? 0);
        $n = 0;
        foreach ($seed['exc'] ?? [] as $d) {
            if (($d['id'] ?? '') !== 'agafay-sunset' || doc_get('exc', 'agafay-sunset') !== null) continue;
            unset($d['id']); $d['o'] = ++$o;
            doc_put('exc', 'agafay-sunset', $d, 'migration'); $n++;
        }
        doc_del('exc', 'agafay-diner'); // remplacée par « Agafay au coucher du soleil »
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_sunset', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
    } catch (Throwable $e) { error_log('exc_sunset_migrate: ' . $e->getMessage()); }
}

/* Agafay au coucher du soleil : photos propres de l'agence à la place des photos libres (une seule fois, marqueur « exc_sunset_ph »). */
/* Première offre flash réelle : Coralia, 500 MAD la nuit de janvier à mars 2027 (une seule fois, marqueur « flash_coralia » ; ensuite l'équipe la modifie ou la supprime dans Offres flash). */
function flash_coralia_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    flash_coralia_run();
    flash_coralia_fam_run();
    flash_coralia_img_run();
    flash_coralia_np_run();
    flash_globo_run();
}
function flash_coralia_run(): void {
    try {
        if (q('SELECT 1 FROM meta WHERE k=?', ['flash_coralia'])->fetch()) return;
        if (!q("SELECT 1 FROM docs WHERE kind='acc' AND id=?", ['coralia'])->fetch()) return;
        if (doc_get('flash', 'coralia-2027') === null)
            doc_put('flash', 'coralia-2027', ['cat' => 'acc', 'item' => 'coralia', 'unit' => 'u1', 'from' => '2027-01-01', 'to' => '2027-03-31', 'mode' => 'fix', 'v' => 500.0, 'timer' => true, 'until' => '2026-12-31T23:59',
                'label' => 'Coralia · Hiver 2027', 'on' => true, 'min' => 2, 'pax' => 5, 'tr' => true, 'web' => true, 'fam' => true, 'np' => true, 'img' => 'img/flash-coralia-chambre.jpg', 'o' => time()], 'migration');
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['flash_coralia', gmdate('Y-m-d H:i:s')]);
    } catch (Throwable $e) { error_log('flash_coralia_migrate: ' . $e->getMessage()); }
}

/* Offre Coralia : mention « familles et couples mariés » ajoutée après coup (une seule fois, marqueur « flash_coralia_fam »). */
function flash_coralia_fam_run(): void {
    try {
        if (q('SELECT 1 FROM meta WHERE k=?', ['flash_coralia_fam'])->fetch()) return;
        if (!q("SELECT 1 FROM docs WHERE kind='acc' AND id=?", ['coralia'])->fetch()) return;
        $o = doc_get('flash', 'coralia-2027');
        if ($o !== null && empty($o['fam'])) { $o['fam'] = true; doc_put('flash', 'coralia-2027', $o, 'migration'); }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['flash_coralia_fam', gmdate('Y-m-d H:i:s')]);
    } catch (Throwable $e) { error_log('flash_coralia_fam_run: ' . $e->getMessage()); }
}

/* Offre Coralia : photo de la chambre de l'appartement à la place du montage aéroport/gare (une seule fois, marqueur « flash_coralia_img » ; ne touche pas une image choisie ensuite dans l'admin). */
function flash_coralia_img_run(): void {
    try {
        if (q('SELECT 1 FROM meta WHERE k=?', ['flash_coralia_img'])->fetch()) return;
        if (!q("SELECT 1 FROM docs WHERE kind='acc' AND id=?", ['coralia'])->fetch()) return;
        $o = doc_get('flash', 'coralia-2027');
        if ($o !== null && in_array(($o['img'] ?? ''), ['img/flash-coralia.jpg', 'img/p157.jpg'], true)) { $o['img'] = 'img/flash-coralia-chambre.jpg'; doc_put('flash', 'coralia-2027', $o, 'migration'); }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['flash_coralia_img', gmdate('Y-m-d H:i:s')]);
    } catch (Throwable $e) { error_log('flash_coralia_img_run: ' . $e->getMessage()); }
}

/* Offre Coralia : non cumulable avec les codes promo (demande de Badr), une seule fois, marqueur « flash_coralia_np ». */
function flash_coralia_np_run(): void {
    try {
        if (q('SELECT 1 FROM meta WHERE k=?', ['flash_coralia_np'])->fetch()) return;
        if (!q("SELECT 1 FROM docs WHERE kind='acc' AND id=?", ['coralia'])->fetch()) return;
        $o = doc_get('flash', 'coralia-2027');
        if ($o !== null && empty($o['np'])) { $o['np'] = true; doc_put('flash', 'coralia-2027', $o, 'migration'); }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['flash_coralia_np', gmdate('Y-m-d H:i:s')]);
    } catch (Throwable $e) { error_log('flash_coralia_np_run: ' . $e->getMessage()); }
}

/* Vallée de l'Ourika : photos réelles du 30-12-2026 et programme par étapes (Dar da Ali, déjeuner au bord de la rivière).
   Une seule fois, et seulement si la fiche est encore celle d'origine (photos p172 + u_ourika). Fiche d'avant sauvegardée dans meta « bak_exc_ourika ». Prix et reste intacts. */
function exc_ourika_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (!q("SELECT 1 FROM docs WHERE kind='exc' LIMIT 1")->fetch()) return;
        if (q('SELECT 1 FROM meta WHERE k=?', ['exc_ourika_v1'])->fetch()) return;
        $d = doc_get('exc', 'ourika');
        $n = 0;
        if (is_array($d) && ($d['ph'] ?? []) === ['p172', 'u_ourika']) {
            q('INSERT INTO meta (k,v) VALUES (?,?)', ['bak_exc_ourika', json_encode(['s' => $d['s'] ?? '', 'w' => $d['w'] ?? '', 'ph' => $d['ph'], 'prog' => $d['prog'] ?? []], JSON_UNESCAPED_UNICODE)]);
            $d['s'] = "Villages berbères, maison rurale sur la vallée et déjeuner au bord de la rivière.";
            $d['w'] = "Vallée de l'Ourika, Dar da Ali · 31.2402737, -7.8762989";
            $d['ph'] = ['u_ourika_village', 'u_ourika_dar_terrasse', 'u_ourika_dar_salon', 'u_ourika_dar_vue', 'u_ourika_riviere_haut'];
            $d['prog'] = [['Départ', 'Prise en charge à Marrakech, route vers la vallée'], ['Panorama', 'Arrêt sur les hauteurs, face à un village berbère'], ['Dar da Ali', 'Pause dans une maison rurale, terrasse sur la vallée'], ['Déjeuner', "Table au bord de la rivière, au pied de l'Atlas"], ['Retour', 'Retour vers Marrakech']];
            doc_put('exc', 'ourika', $d, 'migration'); $n++;
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_ourika_v1', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
    } catch (Throwable $e) { error_log('exc_ourika_migrate: ' . $e->getMessage()); }
}

/* Montgolfière d'Agafay : offre flash jusqu'au 2 janvier, formule en groupe seulement (pas de formule privée) à 1 200 MAD, offre à 550 MAD, première des excursions. Une seule fois (marqueur « flash_globo », copie de l'ancienne fiche dans meta « bak_exc_montgolfiere-agafay »). */
function flash_globo_run(): void {
    try {
        if (q('SELECT 1 FROM meta WHERE k=?', ['flash_globo'])->fetch()) return;
        $x = doc_get('exc', 'montgolfiere-agafay');
        if ($x === null) return;
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['bak_exc_montgolfiere-agafay', json_encode(['g' => $x['g'] ?? null, 'p' => $x['p'] ?? null, 'o' => $x['o'] ?? null])]);
        $x['g'] = 0; $x['p'] = 1200; $x['o'] = -1;   // un seul prix (1 200 MAD par personne), sans choix privé / groupe
        doc_put('exc', 'montgolfiere-agafay', $x, 'migration');
        if (doc_get('flash', 'globo-2027') === null)
            doc_put('flash', 'globo-2027', ['cat' => 'exc', 'item' => 'montgolfiere-agafay', 'unit' => '', 'from' => '2026-12-31', 'to' => '2027-01-02', 'mode' => 'fix', 'v' => 550.0, 'timer' => true, 'until' => '2027-01-02T23:59',
                'label' => '', 'on' => true, 'min' => 1, 'pax' => 0, 'tr' => false, 'web' => false, 'fam' => false, 'np' => false, 'img' => '', 'o' => time()], 'migration');
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['flash_globo', gmdate('Y-m-d H:i:s')]);
    } catch (Throwable $e) { error_log('flash_globo_run: ' . $e->getMessage()); }
}

function exc_sunset_ph_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (!q('SELECT 1 FROM meta WHERE k=?', ['exc_sunset'])->fetch()) return;
        if (q('SELECT 1 FROM meta WHERE k=?', ['exc_sunset_ph'])->fetch()) return;
        $d = doc_get('exc', 'agafay-sunset');
        $n = 0;
        if (is_array($d)) {
            if (($d['ph'][0] ?? '') === 'u_agafay_dusk') { $d['ph'] = ['u_agafay_diner', 'u_exc_buffet', 'u_agafay_tente', 'u_agafay_pergola', 'u_agafay_salle']; unset($d['cr']); }
            if (!isset($d['g'])) { $d['p'] = 500; $d['g'] = 390; } // privée 500 MAD, en groupe 390 MAD
            doc_put('exc', 'agafay-sunset', $d, 'migration'); $n++;
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_sunset_ph', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
    } catch (Throwable $e) { error_log('exc_sunset_ph_migrate: ' . $e->getMessage()); }
}

/* Montgolfière au-dessus d'Agafay : même principe, une seule fois (marqueur « exc_ballon »). */
function exc_ballon_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (!q('SELECT 1 FROM meta WHERE k=?', ['exc_att'])->fetch()) return;
        if (q('SELECT 1 FROM meta WHERE k=?', ['exc_ballon'])->fetch()) return;
        if (!q("SELECT 1 FROM docs WHERE kind='exc' LIMIT 1")->fetch()) return;
        $seed = json_decode((string)@file_get_contents(__DIR__ . '/seed.json'), true);
        $o = (int)(q("SELECT MAX(ord) m FROM docs WHERE kind='exc'")->fetch()['m'] ?? 0);
        $n = 0;
        foreach ($seed['exc'] ?? [] as $d) {
            if (($d['id'] ?? '') !== 'montgolfiere-agafay' || doc_get('exc', 'montgolfiere-agafay') !== null) continue;
            unset($d['id']); $d['o'] = ++$o;
            doc_put('exc', 'montgolfiere-agafay', $d, 'migration'); $n++;
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_ballon', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
    } catch (Throwable $e) { error_log('exc_ballon_migrate: ' . $e->getMessage()); }
}

/* 25-12-2026 : « Désert d'Agafay » (9 h) et la montgolfière passent en Complet, une seule fois (marqueur « exc_soldout_1225 »).
   Ensuite la direction règle « Disponibilité » dans l'admin. */
function exc_soldout_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (q('SELECT 1 FROM meta WHERE k=?', ['exc_soldout_1225'])->fetch()) return;
        $n = 0;
        foreach (['agafay', 'montgolfiere-agafay'] as $id) {
            $d = doc_get('exc', $id);
            if (!$d || !empty($d['soldout'])) continue;
            $d['soldout'] = true; doc_put('exc', $id, $d, 'migration'); $n++;
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_soldout_1225', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
    } catch (Throwable $e) { error_log('exc_soldout_migrate: ' . $e->getMessage()); }
}

/* Les Trois Vallées (30-12) : une seule fois (marqueur « exc_tv »). Prix réel donné par Mohamed ; l'équipe modifie ensuite dans l'admin. */
function exc_tv_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (!q('SELECT 1 FROM meta WHERE k=?', ['exc_att'])->fetch()) return; // base neuve : l'installation sème tout
        if (q('SELECT 1 FROM meta WHERE k=?', ['exc_tv'])->fetch()) return;
        if (!q("SELECT 1 FROM docs WHERE kind='exc' LIMIT 1")->fetch()) return;
        $seed = json_decode((string)@file_get_contents(__DIR__ . '/seed.json'), true);
        $o = (int)(q("SELECT MAX(ord) m FROM docs WHERE kind='exc'")->fetch()['m'] ?? 0);
        $n = 0;
        foreach ($seed['exc'] ?? [] as $d) {
            $id = $d['id'] ?? '';
            if ($id !== 'trois-vallees' || doc_get('exc', $id) !== null) continue;
            unset($d['id']); $d['o'] = ++$o;
            doc_put('exc', $id, $d, 'migration'); $n++;
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_tv', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
    } catch (Throwable $e) { error_log('exc_tv_migrate: ' . $e->getMessage()); }
}

/* Cooking class et Merzouga (30-12) : mêmes principes, une seule fois (marqueur « exc_new3 »). Prix, durées et photos provisoires : Badr les corrige ensuite dans l'admin. */
function exc_new3_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (!q('SELECT 1 FROM meta WHERE k=?', ['exc_att'])->fetch()) return; // base neuve : l'installation sème tout
        if (q('SELECT 1 FROM meta WHERE k=?', ['exc_new3'])->fetch()) return;
        if (!q("SELECT 1 FROM docs WHERE kind='exc' LIMIT 1")->fetch()) return;
        $seed = json_decode((string)@file_get_contents(__DIR__ . '/seed.json'), true);
        $o = (int)(q("SELECT MAX(ord) m FROM docs WHERE kind='exc'")->fetch()['m'] ?? 0);
        $n = 0;
        foreach ($seed['exc'] ?? [] as $d) {
            $id = $d['id'] ?? '';
            if (!in_array($id, ['cooking-class', 'merzouga'], true) || doc_get('exc', $id) !== null) continue;
            unset($d['id']); $d['o'] = ++$o;
            doc_put('exc', $id, $d, 'migration'); $n++;
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_new3', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
    } catch (Throwable $e) { error_log('exc_new3_migrate: ' . $e->getMessage()); }
}

/* 31-12-2026 : precios definitivos de Mohamed. Cooking class 500 MAD, máximo 12 ; Merzouga 1 800 MAD con lista de lo incluido y oferta flash a 1 400 MAD
   hasta el 6-1 23:59 (hora de Marruecos). Una sola vez (marcador « exc_prices_1231 »). Solo cambia lo que sigue con el valor estimado de partida. */
function exc_prices_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (q('SELECT 1 FROM meta WHERE k=?', ['exc_prices_1231'])->fetch()) return;
        if (!q('SELECT 1 FROM meta WHERE k=?', ['tv_flash'])->fetch()) return;
        $c = doc_get('exc', 'cooking-class');
        if ($c !== null && (float)($c['p'] ?? 0) === 400.0) { $c['p'] = 500; if (empty($c['max'])) $c['max'] = 12; doc_put('exc', 'cooking-class', $c, 'migration'); }
        $m = doc_get('exc', 'merzouga');
        if ($m !== null && (float)($m['p'] ?? 0) === 2200.0) {
            $m['p'] = 1800;
            $m['inc'] = "Transport aller-retour en véhicule climatisé\nChauffeur-guide\nDeux nuits : hôtel, puis tente dans le désert\nDîners et petits-déjeuners\nBalade à dromadaire au coucher du soleil\nLever de soleil sur les dunes";
            $m['ninc'] = "Déjeuners\nBoissons\nPourboires";
            doc_put('exc', 'merzouga', $m, 'migration');
        }
        if ($m !== null && doc_get('flash', 'merzouga-lancement') === null)
            doc_put('flash', 'merzouga-lancement', ['cat' => 'exc', 'item' => 'merzouga', 'unit' => '', 'from' => '2026-12-31', 'to' => '2027-01-06', 'mode' => 'fix', 'v' => 1400.0, 'timer' => true, 'until' => '2027-01-06T23:59',
                'label' => 'Offre de lancement', 'on' => true, 'min' => 1, 'pax' => 0, 'tr' => false, 'web' => false, 'fam' => false, 'np' => false, 'img' => 'img/u_merzouga_1.jpg', 'o' => time()], 'migration');
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_prices_1231', gmdate('Y-m-d H:i:s')]);
    } catch (Throwable $e) { error_log('exc_prices_migrate: ' . $e->getMessage()); }
}

/* 31-12-2026 : contenu descriptif des fiches Trois Vallées, Cooking class et Merzouga (présentation, étapes, inclus, à emporter).
   Une seule fois (marqueur « exc_content_1231 »). Un champ n'est remplacé que s'il est vide ou s'il a encore le texte de départ : ce que l'équipe a écrit n'est jamais écrasé. */
function exc_content_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (q('SELECT 1 FROM meta WHERE k=?', ['exc_content_1231'])->fetch()) return;
        if (!q('SELECT 1 FROM meta WHERE k=?', ['exc_prices_1231'])->fetch()) return;
    $c = [
        'trois-vallees' => ['s' => "Une journée dans l'Atlas, de vallée en vallée : villages berbères, grands points de vue et déjeuner au bord de la rivière.", 'hl' => "Trois vallées de l'Atlas en une journée\nUn village berbère et son grand panorama\nDéjeuner au bord de la rivière\nPrise en charge à votre hôtel ou riad", 'prog' => json_decode('[["8 h", "Prise en charge à votre hôtel ou riad, puis route vers les montagnes de l\'Atlas."], ["Matin", "Arrêt dans un village berbère : ruelles, maisons de terre et grand panorama sur la vallée."], ["Midi", "Déjeuner à une table au bord de la rivière, au pied de l\'Atlas."], ["Après-midi", "Deux vallées encore, avec des arrêts aux plus beaux points de vue et du temps libre."], ["17 h", "Route de retour et dépose à votre hôtel ou riad."]]', true), 'ninc' => "Déjeuner, boissons et pourboires.", 'take' => "Chaussures confortables\nProtection solaire\nEau\nUne veste légère pour la montagne"],
        'cooking-class' => ['s' => "Trois heures autour de la table : le thé à la menthe versé de haut, puis un tajine que vous préparez et mangez sur place.", 'inc' => "Atelier avec tous les ingrédients\nThé à la menthe\nLe repas que vous avez préparé", 'take' => "Une tenue confortable\nVotre appétit", 'know' => "Jusqu'à 12 personnes par atelier"],
        'merzouga' => ['s' => "Trois jours de Marrakech aux dunes de l'Erg Chebbi : le col du Tichka, les gorges, le dromadaire au coucher du soleil et une nuit sous la tente.", 'take' => "Vêtements chauds pour la nuit\nChaussures fermées\nLunettes de soleil et foulard\nUn petit sac pour la nuit", 'know' => "Les nuits sont fraîches dans le désert\nDe longues routes de montagne"],
    ];
    $old = [
        'trois-vallees' => ['s' => "Trois vallées de l'Atlas, villages berbères et grands paysages, en une journée depuis Marrakech.", 'hl' => "Trois vallées de l'Atlas\nUn village berbère\nDéjeuner en chemin", 'prog' => "8 h"],
        'cooking-class' => ['s' => "Thé à la menthe, puis tajine préparé de vos mains et dégusté sur place.", 'inc' => "Atelier, ingrédients, thé à la menthe et repas."],
        'merzouga' => ['s' => "Trois jours jusqu'aux dunes de l'Erg Chebbi, avec une nuit sous la tente."],
    ];
    foreach ($c as $id => $f) {
        $d = doc_get('exc', $id); if ($d === null) continue;
        $ch = false;
        foreach ($f as $k => $v) {
            $cur = $d[$k] ?? '';
            if ($k === 'prog') { $same = ($d['prog'][0][1] ?? '') === 'Départ de Marrakech'; }
            else { $same = trim((string)$cur) === '' || (isset($old[$id][$k]) && $cur === $old[$id][$k]); }
            if ($same) { $d[$k] = $v; $ch = true; }
        }
        if ($ch) doc_put('exc', $id, $d, 'migration');
    }
    q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_content_1231', gmdate('Y-m-d H:i:s')]);
    } catch (Throwable $e) { error_log('exc_content_migrate: ' . $e->getMessage()); }
}

/* 31-12-2026 : la cooking class se fait à la villa (Cycas Villa Targa) ; si la villa est prise ce jour-là, sur la terrasse de la résidence Prestigia.
   Une seule fois (marqueur « cooking_place_1231 »). Ne touche pas une fiche où l'équipe a déjà réglé `host` ou `alt`. */
function exc_cooking_place_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (q('SELECT 1 FROM meta WHERE k=?', ['cooking_place_1231'])->fetch()) return;
        if (!q('SELECT 1 FROM meta WHERE k=?', ['exc_content_1231'])->fetch()) return;
        $c = doc_get('exc', 'cooking-class');
        if ($c !== null) {
            if (empty($c['host'])) $c['host'] = ['acc' => 'villa', 'unit' => 'u1'];
            if (empty($c['alt'])) $c['alt'] = ['acc' => 'prestigia-luxury-golf-pool-view-residenc', 'unit' => 'umxnu73hu', 'n' => 'Terrasse de la résidence Prestigia', 'meet' => "Terrasse de la résidence Prestigia\nAvenue du golf, Agdal, Marrakech", 'mgeo' => '31.595996, -8.007861'];
            doc_put('exc', 'cooking-class', $c, 'migration');
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['cooking_place_1231', gmdate('Y-m-d H:i:s')]);
    } catch (Throwable $e) { error_log('exc_cooking_place_migrate: ' . $e->getMessage()); }
}

/* 31-12 : Plateau du Kik redevient une excursion normale (plus de cadre « spéciale »), et Les Trois Vallées passe de la promotion fixe à une offre flash −30 % jusqu'au 6 janvier 23:59 (heure du Maroc).
   Une seule fois (marqueur « tv_flash »). Les nouvelles photos (u_tv_*) ne remplacent que les photos de départ : une photo choisie ensuite dans l'admin n'est pas touchée. */
function exc_tv_flash_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (!q('SELECT 1 FROM meta WHERE k=?', ['exc_att'])->fetch()) return; // base neuve : l'installation sème tout
        if (q('SELECT 1 FROM meta WHERE k=?', ['tv_flash'])->fetch()) return;
        $k = doc_get('exc', 'kik');
        if ($k !== null && !empty($k['special'])) { unset($k['special']); doc_put('exc', 'kik', $k, 'migration'); }
        $t = doc_get('exc', 'trois-vallees');
        if ($t === null) return; // la fiche n'existe pas encore : on réessaiera
        $ch = false;
        if (($t['ph'][0] ?? '') === 'u_vallees_1') { $t['ph'] = ['u_tv_1', 'u_tv_2', 'u_tv_3', 'u_tv_4']; unset($t['cr']); $ch = true; }
        if (isset($t['promo']) && (float)($t['promo']['pct'] ?? 0) === 30.0 && ($t['promo']['label'] ?? '') === 'Offre de lancement') { unset($t['promo']); $ch = true; }
        if ($ch) doc_put('exc', 'trois-vallees', $t, 'migration');
        /* Cooking class : activité sur place à la villa Targa (photos de la villa), plus de « prise en charge » ; seulement si la fiche est encore celle de départ. */
        $c = doc_get('exc', 'cooking-class');
        if ($c !== null && ($c['t'] ?? '') === 'exc' && ($c['ph'][0] ?? '') === 'u_cooking_1') {
            $c['t'] = 'att'; $c['w'] = 'Cycas Villa Targa, Marrakech'; $c['ph'] = ['u_cooking_1', 'p127', 'p139', 'u_cooking_2', 'p131'];
            $c['cr'] = '© Thibaut Démare (CC BY-SA 2.0) · patrick janicek (CC BY 2.0) · Flickr';
            $c['meet'] = "Cycas Villa Targa\nTarga, Marrakech"; $c['mgeo'] = '31.676872, -8.052919';
            doc_put('exc', 'cooking-class', $c, 'migration');
        }
        if (doc_get('flash', 'trois-vallees-lancement') === null)
            doc_put('flash', 'trois-vallees-lancement', ['cat' => 'exc', 'item' => 'trois-vallees', 'unit' => '', 'from' => '2026-12-31', 'to' => '2027-01-06', 'mode' => 'pct', 'v' => 30.0, 'timer' => true, 'until' => '2027-01-06T23:59',
                'label' => 'Offre de lancement', 'on' => true, 'min' => 1, 'pax' => 0, 'tr' => false, 'web' => false, 'fam' => false, 'np' => false, 'img' => 'img/u_tv_1.jpg', 'o' => time()], 'migration');
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['tv_flash', gmdate('Y-m-d H:i:s')]);
    } catch (Throwable $e) { error_log('exc_tv_flash_migrate: ' . $e->getMessage()); }
}

/* ---------- Documentos ---------- */
/* ---------- Carga: marcadores en admin/storage (cerrado al público) ----------
   Cada visita a la ficha de un cliente leía 50 marcadores de migración en la base. Ahora, una vez comprobados, se anota en un archivo
   (válido 5 min y solo para esta versión del código y esta base) y las visitas siguientes no repiten esa comprobación.
   Cualquier escritura de un documento (doc_put / doc_del) lo borra: lo que cambia el equipo se revisa de nuevo enseguida. */
function store_dir(): string { return root_dir() . '/storage'; }
/** Los marcadores y la copia del catálogo solo se usan en el servidor web: las pruebas y los procesos de línea de comandos (varias bases con el mismo nombre) siempre comprueban todo. */
function store_on(): bool { return PHP_SAPI !== 'cli' || getenv('SV_STORE') === '1'; }
function store_key(): string { return substr(md5((string)(cfg()['dsn'] ?? '') . (essai_env() ? 'e' : 'r')), 0, 10); }
function migr_file(): string { return store_dir() . '/migr-' . store_key() . '.ok'; }
function migr_print(): string { return (string)(@filemtime(__FILE__) ?: 0) . ':' . (string)(@filesize(__FILE__) ?: 0) . ':' . (string)(@filemtime(__DIR__ . '/chauf.php') ?: 0); }
function migr_fresh(): bool {
    if (!store_on()) return false;
    $f = migr_file();
    return is_file($f) && time() - (int)@filemtime($f) < 300 && @file_get_contents($f) === migr_print();
}
function migr_mark(): void { if (store_on()) @file_put_contents(migr_file(), migr_print(), LOCK_EX); }
/** ¿Toca ejecutar una comprobación «de una sola vez» (siembras y migraciones al final de la petición)? Sí si no se hizo en la última hora o si cambió el código.
 *  Se anota al decidir (antes de ejecutarla), para que mil visitas a la vez no la repitan mil veces. */
function hourly(string $name): bool {
    if (!store_on()) return true;
    $f = store_dir() . '/h-' . $name . '-' . store_key() . '.ok'; $fp = migr_print();
    if (is_file($f) && time() - (int)@filemtime($f) < 3600 && @file_get_contents($f) === $fp) return false;
    @file_put_contents($f, $fp, LOCK_EX);
    return true;
}
function migr_forget(): void { @unlink(migr_file()); @unlink(store_dir() . '/cat-' . store_key() . '.json'); }

function doc_all(): array {
    if (!migr_fresh()) { doc_migrate_all(); migr_mark(); }
    return doc_all_read();
}
/* Coralia : la photo du salon passe en premier (avant la terrasse avec la voiture). Une seule fois (marqueur « coralia_first »). */
function coralia_first_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (q('SELECT 1 FROM meta WHERE k=?', ['coralia_first'])->fetch()) return;
        $d = doc_get('acc', 'coralia');
        $n = 0;
        if (is_array($d)) {
            $d['cover'] = 'p157';
            foreach (($d['units'] ?? []) as $i => $u) {
                $ph = array_values(array_filter((array)($u['ph'] ?? []), fn($x) => $x !== 'p157'));
                if ($i === 0) $d['units'][$i]['ph'] = array_merge(['p157'], $ph);
            }
            doc_put('acc', 'coralia', $d, 'migration'); $n++;
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['coralia_first', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
    } catch (Throwable $e) { error_log('coralia_first_migrate: ' . $e->getMessage()); }
}

function doc_migrate_all(): void {
    mad_migrate();
    mail_migrate();
    brand_migrate();
    exc_att_migrate();
    exc_diner_migrate();
    exc_sunset_migrate();
    exc_tv_migrate();
    exc_tv_flash_migrate();
    exc_prices_migrate();
    exc_content_migrate();
    exc_cooking_place_migrate();
    exc_new3_migrate();
    flash_coralia_migrate();
    exc_kikmin_migrate();
    sp_limoune_migrate();
    sp_limoune_pv_migrate();
    sp_limoune_ov_migrate();
    exc_sunset_ph_migrate();
    coralia_first_migrate();
    exc_ballon_migrate();
    exc_ourika_migrate();
    exc_soldout_migrate();
    desc_migrate();
    exc_short_migrate();
    exc_fiche_migrate();
    exc_more_migrate();
    exc_lunch_migrate();
    exc_ourika_fix_migrate();
    exc_fix900_migrate();
    exc_fix900_att_migrate();
    geo_seed_migrate();
    if (function_exists('chauf_prices_migrate')) chauf_prices_migrate();
}
function doc_all_read(): array {
    $o = array_fill_keys(KINDS, []);
    foreach (q('SELECT kind,id,ord,data FROM docs ORDER BY ord, id')->fetchAll() as $r) {
        $d = json_decode($r['data'], true);
        if (!is_array($d)) continue;
        if ($r['kind'] === 'rent') continue;   // réglages de la location : privés, le site reçoit rent_public()
        if ($r['kind'] === 'site' || $r['kind'] === 'txt' || $r['kind'] === 'sg') { $o[$r['kind']] = $d; continue; }
        if ($r['kind'] === 'cal' || $r['kind'] === 'px') { $o[$r['kind']][$r['id']] = $d; continue; }
        $d['id'] = $r['id']; $d['o'] = (int)$r['ord'];
        $o[$r['kind']][] = $d;
    }
    if (!$o['site']) $o['site'] = new stdClass();
    if (!$o['txt']) $o['txt'] = new stdClass();
    if (!$o['cal']) $o['cal'] = new stdClass();
    if (!$o['px']) $o['px'] = new stdClass();
    if (!$o['sg']) $o['sg'] = ['rules' => sg_defaults()];   // hausses automatiques : tant que personne ne les a modifiées, ce sont celles du code
    return $o;
}
function doc_get(string $k, string $id): ?array {
    $r = q('SELECT data FROM docs WHERE kind=? AND id=?', [$k, $id])->fetch();
    return $r ? json_decode($r['data'], true) : null;
}
function doc_put(string $k, string $id, array $d, string $by): void {
    $ord = (int)($d['o'] ?? 0);
    $j = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $ex = q('SELECT 1 FROM docs WHERE kind=? AND id=?', [$k, $id])->fetch();
    if ($ex) q('UPDATE docs SET ord=?, data=?, updated_at=?, updated_by=? WHERE kind=? AND id=?', [$ord, $j, gmdate('Y-m-d H:i:s'), $by, $k, $id]);
    else q('INSERT INTO docs (kind,id,ord,data,updated_at,updated_by) VALUES (?,?,?,?,?,?)', [$k, $id, $ord, $j, gmdate('Y-m-d H:i:s'), $by]);
    migr_forget();
}
function doc_del(string $k, string $id): void { q('DELETE FROM docs WHERE kind=? AND id=?', [$k, $id]); migr_forget(); }

/** Version publica: sin URLs de calendarios (privadas) ni datos internos. */
/** Catálogo público ya serializado. Se guarda 30 s en un archivo: miles de visitas leen ese archivo en vez de reconstruir el catálogo (≈60 consultas) cada vez.
 *  Un solo proceso lo reconstruye (candado); los demás sirven la copia anterior. Sin carpeta escribible: se construye como antes. */
function catalogue_json(): string {
    $f = store_dir() . '/cat-' . store_key() . '.json';
    $build = function () { return json_encode(catalogue(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); };
    if (!store_on()) return $build();
    $age = is_file($f) ? time() - (int)@filemtime($f) : PHP_INT_MAX;
    if ($age < 30) { $j = @file_get_contents($f); if (is_string($j) && $j !== '') return $j; }
    $lk = @fopen($f . '.lock', 'c');
    if ($lk && !flock($lk, LOCK_EX | LOCK_NB)) {
        if ($age < 600 && ($j = @file_get_contents($f)) && $j !== '') { fclose($lk); return $j; }   // otro proceso la rehace: se sirve la anterior
        flock($lk, LOCK_EX);                                                                             // sin copia anterior: se espera a que termine
        $j = @file_get_contents($f); if ($j !== false && $j !== '' && time() - (int)@filemtime($f) < 30) { fclose($lk); return $j; }
    }
    $j = $build();
    if ($j !== false && $j !== '' && is_dir(dirname($f)) && is_writable(dirname($f))) { $t = $f . '.' . getmypid() . '.tmp'; if (@file_put_contents($t, $j) !== false) @rename($t, $f); }
    if ($lk) { flock($lk, LOCK_UN); fclose($lk); }
    return (string)$j;
}
function catalogue(): array {
    $d = doc_all();
    $cal = [];
    foreach ((array)$d['cal'] as $k => $c) $cal[$k] = ['blocks' => array_map(fn($b) => ['a' => $b['a'], 'b' => $b['b']], $c['blocks'] ?? [])]; // sin notas ni origen: solo fechas
    $d['cal'] = $cal ?: new stdClass();
    $px = [];
    foreach ((array)$d['px'] as $k => $c) $px[$k] = ['days' => $c['days'] ?? new stdClass(), 'seasons' => $c['seasons'] ?? [], 'off' => $c['off'] ?? new stdClass()]; // sin historial
    $d['px'] = $px ?: new stdClass();
    $d['rent'] = rent_public();     // location de voitures : prix déjà calculés, sans le nombre de voitures
    $d['crew'] = crew_public((array)($d['crew'] ?? []));   // page Équipe : seulement les personnes affichées
    $d['flash'] = flash_public();   // seulement ce qui sert à afficher : jamais l'auteur ni les offres éteintes ou finies
    foreach ($d['exc'] as &$x) { if ((int)($x['cap'] ?? 0) > 0) $x['lim'] = true; unset($x['cap']); if (!empty($x['host']['acc'])) $x['pl'] = true; unset($x['host'], $x['alt']); } unset($x);   // le site sait qu'il y a une limite, pas laquelle : voir /api/places
    $d['sg'] = sg_public((array)($d['sg']['rules'] ?? []));   // le motif des hausses ne sort jamais du admin : le site ne reçoit que dates et pourcentage
    /* avis: solo los marcados «afficher», en el orden elegido; el resto no sale nunca del admin */
    $d['rev'] = array_values(array_filter(array_map(function ($r) {
        $it = array_values(array_filter($r['items'] ?? [], fn($x) => !empty($x['show'])));
        if (!$it) return null;
        return ['id' => $r['id'], 'url' => $r['url'] ?? '', 'score' => $r['score'] ?? null, 'count' => $r['count'] ?? null, 'synced' => $r['synced'] ?? '',
            'items' => array_map(fn($x) => array_diff_key($x, ['neg' => 1, 'room' => 1, 'src' => 1, 'show' => 1]), $it)];
    }, $d['rev'] ?? [])));
    return $d;
}

/* ---------- Page Équipe du site (docs 'crew') : photo, prénom, nom, âge, langues, niveau ----------
   Sans lien avec les comptes (users, cal_users) : rien n'est repris d'un compte, tout est saisi dans « Page Équipe ». */
const CREW_LANGS = ['fr', 'en', 'ar', 'es', 'de', 'it', 'pt', 'nl', 'ru', 'zh', 'ja', 'ko'];
const CREW_LEVELS = ['diamant', 'or', 'argent', 'bronze'];
/** Fiche vérifiée avant l'enregistrement : champs connus seulement. null = sans prénom ni nom. */
function crew_clean(array $d): ?array {
    $t = fn(string $k) => is_string($d[$k] ?? null) ? mb_substr(trim((string)preg_replace('/\s+/u', ' ', $d[$k])), 0, 40) : '';
    if ($t('fn') === '' && $t('ln') === '') return null;
    $o = ['o' => max(0, (int)($d['o'] ?? 0)), 'fn' => $t('fn'), 'ln' => $t('ln')];
    $age = is_numeric($d['age'] ?? null) ? (int)$d['age'] : 0; if ($age >= 18 && $age <= 90) $o['age'] = $age;
    $o['l'] = array_values(array_intersect(CREW_LANGS, array_filter((array)($d['l'] ?? []), 'is_string')));
    if (in_array($d['lv'] ?? '', CREW_LEVELS, true)) $o['lv'] = $d['lv'];
    $o['ph'] = is_string($d['ph'] ?? null) && preg_match('/^a:[a-f0-9]{20}$/', $d['ph']) ? $d['ph'] : '';
    if (!empty($d['off'])) $o['off'] = true;
    return $o;
}
/** Ce que le site reçoit : une personne masquée ne sort jamais de l'administration. */
function crew_public(array $L): array {
    $r = []; foreach ($L as $x) if (is_array($x) && empty($x['off']) && ($c = crew_clean($x))) $r[] = ['id' => (string)($x['id'] ?? '')] + $c;
    return $r;
}

/* ---------- Hausses automatiques des logements (doc 'sg'/'main') ----------
   Un prix modifié à la main (jour ou saison) passe toujours avant. Sinon, si la nuit tombe dans une période de hausse, le prix de base est majoré :
   le plus fort pourcentage l'emporte, jamais de cumul. Le motif n'est visible que dans l'admin. */
function sg_rule(string $id, string $n, string $a, string $b, int $pct, bool $yr, string $k, bool $est = false): array {
    return ['id' => $id, 'n' => $n, 'a' => $a, 'b' => $b, 'pct' => $pct, 'yr' => $yr, 'k' => $k, 'est' => $est, 'from' => '2027-01-01'];
}
/** Hausses prévues dès 2027. Fermes : été, fêtes fixes du Maroc, vacances scolaires publiées par le Maroc (2027) et la France (jusqu'à l'été 2028).
 *  Estimées : fêtes religieuses (lune). Absentes : vacances françaises d'automne 2028 et 2029, pas encore publiées. */
function sg_defaults(): array {
    $R = [sg_rule('ete', 'Été', '2027-07-01', '2027-08-31', 70, true, 'ete')];
    foreach ([['nan', 'Nouvel An', '12-31', '01-01'], ['man', "Manifeste de l'indépendance", '01-10', '01-11'], ['ama', 'Nouvel An amazigh', '01-13', '01-14'],
              ['tra', 'Fête du travail', '04-30', '05-01'], ['uni', "Fête de l'unité", '10-30', '10-31'], ['mar', 'Marche verte', '11-05', '11-06'], ['ind', "Fête de l'indépendance", '11-17', '11-18']] as [$i, $n, $a, $b])
        $R[] = sg_rule($i, 'Fête nationale du Maroc · ' . $n, '2027-' . $a, '2027-' . $b, 30, true, 'ferie');
    $R[1]['a'] = '2026-12-31'; $R[1]['b'] = '2027-01-01';
    /* fêtes religieuses : dates estimées (lune), fenêtre élargie ; à corriger quand le Maroc les annonce */
    foreach ([['fi27', "Aïd al-Fitr", '2027-03-09', '2027-03-13'], ['fi28', "Aïd al-Fitr", '2028-02-26', '2028-03-01'], ['fi29', "Aïd al-Fitr", '2029-02-14', '2029-02-18'],
              ['ad27', "Aïd al-Adha", '2027-05-15', '2027-05-20'], ['ad28', "Aïd al-Adha", '2028-05-03', '2028-05-08'], ['ad29', "Aïd al-Adha", '2029-04-22', '2029-04-27'],
              ['hi27', "Nouvel An de l'hégire", '2027-06-05', '2027-06-07'], ['hi28', "Nouvel An de l'hégire", '2028-05-25', '2028-05-27'], ['hi29', "Nouvel An de l'hégire", '2029-05-13', '2029-05-15']] as [$i, $n, $a, $b])
        $R[] = sg_rule($i, 'Fête religieuse du Maroc · ' . $n . ' (dates estimées)', $a, $b, 30, false, 'ferie', true);
    foreach ([['ma1', '2027-01-24', '2027-01-31'], ['ma2', '2027-03-21', '2027-03-28'], ['ma3', '2027-05-09', '2027-05-16']] as [$i, $a, $b])
        $R[] = sg_rule($i, 'Vacances scolaires Maroc', $a, $b, 30, false, 'vac');
    /* France, calendrier officiel du ministère : début = premier jour de vacances, fin = veille de la reprise */
    foreach ([['fr1', 'Noël', '2026-12-19', '2027-01-03', ''],
              ['fa1', 'hiver', '2027-02-13', '2027-02-28', 'A'], ['fb1', 'hiver', '2027-02-20', '2027-03-07', 'B'], ['fc1', 'hiver', '2027-02-06', '2027-02-21', 'C'],
              ['fa2', 'printemps', '2027-04-10', '2027-04-25', 'A'], ['fb2', 'printemps', '2027-04-17', '2027-05-02', 'B'], ['fc2', 'printemps', '2027-04-03', '2027-04-18', 'C'],
              ['fr3', 'Toussaint', '2027-10-23', '2027-11-07', ''], ['fr4', 'Noël', '2027-12-18', '2028-01-02', ''],
              ['fa3', 'hiver', '2028-02-19', '2028-03-05', 'A'], ['fb3', 'hiver', '2028-02-05', '2028-02-20', 'B'], ['fc3', 'hiver', '2028-02-12', '2028-02-27', 'C'],
              ['fa4', 'printemps', '2028-04-22', '2028-05-08', 'A'], ['fb4', 'printemps', '2028-04-08', '2028-04-23', 'B'], ['fc4', 'printemps', '2028-04-15', '2028-05-01', 'C']] as [$i, $n, $a, $b, $z])
        $R[] = sg_rule($i, 'Vacances scolaires France · ' . $n . ($z ? ' (zone ' . $z . ')' : ''), $a, $b, 30, false, 'vac');
    return $R;
}
/** Nettoie les règles reçues du navigateur : dates valides, pourcentage entre 1 et 300. */
function sg_clean(array $d): array {
    $dt = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4));
    $o = [];
    foreach (array_slice((array)($d['rules'] ?? []), 0, 200) as $r) {
        if (!is_array($r) || !$dt($r['a'] ?? null) || !$dt($r['b'] ?? null) || !is_numeric($r['pct'] ?? null)) continue;
        $pct = (int)round((float)$r['pct']); if ($pct < 1 || $pct > 300) continue;
        if (empty($r['yr']) && $r['b'] < $r['a']) continue;
        $o[] = ['id' => preg_replace('/[^a-z0-9]/i', '', (string)($r['id'] ?? '')) ?: dechex(random_int(1, 0xffffff)), 'n' => mb_substr(trim(strip_tags((string)($r['n'] ?? ''))), 0, 80),
                'a' => $r['a'], 'b' => $r['b'], 'pct' => $pct, 'yr' => !empty($r['yr']), 'k' => in_array($r['k'] ?? '', ['ete', 'ferie', 'vac'], true) ? $r['k'] : 'ferie',
                'est' => !empty($r['est']), 'from' => $dt($r['from'] ?? null) ? $r['from'] : ''];
    }
    return ['rules' => $o];
}
/** Règles actuelles (celles de l'admin, ou celles du code tant qu'aucune n'a été enregistrée). */
function sg_rules(): array {
    $d = doc_get('sg', 'main');
    return is_array($d) && isset($d['rules']) ? (array)$d['rules'] : sg_defaults();
}
/** Version publique : dates et pourcentage, sans motif. */
function sg_public(array $rules): array {
    return array_values(array_map(fn($r) => ['a' => $r['a'], 'b' => $r['b'], 'pct' => (int)$r['pct'], 'yr' => !empty($r['yr']), 'from' => (string)($r['from'] ?? '')], array_filter($rules, 'is_array')));
}

/** Doc 'px' (prix des nuits d'un appartement) : on ne garde que des dates et des prix valides. */
function px_clean(array $d): array {
    $dt = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4));
    $pr = fn($v) => is_numeric($v) && (float)$v > 0 && (float)$v < 100000 ? round((float)$v, 2) : null;
    $days = [];
    $old = gmdate('Y-m-d', time() - 90 * 86400); // les jours passés depuis plus de 90 jours ne servent plus : on les oublie pour ne jamais atteindre la limite
    foreach ((array)($d['days'] ?? []) as $k => $v) if ($dt($k) && $k >= $old && ($p = $pr($v)) !== null && count($days) < 1500) $days[$k] = $p;
    ksort($days);
    $ss = [];
    foreach ((array)($d['seasons'] ?? []) as $s) {
        if (!is_array($s) || !$dt($s['a'] ?? null) || !$dt($s['b'] ?? null) || ($p = $pr($s['p'] ?? null)) === null || count($ss) >= 60) continue;
        if (empty($s['yr']) && $s['b'] < $s['a']) continue;
        $ss[] = ['id' => preg_replace('/[^a-z0-9]/i', '', (string)($s['id'] ?? '')) ?: dechex(random_int(1, 0xffffff)), 'n' => mb_substr(trim((string)($s['n'] ?? '')), 0, 40), 'a' => $s['a'], 'b' => $s['b'], 'p' => $p, 'yr' => !empty($s['yr'])];
    }
    $h = [];
    foreach (array_slice((array)($d['hist'] ?? []), 0, 80) as $e) {
        if (!is_array($e)) continue;
        $h[] = ['at' => mb_substr((string)($e['at'] ?? ''), 0, 20), 'by' => mb_substr((string)($e['by'] ?? ''), 0, 40), 't' => mb_substr((string)($e['t'] ?? ''), 0, 160), 'a' => $dt($e['a'] ?? null) ? $e['a'] : '', 'b' => $dt($e['b'] ?? null) ? $e['b'] : '',
                'from' => is_numeric($e['from'] ?? null) ? round((float)$e['from'], 2) : null, 'to' => is_numeric($e['to'] ?? null) ? round((float)$e['to'], 2) : null];
    }
    $off = [];   // jours fermés (excursions et attractions)
    foreach ((array)($d['off'] ?? []) as $k => $v) if ($dt($k) && $k >= $old && !empty($v) && count($off) < 800) $off[$k] = 1;
    ksort($off);
    return ['days' => (object)$days, 'seasons' => $ss, 'off' => (object)$off, 'hist' => $h];
}

/** Limpia un documento de avis recibido del navegador (tipos, largos, enlace solo de booking.com). */
function rev_clean(array $d): array {
    $t = function ($v, int $n): string { return mb_substr(trim(strip_tags((string)$v)), 0, $n); };
    $num = function ($v, float $lo, float $hi): ?float { if (is_string($v)) $v = str_replace(',', '.', trim($v)); if ($v === '' || $v === null || !is_numeric($v)) return null; return round(max($lo, min($hi, (float)$v)), 1); };
    $url = trim((string)($d['url'] ?? ''));
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    if (!preg_match('#^https://#i', $url) || !preg_match('/(^|\.)booking\.com$/', $host)) $url = '';
    $items = [];
    foreach (array_slice((array)($d['items'] ?? []), 0, 600) as $x) {
        if (!is_array($x)) continue;
        $text = $t($x['text'] ?? '', 1500);
        if ($text === '') continue;
        $date = (string)($x['date'] ?? '');
        $items[] = ['id' => preg_replace('/[^a-z0-9]/i', '', (string)($x['id'] ?? '')) ?: bin2hex(random_bytes(4)),
            'name' => $t($x['name'] ?? '', 60), 'country' => $t($x['country'] ?? '', 60),
            'date' => preg_match('/^\d{4}-\d{2}(-\d{2})?$/', $date) ? $date : '',
            'score' => $num($x['score'] ?? null, 1, 10), 'title' => $t($x['title'] ?? '', 120), 'text' => $text, 'show' => !empty($x['show'])]
            + (($x['src'] ?? '') === 'bk' ? ['src' => 'bk', 'neg' => $t($x['neg'] ?? '', 1500), 'room' => $t($x['room'] ?? '', 120)] : []);
    }
    $cnt = $num($d['count'] ?? null, 0, 100000);
    $sy = (string)($d['synced'] ?? '');
    return ['url' => $url, 'room' => $t($d['room'] ?? '', 80), 'score' => $num($d['score'] ?? null, 1, 10), 'count' => $cnt === null ? null : (int)$cnt,
        'synced' => preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $sy) ? $sy : '', 'items' => $items];
}

/** À faire une fois la réponse partie (avis aux téléphones, Telegram) : personne n'attend un serveur extérieur devant un bouton. En ligne de commande : tout de suite. */
function after_reply(callable $f): void {
    static $todo = null;
    if (PHP_SAPI === 'cli') { try { $f(); } catch (Throwable $e) {} return; }
    if ($todo === null) { $todo = []; register_shutdown_function(function () use (&$todo) {
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); ignore_user_abort(true);
        if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request(); elseif (function_exists('litespeed_finish_request')) @litespeed_finish_request();
        foreach ($todo as $g) { try { $g(); } catch (Throwable $e) { error_log('after_reply: ' . $e->getMessage()); } }
    }); }
    $todo[] = $f;
}
function json_out($v, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
