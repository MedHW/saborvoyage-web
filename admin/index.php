<?php
declare(strict_types=1);
require __DIR__ . '/src/lib.php';
require __DIR__ . '/src/views.php';
require __DIR__ . '/src/booking.php';
require __DIR__ . '/src/pay.php';
require __DIR__ . '/src/resa_views.php';

if (!is_file(__DIR__ . '/config.local.php')) { header('Location: /install.php'); exit; }

$path = '/' . trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/', '/');
$method = $_SERVER['REQUEST_METHOD'];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
start_session();

/* ---------- API publica (solo lectura, para saborvoyage.com) ---------- */
if ($path === '/api/catalogue') {
    $allowed = array_map('trim', explode(',', cfg()['cors'] ?? 'https://saborvoyage.com,https://www.saborvoyage.com'));
    if ($origin && in_array($origin, $allowed, true)) { header("Access-Control-Allow-Origin: $origin"); header('Vary: Origin'); }
    header('Cache-Control: public, max-age=60');
    $d = catalogue();
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit;
}

/* ---------- API publica: distancia por carretera para elegir el tramo de precio de los transfers ----------
   Solo responde si en el admin esta activada la «distance réelle par la route» y hay clave en config.local.php
   ('ors_key' de openrouteservice o 'google_key' de Google Routes). La clave nunca sale del servidor.
   Respuesta: {km, min, src}. Resultados en cache para no pagar dos veces el mismo trayecto. */
if ($path === '/api/distance') {
    $allowed = array_map('trim', explode(',', cfg()['cors'] ?? 'https://saborvoyage.com,https://www.saborvoyage.com'));
    if ($origin && in_array($origin, $allowed, true)) { header("Access-Control-Allow-Origin: $origin"); header('Vary: Origin'); }
    $conf = doc_get('tarif', 'conf') ?? [];
    if (empty($conf['road'])) json_out(['error' => 'off'], 503);
    $pt = function (string $k): ?array {
        $v = explode(',', (string)($_GET[$k] ?? ''));
        if (count($v) !== 2 || !is_numeric($v[0]) || !is_numeric($v[1])) return null;
        $la = round((float)$v[0], 4); $ln = round((float)$v[1], 4);
        /* Marruecos y alrededores: evita usar la clave para cualquier otro sitio del mundo */
        return ($la > 20 && $la < 37 && $ln > -18 && $ln < 0) ? [$la, $ln] : null;
    };
    $a = $pt('a'); $b = $pt('b');
    if (!$a || !$b) json_out(['error' => 'coords'], 400);
    db()->exec('CREATE TABLE IF NOT EXISTS dist_cache (k VARCHAR(64) NOT NULL PRIMARY KEY, km INT NOT NULL, mins INT NOT NULL, src VARCHAR(8) NOT NULL, ts VARCHAR(19) NOT NULL)');
    $key = implode(',', [...$a, ...$b]);
    $hit = q('SELECT km, mins, src FROM dist_cache WHERE k=?', [$key])->fetch();
    if ($hit) { header('Cache-Control: public, max-age=86400'); json_out(['km' => (int)$hit['km'], 'min' => (int)$hit['mins'], 'src' => $hit['src']]); }
    /* tope de llamadas de pago por dia (config 'distance_daily', 300 por defecto) */
    $today = gmdate('Y-m-d');
    $n = (int)(q('SELECT COUNT(*) c FROM dist_cache WHERE ts LIKE ?', [$today . '%'])->fetch()['c'] ?? 0);
    if ($n >= (int)(cfg()['distance_daily'] ?? 300)) json_out(['error' => 'quota'], 503);
    $c = cfg(); $res = null;
    $http = function (string $url, ?string $body, array $hdr): ?array {
        $ctx = stream_context_create(['http' => ['method' => $body === null ? 'GET' : 'POST', 'header' => implode("\r\n", $hdr), 'content' => $body ?? '', 'timeout' => 6, 'ignore_errors' => true]]);
        $r = @file_get_contents($url, false, $ctx);
        $j = $r ? json_decode($r, true) : null;
        return is_array($j) ? $j : null;
    };
    if (!empty($c['google_key'])) {
        $j = $http('https://routes.googleapis.com/directions/v2:computeRoutes', json_encode([
            'origin' => ['location' => ['latLng' => ['latitude' => $a[0], 'longitude' => $a[1]]]],
            'destination' => ['location' => ['latLng' => ['latitude' => $b[0], 'longitude' => $b[1]]]],
            'travelMode' => 'DRIVE']), ['Content-Type: application/json', 'X-Goog-Api-Key: ' . $c['google_key'], 'X-Goog-FieldMask: routes.distanceMeters,routes.duration']);
        $r0 = $j['routes'][0] ?? null;
        if ($r0) $res = [(int)round(($r0['distanceMeters'] ?? 0) / 1000), (int)round(((int)($r0['duration'] ?? 0)) / 60), 'google'];
    } elseif (!empty($c['ors_key'])) {
        $j = $http('https://api.openrouteservice.org/v2/directions/driving-car?api_key=' . rawurlencode($c['ors_key']) . "&start={$a[1]},{$a[0]}&end={$b[1]},{$b[0]}", null, ['Accept: application/json']);
        $s = $j['features'][0]['properties']['summary'] ?? null;
        if ($s) $res = [(int)round(($s['distance'] ?? 0) / 1000), (int)round(($s['duration'] ?? 0) / 60), 'ors'];
    }
    if (!$res || $res[0] <= 0) json_out(['error' => 'route'], 502);
    q('INSERT INTO dist_cache (k, km, mins, src, ts) VALUES (?,?,?,?,?)', [$key, $res[0], $res[1], $res[2], gmdate('Y-m-d H:i:s')]);
    json_out(['km' => $res[0], 'min' => $res[1], 'src' => $res[2]]);
}

