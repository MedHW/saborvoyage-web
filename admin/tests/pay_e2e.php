<?php
declare(strict_types=1);
/* Prueba de extremo a extremo del COBRO contra una base REAL (MariaDB en CI) y el servidor HTTP real (php -S, 8 procesos).
   Pasarela 'payzone' con claves FALSAS: la prueba juega el papel de Payzone (firma el aviso con la clave de aviso falsa).
   Cubre: reserva (transfer, alojamiento, excursion; total/30 %; promo), /pay/go y firma PayWall, /pay/notify/payzone (firma, idempotencia,
   importe/moneda, CHARGED/DECLINED/CANCELLED, avisos desordenados, reintento, doble cobro, concurrencia), retorno, factura sin huecos, promo.
   Uso: SV_DSN='mysql:host=127.0.0.1;dbname=sv;charset=utf8mb4' SV_USER=root SV_PASS=root php admin/tests/pay_e2e.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe (serveur réel ?).\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_e2e_' . getmypid() . '.db';
$port = (int)(getenv('SV_PORT') ?: 8765); $base = "http://127.0.0.1:$port";
const SECRET = 'fake-paywall-secret', NKEY = 'fake-notification-key', MERCH = 'FAKEMERCHANT';
file_put_contents($conf, '<?php return ' . var_export([
    'dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret', 'admin_url' => $base, 'public_url' => 'https://saborvoyage.test/',
    'distance_daily' => 0, 'payments' => ['gateway' => 'payzone', 'ip_hourly' => 1000, 'ip_pending_acc' => 50, 'payzone' => ['paywall_url' => 'https://paywall.example/pay', 'merchant_account' => MERCH, 'paywall_secret' => SECRET, 'notification_key' => NKEY]],
    'notify_email' => 'test@example.com', 'mail_from' => 'noreply@example.com',
], true) . ';');
$srv = null;
register_shutdown_function(function () use ($conf, &$srv) { @unlink($conf); if (is_resource($srv)) { proc_terminate($srv); } });
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = '127.0.0.1';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
echo 'Base : ' . (is_mysql() ? 'MySQL/MariaDB' : 'SQLite') . "\n";

/* SV_RESET=1: vacia la base de PRUEBA (nunca apuntar a una base real) */
if (getenv('SV_RESET') && is_mysql()) { db()->exec('SET FOREIGN_KEY_CHECKS=0'); foreach (db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) db()->exec("DROP TABLE `$t`"); }
/* esquema + catalogo de prueba (como install.php) */
create_schema(); ensure_booking_schema(); ensure_bureau_schema(); promo_ensure();
$seed = json_decode(file_get_contents("$root/src/seed.json"), true);
foreach (['acc', 'exc', 'fleet', 'loc', 'tarif'] as $k) foreach ($seed[$k] ?? [] as $i => $d) { $id = $d['id']; unset($d['id']); $d['o'] = $i; doc_put($k, $id, $d, 'install'); }
doc_put('site', 'main', $seed['site'] ?? [], 'install'); mad_mark();

$srv = proc_open([PHP_BINARY, '-d', 'sendmail_path=/bin/true', '-S', "127.0.0.1:$port", "$root/index.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp, $root, ['PHP_CLI_SERVER_WORKERS' => '8', 'PATH' => getenv('PATH')]);
for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', $port)) break; usleep(100000); }

function http(string $m, string $url, ?string $body = null, array $h = []): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $m, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => $h, CURLOPT_FOLLOWLOCATION => false]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    $r = curl_exec($ch); $c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE); curl_close($ch);
    $hd = substr((string)$r, 0, $hs); $bd = substr((string)$r, $hs);
    return ['code' => $c, 'head' => $hd, 'body' => $bd, 'json' => json_decode($bd, true)];
}
function book(array $in): array { global $base; return http('POST', "$base/api/booking", json_encode($in + ['el' => 5000, 'accepted' => true, 'lang' => 'fr', 'customer' => ['name' => 'Test Client', 'email' => 'cli' . random_int(1, 9999999) . '@example.com', 'phone' => '+212600000000']]), ['Content-Type: application/json']); }
function notify_body(string $chargeId, string $orderId, string $status, float $amount, string $cur = 'MAD', int $rc = 0, string $txState = 'APPROVED', string $txType = 'CHARGE', string $gid = ''): string {
    return json_encode(['id' => $chargeId, 'orderId' => $orderId, 'internalId' => '2347897968234687234', 'status' => $status, 'merchantAccount' => MERCH,
        'lineItem' => ['amount' => $amount, 'currency' => $cur, 'description' => 'x', 'taxCode' => 'NT', 'taxIncludedInPrice' => true],
        'transactions' => [['timestamp' => '2026-12-15T15:07:17Z', 'gatewayProvidedId' => $gid ?: 'gw-' . bin2hex(random_bytes(4)), 'type' => $txType, 'state' => $txState, 'amount' => $amount, 'currency' => $cur, 'resultCode' => $rc, 'responseText' => 'x']],
        'paymentType' => 'CREDIT_CARD', 'paymentMethod' => 'Visa', 'created' => '2026-12-15T15:07:16Z', 'amountRemaining' => $amount]);
}
function notify(string $body, ?string $sig = null): array { global $base; return http('POST', "$base/pay/notify/payzone", $body, ['Content-Type: application/json', 'X-Callback-Signature: ' . ($sig ?? hash_hmac('sha256', $body, NKEY))]); }
function row(string $ref): array { return q('SELECT * FROM bookings WHERE ref=?', [$ref])->fetch(); }
function tok(string $payUrl): string { parse_str((string)parse_url($payUrl, PHP_URL_QUERY), $q); return (string)$q['t']; }
function go(string $payUrl): array { // lo que el navegador recibe en /pay/go y reenvia al paywall
    $r = http('GET', $payUrl); preg_match('/name="payload" value="([^"]*)"/', $r['body'], $a); preg_match('/name="signature" value="([^"]*)"/', $r['body'], $b);
    $p = isset($a[1]) ? html_entity_decode($a[1], ENT_QUOTES) : ''; return ['code' => $r['code'], 'payload' => $p, 'sig' => $b[1] ?? '', 'j' => json_decode($p, true), 'action' => (preg_match('/action="([^"]*)"/', $r['body'], $c) ? $c[1] : '')];
}
$day = gmdate('Y-m-d', time() + 86400 * 20);
$transfer = ['kind' => 'transfer', 'tkind' => 'air', 'from' => ['id' => 'rak', 'name' => 'x', 'city' => 'Marrakech', 'lat' => 31.6069, 'lng' => -8.0363], 'to' => ['id' => 'mk-jemaa', 'name' => 'x', 'city' => 'Marrakech', 'lat' => 31.6258, 'lng' => -7.9891], 'd' => $day, 't' => '14:00', 'n' => 2, 'vehicle' => 'berline', 'trip' => 'one'];

