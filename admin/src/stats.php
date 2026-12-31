<?php
declare(strict_types=1);
require_once __DIR__ . '/langx.php';
/* Estadisticas propias, anonimas y sin cookies.
   - La web publica envia eventos a /api/stat (sin datos personales: ni nombre, ni correo, ni telefono, ni IP guardada).
   - El identificador de visita vive solo en la pestana del navegador (sessionStorage) y es aleatorio.
   - Los resultados de pago (pagado / rechazado) los anota el servidor, nunca el navegador.
   - Se conservan 13 meses como maximo. Respeta Do Not Track y Global Privacy Control (lo hace track.js). */

/** Versión del esquema de datos. Sube cuando cambia el significado o el nombre de una columna; ver docs/DATA_DICTIONARY.md. */
const ST_SCHEMA = 2;
const ST_TYPES = ['pv', 'dw', 'ph', 'sec', 'bo', 'st', 'er', 'se', 'ct', 'pd', 'pf', 'sy'];
const ST_KINDS = ['home', 'acc', 'exc', 'tr', 'legal', 'pay', 'other'];
const ST_LEVELS = ['v', 'view', 'bo', 'contact', 'go', 'paid'];

function stats_on(): bool { return (cfg()['stats']['enabled'] ?? true) !== false; }

function create_stats_schema(): void {
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $p = db();
    $p->exec("CREATE TABLE IF NOT EXISTS st_ev (id $ai, d VARCHAR(10) NOT NULL, h TINYINT NOT NULL DEFAULT 0, sid VARCHAR(20) NOT NULL, t VARCHAR(4) NOT NULL, k VARCHAR(8) NOT NULL DEFAULT '', i VARCHAR(64) NOT NULL DEFAULT '', u VARCHAR(64) NOT NULL DEFAULT '', s VARCHAR(24) NOT NULL DEFAULT '', v INT NOT NULL DEFAULT 0, x VARCHAR(90) NOT NULL DEFAULT '', dev CHAR(1) NOT NULL DEFAULT '', lg CHAR(2) NOT NULL DEFAULT '', src VARCHAR(12) NOT NULL DEFAULT '')$eng");
    foreach (['CREATE INDEX idx_st_d ON st_ev (d, t)', 'CREATE INDEX idx_st_sid ON st_ev (sid)'] as $ix) { try { $p->exec($ix); } catch (Throwable $e) {} }
    $p->exec("CREATE TABLE IF NOT EXISTS st_bk (ref VARCHAR(20) NOT NULL PRIMARY KEY, sid VARCHAR(20) NOT NULL, dev CHAR(1) NOT NULL DEFAULT '', lg CHAR(2) NOT NULL DEFAULT '', src VARCHAR(12) NOT NULL DEFAULT '')$eng");
    // contador por dia para frenar abusos: hash del IP con sal diaria, borrado cada dia
    $p->exec("CREATE TABLE IF NOT EXISTS st_rl (h VARCHAR(16) NOT NULL, d VARCHAR(10) NOT NULL, n INT NOT NULL DEFAULT 0, PRIMARY KEY (h, d))$eng");
}
function ensure_stats_schema(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try { db()->query('SELECT 1 FROM st_ev LIMIT 1'); db()->query('SELECT 1 FROM st_bk LIMIT 1'); db()->query('SELECT 1 FROM st_rl LIMIT 1'); widen_stats_x(); stats_migrate(); st_team_schema(); return; } catch (Throwable $e) {}
    try { create_stats_schema(); stats_migrate(); st_team_schema(); } catch (Throwable $e) {}
}
/** Los trayectos guardan ahora el nombre del lugar: x pasa de 90 a 200 caracteres (una sola vez, solo MySQL/MariaDB; SQLite no limita). */
function stats_migrate(): void {
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    try { db()->query('SELECT sv FROM st_ev LIMIT 1'); } catch (Throwable $e) {
        try { db()->exec("ALTER TABLE st_ev ADD COLUMN sv SMALLINT NOT NULL DEFAULT 1"); } catch (Throwable $e2) {} // filas antiguas = esquema 1
    }
    try { db()->query('SELECT 1 FROM st_se LIMIT 1'); } catch (Throwable $e) {
        try {
            $pl = fn($p) => "{$p}_id VARCHAR(64) NOT NULL DEFAULT '', {$p}_src VARCHAR(8) NOT NULL DEFAULT '', {$p}_name VARCHAR(80) NOT NULL DEFAULT '', {$p}_city VARCHAR(40) NOT NULL DEFAULT '', {$p}_type VARCHAR(8) NOT NULL DEFAULT '', {$p}_lat DECIMAL(8,2) NULL, {$p}_lng DECIMAL(8,2) NULL";
            db()->exec("CREATE TABLE IF NOT EXISTS st_se (id $ai, sv SMALLINT NOT NULL DEFAULT " . ST_SCHEMA . ", d VARCHAR(10) NOT NULL, h TINYINT NOT NULL DEFAULT 0, sid VARCHAR(20) NOT NULL, kind VARCHAR(4) NOT NULL DEFAULT '', trip VARCHAR(3) NOT NULL DEFAULT '', pax TINYINT NOT NULL DEFAULT 0, travel_date VARCHAR(10) NOT NULL DEFAULT '', return_date VARCHAR(10) NOT NULL DEFAULT '', " . $pl('from') . ', ' . $pl('to') . ", dev CHAR(1) NOT NULL DEFAULT '', lg CHAR(2) NOT NULL DEFAULT '', src VARCHAR(12) NOT NULL DEFAULT '')$eng");
            try { db()->exec('CREATE INDEX idx_se_d ON st_se (d)'); } catch (Throwable $e3) {}
        } catch (Throwable $e2) {}
    }
}
/** Tablas de exclusión del equipo: st_ex (visitas marcadas + fila reservada '~before' con la fecha de corte) y st_exip (redes del equipo, hash con clave). Nada se borra: quitar la marca devuelve los datos. */
function st_team_schema(): void {
    static $ok = false; if ($ok) return;
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    try { db()->query('SELECT 1 FROM st_ex LIMIT 1'); } catch (Throwable $e) {
        db()->exec("CREATE TABLE IF NOT EXISTS st_ex (sid VARCHAR(20) NOT NULL PRIMARY KEY, why VARCHAR(12) NOT NULL DEFAULT '', d VARCHAR(10) NOT NULL DEFAULT '')$eng");
    }
    try { db()->query('SELECT 1 FROM st_exip LIMIT 1'); } catch (Throwable $e) {
        db()->exec("CREATE TABLE IF NOT EXISTS st_exip (h VARCHAR(16) NOT NULL PRIMARY KEY, label VARCHAR(40) NOT NULL DEFAULT '', until VARCHAR(10) NOT NULL DEFAULT '')$eng");
    }
    $ok = true;
}
/** Toda lectura de estadísticas pasa por aquí: se leen solo las visitas NO marcadas del equipo y posteriores a la fecha de corte. */
function st_scope(string $sql): string {
    $scope = fn(string $t) => "(SELECT * FROM $t WHERE sid NOT IN (SELECT sid FROM st_ex) AND d >= COALESCE((SELECT MAX(d) FROM st_ex WHERE sid='~before'), '0'))";
    return preg_replace_callback('/\bFROM st_(ev|se)\b( e\b)?/', fn($m) => 'FROM ' . $scope('st_' . $m[1]) . (($m[2] ?? '') !== '' ? ' e' : ' st_' . $m[1]), $sql);
}
function stq(string $sql, array $p = []) { try { st_team_schema(); } catch (Throwable $e) { return q($sql, $p); } return q(st_scope($sql), $p); }

function widen_stats_x(): void {
    if (!is_mysql()) return;
    try {
        $n = (int)(q("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='st_ev' AND COLUMN_NAME='x'")->fetch(PDO::FETCH_NUM)[0] ?? 200);
        if ($n < 200) db()->exec("ALTER TABLE st_ev MODIFY x VARCHAR(200) NOT NULL DEFAULT ''");
    } catch (Throwable $e) {}
}