/* ---------- Reservas y pago (publico; el navegador solo inicia y consulta, la pasarela confirma) ---------- */
function public_cors(string $methods = 'GET, POST, OPTIONS'): void {
    global $origin, $method;
    $allowed = array_map('trim', explode(',', cfg()['cors'] ?? 'https://saborvoyage.com,https://www.saborvoyage.com'));
    if ($origin && in_array($origin, $allowed, true)) { header("Access-Control-Allow-Origin: $origin"); header('Vary: Origin'); header("Access-Control-Allow-Methods: $methods"); header('Access-Control-Allow-Headers: Content-Type'); }
    if ($method === 'OPTIONS') { http_response_code(204); exit; }
}
function book_json_in(): array {
    $raw = file_get_contents('php://input');
    $d = strlen($raw) < 20000 ? json_decode($raw, true) : null;
    if (!is_array($d)) json_out(['error' => 'json'], 400);
    return $d;
}
function book_fail(BookingError $e): never { json_out(['error' => $e->getMessage()] + $e->extra, $e->http); }

if ($path === '/api/booking' && in_array($method, ['POST', 'OPTIONS'], true)) {
    public_cors('POST, OPTIONS');
    try { json_out(booking_create(book_json_in())); } catch (BookingError $e) { book_fail($e); }
}
if (preg_match('#^/api/booking/(SV-[A-Z0-9]{7})(/pay)?$#', $path, $m)) {
    public_cors();
    ensure_booking_schema();
    $b = booking_get($m[1]);
    if (!$b || !hash_equals(book_k($b['ref']), (string)($_GET['k'] ?? ''))) json_out(['error' => 'introuvable'], 404);
    if (!empty($m[2]) && $method === 'POST') {
        try { json_out(booking_retry($b)); } catch (BookingError $e) { book_fail($e); } catch (Throwable $e) { json_out(['error' => 'gateway'], 502); }
    }
    $st = booking_view_status($b);
    if ($st === 'pending') { try { booking_reconcile($b); $b = booking_get($b['ref']); $st = booking_view_status($b); } catch (Throwable $e) {} }
    json_out(['ref' => $b['ref'], 'status' => $st, 'kind' => $b['kind'], 'label' => $b['item_label'], 'name' => $b['customer_name'], 'email' => $b['email'],
              'total' => $b['total_c'] / 100, 'paid' => $b['paid_c'] / 100, 'balance' => ($b['paid_c'] ? $b['total_c'] - $b['paid_c'] : 0) / 100, 'due' => $b['due_c'] / 100,
              'test' => $b['gateway'] === 'sandbox', 'starts' => $b['starts_on'], 'ends' => $b['ends_on']]);
}
/* Notificacion servidor-a-servidor de Payzone: el cuerpo NO se cree, solo sirve para saber que reserva consultar */
if ($path === '/pay/notify/payzone' && $method === 'POST') {
    ensure_booking_schema();
    $j = json_decode((string)file_get_contents('php://input'), true);
    $tok = is_array($j) ? (string)($j['merchantToken'] ?? $j['paymentToken'] ?? '') : '';
    $cd = is_array($j) ? explode('|', (string)($j['ctrlCustomData'] ?? '')) : [];
    $b = $tok !== '' ? q('SELECT * FROM bookings WHERE gw_token=?', [$tok])->fetch() : null;
    if (!$b && count($cd) === 2 && hash_equals(book_k($cd[0]), $cd[1])) $b = q('SELECT * FROM bookings WHERE ref=?', [$cd[0]])->fetch();
    if (!$b) json_out(['status' => 'KO', 'message' => 'unknown'], 404);
    $b['d'] = json_decode((string)$b['details'], true) ?: [];
    $r = gw_status($b);
    if ($r === null) json_out(['status' => 'KO', 'message' => 'status unavailable'], 503); // no 2xx: Payzone lo considera no notificado y reintenta
    booking_apply_result($b, $r);
    json_out(['status' => 'OK']);
}
/* Vuelta del navegador desde la pasarela: nunca cambia el estado por si misma; se consulta a la pasarela y se redirige a la web */
if (preg_match('#^/pay/return/(SV-[A-Z0-9]{7})$#', $path, $m)) {
    ensure_booking_schema();
    $b = booking_get($m[1]);
    if (!$b || !hash_equals(book_k($b['ref']), (string)($_GET['k'] ?? ''))) { http_response_code(404); exit('Introuvable'); }
    try { booking_reconcile($b); } catch (Throwable $e) {}
    header('Location: ' . public_base() . '/#paiement/' . $b['ref'] . '/' . book_k($b['ref']), true, 302); exit;
}
/* Pagina de pago SIMULADA (solo si la pasarela configurada es 'sandbox') */
if ($path === '/pay/sandbox') {
    ensure_booking_schema();
    if (pay_cfg()['gateway'] !== 'sandbox') { http_response_code(404); exit('Introuvable'); }
    $b = booking_get((string)($_GET['ref'] ?? $_POST['ref'] ?? ''));
    if (!$b || !hash_equals(book_k($b['ref']), (string)($_GET['k'] ?? $_POST['k'] ?? ''))) { http_response_code(404); exit('Introuvable'); }
    if ($method === 'POST' && in_array($_POST['res'] ?? '', ['success', 'fail', 'cancel'], true)) {
        gw_sandbox_record($b, $_POST['res']);
        $b = booking_get($b['ref']);
        booking_apply_result($b, gw_status($b)); // el mismo camino que la notificacion real
        header('Location: ' . gw_return_url($b, $_POST['res']), true, 302); exit;
    }
    sandbox_page($b);
}
/* Calendario iCal publico (lo leen Airbnb, Booking u otros): solo fechas bloqueadas a mano o por reservas de la web */
if (preg_match('#^/ical/(.+)-(u[0-9a-z]*)\.ics$#', $path, $m)) {
    $c = doc_get('cal', $m[1] . '--' . $m[2]);
    if ($c === null) { http_response_code(404); exit('Not found'); }
    $z = fn($d) => str_replace('-', '', $d); $st = gmdate('Ymd\THis\Z');
    $o = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Sabor Voyages//FR', 'CALSCALE:GREGORIAN'];
    foreach ($c['blocks'] ?? [] as $i => $k) if (in_array($k['src'] ?? '', ['manuel', 'site'], true))
        array_push($o, 'BEGIN:VEVENT', 'UID:' . $m[1] . '-' . $m[2] . '-' . $z($k['a']) . '-' . $i . '@saborvoyage.com', 'DTSTAMP:' . $st, 'DTSTART;VALUE=DATE:' . $z($k['a']), 'DTEND;VALUE=DATE:' . $z($k['b']), 'SUMMARY:Sabor Voyages - indisponible', 'END:VEVENT');
    $o[] = 'END:VCALENDAR';
    header('Content-Type: text/calendar; charset=utf-8'); header('Cache-Control: public, max-age=300');
    echo implode("\r\n", $o) . "\r\n"; exit;
}

