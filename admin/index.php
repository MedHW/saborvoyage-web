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
require __DIR__ . '/src/prix.php';
require __DIR__ . '/src/trajets.php';
require_once __DIR__ . '/src/dgm.php';
require_once __DIR__ . '/src/dgm_views.php';
require __DIR__ . '/src/stats.php';
require_once __DIR__ . '/src/ads.php';
require_once __DIR__ . '/src/flash.php';
require __DIR__ . '/src/avis.php';
require __DIR__ . '/src/cv.php';
require __DIR__ . '/src/guesser.php';
require __DIR__ . '/src/review_mail.php';
require __DIR__ . '/src/promo_views.php';
require_once __DIR__ . '/src/ambassadors.php';
require __DIR__ . '/src/clients.php';
require __DIR__ . '/src/search.php';
require __DIR__ . '/src/dcr.php';
require __DIR__ . '/src/home.php';
require __DIR__ . '/src/money.php';
require __DIR__ . '/src/notify.php';
require_once __DIR__ . '/src/admcal.php';
require __DIR__ . '/src/reminder.php';
require __DIR__ . '/src/teamcal.php';
require __DIR__ . '/src/app.php';
require __DIR__ . '/src/suivi.php';
require __DIR__ . '/src/clean.php';
require __DIR__ . '/src/clean_views.php';
require __DIR__ . '/src/vehicle.php';
require __DIR__ . '/src/cars.php';
require __DIR__ . '/src/qr.php';
require __DIR__ . '/src/partner.php';
require_once __DIR__ . '/src/quote.php';
require __DIR__ . '/src/day.php';
require __DIR__ . '/src/partners.php';
require __DIR__ . '/src/assign.php';
require __DIR__ . '/src/passkey.php';
if (hourly('seed')) { register_shutdown_function('pk_seed_admins'); register_shutdown_function('rcp_rename_khadija'); }   // crea «admin2» (Mohamed) una sola vez ; basta mirarlo una vez por hora
require __DIR__ . '/src/tgdrv.php';
require __DIR__ . '/src/bank.php';
require __DIR__ . '/src/team_views.php';
require_once __DIR__ . '/src/chauf.php';

if (!is_file(conf_file())) { header('Location: /install.php'); exit; }

$path = '/' . trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/', '/');
$method = $_SERVER['REQUEST_METHOD'];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
/* Sesión: los visitantes de la web pública (catálogo, disponibilidad, estadísticas, reservas, pago…) no la necesitan. Abrir una por visita dejaba un archivo vacío por
   cada llamada (durante 30 días) y una cookie inútil que además impide cualquier caché. Solo se abre si la petición ya trae la cookie del equipo;
   si una ruta pública cae al panel (p. ej. una dirección inventada), me() la abre entonces, como siempre. */
if (isset($_COOKIE['svadm']) || !preg_match('#^/(api/(catalogue|avail|places|distance|stat|pay/methods|promo/check|rent/terms|essai/access|avis/import|rv/.+|mod/.+|p/[A-Za-z0-9_-]+|t/[A-Za-z0-9_-]+|booking(/.+)?)|pay/(go|notify)/.+)$#', $path)) start_session();

/* ---------- API publica (solo lectura, para saborvoyage.com) ---------- */
if ($path === '/api/catalogue') {
    /* Datos públicos de solo lectura, sin credenciales: «*» permite que una caché intermedia (Cloudflare) guarde UNA copia válida para saborvoyage.com y www. */
    header('Access-Control-Allow-Origin: *');
    header('Cache-Control: public, max-age=60, s-maxage=60, stale-while-revalidate=120');
    ical_lazy();
    $body = catalogue_json();
    $etag = '"' . substr(md5($body), 0, 16) . '"';
    header('ETag: ' . $etag);
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo $body; exit;
}

/* ---------- API publica: disponibilidad de un apartamento (calendario de la ficha) ---------- */
if ($path === '/api/avail') {
    rate_limit('av', 120, 60);
    $allowed = array_map('trim', explode(',', cfg()['cors'] ?? 'https://saborvoyage.com,https://www.saborvoyage.com'));
    if ($origin && in_array($origin, $allowed, true)) { header("Access-Control-Allow-Origin: $origin"); header('Vary: Origin'); }
    header('Cache-Control: no-store');
    $acc = (string)($_GET['acc'] ?? ''); $unit = (string)($_GET['unit'] ?? ''); $ok = false;
    $ad = $acc !== '' ? doc_get('acc', $acc) : null;   // una sola consulta, no el catálogo entero
    foreach ($ad['units'] ?? [] as $u) if (($u['id'] ?? '') === $unit) $ok = true;
    if (!$ok) json_out(['error' => 'unknown'], 404);
    json_out(avail_public($acc, $unit));
}

/* ---------- API publica: plazas que quedan por día en una excursión (sin nombres ni reservas) ---------- */
if ($path === '/api/places') {
    rate_limit('pl', 120, 60);
    $allowed = array_map('trim', explode(',', cfg()['cors'] ?? 'https://saborvoyage.com,https://www.saborvoyage.com'));
    if ($origin && in_array($origin, $allowed, true)) { header("Access-Control-Allow-Origin: $origin"); header('Vary: Origin'); }
    header('Cache-Control: no-store');
    require_once __DIR__ . '/src/booking.php';
    $x = null; if (is_string($_GET['exc'] ?? null) && $_GET['exc'] !== '' && ($xd = doc_get('exc', $_GET['exc']))) $x = ['id' => $_GET['exc']] + $xd;
    if (!$x) json_out(['error' => 'unknown'], 404);
    json_out(exc_places_public($x));
}