function st_local(): DateTime { return new DateTime('now', new DateTimeZone('Africa/Casablanca')); }
function st_is_bot(string $ua): bool {
    if ($ua === '' || strlen($ua) < 12) return true;
    return (bool)preg_match('/bot|crawl|spider|slurp|headless|lighthouse|pagespeed|gtmetrix|pingdom|uptime|monitor|curl|wget|python|php\/|java\/|go-http|okhttp|axios|node-fetch|scrapy|facebookexternalhit|preview|whatsapp|telegram|discord|slack|archiver|feed|validator|phantom|selenium|puppeteer|playwright|httrack|semrush|ahrefs|mj12|dotbot|bytespider|petalbot|yandex|baidu|duckduck|gptbot|claude|anthropic|perplexity|ccbot/i', $ua);
}
/** Lugar de una búsqueda: solo datos del lugar (nunca lo escrito a mano). Coordenadas a 2 decimales (~1 km); direcciones libres a 1 decimal (~11 km). */
function st_clean_place($p): array {
    $p = is_array($p) ? $p : [];
    $src = in_array($p['src'] ?? '', ['catalog', 'google', 'osm', 'free'], true) ? $p['src'] : '';
    $free = $src === 'free';
    $r = fn($v) => is_numeric($v) && abs((float)$v) <= 180 ? round((float)$v, $free ? 1 : 2) : null;
    return [
        'id' => $free ? '' : st_clip($p['id'] ?? '', 64, '/[^a-z0-9_\-:.]/i'), 'src' => $src,
        'name' => $free ? 'Autre adresse' : st_clip($p['name'] ?? '', 80), 'city' => st_clip($p['city'] ?? '', 40),
        'type' => st_clip($p['type'] ?? '', 8, '/[^a-z]/i'), 'lat' => $r($p['lat'] ?? null), 'lng' => $r($p['lng'] ?? null),
    ];
}
/** Búsqueda de transfer estructurada (esquema 2). Se guarda además del evento 'se' simple, que sigue alimentando los paneles. */
function st_save_search(array $p, string $sid, string $day, int $hour, string $dev, string $lg, string $src): void {
    $dt = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? (string)$v : '';
    $f = st_clean_place($p['f'] ?? []); $t = st_clean_place($p['t'] ?? []);
    $cols = ['id', 'src', 'name', 'city', 'type', 'lat', 'lng'];
    $vals = [ST_SCHEMA, $day, $hour, $sid, ($p['kd'] ?? '') === 'city' ? 'city' : 'air', ($p['tr'] ?? '') === 'ret' ? 'ret' : 'one', max(0, min(9, (int)($p['n'] ?? 0))), $dt($p['dt'] ?? ''), $dt($p['rd'] ?? '')];
    foreach ([$f, $t] as $x) foreach ($cols as $c) $vals[] = $x[$c];
    array_push($vals, $dev, $lg, $src);
    $names = array_merge(['sv', 'd', 'h', 'sid', 'kind', 'trip', 'pax', 'travel_date', 'return_date'], array_map(fn($c) => "from_$c", $cols), array_map(fn($c) => "to_$c", $cols), ['dev', 'lg', 'src']);
    q('INSERT INTO st_se (' . implode(',', $names) . ') VALUES (' . implode(',', array_fill(0, count($names), '?')) . ')', $vals);
}

function st_clip($v, int $n, string $re = '/[^\p{L}\p{N} _\-:.>\/|+()\'’,]/u'): string {
    $v = preg_replace($re, '', (string)$v) ?? '';
    return mb_substr(trim($v), 0, $n);
}

/** Recibe un lote de eventos anonimos. Siempre responde 204: la web nunca debe notar un fallo de estadisticas. */
function stats_ingest(): never {
    global $origin, $method;
    $allowed = array_map('trim', explode(',', cfg()['cors'] ?? 'https://saborvoyage.com,https://www.saborvoyage.com'));
    if ($origin && in_array($origin, $allowed, true)) { header("Access-Control-Allow-Origin: $origin"); header('Vary: Origin'); header('Access-Control-Allow-Methods: POST, OPTIONS'); header('Access-Control-Allow-Headers: Content-Type'); }
    if ($method === 'OPTIONS' || $method !== 'POST' || !stats_on()) { http_response_code(204); exit; }
    try {
        // solo se aceptan eventos que vienen de la propia web (navegador) y de un navegador, no de un script
        if ($origin && !in_array($origin, $allowed, true)) { http_response_code(204); exit; }
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (st_is_bot($ua)) { http_response_code(204); exit; }
        $raw = file_get_contents('php://input');
        if (strlen($raw) > 8000) { http_response_code(204); exit; }
        $j = json_decode($raw, true);
        if (!is_array($j) || !is_array($j['e'] ?? null)) { http_response_code(204); exit; }
        $sid = preg_replace('/[^a-z0-9]/', '', strtolower((string)($j['s'] ?? '')));
        if (strlen($sid) < 8 || strlen($sid) > 20) { http_response_code(204); exit; }
        ensure_stats_schema();
        $now = st_local(); $day = $now->format('Y-m-d'); $hour = (int)$now->format('G');
        // limite diario por origen (hash con sal del dia: no se puede revertir ni cruzar entre dias)
        $rl = substr(hash_hmac('sha256', client_ip() . '|' . $day, app_secret()), 0, 16);
        $row = q('SELECT n FROM st_rl WHERE h=? AND d=?', [$rl, $day])->fetch();
        $n = $row ? (int)$row['n'] : 0;
        if ($n >= 600) { http_response_code(204); exit; }
        $dev = in_array($j['d'] ?? '', ['m', 'd', 't'], true) ? $j['d'] : '';
        $lg = in_array($j['l'] ?? '', SITE_LANGS, true) ? $j['l'] : '';
        $src = in_array($j['r'] ?? '', ['direct', 'search', 'social', 'ads', 'email', 'other', 'site'], true) ? $j['r'] : '';
        // red del equipo: la visita se guarda pero nace marcada, así se puede devolver si la red era también de un cliente
        if (($net = st_team_net()) !== '' && !q('SELECT 1 FROM st_ev WHERE sid=? LIMIT 1', [$sid])->fetch()) st_mark([$sid], $net);
        if (isset($j['a']) && function_exists('ads_note_visit')) ads_note_visit($sid, $j, $day);   // visite arrivée par une annonce : seul le code de campagne est gardé
        $ins = db()->prepare('INSERT INTO st_ev (d,h,sid,t,k,i,u,s,v,x,dev,lg,src,sv) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,' . ST_SCHEMA . ')');
        $c = 0;
        foreach (array_slice($j['e'], 0, 25) as $e) {
            if (!is_array($e) || !in_array($e['t'] ?? '', ST_TYPES, true) || in_array($e['t'], ['pd', 'pf'], true)) continue; // pagos: solo el servidor
            $k = in_array($e['k'] ?? '', ST_KINDS, true) ? $e['k'] : '';
            $ins->execute([$day, $hour, $sid, $e['t'], $k, st_clip($e['i'] ?? '', 64, '/[^a-z0-9_\-:.]/i'), st_clip($e['u'] ?? '', 64, '/[^a-z0-9_\-:.]/i'),
                st_clip($e['s'] ?? '', 24, '/[^a-z0-9_\-]/i'), max(0, min(3600, (int)($e['v'] ?? 0))), st_clip($e['x'] ?? '', 200), $dev, $lg, $src]);
            if (($e['t'] ?? '') === 'se' && is_array($e['p'] ?? null)) st_save_search($e['p'], $sid, $day, $hour, $dev, $lg, $src);
            $c++;
        }
        if ($c) {
            if ($row) q('UPDATE st_rl SET n=n+? WHERE h=? AND d=?', [$c, $rl, $day]);
            else q('INSERT INTO st_rl (h,d,n) VALUES (?,?,?)', [$rl, $day, $c]);
        }
        if (random_int(1, 150) === 1) {
            q('DELETE FROM st_rl WHERE d<?', [$day]);
            $keep = max(30, (int)(cfg()['stats']['retention_days'] ?? 395));
            q('DELETE FROM st_ev WHERE d<?', [gmdate('Y-m-d', time() - 86400 * $keep)]);
            q('DELETE FROM st_se WHERE d<?', [gmdate('Y-m-d', time() - 86400 * $keep)]);
            q("DELETE FROM st_ex WHERE sid<>'~before' AND d<?", [gmdate('Y-m-d', time() - 86400 * ($keep + 2))]);
            q('DELETE FROM st_exip WHERE until<?', [$day]);
        }
    } catch (Throwable $e) {}
    http_response_code(204); exit;
}