/* Recherche d'adresses avec Google Places (New), clé uniquement sur le serveur.
   Activée seulement si 'google_key' est dans config.local.php ET si l'admin choisit Google (tarif/conf places).
   Tope diario de llamadas a Google: config 'places_daily' (500 por defecto); caché en places_cache. */
if ($path === '/api/places' || $path === '/api/place') {
    $allowed = array_map('trim', explode(',', cfg()['cors'] ?? 'https://saborvoyage.com,https://www.saborvoyage.com'));
    if ($origin && in_array($origin, $allowed, true)) { header("Access-Control-Allow-Origin: $origin"); header('Vary: Origin'); }
    $c = cfg(); $conf = doc_get('tarif', 'conf') ?? [];
    if (empty($c['google_key']) || ($conf['places'] ?? '') !== 'google') json_out(['error' => 'off'], 503);
    $sess = preg_replace('/[^A-Za-z0-9-]/', '', (string)($_GET['s'] ?? ''));
    db()->exec('CREATE TABLE IF NOT EXISTS places_cache (k VARCHAR(190) NOT NULL PRIMARY KEY, v TEXT NOT NULL, ts VARCHAR(19) NOT NULL)');
    db()->exec('CREATE TABLE IF NOT EXISTS places_use (d VARCHAR(10) NOT NULL PRIMARY KEY, n INT NOT NULL)');
    $get = function (string $k, int $days) { $r = q('SELECT v, ts FROM places_cache WHERE k=?', [$k])->fetch();
        return ($r && strtotime($r['ts'] . ' UTC') > time() - $days * 86400) ? json_decode($r['v'], true) : null; };
    $put = function (string $k, $v) { q('DELETE FROM places_cache WHERE k=?', [$k]); q('INSERT INTO places_cache (k, v, ts) VALUES (?,?,?)', [$k, json_encode($v), gmdate('Y-m-d H:i:s')]); };
    $spend = function () use ($c) { $d = gmdate('Y-m-d'); $r = q('SELECT n FROM places_use WHERE d=?', [$d])->fetch();
        $n = (int)($r['n'] ?? 0); if ($n >= (int)($c['places_daily'] ?? 500)) json_out(['error' => 'quota'], 503);
        if ($r) q('UPDATE places_use SET n=n+1 WHERE d=?', [$d]); else q('INSERT INTO places_use (d, n) VALUES (?,1)', [$d]); };
    $http = function (string $url, ?string $body, string $mask) use ($c): ?array {
        $hdr = ['Content-Type: application/json', 'X-Goog-Api-Key: ' . $c['google_key'], 'X-Goog-FieldMask: ' . $mask];
        $ctx = stream_context_create(['http' => ['method' => $body === null ? 'GET' : 'POST', 'header' => implode("\r\n", $hdr), 'content' => $body ?? '', 'timeout' => 5, 'ignore_errors' => true]]);
        $r = @file_get_contents($url, false, $ctx); $j = $r ? json_decode($r, true) : null; return is_array($j) ? $j : null; };
    if ($path === '/api/places') {
        $qq = trim(mb_substr((string)($_GET['q'] ?? ''), 0, 120));
        if (mb_strlen($qq) < 3) json_out(['r' => []]);
        $la = (float)($_GET['lat'] ?? 0); $ln = (float)($_GET['lng'] ?? 0);
        $near = ($la > 20 && $la < 37 && $ln > -18 && $ln < 0) ? [round($la, 1), round($ln, 1)] : null;
        $key = 'a|' . mb_strtolower($qq) . '|' . ($near ? implode(',', $near) : '');
        if (($hit = $get($key, 7)) !== null) json_out(['r' => $hit]);
        $spend();
        $body = ['input' => $qq, 'includedRegionCodes' => ['ma'], 'languageCode' => 'fr'];
        if ($sess) $body['sessionToken'] = $sess;
        if ($near) $body['locationBias'] = ['circle' => ['center' => ['latitude' => $near[0], 'longitude' => $near[1]], 'radius' => 50000.0]];
        $j = $http('https://places.googleapis.com/v1/places:autocomplete', json_encode($body), 'suggestions.placePrediction.placeId,suggestions.placePrediction.structuredFormat,suggestions.placePrediction.types');
        if ($j === null || isset($j['error'])) json_out(['error' => 'google'], 502);
        $out = [];
        foreach ($j['suggestions'] ?? [] as $sg) { $p = $sg['placePrediction'] ?? null; if (!$p || empty($p['placeId'])) continue;
            $sec = (string)($p['structuredFormat']['secondaryText']['text'] ?? '');
            $parts = array_values(array_filter(array_map('trim', explode(',', $sec)), fn($x) => $x !== '' && !preg_match('/^(maroc|morocco|المغرب)$/iu', $x)));
            $t = $p['types'] ?? [];
            $out[] = ['id' => 'g:' . $p['placeId'], 'name' => (string)($p['structuredFormat']['mainText']['text'] ?? ''), 'sub' => implode(' · ', $parts),
                'city' => $parts ? end($parts) : 'Maroc', 'type' => array_intersect($t, ['lodging', 'hotel', 'guest_house', 'bed_and_breakfast', 'resort_hotel']) ? 'hotel' : 'addr'];
            if (count($out) >= 6) break; }
        $put($key, $out); json_out(['r' => $out]);
    }
    $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($_GET['id'] ?? ''));
    if ($id === '') json_out(['error' => 'id'], 400);
    if (($hit = $get('d|' . $id, 30)) !== null) json_out($hit);
    $spend();
    $j = $http('https://places.googleapis.com/v1/places/' . $id . '?languageCode=fr' . ($sess ? '&sessionToken=' . $sess : ''), null, 'location,addressComponents');
    $loc = $j['location'] ?? null;
    if (!$loc) json_out(['error' => 'google'], 502);
    $city = '';
    foreach ($j['addressComponents'] ?? [] as $ac) if (array_intersect($ac['types'] ?? [], ['locality', 'administrative_area_level_2'])) { $city = (string)($ac['longText'] ?? ''); break; }
    $res = ['lat' => round((float)$loc['latitude'], 6), 'lng' => round((float)$loc['longitude'], 6), 'city' => $city];
    $put('d|' . $id, $res); json_out($res);
}

