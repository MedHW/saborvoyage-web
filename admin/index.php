<?php
declare(strict_types=1);
require __DIR__ . '/src/lib.php';
require __DIR__ . '/src/views.php';
require __DIR__ . '/src/trash.php';
require __DIR__ . '/src/booking.php';
require __DIR__ . '/src/ical.php';
require __DIR__ . '/src/pay.php';
require __DIR__ . '/src/pdf.php';
require __DIR__ . '/src/bureau.php';
require __DIR__ . '/src/invoice.php';
require __DIR__ . '/src/bureau_views.php';
require __DIR__ . '/src/bureau_editor.php';
require __DIR__ . '/src/resa_views.php';
require __DIR__ . '/src/stats.php';
require __DIR__ . '/src/avis.php';
require __DIR__ . '/src/promo_views.php';
require __DIR__ . '/src/clients.php';
require __DIR__ . '/src/home.php';
require __DIR__ . '/src/notify.php';
require __DIR__ . '/src/teamcal.php';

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
    ical_lazy();
    $d = catalogue();
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit;
}

/* ---------- API publica: distancia por carretera para elegir el tramo de precio de los transfers ----------
   Calculo en src/booking.php (transfer_info): pares de ciudades del admin, cache, Google/ORS (claves del servidor, nunca salen), OSRM publico, estimacion.
   Respuesta: {km, min, src, out, lead}. Resultados en cache para no pagar dos veces el mismo trayecto. */
if ($path === '/api/distance') {
    $allowed = array_map('trim', explode(',', cfg()['cors'] ?? 'https://saborvoyage.com,https://www.saborvoyage.com'));
    if ($origin && in_array($origin, $allowed, true)) { header("Access-Control-Allow-Origin: $origin"); header('Vary: Origin'); }
    $pt = function (string $k): ?array {
        $v = explode(',', (string)($_GET[$k] ?? ''));
        if (count($v) !== 2 || !is_numeric($v[0]) || !is_numeric($v[1])) return null;
        $la = round((float)$v[0], 4); $ln = round((float)$v[1], 4);
        /* Marruecos y alrededores: evita usar la clave para cualquier otro sitio del mundo */
        return ($la > 20 && $la < 37 && $ln > -18 && $ln < 0) ? [$la, $ln] : null;
    };
    $a = $pt('a'); $b = $pt('b');
    if (!$a || !$b) json_out(['error' => 'coords'], 400);
    require_once __DIR__ . '/src/booking.php';
    $ti = transfer_info($a[0], $a[1], $b[0], $b[1]);
    header('Cache-Control: no-store');
    json_out($ti);
}

/* ---------- Avis Booking : le marque-page de l'équipe envoie ici ce qu'il a lu dans la page Booking (jeton secret, sans session) ---------- */
if ($path === '/api/avis/import') {
    if ($origin && preg_match('#^https://([a-z0-9-]+\.)*booking\.com$#i', $origin)) { header("Access-Control-Allow-Origin: $origin"); header('Vary: Origin'); header('Access-Control-Allow-Methods: POST, OPTIONS'); header('Access-Control-Allow-Headers: Content-Type'); }
    if ($method === 'OPTIONS') { http_response_code(204); exit; }
    if ($method !== 'POST') json_out(['error' => 'method'], 405);
    $raw = file_get_contents('php://input');
    $p = strlen($raw) < 4_000_000 ? json_decode($raw, true) : null;
    if (!is_array($p)) json_out(['ok' => false, 'error' => 'json'], 400);
    $r = rev_import($p); $code = $r['_code'] ?? 200; unset($r['_code']);
    if (!empty($r['ok'])) audit('import_avis', null, 'rev', implode(', ', $r['units']), $r['added'] . ' nouveaux');
    json_out($r, $code);
}

/* ---------- Estadisticas anonimas: la web publica envia eventos aqui (sin cookies ni datos personales) ---------- */
if ($path === '/api/stat') stats_ingest();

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
function book_invoice_links(array $b): array {
    try { ensure_bureau_schema(); } catch (Throwable $e) { return []; }
    $o = []; foreach (invoices_of($b) as $i) $o[] = ['n' => $i['number'], 'type' => $i['type'], 'total' => $i['ttc_c'] / 100, 'cur' => $i['currency'], 'url' => admin_base() . '/api/booking/' . $b['ref'] . '/invoice/' . $i['number'] . '.pdf?k=' . book_k($b['ref'])];
    return $o;
}
function book_fail(BookingError $e): never { json_out(['error' => $e->getMessage()] + $e->extra, $e->http); }