/** El navegador da su identificador anonimo al crear la reserva: asi el pago (verificado por el servidor) se une a la visita, sin datos personales. */
function stats_link_booking(string $ref, array $in): void {
    try {
        if (!stats_on()) return;
        $sid = preg_replace('/[^a-z0-9]/', '', strtolower((string)($in['sid'] ?? '')));
        if (strlen($sid) < 8 || strlen($sid) > 20) return;
        ensure_stats_schema();
        if (($net = st_team_net()) !== '') st_mark([$sid], $net);
        $dev = in_array($in['sd'] ?? '', ['m', 'd', 't'], true) ? $in['sd'] : '';
        $src = in_array($in['sr'] ?? '', ['direct', 'search', 'social', 'ads', 'email', 'other', 'site'], true) ? $in['sr'] : '';
        $lg = in_array($in['lang'] ?? '', SITE_LANGS, true) ? $in['lang'] : '';
        q('INSERT INTO st_bk (ref,sid,dev,lg,src) VALUES (?,?,?,?,?)', [$ref, $sid, $dev, $lg, $src]);
    } catch (Throwable $e) {}
}
/** Evento de servidor: 'pd' (pagada) o 'pf' (rechazada). Solo se llama tras la verificacion con la pasarela. */
function stats_server_event(array $b, string $type): void {
    try {
        if (!stats_on()) return;
        ensure_stats_schema();
        $l = q('SELECT * FROM st_bk WHERE ref=?', [$b['ref']])->fetch();
        if (!$l) return;
        $now = st_local();
        $k = ['acc' => 'acc', 'exc' => 'exc', 'transfer' => 'tr'][$b['kind']] ?? '';
        $dup = q('SELECT 1 FROM st_ev WHERE sid=? AND t=? AND x=?', [$l['sid'], $type, $b['ref'] . (b_test($b) ? '|test' : '')])->fetch();
        if ($dup) return;
        q('INSERT INTO st_ev (d,h,sid,t,k,i,u,s,v,x,dev,lg,src,sv) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,' . ST_SCHEMA . ')',
          [$now->format('Y-m-d'), (int)$now->format('G'), $l['sid'], $type, $k, mb_substr((string)$b['item_id'], 0, 64), mb_substr((string)$b['unit_id'], 0, 64), '', (int)round(((int)$b['paid_c'] ?: (int)$b['due_c']) / 100),
           $b['ref'] . (b_test($b) ? '|test' : ''), $l['dev'], $l['lg'], $l['src']]);
    } catch (Throwable $e) {}
}


/* ====================== Exclusión del equipo (Mohamed, Badr y colaboradores) ====================== */
/* Como hacen las webs profesionales con el « tráfico interno »:
   1) aparato: quien abre sesión en el admin, el calendario o la app recibe un testigo (team_cookie) y track.js ya no envía nada; ?stats=off hace lo mismo a mano;
   2) red: las visitas nuevas desde el wifi del equipo nacen marcadas (la IP solo se guarda como hash con clave, 30 días);
   3) historial: se marcan visitas ya guardadas o se fija una fecha de inicio.
   Nada se borra: quitar la marca devuelve los datos. */

const ST_NET_DAYS = 30;
function st_ip_hash(): string { return substr(hash_hmac('sha256', client_ip() . '|team', app_secret()), 0, 16); }
/** Marca que llevan las visitas excluidas por una red (cabe en st_ex.why, 12 caracteres). */
function st_net_why(string $h): string { return 'n' . substr($h, 0, 11); }
/** Marca de la red actual si es una red del equipo en vigor; '' si no. */
function st_team_net(): string {
    try {
        st_team_schema(); $h = st_ip_hash();
        return q('SELECT 1 FROM st_exip WHERE h=? AND until>=?', [$h, st_local()->format('Y-m-d')])->fetch() ? st_net_why($h) : '';
    } catch (Throwable $e) { return ''; }
}
/** Marca visitas como del equipo. Devuelve las que no lo estaban ya. */
function st_mark(array $sids, string $why): array {
    $d = st_local()->format('Y-m-d'); $new = [];
    foreach ($sids as $s) {
        if (q('SELECT 1 FROM st_ex WHERE sid=?', [$s])->fetch()) continue;
        try { q('INSERT INTO st_ex (sid, why, d) VALUES (?,?,?)', [$s, $why, $d]); $new[] = $s; } catch (PDOException $e) {}   // otra petición la marcó a la vez
    }
    return $new;
}
function st_since(): string { return (string)(q("SELECT d FROM st_ex WHERE sid='~before'")->fetch()['d'] ?? ''); }
/** Visitas del periodo que no se cuentan (marcadas o anteriores a la fecha de inicio). */
function st_excluded(string $a, string $b): int {
    st_team_schema();
    return (int)q("SELECT COUNT(DISTINCT sid) n FROM st_ev WHERE d BETWEEN ? AND ? AND (sid IN (SELECT sid FROM st_ex) OR d < ?)", [$a, $b, st_since()])->fetch()['n'];
}
/** Visitas ligadas a una reserva TEST: solo el equipo las hace. */
function st_test_sids(): array {
    $o = [];
    try { ensure_test_column(); foreach (q("SELECT DISTINCT bk.sid FROM st_bk bk JOIN bookings b ON b.ref=bk.ref WHERE b.is_test=1 OR b.gateway='sandbox'")->fetchAll() as $r) $o[$r['sid']] = true; } catch (Throwable $e) {}
    return $o;
}
/** Horas (día y hora de Marruecos) en las que alguien trabajaba en el admin: una visita larga del sitio a esa misma hora suele ser del equipo. */
function st_admin_hours(string $from): array {
    $o = []; $tz = new DateTimeZone('Africa/Casablanca');
    try {
        foreach (q("SELECT DISTINCT SUBSTR(ts,1,13) t FROM audit WHERE user_id IS NOT NULL AND ts>=?", [$from])->fetchAll() as $r)
            $o[(new DateTime($r['t'] . ':00:00', new DateTimeZone('UTC')))->setTimezone($tz)->format('Y-m-d G')] = true;
    } catch (Throwable $e) {}
    return $o;
}
/** Estado del panel. El identificador de visita cambia con cada pestaña, así que el pasado se reconoce por indicios (hint), nunca con certeza: decide la persona. */
function st_team_state(): array {
    ensure_stats_schema(); st_team_schema();
    $today = st_local()->format('Y-m-d'); $since = st_since();
    $marked = []; foreach (q("SELECT sid, why FROM st_ex WHERE sid<>'~before'")->fetchAll() as $r) $marked[$r['sid']] = $r['why'];
    $nets = array_count_values($marked);
    $me = st_ip_hash(); $ips = [];
    foreach (q('SELECT h, label, until FROM st_exip WHERE until>=? ORDER BY label, until', [$today])->fetchAll() as $r)
        $ips[] = ['h' => $r['h'], 'label' => $r['label'], 'until' => $r['until'], 'mine' => hash_equals($r['h'], $me), 'n' => $nets[st_net_why($r['h'])] ?? 0];
    $first = (string)(q('SELECT MIN(d) m FROM st_ev')->fetch()['m'] ?? '');
    $test = st_test_sids(); $busy = st_admin_hours($first ?: $today);
    $vis = [];
    foreach (q("SELECT sid, d, h, COUNT(*) n, SUM(CASE WHEN t='pv' THEN 1 ELSE 0 END) pv, SUM(CASE WHEN t='se' THEN 1 ELSE 0 END) se, SUM(CASE WHEN t='bo' THEN 1 ELSE 0 END) bo, MAX(dev) dev, MAX(lg) lg FROM st_ev WHERE t NOT IN ('pd','pf') GROUP BY sid, d, h ORDER BY d DESC, h DESC LIMIT 20000")->fetchAll() as $r) {
        $s = $r['sid']; $k = $r['d'] . ' ' . sprintf('%02d', $r['h']);
        $v = &$vis[$s];
        $v ??= ['sid' => $s, 'a' => $k, 'b' => $k, 'n' => 0, 'pv' => 0, 'se' => 0, 'bo' => 0, 'dev' => $r['dev'], 'lg' => $r['lg'], 'adm' => false];
        $v['a'] = min($v['a'], $k); $v['b'] = max($v['b'], $k);
        foreach (['n', 'pv', 'se', 'bo'] as $f) $v[$f] += (int)$r[$f];
        if (isset($busy[$r['d'] . ' ' . (int)$r['h']])) $v['adm'] = true;
        unset($v);
    }
    $out = [];
    foreach ($vis as $s => $v) {
        $s = (string)$s; $w = $marked[$s] ?? null;
        $v['hint'] = isset($test[$s]) ? 'test' : ($v['pv'] + $v['se'] >= 25 ? 'busy' : ($v['adm'] && $v['pv'] + $v['se'] >= 8 ? 'admin' : ''));
        $v['ex'] = $w !== null; $v['net'] = $w !== null && $w !== 'manual' && $w[0] === 'n';
        $v['old'] = $since !== '' && substr($v['b'], 0, 10) < $since;
        unset($v['adm']); $out[] = $v;
    }
    usort($out, fn($x, $y) => [$y['hint'] !== '', $y['n'], $y['b']] <=> [$x['hint'] !== '', $x['n'], $x['b']]);
    $tot = ['all' => count($out), 'ex' => count(array_filter($out, fn($v) => $v['ex'])), 'hint' => count(array_filter($out, fn($v) => $v['hint'] !== '' && !$v['ex'] && !$v['old']))];
    $k = 0; $list = array_values(array_filter($out, function ($v) use (&$k) { return $v['ex'] || $v['hint'] !== '' || $k++ < 150; }));
    return ['since' => $since, 'first' => $first, 'today' => $today, 'ips' => $ips, 'tot' => $tot, 'list' => array_slice($list, 0, 600)];
}
/** GET/POST /stats/team — solo propietario y gestor; las acciones de escritura exigen token CSRF. */
function stats_team(array $u, string $method): never {
    if (!in_array($u['role'] ?? '', ['owner', 'manager'], true)) json_out(['error' => 'forbidden'], 403);
    if (!in_array($method, ['GET', 'POST'], true)) json_out(['error' => 'method'], 405);
    if ($method === 'POST' && !csrf_ok($_POST['csrf'] ?? null)) json_out(['error' => 'csrf'], 403);
    try {
        ensure_stats_schema(); st_team_schema();
        if ($method === 'POST') st_team_write($u, (string)($_POST['op'] ?? ''));
        json_out(st_team_state());
    } catch (Throwable $e) { error_log('stats_team: ' . $e->getMessage()); json_out(['error' => 'server'], 500); }
}
function st_team_write(array $u, string $op): void {
    $today = st_local()->format('Y-m-d');
    $sids = array_slice(array_values(array_unique(array_filter(explode(',', strtolower((string)($_POST['sids'] ?? ''))), fn($s) => (bool)preg_match('/^[a-z0-9]{8,20}$/', $s)))), 0, 600);
    $h = preg_match('/^[a-f0-9]{16}$/', (string)($_POST['h'] ?? '')) ? (string)$_POST['h'] : '';
    $log = fn(string $ref, string $txt) => audit('stats_equipe', $u, 'stats', mb_substr($ref, 0, 80), $txt);
    if ($op === 'mark' && $sids) { $n = st_mark($sids, 'manual'); if ($n) $log($n[0], count($n) . ' visite(s) de l\'équipe exclue(s) des statistiques : ' . implode(', ', $n)); return; }
    if ($op === 'unmark' && $sids) {
        q('DELETE FROM st_ex WHERE sid IN (' . implode(',', array_fill(0, count($sids), '?')) . ')', $sids);
        $log($sids[0], count($sids) . ' visite(s) remise(s) dans les statistiques : ' . implode(', ', $sids)); return;
    }
    if ($op === 'ip_add') {
        $h = st_ip_hash();
        q('DELETE FROM st_exip WHERE h=?', [$h]);
        q('INSERT INTO st_exip (h, label, until) VALUES (?,?,?)', [$h, mb_substr((string)($u['username'] ?? ''), 0, 40), date('Y-m-d', strtotime($today . ' +' . ST_NET_DAYS . ' days'))]);
        $log($h, 'Réseau de l\'équipe exclu des statistiques pendant ' . ST_NET_DAYS . ' jours (empreinte seulement)'); return;
    }
    if (($op === 'ip_del' || $op === 'ip_undo') && $h !== '') {   // ip_undo: la red no era (solo) del equipo, sus visitas vuelven a contar
        q('DELETE FROM st_exip WHERE h=?', [$h]);
        $n = $op === 'ip_undo' ? q('DELETE FROM st_ex WHERE why=?', [st_net_why($h)])->rowCount() : 0;
        $log($h, 'Réseau retiré des exclusions' . ($op === 'ip_undo' ? " ; $n visite(s) remise(s)" : '')); return;
    }
    if ($op === 'since') {
        $d = (string)($_POST['d'] ?? '');   // se valida ANTES de tocar la fecha guardada
        if ($d !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || $d > $today)) json_out(['error' => 'date'], 400);
        q("DELETE FROM st_ex WHERE sid='~before'");
        if ($d !== '') q("INSERT INTO st_ex (sid, why, d) VALUES ('~before', 'before', ?)", [$d]);
        $log('', $d === '' ? 'Date de départ des statistiques retirée' : "Statistiques comptées à partir du $d"); return;
    }
    json_out(['error' => 'op'], 400);
}