/* ---------- 1. reserva transfer, total ---------- */
$r = book($transfer); ok($r['code'] === 200 && !empty($r['json']['pay_url']), 'transfer: reserva creada (HTTP ' . $r['code'] . ' ' . ($r['json']['error'] ?? '') . ')');
if ($r['code'] !== 200) { echo $r['body'] . "\n"; exit(1); }
$ref = $r['json']['ref']; $b = row($ref); ok($b['status'] === 'pending' && $b['gateway'] === 'payzone' && $b['currency'] === 'MAD' && $b['charge_currency'] === 'MAD', 'estado pending, pasarela payzone, moneda MAD');
ok((int)$b['due_c'] === (int)$b['total_c'] && (int)$b['charge_c'] === (int)$b['due_c'] && $b['total_c'] > 0, 'total = a cobrar = ' . $b['total_c'] / 100 . ' MAD');
$g = go($r['json']['pay_url']); $j = $g['j'] ?? [];
ok($g['code'] === 200 && $g['action'] === 'https://paywall.example/pay', '/pay/go: formulario hacia el paywall');
ok($g['sig'] === hash('sha256', SECRET . $g['payload']), 'firma PayWall = sha256(secreto + payload)');
ok(($j['price'] ?? '') === number_format($b['charge_c'] / 100, 2, '.', '') && preg_match('/^\d+\.\d{2}$/', (string)$j['price']) === 1, 'price con dos decimales: ' . ($j['price'] ?? '?'));
ok(($j['currency'] ?? '') === 'MAD' && ($j['merchantAccount'] ?? '') === MERCH && ($j['mode'] ?? '') === 'DEEP_LINK' && ($j['paymentMethod'] ?? '') === 'CREDIT_CARD', 'currency/merchant/mode/paymentMethod');
ok(($j['chargeId'] ?? '') === tok($r['json']['pay_url']) && ($j['orderId'] ?? '') === $ref, 'chargeId = token del intento, orderId = ref');
ok(str_starts_with((string)($j['callbackUrl'] ?? ''), 'http') && str_ends_with((string)$j['callbackUrl'], '/pay/notify/payzone'), 'callbackUrl');
ok(abs(($j['timestamp'] ?? 0) - time()) < 120, 'timestamp actual');
foreach (['successUrl', 'failureUrl', 'cancelUrl'] as $k) ok(str_contains((string)($j[$k] ?? ''), "/pay/return/$ref?k="), "$k apunta a /pay/return");
ok(strlen((string)$j['description']) <= 100 && strlen((string)$j['chargeId']) <= 80, 'longitudes dentro de los limites');
$g2 = http('GET', str_replace('t=', 't=zzz', $r['json']['pay_url'])); ok($g2['code'] === 404, '/pay/go con token falso: 404');
$g3 = http('GET', preg_replace('/k=[a-f0-9]+/', 'k=bad', $r['json']['pay_url'])); ok($g3['code'] === 404, '/pay/go con clave falsa: 404');
$charge = $b['charge_c'] / 100; $cid = tok($r['json']['pay_url']);