if ($path === '/api/booking' && in_array($method, ['POST', 'OPTIONS'], true)) {
    public_cors('POST, OPTIONS');
    try { json_out(booking_create(book_json_in())); } catch (BookingError $e) { book_fail($e); }
}
/* Comprobar un codigo promocional (solo informa; el canje real se decide al reservar, en el servidor) */
if ($path === '/api/promo/check' && in_array($method, ['POST', 'OPTIONS'], true)) {
    public_cors('POST, OPTIONS');
    ensure_booking_schema();
    try { header('Cache-Control: no-store'); json_out(promo_api_check(book_json_in())); } catch (BookingError $e) { book_fail($e); }
}
if (preg_match('#^/api/booking/(SV-[A-Z0-9]{7})/invoice/([A-Z]+(?:-[A-Z]+)?-\d{4}-\d{3,9})\.pdf$#', $path, $m)) {
    ensure_booking_schema(); ensure_bureau_schema();
    $b = booking_get($m[1]); $inv = $b ? invoice_get($m[2]) : null;
    if (!$b || !$inv || (int)$inv['booking_id'] !== (int)$b['id'] || !hash_equals(book_k($b['ref']), (string)($_GET['k'] ?? ''))) { http_response_code(404); exit('Introuvable'); }
    send_pdf(invoice_pdf(invoice_snap($inv)), invoice_filename($inv));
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
    if ($st === 'paid') { try { ensure_bureau_schema(); if (!invoices_of($b)) invoice_after_payment($b, 'pay'); } catch (Throwable $e) { audit('facture_erreur', null, 'booking', $b['ref'], 'Page de confirmation : ' . inv_err($e)); } } // si la facture no pudo emitirse tras el pago, se emite aqui (sin reenviar correos)
    if ($st === 'pending') { try { booking_reconcile($b); $b = booking_get($b['ref']); $st = booking_view_status($b); } catch (Throwable $e) {} }
    json_out(['ref' => $b['ref'], 'status' => $st, 'kind' => $b['kind'], 'label' => $b['item_label'], 'name' => $b['customer_name'], 'email' => $b['email'],
              'total' => $b['total_c'] / 100, 'paid' => $b['paid_c'] / 100, 'balance' => ($b['paid_c'] ? $b['total_c'] - $b['paid_c'] : 0) / 100, 'due' => $b['due_c'] / 100,
              'test' => $b['gateway'] === 'sandbox', 'starts' => $b['starts_on'], 'ends' => $b['ends_on'], 'code' => (string)($b['code'] ?? ''), 'invoices' => $st === 'paid' || $st === 'refunded' || $st === 'cancelled' ? book_invoice_links($b) : []]);
}
/* Pagina que firma y envia el pago al paywall de Payzone (el navegador solo recibe payload + firma, nunca la clave) */
if (preg_match('#^/pay/go/(SV-[A-Z0-9]{7})$#', $path, $m) && $method === 'GET') {
    ensure_booking_schema();
    $b = booking_get($m[1]); $tk = (string)($_GET['t'] ?? '');
    if (!$b || $b['gateway'] !== 'payzone' || !hash_equals(book_k($b['ref']), (string)($_GET['k'] ?? '')) || !q('SELECT 1 FROM pay_tokens WHERE booking_id=? AND token=?', [$b['id'], $tk])->fetch()) { http_response_code(404); exit('Introuvable'); }
    if (!in_array(booking_view_status($b), ['pending', 'failed', 'expired'], true)) { header('Location: ' . public_base() . '/paiement/' . $b['ref'] . '/' . book_k($b['ref']), true, 302); exit; }
    try { gw_payzone_go($b, $tk); } catch (Throwable $e) { http_response_code(502); exit('Service de paiement indisponible'); }
}
/* Notificacion servidor-a-servidor de Payzone: firma HMAC comprobada; el cuerpo NO se cree, solo dice que cargo consultar (su «id» es nuestro chargeId) */
if ($path === '/pay/notify/payzone' && $method === 'POST') {
    ensure_booking_schema();
    $raw = (string)file_get_contents('php://input');
    try { if (!gw_payzone_notify_ok($raw)) json_out(['status' => 'KO', 'message' => 'signature'], 401); } catch (Throwable $e) { json_out(['status' => 'KO', 'message' => 'config'], 503); }
    $j = json_decode($raw, true);
    $tok = is_array($j) ? (string)($j['id'] ?? '') : '';
    $b = booking_by_token($tok);
    if (!$b && is_array($j) && preg_match('#^(SV-[A-Z0-9]{7})$#', (string)($j['orderId'] ?? ''))) $b = booking_get((string)$j['orderId']);
    if (!$b) json_out(['status' => 'KO', 'message' => 'unknown'], 404);
    // la pasarela se consulta siempre; si no responde, no-2xx para que Payzone reintente
    gw_payzone_store_notice($b, $tok, $raw); // firma ya verificada
    $bb = booking_get($b['ref']);
    $probe = $bb; $probe['gw_token'] = $tok !== '' ? $tok : $bb['gw_token'];
    $r = gw_status($probe);
    if ($r === null) json_out(['status' => 'KO', 'message' => 'status unavailable'], 503);
    if ($bb['status'] === 'paid') { if (!empty($r['final']) && !empty($r['ok'])) booking_apply_result($bb, $r); } // detecta un segundo cobro
    else booking_reconcile($bb);                                                                                  // mira todos los intentos
    json_out(['status' => 'OK']);
}
/* Vuelta del navegador desde la pasarela: nunca cambia el estado por si misma; se consulta a la pasarela y se redirige a la web */
if (preg_match('#^/pay/return/(SV-[A-Z0-9]{7})$#', $path, $m)) {
    ensure_booking_schema();
    $b = booking_get($m[1]);
    if (!$b || !hash_equals(book_k($b['ref']), (string)($_GET['k'] ?? ''))) { http_response_code(404); exit('Introuvable'); }
    try { booking_reconcile($b); } catch (Throwable $e) {}
    header('Location: ' . public_base() . '/paiement/' . $b['ref'] . '/' . book_k($b['ref']), true, 302); exit;
}
/* Pagina de pago SIMULADA (solo si la pasarela configurada es 'sandbox') */
if ($path === '/pay/sandbox') {
    ensure_booking_schema();
    if (pay_cfg()['gateway'] !== 'sandbox') { http_response_code(404); exit('Introuvable'); }
    $b = booking_get((string)($_GET['ref'] ?? $_POST['ref'] ?? ''));
    if (!$b || !hash_equals(book_k($b['ref']), (string)($_GET['k'] ?? $_POST['k'] ?? ''))) { http_response_code(404); exit('Introuvable'); }
    if ($method === 'POST' && in_array($_POST['res'] ?? '', ['success', 'fail', 'cancel'], true)) {
        $tk = (string)($_POST['t'] ?? '');
        if (!q('SELECT 1 FROM pay_tokens WHERE booking_id=? AND token=?', [$b['id'], $tk])->fetch()) { http_response_code(404); exit('Introuvable'); }
        gw_sandbox_record($b, $_POST['res'], $tk);
        $b = booking_get($b['ref']);
        booking_reconcile($b); // el mismo camino que la notificacion real
        header('Location: ' . gw_return_url($b, $_POST['res']), true, 302); exit;
    }
    sandbox_page($b);
}
/* Lectura automatica de los calendarios (cron de Hostinger cada 15 min): /ical/sync?t=<clave>. */
if ($path === '/ical/sync') {
    if (!hash_equals(ical_token('cron'), (string)($_GET['t'] ?? ''))) { http_response_code(404); exit('Not found'); }
    header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store');
    $done = ical_sync_due(max(60, (int)($_GET['age'] ?? 600)), 45);
    echo 'ok ' . count($done) . " calendrier(s) lu(s)\n"; exit;
}
/* Calendarios de reservas confirmadas (equipo): URL secreta con token, ver src/notify.php */
if (preg_match('#^/cal/([a-z]+)\.ics$#', $path, $m)) cal_serve($m[1]);
/* Calendario iCal publico (lo leen Airbnb, Booking u otros): todas las fechas ocupadas; ?for= omite las de esa plataforma */
if (preg_match('#^/ical/(.+)-(u[0-9a-z]*)\.ics$#', $path, $m)) {
    $key = $m[1] . '--' . $m[2];
    if (!hash_equals(ical_token($key), (string)($_GET['t'] ?? ''))) { http_response_code(404); exit('Not found'); }
    $for = (string)($_GET['for'] ?? ''); if (!in_array($for, ICAL_SRC_IMPORT, true)) $for = '';
    ical_lazy();
    header('Content-Type: text/calendar; charset=utf-8'); header('Content-Disposition: inline; filename="sabor-voyages.ics"'); header('Cache-Control: public, max-age=300');
    echo ical_export($key, $for); exit;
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

if ($path === '/') home_page($u);
if ($path === '/contenu') { ical_lazy(); panel_page($u); }

/* Diccionario de textos de la web publica (para la pestana «Textes»): se lee del sitio, no se duplica */
if ($path === '/api/i18n-dict.js') {
    $f = dirname(__DIR__) . '/i18n-dict.js';
    header('Content-Type: application/javascript; charset=utf-8'); header('Cache-Control: no-store');
    echo is_file($f) ? file_get_contents($f) : '/* sin diccionario */'; exit;
}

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
            if ($kind === 'rev') $d = rev_clean($d);
            if ($kind === 'cal') { // solo se aceptan los enlaces; las fechas las gestionan la sync, las reservas y /api/ical/*
                $u2 = []; foreach (ICAL_SRC_IMPORT as $s0) $u2[$s0] = ical_clean_url((string)($d['urls'][$s0] ?? ''));
                $doc = cal_update($id, function (array $c) use ($u2) { $c['urls'] = $u2; return $c; }, $u['username']);
                audit('modification', $u, 'cal', $id, 'Liens iCal');
                json_out(['ok' => true, 'doc' => $doc]);
            }
            if ($kind === 'px') { if (!preg_match('/^[a-z0-9_-]{1,64}--u[0-9a-z]*$/i', $id)) json_out(['error' => 'key'], 400); $d = px_clean($d); }
            if (!in_array($kind, ['site', 'cal'], true) && !is_string($d['n'] ?? $d['name'] ?? null)) { /* tarif/loc admiten otras formas */ }
            if ($old !== null && $kind !== 'px' && $old != $d) rev_save($kind, $id, 'modification', $old, $u['username']);   // historial
            doc_put($kind, $id, $d, $u['username']);
            audit($old === null ? 'creation' : 'modification', $u, $kind, $id, diff_summary($old, $d));
            json_out(['ok' => true]);
        }
        if ($method === 'DELETE') {
            if ($old !== null) rev_save($kind, $id, 'suppression', $old, $u['username']);   // a la corbeille
            doc_del($kind, $id);
            audit('suppression', $u, $kind, $id, 'Suppression');
            json_out(['ok' => true]);
        }
        json_out(['error' => 'method'], 405);
    }
    if (preg_match('#^/api/ical/(sync|block|unblock|import)$#', $path, $m) && $method === 'POST') {
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $key = (string)($b['key'] ?? '');
        if (!preg_match('#^[a-z0-9_-]{1,64}--u[0-9a-z]*$#i', $key)) json_out(['error' => 'key'], 400);
        $okd = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4));
        if ($m[1] === 'sync') {
            $doc = ical_sync_unit($key, 0);
            audit('ical_sync', $u, 'cal', $key, 'Lecture manuelle');
            json_out(['ok' => true, 'doc' => doc_get('cal', $key) ?? $doc]);
        }
        if ($m[1] === 'block') {
            if (!$okd($b['a'] ?? null) || !$okd($b['b'] ?? null) || $b['b'] <= $b['a'] || $b['b'] > ics_add_days($b['a'], 800)) json_out(['error' => 'dates'], 400);
            $doc = cal_update($key, function (array $c) use ($b) { $c['blocks'][] = ['a' => $b['a'], 'b' => $b['b'], 'src' => 'manuel', 't' => mb_substr(trim((string)($b['t'] ?? '')), 0, 80)]; return $c; }, $u['username']);
            audit('ical_bloc', $u, 'cal', $key, $b['a'] . ' → ' . $b['b']);
            json_out(['ok' => true, 'doc' => $doc]);
        }
        if ($m[1] === 'unblock') { // solo bloqueos a mano o de la web; las fechas de plataformas se corrigen en la plataforma
            $doc = cal_update($key, function (array $c) use ($b) {
                $c['blocks'] = array_values(array_filter($c['blocks'], fn($k) => !($k['a'] === ($b['a'] ?? '') && $k['b'] === ($b['b'] ?? '') && ($k['src'] ?? '') === ($b['src'] ?? '') && in_array($k['src'] ?? '', ['manuel', 'site'], true))));
                return $c;
            }, $u['username']);
            audit('ical_retrait', $u, 'cal', $key, ($b['a'] ?? '') . ' → ' . ($b['b'] ?? ''));
            json_out(['ok' => true, 'doc' => $doc]);
        }
        if ($m[1] === 'import') { // plan B: fichier .ics descargado a la mano
            $src = (string)($b['src'] ?? '');
            if (!in_array($src, ICAL_SRC_IMPORT, true) || strlen((string)($b['text'] ?? '')) > 3_000_000) json_out(['error' => 'src'], 400);
            try { $r = ics_parse((string)$b['text']); } catch (Throwable $e) { json_out(['error' => $e->getMessage()], 422); }
            $doc = cal_update($key, function (array $c) use ($r, $src) {
                $c['blocks'] = array_values(array_filter($c['blocks'], fn($k) => ($k['src'] ?? '') !== $src));
                foreach ($r['events'] as $e) $c['blocks'][] = ['a' => $e['a'], 'b' => $e['b'], 'src' => $src, 't' => $e['t'], 'uid' => $e['uid']];
                $c['sync'][$src] = ['tried' => gmdate('Y-m-d H:i:s'), 'at' => gmdate('Y-m-d H:i:s'), 'ok' => true, 'n' => count($r['events']), 'err' => '', 'file' => true];
                return $c;
            }, $u['username']);
            audit('ical_import', $u, 'cal', $key, $src . ' : ' . count($r['events']) . ' périodes (fichier)');
            json_out(['ok' => true, 'doc' => $doc, 'n' => count($r['events'])]);
        }
    }
    if ($path === '/api/upload' && $method === 'POST') {
        $f = $_FILES['file'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 8_000_000) json_out(['error' => 'fichier'], 400);
        $info = @getimagesize($f['tmp_name']);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) json_out(['error' => 'type'], 400);
        if ($info[0] * $info[1] > 40_000_000) json_out(['error' => 'image trop grande'], 400); // évite de saturer la mémoire du serveur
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
            /* el archivo se conserva: la foto puede volver con una restauracion desde la corbeille */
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
    if ($method === 'POST' && ($_POST['do'] ?? '') === 'newkey') {
        /* regenerar la clave de la doble verificacion: pide la contrasena, invalida la clave anterior y cierra la sesion */
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée.';
        elseif (!password_verify((string)($_POST['pw'] ?? ''), $u['pass_hash'])) { $err = 'Mot de passe incorrect.'; audit('2fa_regen_echec', $u); }
        else {
            q('UPDATE users SET totp_secret=?, totp_ok=0, totp_last=0 WHERE id=?', [b32_enc(random_bytes(20)), $u['id']]);
            audit('2fa_regen', $u);
            $_SESSION = []; session_destroy(); header('Location: /login'); exit;
        }
    } elseif ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée.';
        elseif (!password_verify((string)$_POST['old'], $u['pass_hash'])) { $err = 'Mot de passe actuel incorrect.'; audit('mdp_echec', $u); }
        elseif ($_POST['new'] !== $_POST['new2']) $err = 'Les deux nouveaux mots de passe sont différents.';
        elseif ($e = pw_strong((string)$_POST['new'])) $err = $e;
        else { q('UPDATE users SET pass_hash=? WHERE id=?', [pw_hash((string)$_POST['new']), $u['id']]); audit('mdp_change', $u); $msg = 'Mot de passe modifié.'; }
    }
    shell($u, 'account', 'Mon compte', '<h1>Mon compte</h1><p>Connecté : <b>' . h($u['username']) . '</b> · rôle ' . h(ROLES[$u['role']]) . '</p>'
      . '<form method="post" class="sv-card flat"><h2>Changer le mot de passe</h2><input type="hidden" name="csrf" value="' . h(csrf()) . '">'
      . field('Mot de passe actuel', 'old', 'password', 'autocomplete="current-password" required') . field('Nouveau (10 caractères minimum)', 'new', 'password', 'autocomplete="new-password" required')
      . field('Répéter le nouveau', 'new2', 'password', 'autocomplete="new-password" required')
      . ($err ? '<p class="sv-err">' . h($err) . '</p>' : '') . ($msg ? '<p class="sv-ok">' . h($msg) . '</p>' : '') . '<button class="sv-btn">Enregistrer</button></form>'
      . '<form method="post" class="sv-card flat"><h2>Double vérification (2FA)</h2><p class="hint">Si vous avez changé de téléphone, ou si la clé a été vue par quelqu\'un d\'autre, générez une nouvelle clé. L\'ancienne cesse de fonctionner et vous serez déconnecté : à la prochaine connexion, le site affichera la nouvelle clé à ajouter dans Google Authenticator.</p><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="newkey">'
      . field('Votre mot de passe', 'pw', 'password', 'autocomplete="current-password" required') . '<button class="sv-btn ghost">Générer une nouvelle clé</button></form>');
}