/* ---------- Login ---------- */
if ($path === '/login' && $method === 'POST') {
    if (!csrf_ok($_POST['csrf'] ?? null)) login_page('Session expirée, réessayez.');
    $un = mb_strtolower(trim((string)($_POST['username'] ?? '')));
    if (throttled($un)) { audit('login_bloque', null, '', $un); login_page('Trop de tentatives. Patientez 15 minutes.', $un); }
    $u = q('SELECT * FROM users WHERE username=? AND active=1', [$un])->fetch();
    // mismo coste aunque el usuario no exista (evita enumerar usuarios)
    $ok = password_verify((string)($_POST['password'] ?? ''), $u['pass_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuF4xYzJ9o6c6l7Z8y1Qb5v5l3k1m1m1m');
    if (!$u || !$ok) { note_attempt($un, false); audit('login_echec', null, '', $un); usleep(400000); login_page('Utilisateur ou mot de passe incorrect.', $un); }
    session_regenerate_id(true);
    $_SESSION['pre'] = (int)$u['id']; $_SESSION['pre_t'] = time(); unset($_SESSION['uid'], $_SESSION['full']);
    if ($u['totp_secret'] === '') { $s = b32_enc(random_bytes(20)); q('UPDATE users SET totp_secret=? WHERE id=?', [$s, $u['id']]); }
    header('Location: /login/2fa'); exit;
}
if ($path === '/login/2fa') {
    $u = !empty($_SESSION['pre']) && time() - ($_SESSION['pre_t'] ?? 0) < 600 ? q('SELECT * FROM users WHERE id=? AND active=1', [$_SESSION['pre']])->fetch() : null;
    if (!$u) { header('Location: /login'); exit; }
    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) totp_page($u, 'Session expirée.');
        if (throttled($u['username'])) totp_page($u, 'Trop de tentatives. Patientez 15 minutes.');
        $step = totp_check($u['totp_secret'], (string)($_POST['code'] ?? ''), (int)$u['totp_last']);
        if ($step === null) { note_attempt($u['username'], false); audit('2fa_echec', $u); totp_page($u, 'Code incorrect.'); }
        q('UPDATE users SET totp_ok=1, totp_last=?, last_login=? WHERE id=?', [$step, gmdate('Y-m-d H:i:s'), $u['id']]);
        note_attempt($u['username'], true);
        session_regenerate_id(true);
        unset($_SESSION['pre']);
        $_SESSION['uid'] = (int)$u['id']; $_SESSION['full'] = 1; $_SESSION['seen'] = time();
        audit('login', $u);
        header('Location: /'); exit;
    }
    totp_page($u);
}
if ($path === '/logout') {
    $u = me(); if ($u) audit('logout', $u);
    $_SESSION = []; session_destroy(); header('Location: /login'); exit;
}
if ($path === '/login') { if (me()) { header('Location: /'); exit; } login_page(); }