/* ====================== Agregacion ====================== */

/** « lugar|ciudad » -> [nombre, ciudad]. Los datos antiguos (sin '|') quedan como estaban: nombre genérico, sin ciudad. */
function st_place(string $p): array {
    $p = trim($p);
    if (!str_contains($p, '|')) return [$p, ''];
    [$n, $c] = array_map('trim', explode('|', $p, 2));
    return [$n === '?' ? '' : $n, $c === '?' ? '' : $c];
}
function st_fold(string $s): string {
    $s = mb_strtolower($s);
    if (class_exists('Normalizer')) $s = preg_replace('/\p{Mn}/u', '', Normalizer::normalize($s, Normalizer::FORM_D)) ?? $s;
    return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s) ?? $s);
}
/** Trayectos más buscados: el mismo lugar escrito distinto (mayúsculas, acentos, Google u OSM) se agrupa por nombre+ciudad normalizados. */
function st_routes(string $a, string $b, int $limit = 10): array {
    $g = [];
    foreach (stq("SELECT DISTINCT x, sid FROM st_ev WHERE d BETWEEN ? AND ? AND t='se' AND x<>''", [$a, $b])->fetchAll() as $r) {
        $parts = array_map('trim', explode(' > ', (string)$r['x'], 2));
        $from = st_place($parts[0] ?? ''); $to = st_place($parts[1] ?? '');
        $key = st_fold("$from[0] $from[1]") . '>' . st_fold("$to[0] $to[1]");
        $g[$key]['sids'][$r['sid']] = 1;
        $g[$key]['from'] ??= $from; $g[$key]['to'] ??= $to;
    }
    $out = [];
    foreach ($g as $v) {
        $f = $v['from']; $t = $v['to'];
        $out[] = ['name' => $f[0] . ' > ' . $t[0], 'from' => $f[0], 'to' => $t[0], 'fromCity' => $f[1], 'toCity' => $t[1], 'n' => count($v['sids'])];
    }
    usort($out, fn($x, $y) => $y['n'] <=> $x['n']);
    return array_slice($out, 0, $limit);
}

function st_range(): array {
    $to = (string)($_GET['to'] ?? ''); $from = (string)($_GET['from'] ?? '');
    $okd = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4));
    $today = st_local()->format('Y-m-d');
    $days = (int)($_GET['days'] ?? 30);
    if ($okd($from) && $okd($to) && $from <= $to && strtotime($to) - strtotime($from) < 86400 * 400) return [$from, $to];
    $days = in_array($days, [1, 7, 30, 90, 365], true) ? $days : 30;
    return [date('Y-m-d', strtotime($today . ' -' . ($days - 1) . ' days')), $today];
}
function st_n(string $sql, array $p = []): int { return (int)(stq($sql, $p)->fetch(PDO::FETCH_NUM)[0] ?? 0); }

/** Cuenta de visitas distintas por nivel del embudo. $kind: '' (todo) | acc | exc | tr. $test: incluir pagos de prueba. */
function st_funnel(string $a, string $b, string $kind, bool $test): array {
    $kw = $kind !== '' ? ' AND k=?' : ''; $kp = $kind !== '' ? [$kind] : [];
    $tw = $test ? '' : " AND x NOT LIKE '%|test'";
    $base = [$a, $b];
    $v = st_n("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d BETWEEN ? AND ? AND t IN ('pv','dw','bo','st','se','sec','ph')" . ($kind !== '' ? ' AND k=?' : ''), [...$base, ...$kp]);
    $view = st_n("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d BETWEEN ? AND ? AND t='pv' AND k IN " . ($kind !== '' ? '(?)' : "('acc','exc','tr')"), [...$base, ...$kp]);
    if ($kind === 'tr') $view = st_n("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d BETWEEN ? AND ? AND t IN ('se','pv') AND k='tr'", $base);
    $bo = st_n("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d BETWEEN ? AND ? AND t='bo'$kw", [...$base, ...$kp]);
    $ct = st_n("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d BETWEEN ? AND ? AND t='st' AND s='contact'$kw", [...$base, ...$kp]);
    $go = st_n("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d BETWEEN ? AND ? AND t='st' AND s='go'$kw", [...$base, ...$kp]);
    $pd = st_n("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d BETWEEN ? AND ? AND t='pd'$kw$tw", [...$base, ...$kp]);
    // un nivel nunca puede ser mayor que el anterior (p. ej. un pago hecho por quien volvio otro dia)
    $lv = [$v, $view, $bo, $ct, $go, $pd];
    for ($n = 1; $n < 6; $n++) $lv[$n] = min($lv[$n], $lv[$n - 1]);
    return array_combine(ST_LEVELS, $lv);
}
function st_bookings(string $a, string $b, string $kind, bool $test): array {
    $kk = ['acc' => 'acc', 'exc' => 'exc', 'tr' => 'transfer'][$kind] ?? '';
    $w = "status='paid' AND SUBSTR(paid_at,1,10) BETWEEN ? AND ?" . ($kk ? ' AND kind=?' : '') . ($test ? '' : ' AND ' . SV_SQL_REAL);
    $p = [$a, $b]; if ($kk) $p[] = $kk;
    $r = q("SELECT COUNT(*) n, COALESCE(SUM(paid_c),0) rev, COALESCE(SUM(total_c),0) tot FROM bookings WHERE $w", $p)->fetch();
    return ['n' => (int)$r['n'], 'rev' => (int)$r['rev'] / 100, 'total' => (int)$r['tot'] / 100];
}
function st_catalog_names(): array {
    $o = ['acc' => [], 'exc' => [], 'tr' => []];
    try {
        $d = doc_all();
        foreach ($d['acc'] ?? [] as $r) { $o['acc'][$r['id']] = (string)($r['name'] ?? $r['id']); foreach ($r['units'] ?? [] as $un) $o['acc'][$r['id'] . '/' . ($un['id'] ?? '')] = ($r['name'] ?? '') . ' · ' . ($un['n'] ?? ''); }
        foreach ($d['exc'] ?? [] as $x) $o['exc'][$x['id']] = (string)($x['n'] ?? $x['id']);
        foreach ($d['fleet'] ?? [] as $f) $o['tr'][$f['id']] = (string)($f['n'] ?? $f['id']);
    } catch (Throwable $e) {}
    return $o;
}
function st_pct(float $a, float $b): ?float { return $b > 0 ? round(100 * $a / $b, 1) : null; }