/* ---------- 1b. PRIMERAS facturas del año a la vez: 8 reservas distintas pagadas en el mismo instante ---------- */
$many = []; for ($i = 0; $i < 8; $i++) { $rx = book($transfer); $many[] = [$rx['json']['ref'], tok($rx['json']['pay_url'])]; go($rx['json']['pay_url']); }
$mh = curl_multi_init(); $hs = [];
foreach ($many as [$rf, $tk]) { $bd2 = notify_body($tk, $rf, 'CHARGED', row($rf)['charge_c'] / 100); $ch = curl_init("$base/pay/notify/payzone"); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $bd2, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Callback-Signature: ' . hash_hmac('sha256', $bd2, NKEY)]]); curl_multi_add_handle($mh, $ch); $hs[] = $ch; }
do { curl_multi_exec($mh, $run); curl_multi_select($mh, 0.2); } while ($run > 0);
ok(count(array_filter($hs, fn($c) => (int)curl_getinfo($c, CURLINFO_HTTP_CODE) === 200)) === 8, '8 pagos simultáneos: todos HTTP 200');
$paid = 0; $with = 0; foreach ($many as [$rf]) { $bx = row($rf); if ($bx['status'] === 'paid') $paid++; if ((int)q('SELECT COUNT(*) c FROM invoices WHERE booking_id=?', [$bx['id']])->fetch()['c'] === 1) $with++; }
ok($paid === 8 && $with === 8, "8 pagadas y 8 facturas (pagadas $paid, con factura $with)");
ok(inv_gaps() === [] && !q('SELECT number FROM invoices GROUP BY number HAVING COUNT(*)>1')->fetchAll(), 'primeras facturas simultáneas: sin huecos ni repetidas');

/* ---------- 2. avisos: firma, importe, estados ---------- */
$bd = notify_body($cid, $ref, 'CHARGED', $charge);
ok(notify($bd, str_repeat('0', 64))['code'] === 401 && row($ref)['status'] === 'pending', 'firma falsa: 401 y no cambia nada');
ok(notify($bd, '')['code'] === 401, 'sin firma: 401');
ok(notify(notify_body('NOEXISTE', 'SV-ZZZZZZZ', 'CHARGED', $charge))['code'] === 404, 'cargo desconocido: 404');
$x = notify(notify_body($cid, $ref, 'CHARGED', $charge - 1)); ok(row($ref)['status'] === 'pending' && str_contains((string)row($ref)['note'], 'ANOMALIE'), 'importe distinto: NO confirma, anomalía anotada (HTTP ' . $x['code'] . ')');
q('UPDATE bookings SET note=? WHERE ref=?', ['', $ref]);
notify(notify_body($cid, $ref, 'CHARGED', $charge, 'EUR')); ok(row($ref)['status'] === 'pending', 'moneda distinta (EUR): NO confirma');
notify(notify_body($cid, $ref, 'CHARGED', $charge, 'MAD', 5)); ok(row($ref)['status'] !== 'paid', 'resultCode≠0: NO confirma');
notify(notify_body($cid, $ref, 'CHARGE_PENDING', $charge)); ok(row($ref)['status'] !== 'paid', 'CHARGE_PENDING: no confirma');
notify(notify_body($cid, $ref, 'AUTHORIZED', $charge)); ok(row($ref)['status'] !== 'paid', 'AUTHORIZED: no confirma (no se cobra aun)');
ok(notify(notify_body($cid, $ref, 'CHARGED', $charge, 'MAD', 0, 'DECLINED'))['code'] === 200 && row($ref)['status'] !== 'paid', 'CHARGED sin transacción APPROVED: NO confirma');
/* el pago bueno */
$good = notify_body($cid, $ref, 'CHARGED', $charge, 'MAD', 0, 'APPROVED', 'CHARGE', 'gw-GOOD-1');
$n = notify($good); ok($n['code'] === 200 && ($n['json']['status'] ?? '') === 'OK', 'aviso CHARGED correcto: HTTP 200 {"status":"OK"}');
$b = row($ref); ok($b['status'] === 'paid' && (int)$b['paid_c'] === (int)$b['due_c'] && $b['gw_tx'] === 'gw-GOOD-1' && $b['paid_at'], 'reserva pagada, paid_c = cobrado, transacción guardada');
ok((int)q('SELECT COUNT(*) c FROM invoices WHERE booking_id=?', [$b['id']])->fetch()['c'] === 1, 'una factura emitida');
foreach (range(1, 3) as $_) notify($good);
ok((int)q('SELECT COUNT(*) c FROM invoices WHERE booking_id=?', [$b['id']])->fetch()['c'] === 1, 'avisos repetidos x3: sigue UNA factura (idempotente)');
ok((int)q("SELECT COUNT(*) c FROM audit WHERE ref=? AND action='paiement_ok'", [$ref])->fetch()['c'] === 1, 'un solo «paiement_ok» en la actividad');
ok(row($ref)['status'] === 'paid', 'un aviso DECLINED/pendiente tardío no deshace un pago');
notify(notify_body($cid, $ref, 'DECLINED', $charge, 'MAD', 5, 'DECLINED')); ok(row($ref)['status'] === 'paid', 'aviso DECLINED posterior: sigue pagada');
notify(notify_body($cid, $ref, 'CHARGE_PENDING', $charge)); ok(row($ref)['status'] === 'paid', 'aviso desordenado (pendiente tras cobrado): sigue pagada');
$rf = notify_body($cid, $ref, 'CHARGED', $charge, 'MAD', 0, 'APPROVED', 'REFUND', 'gw-REFUND-1'); notify($rf);
ok(row($ref)['status'] === 'paid' && !str_contains((string)row($ref)['note'], 'DOUBLE'), 'aviso con transacción REFUND: no cuenta como segundo cobro');
$ret = http('GET', "$base/pay/return/$ref?k=" . book_k($ref) . '&r=success'); ok($ret['code'] === 302 && str_contains($ret['head'], '/paiement/' . $ref . '/'), 'retorno del navegador: 302 a /paiement/<ref>/<k>');
$st = http('GET', "$base/api/booking/$ref?k=" . book_k($ref)); ok(($st['json']['status'] ?? '') === 'paid' && !empty($st['json']['invoices']), 'API de estado: paid y enlaces de factura');
$pdf = http('GET', $st['json']['invoices'][0]['url'] ?? "$base/x"); ok($pdf['code'] === 200 && str_starts_with($pdf['body'], '%PDF'), 'PDF de la factura se descarga');

/* ---------- 3. declinado y luego reintento que se paga ---------- */
$r2 = book($transfer); $ref2 = $r2['json']['ref']; $c2 = tok($r2['json']['pay_url']); go($r2['json']['pay_url']); $am2 = row($ref2)['charge_c'] / 100;
notify(notify_body($c2, $ref2, 'DECLINED', $am2, 'MAD', 5, 'DECLINED')); ok(row($ref2)['status'] === 'failed', 'DECLINED: reserva «failed»');
$rt = http('POST', "$base/api/booking/$ref2/pay?k=" . book_k($ref2)); ok($rt['code'] === 200 && !empty($rt['json']['pay_url']), 'reintento de pago permitido tras fallo (HTTP ' . $rt['code'] . ' ' . ($rt['json']['error'] ?? '') . ')');
if (!empty($rt['json']['pay_url'])) {
    $c2b = tok($rt['json']['pay_url']); ok($c2b !== $c2, 'el reintento abre OTRO chargeId'); go($rt['json']['pay_url']);
    notify(notify_body($c2b, $ref2, 'CHARGED', $am2, 'MAD', 0, 'APPROVED', 'CHARGE', 'gw-RETRY-1')); ok(row($ref2)['status'] === 'paid', 'el reintento se cobra: pagada');
    notify(notify_body($c2, $ref2, 'DECLINED', $am2, 'MAD', 5, 'DECLINED')); ok(row($ref2)['status'] === 'paid', 'el aviso viejo (declinado) no la deshace');
    /* doble cobro: el primer intento tambien se cobra */
    notify(notify_body($c2, $ref2, 'CHARGED', $am2, 'MAD', 0, 'APPROVED', 'CHARGE', 'gw-DOUBLE-2'));
    ok(str_contains((string)row($ref2)['note'], 'DOUBLE') && row($ref2)['status'] === 'paid', 'segundo cobro de otro intento: marcado «PAIEMENT EN DOUBLE»');
}
/* cancelado / expirado */
$r3 = book($transfer); $ref3 = $r3['json']['ref']; $c3 = tok($r3['json']['pay_url']); go($r3['json']['pay_url']);
notify(notify_body($c3, $ref3, 'CANCELLED', row($ref3)['charge_c'] / 100, 'MAD', 0, 'CANCELLED')); ok(row($ref3)['status'] === 'failed', 'CANCELLED: «failed» (no pagada)');
$r4 = book($transfer); $ref4 = $r4['json']['ref']; q('UPDATE bookings SET created_at=? WHERE ref=?', [gmdate('Y-m-d H:i:s', time() - 86400), $ref4]);
$st4 = http('GET', "$base/api/booking/$ref4?k=" . book_k($ref4)); ok(($st4['json']['status'] ?? '') === 'expired', 'reserva sin pago tras 2 h: «expired» en pantalla');
$c4 = tok($r4['json']['pay_url']); go($r4['json']['pay_url']); notify(notify_body($c4, $ref4, 'CHARGED', row($ref4)['charge_c'] / 100, 'MAD', 0, 'APPROVED', 'CHARGE', 'gw-LATE-1'));
ok(row($ref4)['status'] === 'paid', 'pago llegado tras expirar: se registra como pagado (no se pierde el dinero del cliente)');

/* ---------- 4. 30 % (acompte), ida y vuelta, excursion, alojamiento ---------- */
$r5 = book($transfer + ['pay' => 'dep']); $b5 = row($r5['json']['ref']);
ok((int)$b5['charge_c'] === (int)round($b5['total_c'] * 30 / 100) && $b5['pay_mode'] === 'dep', '30 %: cobrado ' . $b5['charge_c'] / 100 . ' de ' . $b5['total_c'] / 100);
$gj = go($r5['json']['pay_url'])['j']; ok($gj['price'] === number_format($b5['charge_c'] / 100, 2, '.', ''), 'price del 30 % en el paywall: ' . $gj['price']);
notify(notify_body(tok($r5['json']['pay_url']), $b5['ref'], 'CHARGED', $b5['charge_c'] / 100)); $b5 = row($b5['ref']);
ok($b5['status'] === 'paid' && (int)$b5['paid_c'] === (int)$b5['charge_c'] && (int)$b5['paid_c'] < (int)$b5['total_c'], '30 % pagado: paid_c < total (queda saldo)');
$rr = book(array_merge($transfer, ['trip' => 'ret', 'rd' => gmdate('Y-m-d', time() + 86400 * 25), 'rt' => '10:00'])); ok(($rr['json']['ref'] ?? '') !== '' && row($rr['json']['ref'])['total_c'] > row($ref)['total_c'], 'ida y vuelta: total mayor');
$exc = $seed['exc'][0]; $re = book(['kind' => 'exc', 'item' => $exc['id'], 'd' => $day, 'n' => 3]); $be = row($re['json']['ref']);
ok((int)$be['total_c'] === (int)round($exc['p'] * 100) * 3, 'excursión x3: ' . $be['total_c'] / 100 . ' MAD');
ok(($ge = go($re['json']['pay_url'])['j']) && $ge['price'] === number_format($be['total_c'] / 100, 2, '.', ''), 'excursión: price del paywall');
$acc = $seed['acc'][0]; $u = $acc['units'][0]; $a = gmdate('Y-m-d', time() + 86400 * 40); $bb = gmdate('Y-m-d', time() + 86400 * 43);
$ra = book(['kind' => 'acc', 'item' => $acc['id'], 'unit' => $u['id'], 'a' => $a, 'b' => $bb, 'n' => 2]); $ba = row($ra['json']['ref'] ?? '');
ok($ba && (int)$ba['total_c'] === (int)round($u['p'] * 100) * 3, 'alojamiento 3 noches: ' . ($ba['total_c'] ?? 0) / 100 . ' MAD');
$rb = book(['kind' => 'acc', 'item' => $acc['id'], 'unit' => $u['id'], 'a' => $a, 'b' => $bb, 'n' => 2]);
ok($rb['code'] === 200, 'segundo intento de la misma persona sobre las mismas fechas: sustituye al anterior (HTTP ' . $rb['code'] . ' ' . ($rb['json']['error'] ?? '') . ')');
if ($rb['code'] !== 200) { echo $rb['body'] . "\n"; exit(1); }
$ref_a = $rb['json']['ref'] ?? ''; notify(notify_body(tok($rb['json']['pay_url']), $ref_a, 'CHARGED', row($ref_a)['charge_c'] / 100));
ok(row($ref_a)['status'] === 'paid', 'alojamiento pagado');
$ical = http('GET', "$base/ical/{$acc['id']}-{$u['id']}.ics?t=" . ical_token($acc['id'] . '--' . $u['id'])); ok($ical['code'] === 200 && str_contains($ical['body'], str_replace('-', '', $a)), 'las fechas pagadas salen en el iCal exportado');
$rc = book(['kind' => 'acc', 'item' => $acc['id'], 'unit' => $u['id'], 'a' => $a, 'b' => $bb, 'n' => 2]); ok($rc['code'] === 409, 'fechas ya pagadas: nueva reserva rechazada (409)');

/* ---------- 5. concurrencia: 12 avisos iguales a la vez = un solo cobro ---------- */
$r6 = book($transfer); $ref6 = $r6['json']['ref']; $c6 = tok($r6['json']['pay_url']); go($r6['json']['pay_url']); $body6 = notify_body($c6, $ref6, 'CHARGED', row($ref6)['charge_c'] / 100, 'MAD', 0, 'APPROVED', 'CHARGE', 'gw-CONC-1');
$mh = curl_multi_init(); $hs = [];
for ($i = 0; $i < 12; $i++) { $ch = curl_init("$base/pay/notify/payzone"); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body6, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Callback-Signature: ' . hash_hmac('sha256', $body6, NKEY)]]); curl_multi_add_handle($mh, $ch); $hs[] = $ch; }
do { curl_multi_exec($mh, $run); curl_multi_select($mh, 0.2); } while ($run > 0);
$codes = array_map(fn($c) => (int)curl_getinfo($c, CURLINFO_HTTP_CODE), $hs); ok(count(array_filter($codes, fn($c) => $c === 200)) === 12, '12 avisos simultáneos: todos HTTP 200 (' . implode(',', array_unique($codes)) . ')');
$b6 = row($ref6); ok($b6['status'] === 'paid', 'concurrente: pagada');
ok((int)q('SELECT COUNT(*) c FROM invoices WHERE booking_id=?', [$b6['id']])->fetch()['c'] === 1, 'concurrente: UNA sola factura');
ok((int)q("SELECT COUNT(*) c FROM audit WHERE ref=? AND action='paiement_ok'", [$ref6])->fetch()['c'] === 1, 'concurrente: un solo paiement_ok');
ok(strpos((string)$b6['note'], 'DOUBLE') === false, 'concurrente: no se marca como doble cobro');
ok(inv_gaps() === [], 'numeración de facturas sin huecos');
$dups = q('SELECT number, COUNT(*) c FROM invoices GROUP BY number HAVING COUNT(*)>1')->fetchAll(); ok(!$dups, 'ningún número de factura repetido');

/* ---------- 6. codigo promo ---------- */
q("INSERT INTO promo_campaigns (name,list_id,type,value,scope,expires_on,active,bind,created_at,created_by) VALUES (?,?,?,?,?,?,?,?,?,?)", ['E2E', 0, 'pct', 10, 'transfer,acc,exc', '', 1, 0, now_utc(), 'test']);
$cid2 = (int)db()->lastInsertId(); $code = promo_issue($cid2, '', '', 'fr');
$rp = book($transfer + ['promo' => $code]); $bp = row($rp['json']['ref'] ?? '');
ok($bp && (int)$bp['promo_c'] > 0 && (int)$bp['total_c'] === (int)row($ref)['total_c'] - (int)$bp['promo_c'], 'promo -10 %: total menos descuento');
ok(promo_find($code) === null, 'promo retenida al reservar');
$gp = go($rp['json']['pay_url'])['j']; ok($gp['price'] === number_format($bp['charge_c'] / 100, 2, '.', ''), 'paywall cobra el precio con descuento');
notify(notify_body(tok($rp['json']['pay_url']), $bp['ref'], 'DECLINED', $bp['charge_c'] / 100, 'MAD', 5, 'DECLINED')); ok(promo_find($code) !== null || row($bp['ref'])['status'] === 'failed', 'pago fallido: el estado es failed');
$rt2 = http('POST', "$base/api/booking/{$bp['ref']}/pay?k=" . book_k($bp['ref'])); ok($rt2['code'] === 200, 'reintento conserva el código (HTTP ' . $rt2['code'] . ')');
notify(notify_body(tok($rt2['json']['pay_url'] ?? ''), $bp['ref'], 'CHARGED', $bp['charge_c'] / 100)); ok(row($bp['ref'])['status'] === 'paid' && promo_find($code) === null, 'pagada: código canjeado para siempre');
$rq = book($transfer + ['promo' => $code]); ok($rq['code'] >= 400, 'el código ya canjeado no vale (HTTP ' . $rq['code'] . ')');

/* ---------- 7. entradas hostiles ---------- */
ok(book($transfer + ['expect' => 1])['code'] === 409, 'precio esperado distinto: 409');
ok(http('POST', "$base/api/booking", '{"kind":"transfer"}', ['Content-Type: application/json'])['code'] >= 400, 'reserva incompleta: error, nunca 500');
$bad = book(array_merge($transfer, ['n' => 9])); ok($bad['code'] === 400 && ($bad['json']['code'] ?? '') === 'group', '>8 pasajeros: pide contactar');
ok(book(array_merge($transfer, ['d' => '2020-01-01']))['code'] === 400, 'fecha pasada: 400');
$h = http('POST', "$base/api/booking", json_encode(['website' => 'x', 'el' => 5000]), ['Content-Type: application/json']); ok($h['code'] === 429, 'campo trampa de bots: 429');

/* ---------- 8. configuracion rota: el cliente ve un error limpio y el motivo queda en la actividad ---------- */
$cfgTxt = file_get_contents($conf); file_put_contents($conf, str_replace("'paywall_secret' => 'fake-paywall-secret'", "'paywall_secret' => ''", $cfgTxt)); sleep(3);   // opcache del servidor revalida cada ~2 s
$e = book($transfer); ok($e['code'] === 502 && ($e['json']['code'] ?? '') === 'gateway', 'clave vacía: 502 «gateway», sin 500 ni secretos (HTTP ' . $e['code'] . ' ' . substr($e['body'], 0, 150) . ')');
ok((int)q("SELECT COUNT(*) c FROM audit WHERE action='passerelle_erreur' AND detail LIKE '%paywall_secret%'")->fetch()['c'] >= 1, 'la actividad dice QUÉ falta (paywall_secret)');
ok(!str_contains($e['body'], 'fake-'), 'la respuesta no contiene claves');
file_put_contents($conf, $cfgTxt);

/* ---------- 9. reservas de PRUEBA: credenciales de test ---------- */
$day9 = $day;
ok(!gw_is_test(), 'claves normales: no es test');
q("INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,gateway,ip,created_at,updated_at,is_test) VALUES ('SV-TZZZZZ1','transfer','pending','full','MAD',100,100,'MAD',100,'x','x@example.com','1','fr','payzone','1',?,?,0)", [now_utc(), now_utc()]);
$realCount = fn() => (int)q('SELECT COUNT(*) c FROM bookings WHERE ' . SV_SQL_REAL)->fetch()['c'];
$before = $realCount();
$ra = row($ref); $r1 = booking_set_test(booking_get($ref), ['id' => 0, 'username' => 'test'], true);
ok(isset($r1['ok']) && row($ref)['is_test'] == 1 && $realCount() === $before - 1, 'marcar como test: sale de las reservas reales');
ok(str_contains($r1['ok'], 'avoir'), 'marcar como test emite el avoir automaticamente');
$inv0 = invoices_of(booking_get($ref))[0];
ok((int)q("SELECT COUNT(*) c FROM invoices WHERE type='AV'")->fetch()['c'] >= 1 && invoice_credited($inv0['number']) === (int)$inv0['ttc_c'], 'la factura queda anulada por completo');
ok(inv_gaps() === [] && !q('SELECT number FROM invoices GROUP BY number HAVING COUNT(*)>1')->fetchAll(), 'primeras facturas simultáneas: sin huecos ni repetidas');

/* ---------- 2. avisos: firma, importe, estados ---------- */
$bd = notify_body($cid, $ref, 'CHARGED', $charge);
ok(notify($bd, str_repeat('0', 64))['code'] === 401 && row($ref)['status'] === 'pending', 'firma falsa: 401 y no cambia nada');
ok(notify($bd, '')['code'] === 401, 'sin firma: 401');
ok(notify(notify_body('NOEXISTE', 'SV-ZZZZZZZ', 'CHARGED', $charge))['code'] === 404, 'cargo desconocido: 404');
$x = notify(notify_body($cid, $ref, 'CHARGED', $charge - 1)); ok(row($ref)['status'] === 'pending' && str_contains((string)row($ref)['note'], 'ANOMALIE'), 'importe distinto: NO confirma, anomalía anotada (HTTP ' . $x['code'] . ')');
q('UPDATE bookings SET note=? WHERE ref=?', ['', $ref]);
notify(notify_body($cid, $ref, 'CHARGED', $charge, 'EUR')); ok(row($ref)['status'] === 'pending', 'moneda distinta (EUR): NO confirma');
notify(notify_body($cid, $ref, 'CHARGED', $charge, 'MAD', 5)); ok(row($ref)['status'] !== 'paid', 'resultCode≠0: NO confirma');
notify(notify_body($cid, $ref, 'CHARGE_PENDING', $charge)); ok(row($ref)['status'] !== 'paid', 'CHARGE_PENDING: no confirma');
notify(notify_body($cid, $ref, 'AUTHORIZED', $charge)); ok(row($ref)['status'] !== 'paid', 'AUTHORIZED: no confirma (no se cobra aun)');
ok(notify(notify_body($cid, $ref, 'CHARGED', $charge, 'MAD', 0, 'DECLINED'))['code'] === 200 && row($ref)['status'] !== 'paid', 'CHARGED sin transacción APPROVED: NO confirma');
/* el pago bueno */
$good = notify_body($cid, $ref, 'CHARGED', $charge, 'MAD', 0, 'APPROVED', 'CHARGE', 'gw-GOOD-1');
$n = notify($good); ok($n['code'] === 200 && ($n['json']['status'] ?? '') === 'OK', 'aviso CHARGED correcto: HTTP 200 {"status":"OK"}');
$b = row($ref); ok($b['status'] === 'paid' && (int)$b['paid_c'] === (int)$b['due_c'] && $b['gw_tx'] === 'gw-GOOD-1' && $b['paid_at'], 'reserva pagada, paid_c = cobrado, transacción guardada');
ok((int)q('SELECT COUNT(*) c FROM invoices WHERE booking_id=?', [$b['id']])->fetch()['c'] === 1, 'una factura emitida');
foreach (range(1, 3) as $_) notify($good);
ok((int)q('SELECT COUNT(*) c FROM invoices WHERE booking_id=?', [$b['id']])->fetch()['c'] === 1, 'avisos repetidos x3: sigue UNA factura (idempotente)');
ok((int)q("SELECT COUNT(*) c FROM audit WHERE ref=? AND action='paiement_ok'", [$ref])->fetch()['c'] === 1, 'un solo «paiement_ok» en la actividad');
ok(row($ref)['status'] === 'paid', 'un aviso DECLINED/pendiente tardío no deshace un pago');
notify(notify_body($cid, $ref, 'DECLINED', $charge, 'MAD', 5, 'DECLINED')); ok(row($ref)['status'] === 'paid', 'aviso DECLINED posterior: sigue pagada');
notify(notify_body($cid, $ref, 'CHARGE_PENDING', $charge)); ok(row($ref)['status'] === 'paid', 'aviso desordenado (pendiente tras cobrado): sigue pagada');
$rf = notify_body($cid, $ref, 'CHARGED', $charge, 'MAD', 0, 'APPROVED', 'REFUND', 'gw-REFUND-1'); notify($rf);
ok(row($ref)['status'] === 'paid' && !str_contains((string)row($ref)['note'], 'DOUBLE'), 'aviso con transacción REFUND: no cuenta como segundo cobro');
$ret = http('GET', "$base/pay/return/$ref?k=" . book_k($ref) . '&r=success'); ok($ret['code'] === 302 && str_contains($ret['head'], '/paiement/' . $ref . '/'), 'retorno del navegador: 302 a /paiement/<ref>/<k>');
$st = http('GET', "$base/api/booking/$ref?k=" . book_k($ref)); ok(($st['json']['status'] ?? '') === 'paid' && !empty($st['json']['invoices']), 'API de estado: paid y enlaces de factura');
$pdf = http('GET', $st['json']['invoices'][0]['url'] ?? "$base/x"); ok($pdf['code'] === 200 && str_starts_with($pdf['body'], '%PDF'), 'PDF de la factura se descarga');

/* ---------- 3. declinado y luego reintento que se paga ---------- */
$r2 = book($transfer); $ref2 = $r2['json']['ref']; $c2 = tok($r2['json']['pay_url']); go($r2['json']['pay_url']); $am2 = row($ref2)['charge_c'] / 100;
notify(notify_body($c2, $ref2, 'DECLINED', $am2, 'MAD', 5, 'DECLINED')); ok(row($ref2)['status'] === 'failed', 'DECLINED: reserva «failed»');
$rt = http('POST', "$base/api/booking/$ref2/pay?k=" . book_k($ref2)); ok($rt['code'] === 200 && !empty($rt['json']['pay_url']), 'reintento de pago permitido tras fallo (HTTP ' . $rt['code'] . ' ' . ($rt['json']['error'] ?? '') . ')');
if (!empty($rt['json']['pay_url'])) {
    $c2b = tok($rt['json']['pay_url']); ok($c2b !== $c2, 'el reintento abre OTRO chargeId'); go($rt['json']['pay_url']);
    notify(notify_body($c2b, $ref2, 'CHARGED', $am2, 'MAD', 0, 'APPROVED', 'CHARGE', 'gw-RETRY-1')); ok(row($ref2)['status'] === 'paid', 'el reintento se cobra: pagada');
    notify(notify_body($c2, $ref2, 'DECLINED', $am2, 'MAD', 5, 'DECLINED')); ok(row($ref2)['status'] === 'paid', 'el aviso viejo (declinado) no la deshace');
    /* doble cobro: el primer intento tambien se cobra */
    notify(notify_body($c2, $ref2, 'CHARGED', $am2, 'MAD', 0, 'APPROVED', 'CHARGE', 'gw-DOUBLE-2'));
    ok(str_contains((string)row($ref2)['note'], 'DOUBLE') && row($ref2)['status'] === 'paid', 'segundo cobro de otro intento: marcado «PAIEMENT EN DOUBLE»');
}
/* cancelado / expirado */
$r3 = book($transfer); $ref3 = $r3['json']['ref']; $c3 = tok($r3['json']['pay_url']); go($r3['json']['pay_url']);
notify(notify_body($c3, $ref3, 'CANCELLED', row($ref3)['charge_c'] / 100, 'MAD', 0, 'CANCELLED')); ok(row($ref3)['status'] === 'failed', 'CANCELLED: «failed» (no pagada)');
$r4 = book($transfer); $ref4 = $r4['json']['ref']; q('UPDATE bookings SET created_at=? WHERE ref=?', [gmdate('Y-m-d H:i:s', time() - 86400), $ref4]);
$st4 = http('GET', "$base/api/booking/$ref4?k=" . book_k($ref4)); ok(($st4['json']['status'] ?? '') === 'expired', 'reserva sin pago tras 2 h: «expired» en pantalla');
$c4 = tok($r4['json']['pay_url']); go($r4['json']['pay_url']); notify(notify_body($c4, $ref4, 'CHARGED', row($ref4)['charge_c'] / 100, 'MAD', 0, 'APPROVED', 'CHARGE', 'gw-LATE-1'));
ok(row($ref4)['status'] === 'paid', 'pago llegado tras expirar: se registra como pagado (no se pierde el dinero del cliente)');

/* ---------- 4. 30 % (acompte), ida y vuelta, excursion, alojamiento ---------- */
$r5 = book($transfer + ['pay' => 'dep']); $b5 = row($r5['json']['ref']);
ok((int)$b5['charge_c'] === (int)round($b5['total_c'] * 30 / 100) && $b5['pay_mode'] === 'dep', '30 %: cobrado ' . $b5['charge_c'] / 100 . ' de ' . $b5['total_c'] / 100);
$gj = go($r5['json']['pay_url'])['j']; ok($gj['price'] === number_format($b5['charge_c'] / 100, 2, '.', ''), 'price del 30 % en el paywall: ' . $gj['price']);
notify(notify_body(tok($r5['json']['pay_url']), $b5['ref'], 'CHARGED', $b5['charge_c'] / 100)); $b5 = row($b5['ref']);
ok($b5['status'] === 'paid' && (int)$b5['paid_c'] === (int)$b5['charge_c'] && (int)$b5['paid_c'] < (int)$b5['total_c'], '30 % pagado: paid_c < total (queda saldo)');
$rr = book(array_merge($transfer, ['trip' => 'ret', 'rd' => gmdate('Y-m-d', time() + 86400 * 25), 'rt' => '10:00'])); ok(($rr['json']['ref'] ?? '') !== '' && row($rr['json']['ref'])['total_c'] > row($ref)['total_c'], 'ida y vuelta: total mayor');
$exc = $seed['exc'][0]; $re = book(['kind' => 'exc', 'item' => $exc['id'], 'd' => $day, 'n' => 3]); $be = row($re['json']['ref']);
ok((int)$be['total_c'] === (int)round($exc['p'] * 100) * 3, 'excursión x3: ' . $be['total_c'] / 100 . ' MAD');
ok(($ge = go($re['json']['pay_url'])['j']) && $ge['price'] === number_format($be['total_c'] / 100, 2, '.', ''), 'excursión: price del paywall');
$acc = $seed['acc'][0]; $u = $acc['units'][0]; $a = gmdate('Y-m-d', time() + 86400 * 40); $bb = gmdate('Y-m-d', time() + 86400 * 43);
$ra = book(['kind' => 'acc', 'item' => $acc['id'], 'unit' => $u['id'], 'a' => $a, 'b' => $bb, 'n' => 2]); $ba = row($ra['json']['ref'] ?? '');
ok($ba && (int)$ba['total_c'] === (int)round($u['p'] * 100) * 3, 'alojamiento 3 noches: ' . ($ba['total_c'] ?? 0) / 100 . ' MAD');
$rb = book(['kind' => 'acc', 'item' => $acc['id'], 'unit' => $u['id'], 'a' => $a, 'b' => $bb, 'n' => 2]);
ok($rb['code'] === 200, 'segundo intento de la misma persona sobre las mismas fechas: sustituye al anterior (HTTP ' . $rb['code'] . ' ' . ($rb['json']['error'] ?? '') . ')');
if ($rb['code'] !== 200) { echo $rb['body'] . "\n"; exit(1); }
$ref_a = $rb['json']['ref'] ?? ''; notify(notify_body(tok($rb['json']['pay_url']), $ref_a, 'CHARGED', row($ref_a)['charge_c'] / 100));
ok(row($ref_a)['status'] === 'paid', 'alojamiento pagado');
$ical = http('GET', "$base/ical/{$acc['id']}-{$u['id']}.ics?t=" . ical_token($acc['id'] . '--' . $u['id'])); ok($ical['code'] === 200 && str_contains($ical['body'], str_replace('-', '', $a)), 'las fechas pagadas salen en el iCal exportado');
$rc = book(['kind' => 'acc', 'item' => $acc['id'], 'unit' => $u['id'], 'a' => $a, 'b' => $bb, 'n' => 2]); ok($rc['code'] === 409, 'fechas ya pagadas: nueva reserva rechazada (409)');

/* ---------- 5. concurrencia: 12 avisos iguales a la vez = un solo cobro ---------- */
$r6 = book($transfer); $ref6 = $r6['json']['ref']; $c6 = tok($r6['json']['pay_url']); go($r6['json']['pay_url']); $body6 = notify_body($c6, $ref6, 'CHARGED', row($ref6)['charge_c'] / 100, 'MAD', 0, 'APPROVED', 'CHARGE', 'gw-CONC-1');
$mh = curl_multi_init(); $hs = [];
for ($i = 0; $i < 12; $i++) { $ch = curl_init("$base/pay/notify/payzone"); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body6, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Callback-Signature: ' . hash_hmac('sha256', $body6, NKEY)]]); curl_multi_add_handle($mh, $ch); $hs[] = $ch; }
do { curl_multi_exec($mh, $run); curl_multi_select($mh, 0.2); } while ($run > 0);
$codes = array_map(fn($c) => (int)curl_getinfo($c, CURLINFO_HTTP_CODE), $hs); ok(count(array_filter($codes, fn($c) => $c === 200)) === 12, '12 avisos simultáneos: todos HTTP 200 (' . implode(',', array_unique($codes)) . ')');
$b6 = row($ref6); ok($b6['status'] === 'paid', 'concurrente: pagada');
ok((int)q('SELECT COUNT(*) c FROM invoices WHERE booking_id=?', [$b6['id']])->fetch()['c'] === 1, 'concurrente: UNA sola factura');
ok((int)q("SELECT COUNT(*) c FROM audit WHERE ref=? AND action='paiement_ok'", [$ref6])->fetch()['c'] === 1, 'concurrente: un solo paiement_ok');
ok(strpos((string)$b6['note'], 'DOUBLE') === false, 'concurrente: no se marca como doble cobro');
ok(inv_gaps() === [], 'numeración de facturas sin huecos');
$dups = q('SELECT number, COUNT(*) c FROM invoices GROUP BY number HAVING COUNT(*)>1')->fetchAll(); ok(!$dups, 'ningún número de factura repetido');

/* ---------- 6. codigo promo ---------- */
q("INSERT INTO promo_campaigns (name,list_id,type,value,scope,expires_on,active,bind,created_at,created_by) VALUES (?,?,?,?,?,?,?,?,?,?)", ['E2E', 0, 'pct', 10, 'transfer,acc,exc', '', 1, 0, now_utc(), 'test']);
$cid2 = (int)db()->lastInsertId(); $code = promo_issue($cid2, '', '', 'fr');
$rp = book($transfer + ['promo' => $code]); $bp = row($rp['json']['ref'] ?? '');
ok($bp && (int)$bp['promo_c'] > 0 && (int)$bp['total_c'] === (int)row($ref)['total_c'] - (int)$bp['promo_c'], 'promo -10 %: total menos descuento');
ok(promo_find($code) === null, 'promo retenida al reservar');
$gp = go($rp['json']['pay_url'])['j']; ok($gp['price'] === number_format($bp['charge_c'] / 100, 2, '.', ''), 'paywall cobra el precio con descuento');
notify(notify_body(tok($rp['json']['pay_url']), $bp['ref'], 'DECLINED', $bp['charge_c'] / 100, 'MAD', 5, 'DECLINED')); ok(promo_find($code) !== null || row($bp['ref'])['status'] === 'failed', 'pago fallido: el estado es failed');
$rt2 = http('POST', "$base/api/booking/{$bp['ref']}/pay?k=" . book_k($bp['ref'])); ok($rt2['code'] === 200, 'reintento conserva el código (HTTP ' . $rt2['code'] . ')');
notify(notify_body(tok($rt2['json']['pay_url'] ?? ''), $bp['ref'], 'CHARGED', $bp['charge_c'] / 100)); ok(row($bp['ref'])['status'] === 'paid' && promo_find($code) === null, 'pagada: código canjeado para siempre');
$rq = book($transfer + ['promo' => $code]); ok($rq['code'] >= 400, 'el código ya canjeado no vale (HTTP ' . $rq['code'] . ')');

/* ---------- 7. entradas hostiles ---------- */
ok(book($transfer + ['expect' => 1])['code'] === 409, 'precio esperado distinto: 409');
ok(http('POST', "$base/api/booking", '{"kind":"transfer"}', ['Content-Type: application/json'])['code'] >= 400, 'reserva incompleta: error, nunca 500');
$bad = book(array_merge($transfer, ['n' => 9])); ok($bad['code'] === 400 && ($bad['json']['code'] ?? '') === 'group', '>8 pasajeros: pide contactar');
ok(book(array_merge($transfer, ['d' => '2020-01-01']))['code'] === 400, 'fecha pasada: 400');
$h = http('POST', "$base/api/booking", json_encode(['website' => 'x', 'el' => 5000]), ['Content-Type: application/json']); ok($h['code'] === 429, 'campo trampa de bots: 429');

/* ---------- 8. configuracion rota: el cliente ve un error limpio y el motivo queda en la actividad ---------- */
$cfgTxt = file_get_contents($conf); file_put_contents($conf, str_replace("'paywall_secret' => 'fake-paywall-secret'", "'paywall_secret' => ''", $cfgTxt)); sleep(3);   // opcache del servidor revalida cada ~2 s
$e = book($transfer); ok($e['code'] === 502 && ($e['json']['code'] ?? '') === 'gateway', 'clave vacía: 502 «gateway», sin 500 ni secretos (HTTP ' . $e['code'] . ' ' . substr($e['body'], 0, 150) . ')');
ok((int)q("SELECT COUNT(*) c FROM audit WHERE action='passerelle_erreur' AND detail LIKE '%paywall_secret%'")->fetch()['c'] >= 1, 'la actividad dice QUÉ falta (paywall_secret)');
ok(!str_contains($e['body'], 'fake-'), 'la respuesta no contiene claves');
file_put_contents($conf, $cfgTxt);

/* ---------- 9. reservas de PRUEBA: credenciales de test ---------- */
$day9 = $day;
ok(!gw_is_test(), 'claves normales: no es test');
q("INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,gateway,ip,created_at,updated_at,is_test) VALUES ('SV-TZZZZZ1','transfer','pending','full','MAD',100,100,'MAD',100,'x','x@example.com','1','fr','payzone','1',?,?,0)", [now_utc(), now_utc()]);
$realCount = fn() => (int)q('SELECT COUNT(*) c FROM bookings WHERE ' . SV_SQL_REAL)->fetch()['c'];
$before = $realCount();
$ra = row($ref); $r1 = booking_set_test(booking_get($ref), ['id' => 0, 'username' => 'test'], true);
ok(isset($r1['ok']) && row($ref)['is_test'] == 1 && $realCount() === $before - 1, 'marcar como test: sale de las reservas reales');
ok(str_contains($r1['ok'], 'série réelle'), 'avisa de la factura de la serie real');
$inv0 = invoices_of(booking_get($ref))[0]; $nAV0 = (int)q("SELECT COUNT(*) c FROM invoices WHERE type='AV'")->fetch()['c'];
$r2 = booking_test_credit(booking_get($ref), null); ok(isset($r2['ok']), 'anular por avoir: ' . ($r2['ok'] ?? $r2['err'] ?? ''));
ok((int)q("SELECT COUNT(*) c FROM invoices WHERE type='AV'")->fetch()['c'] === $nAV0 + 1 && invoice_credited($inv0['number']) === (int)$inv0['ttc_c'], 'la factura queda anulada por completo');
ok(inv_gaps() === [], 'numeración sin huecos tras el avoir');
ok(isset(booking_test_credit(booking_get($ref), null)['err']), 'segundo intento de avoir: nada que anular');
ok(isset(booking_set_test(booking_get($ref), null, false)['err']), 'con documentos contables no se puede quitar la marca');
ok(isset(booking_set_test(booking_get($ref), null, true)['err']), 'marcar dos veces: error claro');
ok((int)q("SELECT COUNT(*) c FROM audit WHERE ref=? AND action='reservation_marquee_test'", [$ref])->fetch()['c'] === 1, 'queda registrado en Activité');
$sb = booking_set_test(booking_get('SV-TZZZZZ1'), null, true); ok(isset($sb['ok']) && isset(booking_set_test(booking_get('SV-TZZZZZ1'), null, false)['ok']), 'sin facturas: marcar y desmarcar funcionan');
/* claves de test: la reserva nace TEST, paga y su factura va a la serie TEST */
$cfgT = file_get_contents($conf); file_put_contents($conf, str_replace("'paywall_url' => 'https://paywall.example/pay'", "'paywall_url' => 'https://paywall.example/pay', 'test' => true", $cfgT)); sleep(3);
$rt9 = book($transfer); $rf9 = $rt9['json']['ref']; ok(row($rf9)['is_test'] == 1, 'claves de TEST: la reserva nace marcada TEST');
notify(notify_body(tok($rt9['json']['pay_url']), $rf9, 'CHARGED', row($rf9)['charge_c'] / 100)); $iv9 = invoices_of(booking_get($rf9));
ok(row($rf9)['status'] === 'paid' && $iv9 && str_starts_with($iv9[0]['number'], 'TEST-') && (int)$iv9[0]['test'] === 1, 'cobrada: factura en la serie TEST (' . ($iv9[0]['number'] ?? '?') . ')');
file_put_contents($conf, $cfgT); sleep(3);
/* aviso de una cuenta comercial de pruebas aunque la config diga lo contrario */
$rt8 = book($transfer); $rf8 = $rt8['json']['ref']; ok(row($rf8)['is_test'] == 0, 'config normal: reserva real');
$nb = json_decode(notify_body(tok($rt8['json']['pay_url']), $rf8, 'CHARGED', row($rf8)['charge_c'] / 100), true); $nb['merchantAccount'] = 'SABOR_TEST'; notify(json_encode($nb));
ok(row($rf8)['is_test'] == 1 && str_starts_with((invoices_of(booking_get($rf8))[0]['number'] ?? ''), 'TEST-'), 'aviso de cuenta «TEST»: se marca TEST antes de facturar');
ok(inv_gaps() === [], 'numeración sin huecos al final');

/* filet de sécurité : un paiement encaissé sans facture est rattrapé tout seul, une seule fois */
$bm = booking_get($rf8); q('DELETE FROM invoices WHERE booking_id=?', [$bm['id']]);
ok(count(array_filter(invoices_missing(50), fn($m) => $m[0]['ref'] === $rf8 && $m[1] === 'pay')) === 1, 'paiement sans facture : détecté');
[$sOk, $sKo] = invoices_sweep(10);
ok($sOk >= 1 && $sKo === 0 && count(invoices_of(booking_get($rf8))) === 1, 'rattrapage : facture émise (' . $sOk . ' émise(s), ' . $sKo . ' échec)');
ok(!array_filter(invoices_missing(50), fn($m) => $m[0]['ref'] === $rf8), 'plus rien de manquant après le rattrapage');
[$s2, ] = invoices_sweep(10); ok(count(invoices_of(booking_get($rf8))) === 1, 'second passage : pas de doublon');
$rg = invoice_regenerate(booking_get($rf8), null); ok(isset($rg['ok']) && count(invoices_of(booking_get($rf8))) === 1, 'bouton « facture » : idempotent');
q('DELETE FROM invoices WHERE booking_id=?', [$bm['id']]); $rg = invoice_regenerate(booking_get($rf8), null);
ok(isset($rg['ok']) && count(invoices_of(booking_get($rf8))) === 1, 'bouton « facture » : émet si elle manque (' . ($rg['ok'] ?? $rg['err'] ?? '?') . ')');

echo $fail ? "\n$fail ÉCHEC(S)\n" : "\nTout est bon.\n";
exit($fail ? 1 : 0);