/* ---------- Todo lo demas exige sesion ---------- */
$u = me();
if (!$u) {
    if (str_starts_with($path, '/api/')) json_out(['error' => 'auth'], 401);
    header('Location: /login'); exit;
}

if ($path === '/') panel_page($u);

/* ---------- API privada ---------- */
if (str_starts_with($path, '/api/')) {
    if ($method !== 'GET' && !csrf_ok($_SERVER['HTTP_X_CSRF'] ?? null)) json_out(['error' => 'csrf'], 403);
    if ($method !== 'GET' && !can_edit($u)) json_out(['error' => 'lecture seule'], 403);

    if (preg_match('#^/api/doc/([a-z]+)/([a-z0-9_-]{1,64})$#i', $path, $m)) {
        [, $kind, $id] = $m;
        if (!in_array($kind, KINDS, true)) json_out(['error' => 'kind'], 400);
        $old = doc_get($kind, $id);
        if ($method === 'PUT') {
            $raw = file_get_contents('php://input');
            if (strlen($raw) > 600000) json_out(['error' => 'trop gros'], 413);
            $d = json_decode($raw, true);
            if (!is_array($d)) json_out(['error' => 'json'], 400);
            unset($d['id']);
            if (!in_array($kind, ['site', 'cal'], true) && !is_string($d['n'] ?? $d['name'] ?? null)) { /* tarif/loc admiten otras formas */ }
            doc_put($kind, $id, $d, $u['username']);
            audit($old === null ? 'creation' : 'modification', $u, $kind, $id, diff_summary($old, $d));
            json_out(['ok' => true]);
        }
        if ($method === 'DELETE') {
            doc_del($kind, $id);
            audit('suppression', $u, $kind, $id, 'Suppression');
            json_out(['ok' => true]);
        }
        json_out(['error' => 'method'], 405);
    }
    if ($path === '/api/upload' && $method === 'POST') {
        $f = $_FILES['file'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 8_000_000) json_out(['error' => 'fichier'], 400);
        $info = @getimagesize($f['tmp_name']);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) json_out(['error' => 'type'], 400);
        $im = @imagecreatefromstring(file_get_contents($f['tmp_name']));
        if (!$im) json_out(['error' => 'image'], 400);
        // re-codifica: elimina metadatos y cualquier carga oculta
        $w = imagesx($im); $hh = imagesy($im); $k = min(1, 1800 / max($w, $hh));
        if ($k < 1) $im = imagescale($im, (int)round($w * $k), (int)round($hh * $k));
        $name = bin2hex(random_bytes(10));
        if (!is_dir(__DIR__ . '/uploads')) mkdir(__DIR__ . '/uploads', 0755, true);
        if (!empty($_POST['png'])) {
            // logo: PNG con transparencia
            imagealphablending($im, false); imagesavealpha($im, true);
            imagepng($im, __DIR__ . "/uploads/$name.png", 9);
            audit('photo_ajout', $u, 'media', $name . '.png');
            json_out(['ref' => 'p:' . $name]);
        }
        imagejpeg($im, __DIR__ . "/uploads/$name.jpg", 84);
        audit('photo_ajout', $u, 'media', $name);
        json_out(['ref' => 'a:' . $name]);
    }
    if ($path === '/api/media/delete' && $method === 'POST') {
        $b = json_decode(file_get_contents('php://input'), true);
        if (is_array($b) && preg_match('/^([ap]):([a-f0-9]{20})$/', (string)($b['ref'] ?? ''), $m)) {
            @unlink(__DIR__ . "/uploads/{$m[2]}." . ($m[1] === 'p' ? 'png' : 'jpg'));
            $m[1] = $m[2];
            audit('photo_suppr', $u, 'media', $m[1]);
        }
        json_out(['ok' => true]);
    }
    json_out(['error' => 'not found'], 404);
}