/* ---------- Estadisticas (todos los roles pueden verlas; son datos agregados y anonimos) ---------- */
if ($path === '/stats') stats_page($u);
if ($path === '/stats/data') json_out(stats_data());
if ($path === '/stats/export') { if (!can_edit($u)) json_out(['error' => 'forbidden'], 403); stats_export(); }
if ($path === '/stats/dictionary') json_out(['schema_version' => ST_SCHEMA, 'tables' => st_dictionary()]);

/* ---------- Reservas y pagos (todos los roles ven; solo propietario y gestor modifican) ---------- */
if ($path === '/reservations' || $path === '/reservations.csv' || preg_match('#^/reservations/(SV-[A-Z0-9]{7})$#', $path, $rm)) {
    ensure_booking_schema();
    if ($path === '/reservations.csv') resa_csv($u);
    if (isset($rm[1])) resa_detail($u, $rm[1]);
    resa_list($u);
}

if ($path === '/clients') clients_page($u);

if ($path === '/promos' || str_starts_with($path, '/promos/')) { ensure_booking_schema(); promo_route($u, $path, $method); }

if ($path === '/bureaucratie' || str_starts_with($path, '/bureaucratie/')) { ensure_bureau_schema(); bureau_route($u, $path, $method); }

if ($path === '/calendriers') calendars_page($u);
if ($path === '/telegram') telegram_page($u);
if ($path === '/trash') handle_trash($u, $method);