function stats_data(): array {
    ensure_stats_schema();
    ensure_booking_schema();
    [$a, $b] = st_range();
    $kind = in_array($_GET['k'] ?? '', ['acc', 'exc', 'tr'], true) ? (string)$_GET['k'] : '';
    $test = !empty($_GET['test']);
    $span = (int)round((strtotime($b) - strtotime($a)) / 86400) + 1;
    $pb = date('Y-m-d', strtotime($a . ' -1 day')); $pa = date('Y-m-d', strtotime($pb . ' -' . ($span - 1) . ' days'));
    $names = st_catalog_names();
    $tw = $test ? '' : " AND x NOT LIKE '%|test'";
    $kw = $kind !== '' ? ' AND k=?' : ''; $kp = $kind !== '' ? [$kind] : [];

    $f = st_funnel($a, $b, $kind, $test); $fp = st_funnel($pa, $pb, $kind, $test);
    $bk = st_bookings($a, $b, $kind, $test); $bkp = st_bookings($pa, $pb, $kind, $test);
    $ct = st_n("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d BETWEEN ? AND ? AND t='ct'", [$a, $b]);
    $ctp = st_n("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d BETWEEN ? AND ? AND t='ct'", [$pa, $pb]);
    $views = st_n("SELECT COUNT(*) FROM st_ev WHERE d BETWEEN ? AND ? AND t='pv'$kw", [$a, $b, ...$kp]);
    $viewsp = st_n("SELECT COUNT(*) FROM st_ev WHERE d BETWEEN ? AND ? AND t='pv'$kw", [$pa, $pb, ...$kp]);

    // serie diaria
    $daily = [];
    for ($t = strtotime($a); $t <= strtotime($b); $t += 86400) $daily[date('Y-m-d', $t)] = ['d' => date('Y-m-d', $t), 'v' => 0, 'bo' => 0, 'paid' => 0, 'rev' => 0];
    foreach (stq("SELECT d, COUNT(DISTINCT sid) c FROM st_ev WHERE d BETWEEN ? AND ?" . ($kind !== '' ? ' AND k=?' : '') . ' GROUP BY d', [$a, $b, ...$kp])->fetchAll() as $r) if (isset($daily[$r['d']])) $daily[$r['d']]['v'] = (int)$r['c'];
    foreach (stq("SELECT d, COUNT(DISTINCT sid) c FROM st_ev WHERE d BETWEEN ? AND ? AND t='bo'$kw GROUP BY d", [$a, $b, ...$kp])->fetchAll() as $r) if (isset($daily[$r['d']])) $daily[$r['d']]['bo'] = (int)$r['c'];
    $kk = ['acc' => 'acc', 'exc' => 'exc', 'tr' => 'transfer'][$kind] ?? '';
    foreach (q("SELECT SUBSTR(paid_at,1,10) d, COUNT(*) c, COALESCE(SUM(paid_c),0) s FROM bookings WHERE status='paid' AND SUBSTR(paid_at,1,10) BETWEEN ? AND ?" . ($kk ? ' AND kind=?' : '') . ($test ? '' : ' AND ' . SV_SQL_REAL) . ' GROUP BY SUBSTR(paid_at,1,10)', [$a, $b, ...($kk ? [$kk] : [])])->fetchAll() as $r)
        if (isset($daily[$r['d']])) { $daily[$r['d']]['paid'] = (int)$r['c']; $daily[$r['d']]['rev'] = (int)$r['s'] / 100; }

    // fichas (alojamientos y excursiones): vistas, visitantes, tiempo, fotos, reservas
    $items = [];
    $get = function (string $k, string $i) use (&$items, $names) {
        $key = "$k|$i";
        if (!isset($items[$key])) $items[$key] = ['k' => $k, 'i' => $i, 'name' => $names[$k][$i] ?? $i, 'gone' => !isset($names[$k][$i]), 'views' => 0, 'vis' => 0, 'photos' => 0, 'bo' => 0, 'ct' => 0, 'go' => 0, 'paid' => 0, 'dw' => [], 'err' => 0];
        return $key;
    };
    $kin = $kind !== '' ? "('$kind')" : "('acc','exc','tr')";
    foreach (stq("SELECT k, i, COUNT(*) n, COUNT(DISTINCT sid) s FROM st_ev WHERE d BETWEEN ? AND ? AND t='pv' AND k IN $kin AND i<>'' GROUP BY k, i", [$a, $b])->fetchAll() as $r) { $x = $get($r['k'], $r['i']); $items[$x]['views'] = (int)$r['n']; $items[$x]['vis'] = (int)$r['s']; }
    foreach (stq("SELECT k, i, COUNT(DISTINCT sid) s FROM st_ev WHERE d BETWEEN ? AND ? AND t='ph' AND k IN $kin AND i<>'' GROUP BY k, i", [$a, $b])->fetchAll() as $r) { $x = $get($r['k'], $r['i']); $items[$x]['photos'] = (int)$r['s']; }
    foreach (stq("SELECT k, i, COUNT(DISTINCT sid) s FROM st_ev WHERE d BETWEEN ? AND ? AND t='bo' AND k IN $kin AND i<>'' GROUP BY k, i", [$a, $b])->fetchAll() as $r) { $x = $get($r['k'], $r['i']); $items[$x]['bo'] = (int)$r['s']; }
    foreach (stq("SELECT k, i, COUNT(DISTINCT sid) s FROM st_ev WHERE d BETWEEN ? AND ? AND t='st' AND s='contact' AND k IN $kin AND i<>'' GROUP BY k, i", [$a, $b])->fetchAll() as $r) { $x = $get($r['k'], $r['i']); $items[$x]['ct'] = (int)$r['s']; }
    foreach (stq("SELECT k, i, COUNT(DISTINCT sid) s FROM st_ev WHERE d BETWEEN ? AND ? AND t='st' AND s='go' AND k IN $kin AND i<>'' GROUP BY k, i", [$a, $b])->fetchAll() as $r) { $x = $get($r['k'], $r['i']); $items[$x]['go'] = (int)$r['s']; }
    foreach (stq("SELECT k, i, COUNT(DISTINCT sid) s FROM st_ev WHERE d BETWEEN ? AND ? AND t='pd' AND k IN $kin AND i<>''$tw GROUP BY k, i", [$a, $b])->fetchAll() as $r) { $x = $get($r['k'], $r['i']); $items[$x]['paid'] = (int)$r['s']; }
    foreach (stq("SELECT k, i, COUNT(DISTINCT sid) s FROM st_ev WHERE d BETWEEN ? AND ? AND t='er' AND k IN $kin AND i<>'' GROUP BY k, i", [$a, $b])->fetchAll() as $r) { $x = $get($r['k'], $r['i']); $items[$x]['err'] = (int)$r['s']; }
    $dwAll = [];
    foreach (stq("SELECT k, i, sid, SUM(v) s FROM st_ev WHERE d BETWEEN ? AND ? AND t='dw' AND k IN $kin AND i<>'' GROUP BY k, i, sid", [$a, $b])->fetchAll() as $r) {
        $x = $get($r['k'], $r['i']); $items[$x]['dw'][] = min(1800, (int)$r['s']); $dwAll[] = min(1800, (int)$r['s']);
    }
    $med = function (array $a): ?int { if (!$a) return null; sort($a); $n = count($a); return $n % 2 ? $a[intdiv($n, 2)] : (int)round(($a[$n / 2 - 1] + $a[$n / 2]) / 2); };
    foreach ($items as &$it) {
        $it['avg'] = $it['dw'] ? (int)round(array_sum($it['dw']) / count($it['dw'])) : null;
        $it['med'] = $med($it['dw']);
        $it['short'] = $it['dw'] ? round(100 * count(array_filter($it['dw'], fn($s) => $s < 10)) / count($it['dw'])) : null;
        $it['nd'] = count($it['dw']);
        unset($it['dw']);
        $it['conv'] = st_pct($it['paid'], $it['vis']); $it['bor'] = st_pct($it['bo'], $it['vis']);
    }
    unset($it);
    $items = array_values($items);
    usort($items, fn($x, $y) => [$y['vis'], $y['views']] <=> [$x['vis'], $x['views']]);
    $buckets = [['lt10', 0, 10], ['10_30', 10, 30], ['30_60', 30, 60], ['1_3m', 60, 180], ['gt3m', 180, 99999]];
    $dwell = ['n' => count($dwAll), 'med' => $med($dwAll), 'avg' => $dwAll ? (int)round(array_sum($dwAll) / count($dwAll)) : null, 'b' => []];
    foreach ($buckets as [$id, $lo, $hi]) $dwell['b'][] = ['id' => $id, 'n' => count(array_filter($dwAll, fn($s) => $s >= $lo && $s < $hi))];

    // apartamentos concretos (unidades)
    $units = [];
    foreach (stq("SELECT i, u, t, s, COUNT(DISTINCT sid) c FROM st_ev WHERE d BETWEEN ? AND ? AND k='acc' AND u<>'' AND ((t='bo') OR (t='st' AND s='go') OR (t='pd'$tw)) GROUP BY i, u, t, s", [$a, $b])->fetchAll() as $r) {
        $key = $r['i'] . '/' . $r['u'];
        $units[$key] ??= ['name' => $names['acc'][$key] ?? $key, 'bo' => 0, 'go' => 0, 'paid' => 0];
        if ($r['t'] === 'bo') $units[$key]['bo'] = (int)$r['c']; elseif ($r['t'] === 'pd') $units[$key]['paid'] = (int)$r['c']; else $units[$key]['go'] = (int)$r['c'];
    }
    $units = array_values($units); usort($units, fn($x, $y) => [$y['bo'], $y['paid']] <=> [$x['bo'], $x['paid']]); $units = array_slice($units, 0, 12);

    // donde se quedan y por que (visitas que abrieron la reserva)
    $lvl = []; // sid => nivel mas alto (1 bo, 2 contact, 3 go, 4 paid) y tipo
    foreach (stq("SELECT sid, t, s, k FROM st_ev WHERE d BETWEEN ? AND ? AND (t='bo' OR (t='st' AND s IN ('contact','go')) OR (t='pd'$tw))" . ($kind !== '' ? ' AND k=?' : '') . ' LIMIT 60000', [$a, $b, ...$kp])->fetchAll() as $r) {
        $n = $r['t'] === 'bo' ? 1 : ($r['t'] === 'pd' ? 4 : ($r['s'] === 'go' ? 3 : 2));
        if (!isset($lvl[$r['sid']]) || $lvl[$r['sid']]['n'] < $n) $lvl[$r['sid']] = ['n' => $n, 'k' => $r['k']];
    }
    $stop = ['bo' => 0, 'contact' => 0, 'go' => 0];
    $left = [];
    foreach ($lvl as $sid => $l) { if ($l['n'] === 1) { $stop['bo']++; $left[$sid] = 1; } elseif ($l['n'] === 2) { $stop['contact']++; $left[$sid] = 1; } elseif ($l['n'] === 3) { $stop['go']++; $left[$sid] = 1; } }
    $reasons = []; $withReason = [];
    foreach (stq("SELECT sid, s, COUNT(*) n FROM st_ev WHERE d BETWEEN ? AND ? AND t='er'" . ($kind !== '' ? ' AND k=?' : '') . ' GROUP BY sid, s LIMIT 60000', [$a, $b, ...$kp])->fetchAll() as $r) {
        $c = $r['s'] ?: 'other';
        $reasons[$c] ??= ['code' => $c, 'sessions' => 0, 'left' => 0, 'paid' => 0];
        $reasons[$c]['sessions']++;
        if (isset($lvl[$r['sid']]) && $lvl[$r['sid']]['n'] === 4) $reasons[$c]['paid']++;
        elseif (isset($left[$r['sid']])) { $reasons[$c]['left']++; $withReason[$r['sid']] = 1; }
    }
    // pagos rechazados por el banco o la pasarela
    $pf = st_n("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d BETWEEN ? AND ? AND t='pf'$tw" . ($kind !== '' ? ' AND k=?' : ''), [$a, $b, ...$kp]);
    $pfLeft = 0;
    if ($pf) {
        $paidSids = [];
        foreach ($lvl as $sid => $l) if ($l['n'] === 4) $paidSids[$sid] = 1;
        foreach (stq("SELECT DISTINCT sid FROM st_ev WHERE d BETWEEN ? AND ? AND t='pf'$tw" . ($kind !== '' ? ' AND k=?' : ''), [$a, $b, ...$kp])->fetchAll(PDO::FETCH_COLUMN) as $sid) if (!isset($paidSids[$sid])) { $pfLeft++; $withReason[$sid] = 1; }
        $reasons['pay_refused'] = ['code' => 'pay_refused', 'sessions' => $pf, 'left' => $pfLeft, 'paid' => $pf - $pfLeft];
    }
    $silent = 0; foreach ($left as $sid => $_) if (!isset($withReason[$sid])) $silent++;
    $reasons = array_values($reasons); usort($reasons, fn($x, $y) => [$y['left'], $y['sessions']] <=> [$x['left'], $x['sessions']]);

    // transferts
    $tr = ['routes' => [], 'kinds' => ['air' => 0, 'city' => 0], 'veh' => [], 'funnel' => []];
    $tr['routes'] = st_routes($a, $b);
    foreach (stq("SELECT s, COUNT(DISTINCT sid) c FROM st_ev WHERE d BETWEEN ? AND ? AND t='se' AND s IN ('air','city') GROUP BY s", [$a, $b])->fetchAll() as $r) $tr['kinds'][$r['s']] = (int)$r['c'];
    $tr['funnel'] = [
        'se' => st_n("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d BETWEEN ? AND ? AND t='se'", [$a, $b]),
        'bo' => st_n("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d BETWEEN ? AND ? AND t='bo' AND k='tr'", [$a, $b]),
        'pay' => st_n("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d BETWEEN ? AND ? AND t='st' AND s='pay' AND k='tr'", [$a, $b]),
        'go' => st_n("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d BETWEEN ? AND ? AND t='st' AND s='go' AND k='tr'", [$a, $b]),
        'paid' => st_n("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d BETWEEN ? AND ? AND t='pd' AND k='tr'$tw", [$a, $b]),
    ];
    for ($n = 1, $keys = array_keys($tr['funnel']); $n < count($keys); $n++) $tr['funnel'][$keys[$n]] = min($tr['funnel'][$keys[$n]], $tr['funnel'][$keys[$n - 1]]);
    foreach (stq("SELECT i, COUNT(DISTINCT sid) c FROM st_ev WHERE d BETWEEN ? AND ? AND t='bo' AND k='tr' AND i<>'' GROUP BY i ORDER BY c DESC", [$a, $b])->fetchAll() as $r) $tr['veh'][] = ['name' => $names['tr'][$r['i']] ?? $r['i'], 'n' => (int)$r['c']];
    $tr['far'] = st_n("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d BETWEEN ? AND ? AND t='er' AND s IN ('far','group')", [$a, $b]);

    // audiencia
    $aud = ['dev' => [], 'lg' => [], 'src' => []];
    foreach (['dev', 'lg', 'src'] as $col) {
        $vis = []; foreach (stq("SELECT $col c, COUNT(DISTINCT sid) n FROM st_ev WHERE d BETWEEN ? AND ?" . ($kind !== '' ? ' AND k=?' : '') . " GROUP BY $col", [$a, $b, ...$kp])->fetchAll() as $r) $vis[$r['c']] = (int)$r['n'];
        $paid = []; foreach (stq("SELECT $col c, COUNT(DISTINCT sid) n FROM st_ev WHERE d BETWEEN ? AND ? AND t='pd'$tw" . ($kind !== '' ? ' AND k=?' : '') . " GROUP BY $col", [$a, $b, ...$kp])->fetchAll() as $r) $paid[$r['c']] = (int)$r['n'];
        $bo = []; foreach (stq("SELECT $col c, COUNT(DISTINCT sid) n FROM st_ev WHERE d BETWEEN ? AND ? AND t='bo'" . ($kind !== '' ? ' AND k=?' : '') . " GROUP BY $col", [$a, $b, ...$kp])->fetchAll() as $r) $bo[$r['c']] = (int)$r['n'];
        foreach ($vis as $c => $n) $aud[$col][] = ['id' => $c ?: '?', 'v' => $n, 'bo' => $bo[$c] ?? 0, 'paid' => $paid[$c] ?? 0];
        usort($aud[$col], fn($x, $y) => $y['v'] <=> $x['v']);
    }
    // mapa de horas (semana x hora)
    $heat = array_fill(0, 7, array_fill(0, 24, 0));
    foreach (stq("SELECT d, h, COUNT(DISTINCT sid) c FROM st_ev WHERE d BETWEEN ? AND ?" . ($kind !== '' ? ' AND k=?' : '') . ' GROUP BY d, h', [$a, $b, ...$kp])->fetchAll() as $r) $heat[(int)date('N', strtotime($r['d'])) - 1][(int)$r['h']] += (int)$r['c'];
    // secciones de la portada alcanzadas y contactos
    $sec = []; foreach (stq("SELECT s, COUNT(DISTINCT sid) c FROM st_ev WHERE d BETWEEN ? AND ? AND t='sec' GROUP BY s", [$a, $b])->fetchAll() as $r) $sec[$r['s']] = (int)$r['c'];
    $ctw = []; foreach (stq("SELECT s, COUNT(DISTINCT sid) c FROM st_ev WHERE d BETWEEN ? AND ? AND t='ct' GROUP BY s", [$a, $b])->fetchAll() as $r) $ctw[$r['s']] = (int)$r['c'];
    $pages = []; foreach (stq("SELECT k, i, COUNT(*) n, COUNT(DISTINCT sid) s FROM st_ev WHERE d BETWEEN ? AND ? AND t='pv' AND k IN ('home','legal','pay') GROUP BY k, i ORDER BY n DESC LIMIT 12", [$a, $b])->fetchAll() as $r) $pages[] = ['k' => $r['k'], 'i' => $r['i'], 'n' => (int)$r['n'], 's' => (int)$r['s']];
    $firstDay = stq('SELECT MIN(d) m FROM st_ev')->fetch()['m'] ?? null;
    $anyTest = st_n("SELECT COUNT(*) FROM bookings WHERE NOT (" . SV_SQL_REAL . ")");

    return ['range' => [$a, $b], 'prev' => [$pa, $pb], 'kind' => $kind, 'test' => $test, 'anyTest' => $anyTest > 0, 'first' => $firstDay,
        'kpi' => ['visitors' => [$f['v'], $fp['v']], 'views' => [$views, $viewsp], 'bo' => [$f['bo'], $fp['bo']], 'paid' => [$bk['n'], $bkp['n']], 'rev' => [$bk['rev'], $bkp['rev']],
                  'conv' => [st_pct($f['paid'], $f['v']), st_pct($fp['paid'], $fp['v'])], 'contacts' => [$ct, $ctp], 'dwell' => $dwell['med']],
        'funnel' => $f, 'funnelPrev' => $fp, 'daily' => array_values($daily), 'items' => $items, 'units' => $units, 'dwell' => $dwell,
        'stop' => $stop + ['silent' => $silent, 'total' => array_sum($stop)], 'reasons' => $reasons, 'tr' => $tr, 'aud' => $aud, 'heat' => $heat, 'sec' => $sec, 'ct' => $ctw, 'pages' => $pages,
        'bookings' => $bk, 'real' => st_real($a, $b, $kind, $test), 'excl' => st_excluded($a, $b), 'since' => st_since(), 'now' => gmdate('c')];
}