/* ---------- Mi cuenta ---------- */
if ($path === '/account') {
    $msg = ''; $err = '';
    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée.';
        elseif (!password_verify((string)$_POST['old'], $u['pass_hash'])) { $err = 'Mot de passe actuel incorrect.'; audit('mdp_echec', $u); }
        elseif ($_POST['new'] !== $_POST['new2']) $err = 'Les deux nouveaux mots de passe sont différents.';
        elseif ($e = pw_strong((string)$_POST['new'])) $err = $e;
        else { q('UPDATE users SET pass_hash=? WHERE id=?', [pw_hash((string)$_POST['new']), $u['id']]); audit('mdp_change', $u); $msg = 'Mot de passe modifié.'; }
    }
    shell($u, 'account', 'Mon compte', '<h1>Mon compte</h1><p>Connecté : <b>' . h($u['username']) . '</b> · rôle ' . h(ROLES[$u['role']]) . '</p>'
      . '<form method="post" class="ad-card flat"><h2>Changer le mot de passe</h2><input type="hidden" name="csrf" value="' . h(csrf()) . '">'
      . field('Mot de passe actuel', 'old', 'password', 'autocomplete="current-password" required') . field('Nouveau (10 caractères minimum)', 'new', 'password', 'autocomplete="new-password" required')
      . field('Répéter le nouveau', 'new2', 'password', 'autocomplete="new-password" required')
      . ($err ? '<p class="ad-err">' . h($err) . '</p>' : '') . ($msg ? '<p class="ad-ok">' . h($msg) . '</p>' : '') . '<button class="ad-btn">Enregistrer</button></form>');
}