/* ---------- Solo propietario ---------- */
if ($u['role'] !== 'owner') { http_response_code(403); shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Cette page est réservée au propriétaire.</p>'); }

if ($path === '/users') {
    $msg = ''; $err = '';
    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée.';
        else {
            $a = $_POST['do'] ?? '';
            if (str_starts_with($a, 'cal_')) {
                ensure_tc_schema();
                if ($a === 'cal_add') {
                    $un = mb_strtolower(trim((string)$_POST['username'])); $pw = (string)$_POST['password'];
                    if (!preg_match('/^[a-z0-9._-]{3,40}$/', $un)) $err = 'Utilisateur : 3 à 40 caractères (lettres, chiffres, . _ -).';
                    elseif ($e = pw_strong($pw)) $err = $e;
                    elseif (q('SELECT 1 FROM cal_users WHERE username=?', [$un])->fetch()) $err = 'Cet utilisateur du calendrier existe déjà.';
                    elseif (tc_cals_clean($_POST['cals'] ?? []) === '') $err = 'Cochez au moins un calendrier.';
                    else { q('INSERT INTO cal_users (username,name,pass_hash,cals,level,created_at) VALUES (?,?,?,?,?,?)', [$un, mb_substr(trim((string)$_POST['name']), 0, 80), pw_hash($pw), tc_cals_clean($_POST['cals']), isset(TC_LEVELS[$_POST['level'] ?? '']) ? $_POST['level'] : 'view', gmdate('Y-m-d H:i:s')]); audit('cal_user_cree', $u, 'user', 'cal:' . $un, 'Calendriers : ' . tc_cals_clean($_POST['cals'])); $msg = "Accès « $un » créé pour le calendrier."; }
                } else {
                    $t = q('SELECT * FROM cal_users WHERE id=?', [(int)($_POST['id'] ?? 0)])->fetch();
                    if (!$t) $err = 'Introuvable.';
                    elseif ($a === 'cal_toggle') { q('UPDATE cal_users SET active=? WHERE id=?', [$t['active'] ? 0 : 1, $t['id']]); audit($t['active'] ? 'cal_user_desactive' : 'cal_user_active', $u, 'user', 'cal:' . $t['username']); $msg = 'Accès mis à jour.'; }
                    elseif ($a === 'cal_save') {
                        $cs = tc_cals_clean($_POST['cals'] ?? []);
                        if ($cs === '') $err = 'Cochez au moins un calendrier (ou désactivez l\'accès).';
                        else { $lv = isset(TC_LEVELS[$_POST['level'] ?? '']) ? $_POST['level'] : 'view'; q('UPDATE cal_users SET cals=?, level=?, name=? WHERE id=?', [$cs, $lv, mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80), $t['id']]); audit('cal_user_modifie', $u, 'user', 'cal:' . $t['username'], "Calendriers : $cs · $lv"); $msg = 'Accès enregistré.'; }
                    } elseif ($a === 'cal_pw') {
                        $pw = (string)$_POST['password'];
                        if ($e = pw_strong($pw)) $err = $e;
                        else { q('UPDATE cal_users SET pass_hash=? WHERE id=?', [pw_hash($pw), $t['id']]); audit('cal_user_mdp', $u, 'user', 'cal:' . $t['username']); $msg = 'Mot de passe changé.'; }
                    } elseif ($a === 'cal_del') { q('DELETE FROM cal_users WHERE id=?', [$t['id']]); audit('cal_user_supprime', $u, 'user', 'cal:' . $t['username']); $msg = 'Accès supprimé.'; }
                }
            } elseif ($a === 'add') {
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
        $f = fn($do, $label, $extra = '', $cls = 'sv-txt') => '<form method="post" class="inl"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="id" value="' . $r['id'] . '"><input type="hidden" name="do" value="' . $do . '">' . $extra . '<button class="' . $cls . '">' . $label . '</button></form>';
        $rows .= '<li class="uc' . ($r['active'] ? '' : ' off') . '"><div><b>' . h($r['username']) . '</b>' . ($r['name'] ? ' · ' . h($r['name']) : '') . '<small>' . ($r['active'] ? 'Actif' : 'Désactivé') . ' · 2FA ' . ($r['totp_ok'] ? 'activée' : 'à configurer') . ' · dernière connexion ' . h($r['last_login'] ?: 'jamais') . ' UTC</small></div>'
          . '<div class="acts"><form method="post" class="inl"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="id" value="' . $r['id'] . '"><input type="hidden" name="do" value="role"><select name="role" onchange="this.form.submit()"' . ($r['id'] == $u['id'] ? ' disabled' : '') . '>' . $opts . '</select></form>'
          . $f('toggle', $r['active'] ? 'Désactiver' : 'Réactiver', '', $r['active'] ? 'sv-txt x' : 'sv-txt') . $f('reset2fa', 'Réinit. 2FA')
          . '<form method="post" class="inl"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="id" value="' . $r['id'] . '"><input type="hidden" name="do" value="setpw"><input name="password" type="password" placeholder="Nouveau mot de passe" autocomplete="new-password" required minlength="10"><button class="sv-txt">Changer</button></form></div></li>';
    }
    $ro = ''; foreach (ROLES as $k => $v) $ro .= '<option value="' . $k . '"' . ($k === 'manager' ? ' selected' : '') . '>' . h($v) . '</option>';
    ensure_tc_schema();
    $csrfH = '<input type="hidden" name="csrf" value="' . h(csrf()) . '">';
    $calRows = '';
    foreach (q('SELECT * FROM cal_users ORDER BY id')->fetchAll() as $r) {
        $mine = tc_user_cals($r); $cb = ''; foreach (TC_CALS as $k => $v) $cb .= '<label class="ck"><input type="checkbox" name="cals[]" value="' . $k . '"' . (in_array($k, $mine, true) ? ' checked' : '') . '> ' . h($v) . '</label> ';
        $lv = ''; foreach (TC_LEVELS as $k => $v) $lv .= '<option value="' . $k . '"' . ($r['level'] === $k ? ' selected' : '') . '>' . h($v) . '</option>';
        $calRows .= '<li class="uc' . ($r['active'] ? '' : ' off') . '"><div><b>' . h($r['username']) . '</b><small>' . ($r['active'] ? 'Actif' : 'Désactivé') . ' · dernière connexion ' . h($r['last_login'] ?: 'jamais') . ' UTC</small></div><div class="acts">'
          . '<form method="post" class="inl">' . $csrfH . '<input type="hidden" name="id" value="' . $r['id'] . '"><input type="hidden" name="do" value="cal_save"><input name="name" value="' . h($r['name']) . '" placeholder="Nom affiché" maxlength="80" aria-label="Nom affiché"> ' . $cb . '<select name="level" aria-label="Niveau">' . $lv . '</select> <button class="sv-txt">Enregistrer</button></form>'
          . '<form method="post" class="inl">' . $csrfH . '<input type="hidden" name="id" value="' . $r['id'] . '"><input type="hidden" name="do" value="cal_toggle"><button class="' . ($r['active'] ? 'sv-txt x' : 'sv-txt') . '">' . ($r['active'] ? 'Désactiver' : 'Réactiver') . '</button></form>'
          . '<form method="post" class="inl">' . $csrfH . '<input type="hidden" name="id" value="' . $r['id'] . '"><input type="hidden" name="do" value="cal_pw"><input name="password" type="password" placeholder="Nouveau mot de passe" autocomplete="new-password" required minlength="10"><button class="sv-txt">Changer</button></form>'
          . '<form method="post" class="inl" onsubmit="return confirm(\'Supprimer cet accès ?\')">' . $csrfH . '<input type="hidden" name="id" value="' . $r['id'] . '"><input type="hidden" name="do" value="cal_del"><button class="sv-txt x">Supprimer</button></form></div></li>';
    }
    $cbNew = ''; foreach (TC_CALS as $k => $v) $cbNew .= '<label class="ck"><input type="checkbox" name="cals[]" value="' . $k . '" checked> ' . h($v) . '</label> ';
    $lvNew = ''; foreach (TC_LEVELS as $k => $v) $lvNew .= '<option value="' . $k . '">' . h($v) . '</option>';
    $calSec = '<h2 style="margin-top:34px">Accès au calendrier</h2><p class="hint">Calendrier de l\'équipe sur <a href="' . h(tc_base()) . '" target="_blank" rel="noopener">' . h(preg_replace('#^https?://#', '', tc_base())) . '</a> : trajets, excursions et logements. Chaque personne a son identifiant et son mot de passe, et voit seulement les calendriers cochés. « Peut attribuer » permet de dire qui s\'occupe d\'un trajet ; « Lecture seule » consulte sans modifier. Ces comptes n\'ouvrent pas l\'administration.</p>'
      . '<ul class="ul">' . ($calRows ?: '<li class="hint">Aucun accès pour le moment.</li>') . '</ul>'
      . '<form method="post" class="sv-card flat"><h2>Ajouter un accès au calendrier</h2>' . $csrfH . '<input type="hidden" name="do" value="cal_add">'
      . field('Utilisateur', 'username', 'text', 'autocapitalize="none" required') . field('Nom affiché (ex. Badr)', 'name') . field('Mot de passe provisoire (10 caractères minimum)', 'password', 'password', 'autocomplete="new-password" required')
      . '<div class="sv-f"><span>Calendriers visibles</span><div>' . $cbNew . '</div></div><label class="sv-f"><span>Niveau</span><select name="level">' . $lvNew . '</select></label><button class="sv-btn">Créer l\'accès</button></form>';
    shell($u, 'users', 'Équipe', '<h1>Équipe</h1><p class="hint"><b>Propriétaire</b> : tout, y compris équipe et activité. <b>Gestionnaire</b> : modifie logements, excursions, transferts, photos, prix. <b>Lecture seule</b> : consulte sans modifier.</p>'
      . ($err ? '<p class="sv-err">' . h($err) . '</p>' : '') . ($msg ? '<p class="sv-ok">' . h($msg) . '</p>' : '') . '<ul class="ul">' . $rows . '</ul>'
      . '<form method="post" class="sv-card flat"><h2>Ajouter un utilisateur</h2><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="add">'
      . field('Utilisateur', 'username', 'text', 'autocapitalize="none" required') . field('Nom (facultatif)', 'name') . field('Mot de passe provisoire (10 caractères minimum)', 'password', 'password', 'autocomplete="new-password" required')
      . '<label class="sv-f"><span>Rôle</span><select name="role">' . $ro . '</select></label><button class="sv-btn">Créer</button></form>' . $calSec);
}

if ($path === '/log') activity_page($u);

http_response_code(404);
shell($u, '', 'Introuvable', '<h1>Page introuvable</h1>');