/* ====================== Pagina ====================== */
function stats_page(array $u): never {
    $boot = json_encode(['role' => $u['role'], 'csrf' => csrf(), 'on' => stats_on(), 'site' => rtrim(public_base(), '/')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; connect-src 'self'; frame-ancestors " . frame_anc() . "; form-action 'self'; base-uri 'none'");
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Statistiques · Sabor Voyage</title>'
       . '<link rel="icon" href="/assets/logo-v2.png"><link rel="stylesheet" href="/assets/base.css?v=' . av('base.css') . '"><link rel="stylesheet" href="/assets/panel.css?v=' . av('panel.css') . '"><link rel="stylesheet" href="/assets/stats.css?v=' . av('stats.css') . '">' . ui_css() . '</head>'
       . '<body class="' . ui_body('pn-page st-page') . '">' . topbar($u, 'stats') . '<main class="st" id="st"><noscript>JavaScript est nécessaire pour afficher les statistiques.</noscript></main>'
       . '<script>window.STBOOT=' . $boot . ';</script><script src="/assets/stats.js?v=' . av('stats.js') . '"></script>' . adm_js() . '</body></html>';
    exit;
}


/* ====================== Exportación y diccionario de datos ====================== */

/** Diccionario: tabla => [columna => descripción]. Espejo de docs/DATA_DICTIONARY.md; sube ST_SCHEMA si cambia el sentido de una columna. */
function st_dictionary(): array {
    $pl = fn($p, $w) => ["{$p}_id" => "$w : identifiant stable du lieu (catalogue, g:<Google placeId> ou o:<OSM>) ; vide pour une adresse libre", "{$p}_src" => "$w : origine (catalog, google, osm, free)", "{$p}_name" => "$w : nom du lieu choisi (« Autre adresse » si saisie libre)", "{$p}_city" => "$w : ville", "{$p}_type" => "$w : type (air, rail, port, zone, hotel, site, sabor, addr)", "{$p}_lat" => "$w : latitude arrondie à 2 décimales (1 pour une adresse libre)", "{$p}_lng" => "$w : longitude, même arrondi"];
    return [
        'events' => ['id' => 'identifiant de ligne', 'sv' => 'version du schéma (1 = avant la v2)', 'd' => 'date locale Maroc AAAA-MM-JJ', 'h' => 'heure locale 0-23', 'sid' => 'identifiant de visite aléatoire (disparaît à la fermeture de l\'onglet)', 't' => 'type d\'événement : pv vue de page, dw temps passé, ph photos, sec section vue, bo début de réservation, st étape, er erreur (code), se recherche transfert, sy dates de séjour/excursion, ct contact, pd paiement réussi, pf paiement refusé', 'k' => 'famille : home, acc, exc, tr, legal, pay, other', 'i' => 'identifiant produit', 'u' => 'identifiant unité (appartement)', 's' => 'sous-type / code', 'v' => 'valeur numérique (secondes, nombre de personnes, montant MAD)', 'x' => 'détail court : trajet « lieu|ville > lieu|ville » ; sy « arrivée|départ|personnes »', 'dev' => 'm mobile, t tablette, d ordinateur', 'lg' => 'langue de la page', 'src' => 'source du trafic : direct, search, social, ads, email, other, site'],
        'transfer_searches' => array_merge(['id' => 'identifiant de ligne', 'sv' => 'version du schéma', 'd' => 'date locale', 'h' => 'heure locale', 'sid' => 'identifiant de visite aléatoire', 'kind' => 'air (aéroport) ou city (ville)', 'trip' => 'one (aller simple) ou ret (aller-retour)', 'pax' => 'passagers (9 = plus de 8)', 'travel_date' => 'date du trajet recherchée', 'return_date' => 'date du retour recherchée'], $pl('from', 'Départ'), $pl('to', 'Arrivée'), ['dev' => 'appareil', 'lg' => 'langue', 'src' => 'source du trafic']),
    ];
}
function st_export_tables(): array { return ['events' => 'st_ev', 'transfer_searches' => 'st_se']; }

/** GET /stats/export?table=events|transfer_searches|all&format=csv|json&days=…|from=…&to=… — lignes anonymes, sans aucune donnée personnelle. */
function stats_export(): never {
    ensure_stats_schema();
    [$a, $b] = st_range();
    $tables = st_export_tables(); $dict = st_dictionary();
    $want = (string)($_GET['table'] ?? 'all');
    $pick = $want === 'all' ? array_keys($tables) : (isset($tables[$want]) ? [$want] : []);
    if (!$pick) json_out(['error' => 'table'], 400);
    $json = ($_GET['format'] ?? 'csv') === 'json';
    $fetch = function (string $name) use ($tables, $dict, $a, $b) {
        $cols = array_keys($dict[$name]);
        return [$cols, stq('SELECT ' . implode(',', $cols) . ' FROM ' . $tables[$name] . ' WHERE d BETWEEN ? AND ? ORDER BY id', [$a, $b])];
    };
    $fn = "sabor-voyage-$want-$a-$b";
    header('Cache-Control: no-store');
    if ($json) {
        header('Content-Type: application/json; charset=utf-8'); header("Content-Disposition: attachment; filename=\"$fn.json\"");
        echo '{"schema_version":' . ST_SCHEMA . ',"exported_at":' . json_encode(gmdate('c')) . ',"timezone":"Africa/Casablanca","range":["' . $a . '","' . $b . '"],"tables":{';
        $first = true;
        foreach ($pick as $name) {
            [$cols, $st] = $fetch($name);
            echo ($first ? '' : ',') . json_encode($name) . ':{"columns":' . json_encode($dict[$name], JSON_UNESCAPED_UNICODE) . ',"rows":[';
            $first = false; $f2 = true;
            while ($r = $st->fetch(PDO::FETCH_ASSOC)) { echo ($f2 ? '' : ',') . json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); $f2 = false; }
            echo ']}';
        }
        echo '}}'; exit;
    }
    if (count($pick) > 1) json_out(['error' => 'csv_one_table'], 400);
    header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename=\"$fn.csv\"");
    [$cols, $st] = $fetch($pick[0]);
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); // BOM : Excel lit bien l'UTF-8
    fputcsv($o, $cols);
    $safe = fn($v) => is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false && !is_numeric($v) ? "'" . $v : $v; // contre l'injection de formules Excel
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) fputcsv($o, array_map($safe, array_values($r)));
    fclose($o); exit;
}
/* ====================== Real vs. busquedas (cifras del servidor, nunca del navegador) ====================== */