/* ---------- Reservas y pagos (todos los roles ven; solo propietario y gestor modifican) ---------- */
if ($path === '/reservations' || $path === '/reservations.csv' || preg_match('#^/reservations/(SV-[A-Z0-9]{7})$#', $path, $rm)) {
    ensure_booking_schema();
    if ($path === '/reservations.csv') resa_csv($u);
    if (isset($rm[1])) resa_detail($u, $rm[1]);
    resa_list($u);
}

/* ---------- Solo propietario ---------- */
if ($u['role'] !== 'owner') { http_response_code(403); shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Cette page est réservée au propriétaire.</p>'); }

if ($path === '/users') {
    $msg = ''; $err = '';
    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée.';
        else {
            $a = $_POST['do'] ?? '';
            if ($a === 'add') {
                $un = mb_strtolower(trim((string)$_POST['username'])); $pw = (string)$_POST['password']; $role = (string)$_POST['role'];
                if (!preg_match('/^[a-z0-9._-]{3,40}$/', $un)) $err = 'Utilisateur : 3 à 40 caractères (lettres, chiffres, . _ -).';
                elseif (!isset(ROLES[$role])) $err = 'Rôle inconnu.';
                elseif ($e = pw_strong($pw)) $err = $e;
                elseif (q('SELECT 1 FROM users WHERE username=?', [$un])->fetch()) $err = 'Cet utilisateur existe déjà.';
                else { q('INSERT INTO users (username,name,role,pass_hash,created_at) VALUES (?,?,?,?,?)', [$un, trim((string)$_POST['name']), $role, pw_hash($pw), gmdate('Y-m-d H:i:s')]); audit('user_cree', $u, 'user', $un, "Rôle : $role"); $msg = "Utilisateur « $un » créé. Il configurera la double vérification à sa première connexion."; }
            } else {
                $t = q('SELECT * FROM users WHERE id=?', [(int)$_POST['id']])->fetch();
                if (!$t) $err = 'Introuvable.';
                elseif ($a === 'toggle') {
                    if ($t['id'] == $u['id']) $err = 'Vous ne pouvez pas désactiver votre propre compte.';
                    else { q('UPDATE users SET active=? WHERE id=?', [$t['active'] ? 0 : 1, $t['id']]); audit($t['active'] ? 'user_desactive' : 'user_active', $u, 'user', $t['username']); $msg = 'Compte mis à jour.'; }
                } elseif ($a === 'role' && isset(ROLES[$_POST['role']])) {
                    if ($t['id'] == $u['id']) $err = 'Vous ne pouvez pas changer votre propre rôle.';
                    else { q('UPDATE users SET role=? WHERE id=?', [$_POST['role'], $t['id']]); audit('user_role', $u, 'user', $t['username'], $t['role'] . ' → ' . $_POST['role']); $msg = 'Rôle modifié.'; }
                } elseif ($a === 'reset2fa') { q("UPDATE users SET totp_secret='', totp_ok=0, totp_last=0 WHERE id=?", [$t['id']]); audit('user_2fa_reset', $u, 'user', $t['username']); $msg = 'Double vérification réinitialisée.'; }
                elseif ($a === 'setpw') {
                    $pw = (string)$_POST['password'];
                    if ($e = pw_strong($pw)) $err = $e;
                    else { q('UPDATE users SET pass_hash=? WHERE id=?', [pw_hash($pw), $t['id']]); audit('user_mdp_reset', $u, 'user', $t['username']); $msg = 'Mot de passe changé.'; }
                }
            }
        }
    }
    $rows = '';
    foreach (q('SELECT * FROM users ORDER BY id')->fetchAll() as $r) {
        $opts = ''; foreach (ROLES as $k => $v) $opts .= '<option value="' . $k . '"' . ($r['role'] === $k ? ' selected' : '') . '>' . h($v) . '</option>';
        $f = fn($do, $label, $extra = '', $cls = 'ad-txt') => '<form method="post" class="inl"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="id" value="' . $r['id'] . '"><input type="hidden" name="do" value="' . $do . '">' . $extra . '<button class="' . $cls . '">' . $label . '</button></form>';
        $rows .= '<li class="uc' . ($r['active'] ? '' : ' off') . '"><div><b>' . h($r['username']) . '</b>' . ($r['name'] ? ' · ' . h($r['name']) : '') . '<small>' . ($r['active'] ? 'Actif' : 'Désactivé') . ' · 2FA ' . ($r['totp_ok'] ? 'activée' : 'à configurer') . ' · dernière connexion ' . h($r['last_login'] ?: 'jamais') . ' UTC</small></div>'
          . '<div class="acts"><form method="post" class="inl"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="id" value="' . $r['id'] . '"><input type="hidden" name="do" value="role"><select name="role" onchange="this.form.submit()"' . ($r['id'] == $u['id'] ? ' disabled' : '') . '>' . $opts . '</select></form>'
          . $f('toggle', $r['active'] ? 'Désactiver' : 'Réactiver', '', $r['active'] ? 'ad-txt x' : 'ad-txt') . $f('reset2fa', 'Réinit. 2FA')
          . '<form method="post" class="inl"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="id" value="' . $r['id'] . '"><input type="hidden" name="do" value="setpw"><input name="password" type="password" placeholder="Nouveau mot de passe" autocomplete="new-password" required minlength="10"><button class="ad-txt">Changer</button></form></div></li>';
    }
    $ro = ''; foreach (ROLES as $k => $v) $ro .= '<option value="' . $k . '"' . ($k === 'manager' ? ' selected' : '') . '>' . h($v) . '</option>';
    shell($u, 'users', 'Équipe', '<h1>Équipe</h1><p class="hint"><b>Propriétaire</b> : tout, y compris équipe et activité. <b>Gestionnaire</b> : modifie logements, excursions, transferts, photos, prix. <b>Lecture seule</b> : consulte sans modifier.</p>'
      . ($err ? '<p class="ad-err">' . h($err) . '</p>' : '') . ($msg ? '<p class="ad-ok">' . h($msg) . '</p>' : '') . '<ul class="ul">' . $rows . '</ul>'
      . '<form method="post" class="ad-card flat"><h2>Ajouter un utilisateur</h2><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="add">'
      . field('Utilisateur', 'username', 'text', 'autocapitalize="none" required') . field('Nom (facultatif)', 'name') . field('Mot de passe provisoire (10 caractères minimum)', 'password', 'password', 'autocomplete="new-password" required')
      . '<label class="ad-f"><span>Rôle</span><select name="role">' . $ro . '</select></label><button class="ad-btn">Créer</button></form>');
}