/* ---------- API publica: distancia por carretera para elegir el tramo de precio de los transfers ----------
   Calculo en src/booking.php (transfer_info): pares de ciudades del admin, cache, Google/ORS (claves del servidor, nunca salen), OSRM publico, estimacion.
   Respuesta: {km, min, src, out, lead}. Resultados en cache para no pagar dos veces el mismo trayecto. */
if ($path === '/api/distance') {
    rate_limit('dist', 60, 60);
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
    unset($ti['lux_n']);   /* le nom de l'hôtel majoré ne sert qu'à l'administration */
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

/* ---------- Opiniones de clientes (publico): el enlace del correo es secreto y de un solo uso ---------- */
if ($path === '/api/rv/public') {
    public_cors('GET, OPTIONS'); rate_limit('cvpub', 240, 600); header('Cache-Control: public, max-age=60');
    json_out(cv_public_list((string)($_GET['k'] ?? ''), (string)($_GET['i'] ?? '')));
}
if (preg_match('#^/api/rv/([a-f0-9]{32})$#', $path, $m)) {
    public_cors('GET, POST, OPTIONS'); rate_limit($method === 'POST' ? 'cvpost' : 'cvget', $method === 'POST' ? 20 : 60, 600); header('Cache-Control: no-store');
    if ($method === 'POST') { $r = cv_submit($m[1], book_json_in()); json_out($r, (int)($r['http'] ?? 200)); }
    json_out(cv_public_state($m[1]));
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
function book_invoice_links(array $b): array {
    try { ensure_bureau_schema(); } catch (Throwable $e) { return []; }
    $o = []; foreach (invoices_of($b) as $i) $o[] = ['n' => $i['number'], 'type' => $i['type'], 'total' => $i['ttc_c'] / 100, 'cur' => $i['currency'], 'url' => admin_base() . '/api/booking/' . $b['ref'] . '/invoice/' . $i['number'] . '.pdf?k=' . book_k($b['ref'])];
    return $o;
}
function book_fail(BookingError $e): never { json_out(['error' => $e->getMessage()] + $e->extra, $e->http); }

if ($path === '/api/essai/access' && in_array($method, ['POST', 'OPTIONS'], true)) {
    public_cors('POST, OPTIONS'); if ($method === 'POST') rate_limit('essai', 10, 600); ensure_booking_schema();
    try { header('Cache-Control: no-store'); json_out(essai_access_api(book_json_in())); } catch (BookingError $e) { book_fail($e); }
}
if ($path === '/api/booking' && in_array($method, ['POST', 'OPTIONS'], true)) {
    public_cors('POST, OPTIONS');
    if ($method === 'POST') rate_limit('bk', essai_env() ? 300 : 12, 600);
    try { json_out(booking_create(book_json_in())); } catch (BookingError $e) { book_fail($e); }
}
/* Metodos de pago disponibles (circulos de la web): solo los activados Y con proveedor listo */
if ($path === '/api/pay/methods') {
    public_cors('GET, OPTIONS'); ensure_booking_schema();
    json_out(['methods' => array_map(fn($k) => ['id' => $k, 'label' => PAY_METHODS[$k]], pay_methods_available())]);
}
/* Comprobar un codigo promocional (solo informa; el canje real se decide al reservar, en el servidor) */
if ($path === '/api/promo/check' && in_array($method, ['POST', 'OPTIONS'], true)) {
    public_cors('POST, OPTIONS');
    rate_limit('promo', 30, 600);
    ensure_booking_schema();
    try { header('Cache-Control: no-store'); json_out(promo_api_check(book_json_in())); } catch (BookingError $e) { book_fail($e); }
}
/* ---------- Sous-traitance : page du partenaire (public ; jeton de 43 caractères ; le serveur décide de ce qui est montré) ---------- */
if (preg_match('#^/api/p/(' . PTN_TOKEN_RE . ')$#', $path, $m)) {
    public_cors('GET, POST, OPTIONS'); rate_limit($method === 'POST' ? 'ptnpost' : 'ptn', $method === 'POST' ? 12 : 90, 600); ensure_booking_schema();
    ptn_api($m[1], $method, $method === 'POST' ? book_json_in() : []);
}
/* ---------- Trajet sur mesure : le lien du client (public ; jeton de 22 caractères ; prix décidé par le serveur) ---------- */
if (preg_match('#^/api/t/(' . QUO_TOKEN_RE . ')$#', $path, $m)) { public_cors('GET, OPTIONS'); rate_limit('quo', 90, 600); ensure_booking_schema(); quo_api($m[1]); }
/* ---------- DGM : « Gérer ma réservation » (public ; le serveur applique les délais, le navigateur n'envoie que des valeurs) ---------- */
if ($path === '/api/mod/find' && in_array($method, ['POST', 'OPTIONS'], true)) {
    public_cors('POST, OPTIONS'); if ($method === 'POST') rate_limit('dgmfind', 20, 600); ensure_booking_schema(); ensure_bureau_schema(); header('Cache-Control: no-store');
    $in = book_json_in();
    $r = dgm_find(strtoupper(trim((string)($in['ref'] ?? ''))), (string)($in['name'] ?? ''), (string)($in['email'] ?? ''), (string)($in['l'] ?? 'fr'));
    json_out($r, (int)($r['http'] ?? 200));
}
if (preg_match('#^/api/mod/(SV-[A-Z0-9]{7})$#', $path, $m)) {
    public_cors('GET, POST, OPTIONS'); rate_limit($method === 'POST' ? 'dgmpost' : 'dgm', $method === 'POST' ? 30 : 120, 600); ensure_booking_schema(); header('Cache-Control: no-store');
    $b = booking_get($m[1]);
    if (!$b || !hash_equals(book_k($b['ref']), (string)($_GET['k'] ?? ''))) json_out(['error' => 'introuvable'], 404);
    $lg = in_array($_GET['l'] ?? '', SITE_LANGS, true) ? (string)$_GET['l'] : dgm_lang($b);
    if ($method === 'POST') { $r = dgm_public_post($b, book_json_in() + ['l' => $lg]); json_out($r, (int)($r['http'] ?? 200)); }
    dgm_schema(); json_out(dgm_client_state($b, $lg));
}
if (preg_match('#^/api/booking/(SV-[A-Z0-9]{7})/invoice/([A-Z]+(?:-[A-Z]+)?-\d{4}-\d{3,9})\.pdf$#', $path, $m)) {
    ensure_booking_schema(); ensure_bureau_schema();
    $b = booking_get($m[1]); $inv = $b ? invoice_get($m[2]) : null;
    if (!$b || !$inv || (int)$inv['booking_id'] !== (int)$b['id'] || !hash_equals(book_k($b['ref']), (string)($_GET['k'] ?? ''))) { http_response_code(404); exit('Introuvable'); }
    send_pdf(invoice_pdf(invoice_snap($inv)), invoice_filename($inv));
}
/* Location de voitures : conditions en vigueur (publiques) et contrat du client (avec la clé de sa réservation, une fois payée) */
if ($path === '/api/rent/terms') {
    public_cors('GET, OPTIONS'); rate_limit('rterms', 120, 600); header('Cache-Control: public, max-age=60');
    json_out(rent_terms_public(site_lang(is_string($_GET['l'] ?? null) ? $_GET['l'] : 'fr')));
}
if (preg_match('#^/api/booking/(SV-[A-Z0-9]{7})/contrat\.pdf$#', $path, $m)) {
    rate_limit('bkref', 60, 600); ensure_booking_schema(); ensure_bureau_schema();
    $b = booking_get($m[1]);
    if (!$b || !hash_equals(book_k($b['ref']), (string)($_GET['k'] ?? '')) || $b['kind'] !== 'rent' || $b['status'] !== 'paid') { http_response_code(404); exit('Introuvable'); }
    send_pdf(rent_contract_pdf($b), rent_contract_name($b));
}
if (preg_match('#^/api/booking/(SV-[A-Z0-9]{7})(/pay)?$#', $path, $m)) {
    rate_limit('bkref', 60, 600);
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
    json_out(['ref' => $b['ref'], 'status' => $st, 'kind' => $b['kind'], 'label' => $b['item_label'], 'car' => $b['kind'] === 'rent' ? (string)($b['d']['models'] ?? '') : '', 'name' => $b['customer_name'], 'email' => $b['email'],
              'total' => $b['total_c'] / 100, 'paid' => $b['paid_c'] / 100, 'balance' => ($b['paid_c'] ? $b['total_c'] - $b['paid_c'] : 0) / 100, 'due' => $b['due_c'] / 100,
              'test' => $b['gateway'] === 'sandbox', 'starts' => $b['starts_on'], 'ends' => $b['ends_on'], 'code' => (string)($b['code'] ?? ''), 'contract' => $st === 'paid' && $b['kind'] === 'rent' ? rent_contract_url($b) : '', 'invoices' => $st === 'paid' || $st === 'refunded' || $st === 'cancelled' ? book_invoice_links($b) : []]);
}
/* Pagina que firma y envia el pago al paywall de Payzone (el navegador solo recibe payload + firma, nunca la clave) */
if (preg_match('#^/pay/go/(SV-[A-Z0-9]{7})$#', $path, $m) && $method === 'GET') {
    ensure_booking_schema();
    $b = booking_get($m[1]); $tk = (string)($_GET['t'] ?? '');
    if (!$b || $b['gateway'] !== 'payzone' || !hash_equals(book_k($b['ref']), (string)($_GET['k'] ?? '')) || !q('SELECT 1 FROM pay_tokens WHERE booking_id=? AND token=?', [$b['id'], $tk])->fetch()) { http_response_code(404); exit('Introuvable'); }
    if (!in_array(booking_view_status($b), ['pending', 'failed', 'expired'], true)) { header('Location: ' . public_base() . lang_prefix((string)$b['lang']) . '/paiement/' . $b['ref'] . '/' . book_k($b['ref']), true, 302); exit; }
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
    header('Location: ' . public_base() . lang_prefix((string)$b['lang']) . '/paiement/' . $b['ref'] . '/' . book_k($b['ref']), true, 302); exit;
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
/* Webhook de Telegram (mensajes privados de los chauffeurs) : firmado con el secret_token que enviamos al activarlo. */
if ($path === '/tg/hook' && $method === 'POST') {
    if (!hash_equals(ical_token('tg-hook'), (string)($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? ''))) { http_response_code(403); exit; }
    $upd = json_decode((string)file_get_contents('php://input'), true);
    http_response_code(200); header('Content-Type: text/plain');
    if (is_array($upd)) { try { tgd_handle($upd); } catch (Throwable $e) { error_log('tg hook: ' . $e->getMessage()); } }
    echo 'ok'; exit;
}
/* Lectura automatica de los calendarios (cron de Hostinger cada 15 min): /ical/sync?t=<clave>. */
if ($path === '/ical/sync') {
    if (!hash_equals(ical_token('cron'), (string)($_GET['t'] ?? ''))) { http_response_code(404); exit('Not found'); }
    header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store');
    $done = ical_sync_due(max(60, (int)($_GET['age'] ?? 600)), 45);
    try { ptn_tick_all(); } catch (Throwable $e) {}   // sous-traitance : délais des partenaires
    nt_meta_set('ical_last', gmdate('Y-m-d H:i:s'));
    echo 'ok ' . count($done) . " calendrier(s) lu(s)\n"; exit;
}
/* Recordatorio de la vispera (cron de Hostinger, cada hora): /cron/rappels?t=<clave>[&dry=1][&force=1] */
if ($path === '/cron/rappels') {
    if (!hash_equals(ical_token('cron-rem'), (string)($_GET['t'] ?? ''))) { http_response_code(404); exit('Not found'); }
    header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store');
    [$n, $ko, $list, $ran] = rem_run(isset($_GET['force']), isset($_GET['dry']));
    try { ptn_tick_all(); } catch (Throwable $e) {}
    try { [$cn, $cko, $cl, $con] = cv_run(isset($_GET['dry'])); } catch (Throwable $e) { $cn = $cko = 0; $cl = []; $con = false; }   // opiniones: un fallo aqui nunca frena los recordatorios
    try { $cm = cv_monthly(isset($_GET['dry'])); } catch (Throwable $e) { $cm = ['sent' => false, 'month' => '', 'n' => 0]; }
    echo ($cm['sent'] ? 'bilan avis ' . $cm['month'] . " envoye\n" : '') . ($con ? 'avis ' . (isset($_GET['dry']) ? 'dry ' . count($cl) : "$cn envoye(s), $cko echec(s)") . "\n" : '') . ($ran ? (isset($_GET['dry']) ? 'dry ' . count($list) . ' a envoyer: ' . implode(', ', $list) : "ok $n envoye(s), $ko echec(s)") . "\n" : "attente 17h (heure du Maroc)\n"); exit;
}
/* Calendarios de reservas confirmadas (equipo): URL secreta con token, ver src/notify.php */
if (preg_match('#^/cal/([a-z]+)\.ics$#', $path, $m)) cal_serve($m[1]);
/* Calendario iCal publico (lo leen Airbnb, Booking u otros): todas las fechas ocupadas; ?for= omite las de esa plataforma */
if (preg_match('#^/ical/(.+)-(u[0-9a-z]*)\.ics$#', $path, $m)) {
    $key = $m[1] . '--' . $m[2];
    if (!hash_equals(ical_token($key), (string)($_GET['t'] ?? ''))) { http_response_code(404); exit('Not found'); }
    $for = (string)($_GET['for'] ?? ''); if (!in_array($for, ICAL_SRC_IMPORT, true)) $for = '';
    ical_lazy();
    header('Content-Type: text/calendar; charset=utf-8'); header('Content-Disposition: inline; filename="sabor-voyage.ics"'); header('Cache-Control: public, max-age=300');
    echo ical_export($key, $for); exit;
}

/* ---------- Login ---------- */
if ($path === '/sso') {   // entrée depuis l'application (réception) : jeton à usage unique, 60 s
    $t = (string)($_GET['t'] ?? ''); $k = sso_key('asso:', $t); $v = preg_match('/^[a-f0-9]{48}$/', $t) ? nt_meta_get($k) : null;
    header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer');
    if ($v !== null) nt_meta_set($k, '');
    [$uid, $exp, $dev] = $v ? array_pad(explode('|', $v), 3, '') : ['0', '0', ''];   // $dev : empreinte de l'accès de l'application sur cet appareil
    $ur = (int)$uid > 0 && (int)$exp >= time() && $dev !== '' && sess_app_ok($dev) ? q("SELECT * FROM users WHERE id=? AND active=1 AND role IN ('reception','owner')", [(int)$uid])->fetch() : null;
    /* propriétaire : seulement si l'entrée directe est ouverte ici et si ce compte est bien l'un des deux liés à l'application (revérifié à l'arrivée) */
    if ($ur && $ur['role'] === 'owner' && !(app_owner_sso_on() && in_array($ur['username'], APP_OWNER_ADMIN, true))) $ur = null;
    if (!$ur) { header('Location: /login'); exit; }
    start_session(); pk_open_session($ur, true); $_SESSION['app_dev'] = $dev; audit('login', $ur, '', '', 'depuis l\'application'); $to = $ur['role'] === 'owner' && is_string($_GET['r'] ?? null) && preg_match('/^SV-[A-Z0-9]{7}$/D', $_GET['r']) ? '/reservations/' . $_GET['r'] . (($_GET['at'] ?? '') === 'd' ? '/sous-traiter' : '') : '';   // depuis une fiche de l'application : jamais une adresse libre
    header('Location: ' . ($to ?: ($ur['role'] === 'owner' ? '/' : '/contenu'))); exit;
}
if ($path === '/login' && $method === 'POST') {
    if (!csrf_ok($_POST['csrf'] ?? null)) login_page('Session expirée, réessayez.');
    $un = mb_strtolower(trim((string)($_POST['username'] ?? '')));
    if (throttled($un)) { audit('login_bloque', null, '', $un); login_alert($un); login_page('Trop de tentatives. Patientez 15 minutes.', $un); }
    $u = q('SELECT * FROM users WHERE username=? AND active=1', [$un])->fetch();
    // mismo coste aunque el usuario no exista (evita enumerar usuarios)
    $ok = pw_ok((string)($_POST['password'] ?? ''), $u['pass_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuF4xYzJ9o6c6l7Z8y1Qb5v5l3k1m1m1m');
    if (!$u || !$ok) { note_attempt($un, false); audit('login_echec', null, '', $un); usleep(400000); login_page('Utilisateur ou mot de passe incorrect.', $un); }
    $rem = !empty($_POST['remember']);
    if ($u['role'] === 'reception') {   // réception : accès limité aux logements, sans argent ni factures → pas de 2FA, session longue
        note_attempt($un, true); if ($u['totp_secret'] !== '') q("UPDATE users SET totp_secret='', totp_ok=0 WHERE id=?", [$u['id']]);
        pk_open_session($u, true); audit('login', $u, '', '', 'réception : sans 2FA'); header('Location: /'); exit;
    }
    if (in_array($u['role'], NO_2FA_ROLES, true)) {   // Coordination : sans code pour l'instant (la clé 2FA déjà enregistrée est gardée, pour le jour où on le rétablit)
        note_attempt($un, true); pk_open_session($u, $rem); audit('login', $u, '', '', 'sans 2FA (' . $u['role'] . ')'); header('Location: /'); exit;
    }
    if ($rem && (int)$u['totp_ok'] === 1 && pk_trusted($u)) {   // dispositivo de confianza: el código de 2 pasos solo se pide cada 30 días
        note_attempt($un, true); pk_open_session($u, true); audit('login', $u, '', '', 'appareil de confiance'); header('Location: /'); exit;
    }
    session_regenerate_id(true);
    $_SESSION['pre'] = (int)$u['id']; $_SESSION['pre_t'] = time(); $_SESSION['pre_rem'] = $rem ? 1 : 0; unset($_SESSION['uid'], $_SESSION['full']);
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
        $rem = !empty($_SESSION['pre_rem']); unset($_SESSION['pre_rem']);
        if ($rem) pk_trust_set($u);
        pk_open_session($u, $rem);
        audit('login', $u);
        header('Location: /'); exit;
    }
    totp_page($u);
}
if ($path === '/passkey/login/options' && $method === 'POST') { json_out(pk_login_options()); }
if ($path === '/passkey/login/verify' && $method === 'POST') {
    $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
    if (throttled('passkey')) json_out(['error' => 'Trop de tentatives. Patientez 15 minutes.'], 429);
    [$pu, $perr] = pk_login_verify($in);
    if (!$pu) { note_attempt('passkey', false); audit('login_passkey_echec', null, '', '', $perr); usleep(300000); json_out(['error' => $perr], 401); }
    note_attempt('passkey', true); pk_open_session($pu, true); audit('login', $pu, '', '', 'empreinte / Face ID');
    json_out(['ok' => true]);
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

/* Empreinte de l'état pour Accueil et Réservations : un code opaque, aucune donnée ; toute personne connectée peut la lire */
if ($path === '/live.json') {
    ensure_booking_schema(); header('Cache-Control: no-store');
    $r = q("SELECT (SELECT COUNT(*) FROM bookings) n, (SELECT COALESCE(MAX(updated_at),'') FROM bookings) t, (SELECT COUNT(*) FROM bookings WHERE status='paid') p")->fetch();
    json_out(['v' => substr(md5(json_encode(array_values($r ?: [])) . '|' . (string)nt_meta_get('app_rev')), 0, 12)]);
}

vw_route($u, $path, $method);
vw_gate($u, $path, $method);
team_cookie();   // ses visites sur le site public ne comptent plus dans les statistiques
sup_gate($u, $path);
rcp_gate($u, $path, $method);
gst_gate($u, $path, $method);
if (str_starts_with($path, '/passkey/') && $method === 'POST') {
    $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
    if (!csrf_ok($_SERVER['HTTP_X_CSRF'] ?? null)) json_out(['error' => 'Session expirée.'], 403);
    if ($path === '/passkey/reg/options') json_out(pk_reg_options($u));
    if ($path === '/passkey/reg/verify') { $e = pk_reg_verify($u, $in); $e ? json_out(['error' => $e], 400) : json_out(['ok' => true]); }
    if ($path === '/passkey/delete') { pk_schema(); q('DELETE FROM adm_passkey WHERE id=? AND user_id=?', [(int)($in['id'] ?? 0), $u['id']]); audit('passkey_retiree', $u); json_out(['ok' => true]); }
    json_out(['error' => 'not found'], 404);
}
if ($path === '/aujourdhui' || ($path === '/' && day_role($u))) day_page($u);   // direction et gestion : la journée d'abord
if ($path === '/accueil' && !sup_allows($u, '#dir')) { http_response_code(403); shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Cette page est réservée à la direction.</p>'); }
if ($path === '/' || $path === '/accueil') home_page($u);
if ($path === '/contenu') { ical_lazy(); panel_page($u); }

/* Diccionario de textos de la web publica (para la pestana «Textes»): se lee del sitio, no se duplica */
if ($path === '/api/i18n-dict.js') {
    $f = dirname(__DIR__) . '/i18n-dict.js';
    header('Content-Type: application/javascript; charset=utf-8'); header('Cache-Control: no-store');
    echo is_file($f) ? file_get_contents($f) : '/* sin diccionario */'; exit;
}

/* Tâches (liste partagée avec calendar.saborvoyage.com) : le jeton CSRF voyage dans le corps de la requête, comme sur le calendrier */
if ($path === '/api/tasks') { ensure_tc_schema(); admin_tasks_api($u, $method); }
if ($path === '/api/lieux' && $method === 'GET') { if (!can_edit($u)) json_out(['error' => 'forbidden'], 403); dcr_places_api(); }   // recherche d'adresses (réservations externes)
/* ---------- API privada ---------- */
if (str_starts_with($path, '/api/')) {
    if ($method !== 'GET' && !csrf_ok($_SERVER['HTTP_X_CSRF'] ?? null)) json_out(['error' => 'csrf'], 403);
    if ($method !== 'GET' && !can_edit($u)) json_out(['error' => 'lecture seule'], 403);

    if ($path === '/api/exc-places' && $method === 'GET') {   // places réservées par jour, pour « Prix & saisons » : mêmes accès que le contenu du site (la réception est refusée par rcp_gate)
        if (!sup_allows($u, 'contenu')) json_out(['error' => 'forbidden'], 403);
        header('Cache-Control: no-store');
        $x = null; foreach (doc_all()['exc'] as $e) if (is_string($_GET['exc'] ?? null) && $e['id'] === $_GET['exc']) $x = $e;
        if (!$x) json_out(['error' => 'unknown'], 404);
        json_out(['cap' => exc_cap($x), 'd' => (object)exc_taken((string)$x['id'], today_ma(), gmdate('Y-m-d', time() + 760 * 86400))]);
    }
    if (preg_match('#^/api/doc/([a-z]+)/([a-z0-9_-]{1,64})$#i', $path, $m)) {
        [, $kind, $id] = $m;
        if (!in_array($kind, KINDS, true)) json_out(['error' => 'kind'], 400);
        if ($kind === 'flash') json_out(['error' => 'forbidden'], 403);   // les offres flash passent seulement par /offres-flash (direction, champs vérifiés)
        $old = doc_get($kind, $id);
        if ($method === 'PUT') {
            $raw = file_get_contents('php://input');
            if (strlen($raw) > 600000) json_out(['error' => 'trop gros'], 413);
            $d = json_decode($raw, true);
            if (!is_array($d)) json_out(['error' => 'json'], 400);
            unset($d['id']);
            $d = pxr_guard($u, $kind, $id, $d, is_array($old) ? $old : null);   // prix que ce rôle ne règle pas : remis tels quels, ou refus
            if ($d === null) json_out(['error' => 'Ce prix est réservé à la direction.'], 403);
            if ($kind === 'rev') $d = rev_clean($d);
            if ($kind === 'crew' && ($d = crew_clean($d)) === null) json_out(['error' => 'Indiquez un prénom ou un nom.'], 400);
            if ($kind === 'acc') {
                $gc = geo_clean($d['geo'] ?? null); if ($gc) $d['geo'] = $gc; else unset($d['geo']);
                if (is_array($d['units'] ?? null)) foreach ($d['units'] as $i => $un) {   // info de chaque appartement : description, repère, position (mêmes limites que la résidence)
                    if (!is_array($un)) continue;
                    $ug = geo_clean($un['geo'] ?? null); if ($ug) $un['geo'] = $ug; else unset($un['geo']);
                    foreach (['about' => 220, 'loc' => 90] as $f => $mx) { $t = trim((string)($un[$f] ?? '')); if ($t === '') unset($un[$f]); else $un[$f] = mb_substr($t, 0, $mx); }
                    $d['units'][$i] = acc_rule_clean($un);
                }
            }   // posición Google Maps: solo Marruecos
            if ($kind === 'cal') { // solo se aceptan los enlaces; las fechas las gestionan la sync, las reservas y /api/ical/*
                $u2 = []; foreach (ICAL_SRC_IMPORT as $s0) $u2[$s0] = ical_clean_url((string)($d['urls'][$s0] ?? ''));
                $doc = cal_update($id, function (array $c) use ($u2) { $c['urls'] = $u2; return $c; }, $u['username']);
                audit('modification', $u, 'cal', $id, 'Liens iCal');
                json_out(['ok' => true, 'doc' => $doc]);
            }
            if ($kind === 'sg') { if ($id !== 'main') json_out(['error' => 'key'], 400); $d = sg_clean($d); }
            if ($kind === 'px') { if (!preg_match('/^[a-z0-9_-]{1,64}--u[0-9a-z]*$/i', $id)) json_out(['error' => 'key'], 400); $d = px_clean($d); }
            if (!in_array($kind, ['site', 'cal'], true) && !is_string($d['n'] ?? $d['name'] ?? null)) { /* tarif/loc admiten otras formas */ }
            if ($kind === 'tarif' && $id === 'conf') {   // courbe de prix : valeurs vérifiées ici ; un ancien éditeur qui réécrit le document ne l'efface pas ; seuls les comptes qui gèrent les prix la modifient
                $oc = is_array($old) ? ($old['curve'] ?? null) : null;
                if (!array_key_exists('curve', $d) && $oc !== null) $d['curve'] = $oc;
                if (array_key_exists('curve', $d)) {
                    $d['curve'] = curve_conf($d['curve']);
                    if ($d['curve'] != curve_conf($oc) && !(can_edit_money($u) && sup_allows($u, 'contenu'))) json_out(['error' => 'forbidden'], 403);
                }
            }
            if ($old !== null && $kind !== 'px' && $old != $d) rev_save($kind, $id, 'modification', $old, $u['username']);   // historial
            doc_put($kind, $id, $d, $u['username']);
            audit($old === null ? 'creation' : 'modification', $u, $kind, $id, diff_summary($old, $d));
            json_out($kind === 'acc' ? ['ok' => true, 'ical' => ical_tokens_for($id, $d)] : ['ok' => true]);   // un logement nuevo recibe aquí sus claves iCal: sin recargar la página
        }
        if ($method === 'DELETE') {
            if ($old !== null) rev_save($kind, $id, 'suppression', $old, $u['username']);   // a la corbeille
            doc_del($kind, $id);
            audit('suppression', $u, $kind, $id, 'Suppression');
            json_out(['ok' => true]);
        }
        json_out(['error' => 'method'], 405);
    }
    if ($path === '/api/geo/resolve' && $method === 'POST') {   // enlace corto de Google Maps → posición (solo hosts de Google; mismo permiso que editar)
        $b0 = json_decode(file_get_contents('php://input'), true) ?: [];
        $g = geo_resolve((string)($b0['url'] ?? ''));
        json_out($g ? ['ok' => true, 'lat' => $g['lat'], 'lng' => $g['lng'], 'url' => $g['url']] : ['ok' => false], $g ? 200 : 422);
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
            if (($b['src'] ?? '') === 'site' && is_string($b['t'] ?? null) && $b['t'] !== '' && ($bk = booking_get($b['t'])) && $bk['status'] === 'paid')   // une réservation en cours garde ses nuits : elles se libèrent quand on l'annule
                json_out(['ok' => false, 'why' => 'resa', 'doc' => doc_get('cal', $key)]);
            $doc = cal_update($key, function (array $c) use ($b) {
                $c['blocks'] = array_values(array_filter($c['blocks'], fn($k) => !($k['a'] === ($b['a'] ?? '') && $k['b'] === ($b['b'] ?? '') && ($k['src'] ?? '') === ($b['src'] ?? '') && (($b['src'] ?? '') !== 'site' || !is_string($b['t'] ?? null) || ($k['t'] ?? '') === $b['t']) && in_array($k['src'] ?? '', ['manuel', 'site'], true))));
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
        if (essai_env()) json_out(['error' => 'Envoi de photos désactivé dans l\'environnement d\'essai.'], 403); // la carpeta uploads es la misma que la real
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
    $rcpA = $u['role'] === 'reception';   // la réception ne change ni son mot de passe ni une clé 2FA (inutile pour elle) : le propriétaire s'en charge
    if ($rcpA && $method === 'POST') { $err = 'Seul le propriétaire peut modifier ce compte.'; }
    elseif ($method === 'POST' && ($_POST['do'] ?? '') === 'newkey') {
        /* regenerar la clave de la doble verificacion: pide la contrasena, invalida la clave anterior y cierra la sesion */
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée.';
        elseif (!password_verify((string)($_POST['pw'] ?? ''), $u['pass_hash'])) { $err = 'Mot de passe incorrect.'; audit('2fa_regen_echec', $u); }
        else {
            q('UPDATE users SET totp_secret=?, totp_ok=0, totp_last=0 WHERE id=?', [b32_enc(random_bytes(20)), $u['id']]);
            audit('2fa_regen', $u); pk_trust_clear($u);
            $_SESSION = []; session_destroy(); header('Location: /login'); exit;
        }
    } elseif ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée.';
        elseif (!password_verify((string)$_POST['old'], $u['pass_hash'])) { $err = 'Mot de passe actuel incorrect.'; audit('mdp_echec', $u); }
        elseif ($_POST['new'] !== $_POST['new2']) $err = 'Les deux nouveaux mots de passe sont différents.';
        elseif ($e = pw_strong((string)$_POST['new'])) $err = $e;
        else { q('UPDATE users SET pass_hash=? WHERE id=?', [pw_hash((string)$_POST['new']), $u['id']]); $_SESSION['pv'] = pw_mark(q('SELECT pass_hash FROM users WHERE id=?', [$u['id']])->fetch()); audit('mdp_change', $u); $msg = 'Mot de passe modifié.'; }
    }
    shell($u, 'account', 'Mon compte', '<h1>Mon compte</h1><p>Connecté : <b>' . h($u['username']) . '</b> · rôle ' . h(ROLES[$u['role']]) . '</p>' . pk_account_card($u) . ($rcpA ? '<p class="hint">Votre mot de passe est géré par le propriétaire.</p>' . ($err ? '<p class="sv-err">' . h($err) . '</p>' : '') : '')
      . ($rcpA ? '' : ('<form method="post" class="sv-card flat"><h2>Changer le mot de passe</h2><input type="hidden" name="csrf" value="' . h(csrf()) . '">'
      . field('Mot de passe actuel', 'old', 'password', 'autocomplete="current-password" required') . field('Nouveau (4 caractères minimum)', 'new', 'password', 'autocomplete="new-password" required')
      . field('Répéter le nouveau', 'new2', 'password', 'autocomplete="new-password" required')
      . ($err ? '<p class="sv-err">' . h($err) . '</p>' : '') . ($msg ? '<p class="sv-ok">' . h($msg) . '</p>' : '') . '<button class="sv-btn">Enregistrer</button></form>'
      . '<form method="post" class="sv-card flat"><h2>Double vérification (2FA)</h2><p class="hint">Si vous avez changé de téléphone, ou si la clé a été vue par quelqu\'un d\'autre, générez une nouvelle clé. L\'ancienne cesse de fonctionner et vous serez déconnecté : à la prochaine connexion, le site affichera la nouvelle clé à ajouter dans Google Authenticator.</p><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="newkey">'
      . field('Votre mot de passe', 'pw', 'password', 'autocomplete="current-password" required') . '<button class="sv-btn ghost">Générer une nouvelle clé</button></form>')));
}

/* ---------- Estadisticas (todos los roles pueden verlas; son datos agregados y anonimos) ---------- */
if ($path === '/guesser' || str_starts_with($path, '/guesser/')) { ensure_booking_schema(); gs_route($u, $path, $method); }
if ($path === '/stats') stats_page($u);
if ($path === '/stats/team') stats_team($u, $method);
if ($path === '/stats/data') json_out(stats_data());
if ($path === '/stats/export') { if (!can_edit($u)) json_out(['error' => 'forbidden'], 403); stats_export(); }
if ($path === '/stats/dictionary') json_out(['schema_version' => ST_SCHEMA, 'tables' => st_dictionary()]);

/* ---------- Reservas y pagos (todos los roles ven; solo propietario y gestor modifican) ---------- */
if ($path === '/reservations/delegations.json' && $method === 'GET') ptn_live_api($u);   // avis en direct : direction et gestion (vérifié dedans)
if (preg_match('#^/reservations/(SV-[A-Z0-9]{7})/sous-traiter$#', $path, $pm)) ptn_page($u, $pm[1], $method);   // direction uniquement (vérifié dedans)
if (preg_match('#^/reservations/(SV-[A-Z0-9]{7})/tiers$#', $path, $pm) && $method === 'POST') third_api($u, $pm[1]);   // direction et gestion (vérifié dedans)
if (preg_match('#^/reservations/(SV-[A-Z0-9]{7})/chauffeur$#', $path, $pm) && $method === 'POST') svc_api($u, $pm[1]);   // direction uniquement (vérifié dedans)
if (preg_match('#^/reservations/(SV-[A-Z0-9]{7})/contrat\.pdf$#', $path, $pm) && $method === 'GET') {   // mêmes droits que la réservation
    ensure_booking_schema(); ensure_bureau_schema(); $b = booking_get($pm[1]);
    if (!$b || $b['kind'] !== 'rent') { http_response_code(404); exit('Introuvable'); }
    send_pdf(rent_contract_pdf($b), rent_contract_name($b), true);
}
if ($path === '/reservations' || $path === '/reservations.csv' || preg_match('#^/reservations/(SV-[A-Z0-9]{7})$#', $path, $rm)) {
    ensure_booking_schema();
    if ($path === '/reservations.csv') resa_csv($u);
    if (isset($rm[1])) resa_detail($u, $rm[1]);
    resa_list($u);
}

if ($path === '/modifications' || str_starts_with($path, '/modifications/')) dgm_page($u, $path, $method);

if ($path === '/clients') clients_page($u);
if ($path === '/recherche') search_page($u);
if ($path === '/reservations-externes') dcr_page($u);
if ($path === '/sur-mesure') quo_page($u, $method);   // direction et gestion uniquement (vérifié dedans)
if ($path === '/prix') prix_route($u, $path, $method);
if ($path === '/trajets-perso') trp_route($u, $path, $method);   // direction et Coordination : même liste (vérifié dedans)
if ($path === '/vehicules' || str_starts_with($path, '/vehicules/')) cars_route($u, $path, $method);   // solo propietarios (comprobado dentro)
if ($path === '/essais') essai_page($u);   // solo propietarios (comprobado dentro)
if ($path === '/suivi' || str_starts_with($path, '/suivi/')) suivi_route($u, $path, $method);
if ($path === '/appartements' || str_starts_with($path, '/appartements/')) clean_route($u, $path, $method);
if ($path === '/partenaires' || str_starts_with($path, '/partenaires/')) pd_route($u, $path, $method);   // direction uniquement (contrôlé dans pd_route et par sup_section_of)
if ($path === '/avis-clients') cv_page($u, $method);

if ($path === '/ambassadeurs' || str_starts_with($path, '/ambassadeurs/')) { ensure_booking_schema(); amb_route($u, $path, $method); }

/* ---------- Publicité : étude et résultats réels des annonces (direction uniquement, contrôlé dans ads_route) ---------- */
if ($path === '/ads' || str_starts_with($path, '/ads/')) ads_route($u, $path, $method);
/* ---------- Offres flash (direction : propriétaire et gérant, contrôlé dans flash_route) ---------- */
if ($path === '/offres-flash' || str_starts_with($path, '/offres-flash/')) flash_route($u, $path, $method);

if ($path === '/gains' || str_starts_with($path, '/gains/')) { ensure_booking_schema(); bank_route($u, $path, $method); }

if ($path === '/promos' || str_starts_with($path, '/promos/')) { ensure_booking_schema(); promo_route($u, $path, $method); }

if ($path === '/bureaucratie' || str_starts_with($path, '/bureaucratie/')) { ensure_bureau_schema(); bureau_route($u, $path, $method); }

if ($path === '/calendriers' || str_starts_with($path, '/calendriers/')) admcal_route($u, $path);
if ($path === '/synchronisation') calendars_page($u);
if ($path === '/telegram') telegram_page($u);
if ($path === '/moyens-paiement') pay_methods_page($u);
if ($path === '/trash' || $path === '/trash/versions') handle_trash($u, $method, $path === '/trash/versions');
if ($path === '/encaissements' || str_starts_with($path, '/encaissements/')) { ensure_booking_schema(); money_page($u, $path); }   // direction uniquement (vérifié dedans)
if ($path === '/chauffeur') { ensure_booking_schema(); chauf_admin_page($u); }
if ($path === '/location') { ensure_booking_schema(); rent_admin_page($u); }
if ($path === '/a-venir') { pend_page($u); }
if ($path === '/taches') { ensure_tc_schema(); admin_tasks_page($u); }

/* ---------- Solo propietario ---------- */
if ($u['role'] !== 'owner') { http_response_code(403); shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Cette page est réservée au propriétaire.</p>'); }

if ($path === '/users' || str_starts_with($path, '/users/')) team_route($u, $path, $method);

if ($path === '/log' && $u['role'] === 'owner') activity_page($u);
if ($path === '/log/resume' && $u['role'] === 'owner') activity_summary($u);
if ($path === '/notifications') { ensure_booking_schema(); paynote_page($u); }
if ($path === '/notifications/new.json') { ensure_booking_schema(); paynote_json($u); }

http_response_code(404);
shell($u, '', 'Introuvable', '<h1>Page introuvable</h1>');