/** Columna bookings.done_at : fecha en que el servicio se marcó como realizado (NULL = aún no). No cambia el estado de pago. */
function ensure_done_column(): void {
    static $ok = false; if ($ok) return; $ok = true;
    ensure_test_column();
    try { db()->query('SELECT done_at FROM bookings LIMIT 1'); } catch (Throwable $e) {
        try { db()->exec('ALTER TABLE bookings ADD COLUMN done_at VARCHAR(19) NULL'); } catch (Throwable $e2) {}
    }
}
/**
 * Tres bloques a partir de bookings (verificado con Payzone), sin eventos de track.js, y sin pruebas (sandbox) salvo que se pidan:
 *  - paid:      reservas pagadas (status paid) con dinero cobrado, ingreso neto, por tipo, descuentos de promo, últimas.
 *  - closed:    servicios realizados (done_at), cancelados (pendientes de reembolso) y reembolsados (importe devuelto).
 *  - searches:  visitas con búsqueda/inicio de reserva sin ningún pago real, intentos de pago abandonados, y conversión búsqueda → pago real.
 */
function st_real(string $a, string $b, string $kind, bool $test): array {
    ensure_done_column();
    $kk = ['acc' => 'acc', 'exc' => 'exc', 'tr' => 'transfer'][$kind] ?? '';
    $sb = $test ? '' : ' AND ' . SV_SQL_REAL;
    $kw = $kk ? ' AND kind=?' : ''; $kp = $kk ? [$kk] : [];
    $money = fn($c) => (int)$c / 100;
    $base = "SUBSTR(paid_at,1,10) BETWEEN ? AND ? AND paid_c>0$sb$kw";
    $pr = [$a, $b, ...$kp];
    // por estado final
    $by = [];
    foreach (q("SELECT status, COUNT(*) n, COALESCE(SUM(paid_c),0) paid, COALESCE(SUM(refunded_c),0) ref, SUM(CASE WHEN done_at IS NOT NULL THEN 1 ELSE 0 END) done, COALESCE(SUM(CASE WHEN done_at IS NOT NULL THEN paid_c-refunded_c ELSE 0 END),0) done_c FROM bookings WHERE $base GROUP BY status", $pr)->fetchAll() as $r) $by[$r['status']] = $r;
    $g = fn($st, $f) => (int)($by[$st][$f] ?? 0);
    $paidN = $g('paid', 'n'); $paidC = $g('paid', 'paid') - $g('paid', 'ref');
    // por tipo (solo las pagadas vigentes)
    $kinds = [];
    foreach (q("SELECT kind, COUNT(*) n, COALESCE(SUM(paid_c-refunded_c),0) c FROM bookings WHERE status='paid' AND $base GROUP BY kind", $pr)->fetchAll() as $r) $kinds[$r['kind']] = ['n' => (int)$r['n'], 'amount' => $money($r['c'])];
    $pm = q("SELECT COUNT(*) n, COALESCE(SUM(promo_c),0) c FROM bookings WHERE status='paid' AND promo_code<>'' AND $base", $pr)->fetch();
    $last = [];
    foreach (q("SELECT ref, kind, item_label, starts_on, paid_c, refunded_c, promo_code, promo_c, status, done_at, SUBSTR(paid_at,1,10) pd, gateway FROM bookings WHERE $base ORDER BY paid_at DESC LIMIT 8", $pr)->fetchAll() as $r)
        $last[] = ['ref' => $r['ref'], 'kind' => $r['kind'], 'label' => $r['item_label'], 'on' => $r['starts_on'], 'amount' => $money((int)$r['paid_c'] - (int)$r['refunded_c']), 'promo' => $r['promo_code'], 'disc' => $money($r['promo_c'] ?? 0), 'status' => $r['status'], 'done' => $r['done_at'] !== null, 'paid_on' => $r['pd'], 'test' => $r['gateway'] === 'sandbox'];
    // búsquedas: visitas que buscaron o empezaron a reservar
    $tk = $kind !== '' ? ' AND k=?' : '';
    $kpe = $kind !== '' ? [$kind] : [];
    $intent = st_n("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d BETWEEN ? AND ? AND t IN ('se','bo')$tk", [$a, $b, ...$kpe]);
    $paidSids = st_n("SELECT COUNT(DISTINCT e.sid) FROM st_ev e WHERE e.d BETWEEN ? AND ? AND e.t IN ('se','bo')$tk AND e.sid IN (SELECT sid FROM st_bk bk JOIN bookings b ON b.ref=bk.ref WHERE b.paid_c>0" . ($test ? '' : ' AND ' . sql_real('b')) . ')', [$a, $b, ...$kpe]);
    $aband = [];
    foreach (q("SELECT status, COUNT(*) n FROM bookings WHERE status IN ('pending','failed','expired') AND SUBSTR(created_at,1,10) BETWEEN ? AND ?$sb$kw GROUP BY status", $pr)->fetchAll() as $r) $aband[$r['status']] = (int)$r['n'];
    $realN = array_sum(array_map(fn($r) => (int)$r['n'], $by));
    // conversión: si una visita no cuenta (equipo o antes de la fecha de inicio), su pago tampoco; los importes de arriba no cambian
    $since = st_since();
    $cntN = max(0, $realN - (int)q("SELECT COUNT(*) n FROM bookings WHERE $base AND (ref IN (SELECT ref FROM st_bk WHERE sid IN (SELECT sid FROM st_ex)) OR SUBSTR(paid_at,1,10) < ?)", [...$pr, $since])->fetch()['n']);
    return [
        'paid' => ['n' => $paidN, 'amount' => $money($paidC), 'done' => $g('paid', 'done'), 'kinds' => $kinds, 'promo_n' => (int)$pm['n'], 'promo_amount' => $money($pm['c']), 'last' => $last],
        'closed' => ['done_n' => $g('paid', 'done'), 'done_amount' => $money($g('paid', 'done_c')),
                     'cancelled_n' => $g('cancelled', 'n'), 'to_refund' => $money($g('cancelled', 'paid') - $g('cancelled', 'ref')),
                     'refunded_n' => $g('refunded', 'n'), 'refunded_amount' => $money($g('refunded', 'ref'))],
        'searches' => ['sessions' => $intent, 'without_payment' => max(0, $intent - $paidSids), 'abandoned' => $aband, 'real' => $realN, 'conversion' => $intent ? round(100 * min($cntN, $intent) / $intent, 1) : 0.0],
        'split' => (function () use ($a, $b, $kk, $test, $money) { $m = money_split($a, $b, $kk, $test); return ['payzone' => $money($m['payzone']), 'outside' => $money($m['outside']), 'hand' => array_map($money, $m['hand']), 'hand_n' => $m['hand_n'], 'other_online' => $money($m['other_online']), 'ext' => $money($m['ext']['sold']), 'ext_n' => $m['ext']['sold_n']]; })(),
        'currency' => 'MAD',
    ];
}