if ($path === '/log') {
    $per = 60; $pg = max(1, (int)($_GET['p'] ?? 1)); $uf = trim((string)($_GET['u'] ?? '')); $af = trim((string)($_GET['a'] ?? ''));
    $w = []; $p = [];
    if ($uf !== '') { $w[] = 'username=?'; $p[] = $uf; }
    if ($af !== '') { $w[] = 'action=?'; $p[] = $af; }
    $W = $w ? ' WHERE ' . implode(' AND ', $w) : '';
    $tot = (int)q("SELECT COUNT(*) c FROM audit$W", $p)->fetch()['c'];
    $rs = db()->prepare("SELECT * FROM audit$W ORDER BY id DESC LIMIT $per OFFSET " . ($pg - 1) * $per); $rs->execute($p);
    $rows = '';
    foreach ($rs->fetchAll() as $r) $rows .= '<tr><td>' . h($r['ts']) . '</td><td>' . h($r['username'] ?: '—') . '</td><td>' . h($r['action']) . '</td><td>' . h(trim($r['kind'] . ' ' . $r['ref'])) . '</td><td class="dt">' . nl2br(h($r['detail'])) . '</td><td>' . h($r['ip']) . '</td></tr>';
    $us = ''; foreach (q('SELECT username FROM users ORDER BY username')->fetchAll() as $r) $us .= '<option' . ($uf === $r['username'] ? ' selected' : '') . '>' . h($r['username']) . '</option>';
    shell($u, 'log', 'Activité', '<h1>Activité</h1><p class="hint">Qui a fait quoi, et quand (heure UTC). ' . $tot . ' événements.</p>'
      . '<form class="flt" method="get"><select name="u"><option value="">Tous les utilisateurs</option>' . $us . '</select><input name="a" placeholder="Action (ex. modification)" value="' . h($af) . '"><button class="ad-btn ghost">Filtrer</button></form>'
      . '<div class="tw"><table class="lg"><thead><tr><th>Date</th><th>Qui</th><th>Action</th><th>Sur</th><th>Détail</th><th>IP</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
      . '<p class="pg">' . ($pg > 1 ? '<a href="?p=' . ($pg - 1) . '&u=' . urlencode($uf) . '&a=' . urlencode($af) . '">← Plus récent</a> ' : '') . ($pg * $per < $tot ? '<a href="?p=' . ($pg + 1) . '&u=' . urlencode($uf) . '&a=' . urlencode($af) . '">Plus ancien →</a>' : '') . '</p>');
}

http_response_code(404);
shell($u, '', 'Introuvable', '<h1>Page introuvable</h1>');
