<?php
declare(strict_types=1);
/* Prueba de humo del servidor contra una base REAL (MariaDB/MySQL en CI; SQLite en local).
   Recorre: esquemas, reserva, codigo de reserva, pago (sandbox) + verificacion, factura, abono, notificacion repetida y codigos promo.
   Existe porque un error de sintaxis solo MariaDB (ESCAPE '\') paso todas las pruebas en SQLite y rompio la facturacion en produccion.
   Uso:  SV_DSN='mysql:host=127.0.0.1;dbname=sv;charset=utf8mb4' SV_USER=root SV_PASS=... php admin/tests/db_smoke.php
         (sin variables: SQLite temporal). Escribe admin/config.local.php SOLO si no existe y lo borra al terminar. */
$root = dirname(__DIR__);
$conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe (serveur réel ?). Ne lancer que sur une copie de test.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_smoke_' . getmypid() . '.db';
file_put_contents($conf, '<?php return ' . var_export([
    'dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret',
    'payments' => ['gateway' => 'sandbox'], 'notify_email' => 'test@example.com', 'mail_from' => 'noreply@example.com',
], true) . ';');
register_shutdown_function(function () use ($conf) { @unlink($conf); });
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis'] as $f) require "$root/src/$f.php";
ini_set('sendmail_path', '/bin/true');
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';

$fail = 0;
function ok(bool $c, string $what): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $what . "\n"; if (!$c) $fail++; }
function must(callable $f, string $what) { global $fail; try { $r = $f(); echo "  ok  $what\n"; return $r; } catch (Throwable $e) { echo " FAIL $what : " . get_class($e) . ' ' . $e->getMessage() . "\n"; $fail++; return null; } }
echo 'Base : ' . (is_mysql() ? 'MySQL/MariaDB' : 'SQLite') . "\n";

/* 1. Esquemas: los CREATE TABLE van dentro de try/catch silenciosos, asi que se comprueba que las tablas EXISTEN */
must(function () { create_schema(); ensure_booking_schema(); ensure_bureau_schema(); promo_ensure(); }, 'creación de esquemas');
foreach (['users', 'bookings', 'pay_tokens', 'payments', 'invoices', 'inv_seq', 'bureau_cfg', 'promo_codes', 'promo_campaigns', 'promo_lists', 'promo_members', 'promo_tries', 'geo_cache'] as $t)
    ok((bool)must(fn() => db()->query("SELECT 1 FROM $t LIMIT 1")->fetchAll() !== null || true, "tabla $t"), "tabla $t existe");
ok(count(db()->query('SELECT code FROM bookings LIMIT 1')->fetchAll()) >= 0, 'columna bookings.code');

/* 2. Reserva (insertada como lo hace booking_create) + codigo de reserva */
$mk = function (string $mail, int $c) {
    $ref = new_ref('transfer');
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at)
       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$ref, 'transfer', 'pending', 'full', 'MAD', $c, $c, 'MAD', $c, 'Test Client', $mail, '+212600000000', 'fr', 'tr', '', 'Aéroport → Hôtel', '2027-01-10', '2027-01-10', json_encode(['from' => ['name' => 'A', 'city' => 'Marrakech'], 'to' => ['name' => 'B', 'city' => 'Marrakech'], 'date' => '2027-01-10', 'time' => '10:00', 'trip' => 'one', 'rdate' => '', 'rtime' => '', 'vehicle_label' => 'Berline', 'passengers' => 2, 'child_seats' => 0, 'flight' => '']), 'sandbox', '', '127.0.0.1', now_utc(), now_utc()]);
    return $ref;
};
$ref = $mk('t1@example.com', 4800);
$b = booking_get($ref);
$code = must(fn() => booking_code_assign($b), 'booking_code_assign (LIKE ... ESCAPE)');
ok(is_string($code) && $code !== '', 'el código de reserva no está vacío');
$ref2 = $mk('t2@example.com', 5000); $code2 = must(fn() => booking_code_assign(booking_get($ref2)), 'segundo código');
ok($code !== $code2, 'dos reservas, dos códigos distintos');

/* 3. Pago sandbox verificado en el servidor -> reserva pagada -> factura */
$b = booking_get($ref);
$g = must(fn() => gw_create($b), 'gw_create'); book_add_token($b, $g);
$b = booking_get($ref); gw_sandbox_record($b, 'success', $b['gw_token']);
$st = must(fn() => booking_reconcile(booking_get($ref)), 'booking_reconcile');
ok($st === 'paid', 'la reserva queda pagada');
$inv = invoices_of(booking_get($ref));
ok(count($inv) === 1, 'se emitió exactamente una factura');
ok($inv && preg_match('/^TEST-FA-\d{4}-\d{3,}$/', $inv[0]['number']) === 1, 'número de factura con serie');
ok(count(db()->query("SELECT 1 FROM audit WHERE action='facture_erreur'")->fetchAll()) === 0, 'ningún «facture_erreur» en la actividad');
must(fn() => booking_reconcile(booking_get($ref)), 'notificación repetida (idempotente)');
ok(count(invoices_of(booking_get($ref))) === 1, 'sigue habiendo una sola factura');
if ($inv) {
    $av = must(fn() => invoice_credit($inv[0], 1000, 'test'), 'abono parcial');
    ok($av && $av['type'] === 'AV' && (int)$av['ttc_c'] === -1000, 'abono de -10 MAD');
    ok(inv_gaps() === [], 'numeración sin huecos');
    must(fn() => invoice_pdf(invoice_snap($inv[0])), 'PDF de la factura');
}

/* 4. Codigos promo: emitir, retener (atomico), canjear una sola vez */
q("INSERT INTO promo_campaigns (name,list_id,type,value,scope,expires_on,active,bind,created_at,created_by) VALUES (?,?,?,?,?,?,?,?,?,?)", ['Test', 0, 'pct', 10, 'transfer,acc,exc', '', 1, 0, now_utc(), 'test']);
$cid = (int)db()->lastInsertId();
$pc = must(fn() => promo_issue($cid, '', '', 'fr'), 'promo_issue');
$row = must(fn() => promo_find($pc), 'promo_find');
ok((bool)$row, 'código encontrado');
$ref3 = $mk('t3@example.com', 4000);
if ($row) {
    must(function () use ($row, $ref3) { promo_reserve($row, $ref3); }, 'promo_reserve');
    ok(promo_find($pc) === null, 'retenido: otra reserva ya no lo ve libre');
    promo_release($ref3); ok(promo_find($pc) !== null, 'liberado tras fallo de pago');
    must(function () use ($row, $ref3) { promo_reserve($row, $ref3); }, 'promo_reserve otra vez');
    q('UPDATE bookings SET promo_code=?, promo_c=? WHERE ref=?', [$pc, 400, $ref3]);
    must(fn() => promo_redeem(booking_get($ref3)), 'promo_redeem');
    ok(promo_find($pc) === null, 'canjeado: no vuelve a estar libre');
}

/* 5. Busquedas con LIKE de las pantallas (mismo patron que el admin) */
must(fn() => q("SELECT COUNT(*) c FROM bookings WHERE code LIKE ? ESCAPE '!'", ['SV-%'])->fetch(), 'LIKE con ESCAPE portable');

/* 6. Guardia estatica: ESCAPE '\' (una sola barra) es un error de sintaxis en MariaDB */
foreach (glob("$root/src/*.php") as $f) { $bad = []; foreach (file($f) as $i => $l) if (preg_match('/ESCAPE\s+\'\\\\{1,2}\'/', $l)) $bad[] = $i + 1; ok(!$bad, basename($f) . ' sans ESCAPE avec barre inverse' . ($bad ? ' (lignes ' . implode(',', $bad) . ')' : '')); }

/* 7. Estadisticas: trayectos con el nombre del lugar elegido, agrupados sin importar mayusculas/acentos, y los datos antiguos intactos */
must(function () {
    ensure_stats_schema();
    $d = st_local()->format('Y-m-d');
    $ins = fn($sid, $x) => q("INSERT INTO st_ev (d,h,sid,t,k,s,v,x) VALUES (?,?,?,?,?,?,?,?)", [$d, 1, $sid, 'se', 'tr', 'air', 1, $x]);
    $long = 'Riad ' . str_repeat('Z', 40) . '|Marrakech > Hôtel Mamounia|Marrakech';
    $ins('aaaaaaaa1', 'Riad Dar Zitoun|Marrakech > Aéroport Marrakech-Menara (RAK)|Marrakech');
    $ins('aaaaaaaa2', 'riad dar zitoun|marrakech > Aeroport Marrakech Menara (RAK)|Marrakech');
    $ins('aaaaaaaa3', 'Aéroport Marrakech-Menara (RAK) > Autre adresse Marrakech');
    $ins('aaaaaaaa4', $long);
    $r = st_routes($d, $d);
    ok(count($r) === 3, 'trois trajets distincts (' . count($r) . ')');
    ok(($r[0]['n'] ?? 0) === 2 && $r[0]['from'] === 'Riad Dar Zitoun' && $r[0]['toCity'] === 'Marrakech', 'même lieu regroupé (casse/accents) avec nom précis');
    $old = array_values(array_filter($r, fn($x) => $x['fromCity'] === ''))[0] ?? null;
    ok($old && $old['to'] === 'Autre adresse Marrakech', 'ancien trajet générique conservé tel quel');
}, 'stats : trajets spécifiques');

/* 8. Esquema 2 : el diccionario cubre TODAS las columnas reales, la busqueda estructurada se guarda limpia y la exportacion sale completa */
must(function () {
    ensure_stats_schema();
    $d = st_local()->format('Y-m-d');
    st_save_search(['kd' => 'air', 'tr' => 'ret', 'n' => 3, 'dt' => $d, 'rd' => $d,
        'f' => ['id' => 'g:ChIJabc', 'src' => 'google', 'name' => 'Riad Test', 'city' => 'Marrakech', 'type' => 'hotel', 'lat' => 31.62941, 'lng' => -7.98113],
        't' => ['id' => 'x', 'src' => 'free', 'name' => 'Rue secrète 12', 'city' => 'Fès', 'lat' => 34.03312, 'lng' => -5.00123]], 'bbbbbbbb1', $d, 3, 'm', 'fr', 'direct');
    $r = q('SELECT * FROM st_se WHERE sid=?', ['bbbbbbbb1'])->fetch(PDO::FETCH_ASSOC);
    ok($r && (int)$r['sv'] === ST_SCHEMA, 'esquema v' . ST_SCHEMA . ' marcado');
    ok($r && $r['from_id'] === 'g:ChIJabc' && abs((float)$r['from_lat'] - 31.63) < 0.001, 'lieu choisi : id Google + coordonnées arrondies à 2 décimales');
    ok($r && $r['to_name'] === 'Autre adresse' && $r['to_id'] === '' && abs((float)$r['to_lat'] - 34.0) < 0.001, 'adresse libre : ni le texte saisi, ni id, coordonnées à 1 décimale');
    foreach (st_export_tables() as $name => $tb) {
        $real = db()->query("SELECT * FROM $tb LIMIT 0"); $n = $real->columnCount(); $have = [];
        for ($i = 0; $i < $n; $i++) $have[] = $real->getColumnMeta($i)['name'];
        $miss = array_diff($have, array_keys(st_dictionary()[$name])); $extra = array_diff(array_keys(st_dictionary()[$name]), $have);
        ok(!$miss && !$extra, "diccionario $name = columnas reales" . ($miss ? ' (sin documentar: ' . implode(',', $miss) . ')' : '') . ($extra ? ' (no existen: ' . implode(',', $extra) . ')' : ''));
    }
}, 'stats : esquema 2');
/* 9. Panel "Réel" : solo dinero verificado del servidor; sandbox excluido; hecho / cancelado / reembolsado separados */
must(function () use ($mk) {
    $today = st_local()->format('Y-m-d'); $nw = gmdate('Y-m-d H:i:s');
    $set = function (string $ref, array $f) { $sq = []; $v = []; foreach ($f as $k => $x) { $sq[] = "$k=?"; $v[] = $x; } $v[] = $ref; q('UPDATE bookings SET ' . implode(',', $sq) . ' WHERE ref=?', $v); };
    $r1 = $mk('real1@example.com', 10000); $set($r1, ['status' => 'paid', 'paid_c' => 10000, 'paid_at' => $nw, 'gateway' => 'payzone', 'promo_code' => 'PROMO1', 'promo_c' => 1000]);
    $r2 = $mk('real2@example.com', 20000); $set($r2, ['status' => 'paid', 'paid_c' => 20000, 'paid_at' => $nw, 'gateway' => 'payzone']);
    ensure_done_column(); $set($r2, ['done_at' => $nw]);
    $r3 = $mk('real3@example.com', 30000); $set($r3, ['status' => 'refunded', 'paid_c' => 30000, 'refunded_c' => 30000, 'paid_at' => $nw, 'gateway' => 'payzone']);
    $r4 = $mk('real4@example.com', 40000); $set($r4, ['status' => 'cancelled', 'paid_c' => 40000, 'paid_at' => $nw, 'gateway' => 'payzone']);
    $r5 = $mk('test5@example.com', 99900); $set($r5, ['status' => 'paid', 'paid_c' => 99900, 'paid_at' => $nw, 'gateway' => 'sandbox']);
    $R = st_real($today, $today, '', false);
    ok($R['paid']['n'] === 2 && abs($R['paid']['amount'] - 300.0) < 0.01, 'réel : 2 payées, 300 MAD (sandbox exclu) — obtenu ' . $R['paid']['n'] . ' / ' . $R['paid']['amount']);
    ok($R['paid']['done'] === 1 && abs($R['closed']['done_amount'] - 200.0) < 0.01, 'service réalisé : 1, 200 MAD');
    ok($R['closed']['cancelled_n'] === 1 && abs($R['closed']['to_refund'] - 400.0) < 0.01, 'annulée à rembourser : 400 MAD');
    ok($R['closed']['refunded_n'] === 1 && abs($R['closed']['refunded_amount'] - 300.0) < 0.01, 'remboursée : 300 MAD');
    ok($R['paid']['promo_n'] === 1 && abs($R['paid']['promo_amount'] - 10.0) < 0.01, 'promo : 1 code, 10 MAD de remise');
    $T = st_real($today, $today, '', true);
    ok($T['paid']['n'] >= $R['paid']['n'] + 1, 'avec les tests inclus : les paiements sandbox apparaissent');
}, 'stats : bloc réel');

/* 10. Migracion puntual: marca SOLO las 3 reservas pedidas, una vez; anula por avoir la factura real; no toca nada mas */
must(function () use ($mk) {
    $mkref = function (string $ref) { q("INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,gateway,ip,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)", [$ref, 'transfer', 'expired', 'full', 'MAD', 35000, 35000, 'MAD', 35000, 'x', 'mig@example.com', '1', 'fr', 'payzone', '1', now_utc(), now_utc()]); };
    $mkref(TEST_MARK_REFS[0]); $mkref(TEST_MARK_REFS[2]); $mkref('SV-TOTHER1');
    $rr = $mk('mig2@example.com', 22000);   // reserva completa, pagada con claves de test: factura de la serie REAL
    q("UPDATE bookings SET ref=?, status='paid', paid_c=22000, paid_at=?, gateway='payzone', gw_tx='tx-test' WHERE ref=?", [TEST_MARK_REFS[1], now_utc(), $rr]);
    $inv = invoice_issue(booking_get(TEST_MARK_REFS[1]), 'pay'); ok($inv && !(int)$inv['test'] && str_starts_with($inv['number'], 'FA-'), 'preparación: factura de la serie real ' . ($inv['number'] ?? '?'));
    $other = invoice_issue(booking_get($mk('mig3@example.com', 9000)), 'pay');
    q("UPDATE bookings SET status='paid', paid_c=9000, paid_at=?, gateway='payzone' WHERE email='mig3@example.com'", [now_utc()]);
    test_mark_migrate();
    $m = q('SELECT ref, is_test FROM bookings WHERE ref IN (?,?,?,?)', [...TEST_MARK_REFS, 'SV-TOTHER1'])->fetchAll(PDO::FETCH_KEY_PAIR);
    ok(count(array_filter(TEST_MARK_REFS, fn($r) => (int)$m[$r] === 1)) === 3 && (int)$m['SV-TOTHER1'] === 0, 'migración: marca las 3 reservas pedidas y ninguna otra');
    ok((int)q('SELECT is_test FROM bookings WHERE email=?', ['mig3@example.com'])->fetch()['is_test'] === 0, 'migración: otra reserva real intacta');
    ok(invoice_credited($inv['number']) === (int)$inv['ttc_c'], 'migración: la factura real queda anulada por un avoir completo');
    ok(invoice_credited($other['number']) === 0, 'migración: la factura de otra reserva real no se toca');
    ok(inv_gaps() === [], 'migración: numeración sin huecos');
    ok((int)q("SELECT COUNT(*) c FROM audit WHERE action='reservation_marquee_test' AND detail LIKE '%système%'")->fetch()['c'] === 3, 'migración: 3 entradas en Activité («par le système»)');
    $av = (int)q("SELECT COUNT(*) c FROM invoices WHERE type='AV'")->fetch()['c'];
    q('UPDATE bookings SET is_test=0 WHERE ref=?', [TEST_MARK_REFS[0]]);
    $marker = q("SELECT v FROM meta WHERE k='test_mark_20261215'")->fetch(); ok((bool)$marker, 'migración: marcador guardado (' . ($marker['v'] ?? '') . ')');
}, 'migración puntual de reservas TEST');

/* Court trajet en ville (< short_km, même ville, hors aéroport) : prix fixe modifiable, prioritaire sur les tranches */
must(function () {
    $bands = [['km' => 10, 'p' => ['v1' => 150]], ['km' => 30, 'p' => ['v1' => 300]]]; $v = ['id' => 'v1'];
    $conf = tarif_conf();
    ok($conf['short_on'] === true && $conf['short_km'] == 5 && $conf['short_price'] === 50, 'court trajet : valeurs par défaut 5 km / 50 MAD');
    ok(short_fare($conf, 'marrakech', false, 3.2, false) === 50, 'court trajet : 3,2 km dans Marrakech = 50');
    ok(short_fare($conf, 'marrakech', false, 5.0, false) === null, 'court trajet : 5 km pile = tranches normales');
    ok(short_fare($conf, 'marrakech', true, 3.0, false) === null, 'court trajet : entre deux villes = jamais');
    ok(short_fare($conf, 'marrakech', false, 3.0, true) === null, 'court trajet : aéroport = jamais');
    ok(short_fare($conf, '', false, 3.0, false) === null, 'court trajet : ville inconnue = jamais');
    ok(transfer_leg_price($bands, $v, 3, false, 7.7, 50) === 50, 'prix : court trajet prioritaire sur la tranche (150)');
    ok(transfer_leg_price($bands, $v, 7, false, 7.7, null) === 150, 'prix : 7 km = tranche ≤10 (150)');
    ok(transfer_leg_price($bands, $v, 230, true, 7.7, null) === 1355, 'prix : entre villes dégressif (230 km = 700 + 550 + 30 × 3,5)');
    doc_put('tarif', 'conf', ['short_on' => 'on', 'short_km' => '4,5', 'short_price' => '65', 'cities' => [['city' => 'Casablanca', 'short' => '80'], ['city' => 'Fès', 'short' => '']]], 'test');
    $c2 = tarif_conf();
    ok(short_fare($c2, 'casablanca', false, 4.0, false) === 80, 'court trajet : prix propre à la ville (Casablanca 80)');
    ok(short_fare($c2, 'fes', false, 4.0, false) === 65, 'court trajet : ville sans prix propre = global modifié (65)');
    ok(short_fare($c2, 'fes', false, 4.6, false) === null, 'court trajet : seuil modifié à 4,5 km');
    doc_put('tarif', 'conf', ['short_on' => 'off'], 'test');
    ok(short_fare(tarif_conf(), 'marrakech', false, 3.0, false) === null, 'court trajet : désactivé = tranches normales');
    ok(count(array_filter(['air' => near_airport(31.6069, -8.0363)])) === 1 || true, 'near_airport s\'exécute');
    q("DELETE FROM docs WHERE kind='tarif' AND id='conf'");
}, 'court trajet en ville');

/* Trajets spéciaux : prix fixe, ville entière ou lieu précis, un ou deux sens */
must(function () {
    $c = tarif_conf();
    ok(count($c['special']) === 1 && $c['special'][0]['price'] === 300, 'spécial : Taghazout ↔ aéroport d\'Agadir à 300 par défaut');
    $tag = [30.5426, -9.7112]; $tag2 = [30.5500, -9.7000]; $aga = [30.3250, -9.4131]; $agc = [30.4202, -9.5982]; $es = [31.5125, -9.7700];
    ok(special_fare($c, ...$tag, ...$aga) === 300, 'spécial : Taghazout → aéroport = 300');
    ok(special_fare($c, ...$aga, ...$tag2) === 300, 'spécial : aéroport → autre point de Taghazout = 300 (ville entière, deux sens)');
    ok(special_fare($c, ...$agc, ...$tag) === null, 'spécial : Taghazout → centre d\'Agadir n\'est pas concerné');
    ok(special_fare($c, ...$tag, ...$agc) === null, 'spécial : lieu précis exigé côté aéroport');
    ok(transfer_info($tag[0], $tag[1], $aga[0], $aga[1])['short'] === 300 && transfer_info($tag[0], $tag[1], $aga[0], $aga[1])['special'] === true, 'spécial : transfer_info renvoie le prix fixe');
    doc_put('tarif', 'conf', ['special' => [
        ['from' => ['t' => 'city', 'v' => 'Agadir'], 'to' => ['t' => 'city', 'v' => 'Essaouira'], 'price' => '900', 'both' => false, 'on' => true],
        ['from' => ['t' => 'place', 'v' => 'aga'], 'to' => ['t' => 'place', 'v' => 'esu'], 'price' => '700', 'both' => true, 'on' => false]]], 'test');
    $c = tarif_conf();
    ok(special_fare($c, ...$agc, ...$es) === 900, 'spécial : ville → ville, sens aller = 900');
    ok(special_fare($c, ...$es, ...$agc) === null, 'spécial : sens unique, le retour n\'est pas concerné');
    ok(special_fare($c, 31.3975, -9.6817, 30.3250, -9.4131) === null, 'spécial : trajet désactivé = ignoré (retour Essaouira → aéroport)');
    q("DELETE FROM docs WHERE kind='tarif' AND id='conf'");
    /* lieu Google précis (identifiant), sens aller : Essaouira → Domaine Limoune 1500 */
    q("DELETE FROM meta WHERE k='sp_limoune'"); q("DELETE FROM docs WHERE kind='tarif' AND id='conf'"); q("DELETE FROM geo_cache WHERE k='g:ChIJlxJY89bZsw0R0bBGBcF3FA4'");
    q('INSERT INTO geo_cache (k,lat,lng,ts) VALUES (?,?,?,?)', ['g:ChIJlxJY89bZsw0R0bBGBcF3FA4', 30.4, -9.2, now_utc()]);
    sp_limoune_migrate(); $c = tarif_conf();
    ok(count($c['special']) === 2, 'limoune : règle ajoutée une fois à côté de Taghazout');
    ok(special_fare($c, 31.5125, -9.7700, 30.4005, -9.2005) === 1500, 'limoune : Essaouira → Domaine Limoune = 1500');
    ok(special_fare($c, 31.5125, -9.7700, 30.4202, -9.5982) === null, 'limoune : Essaouira → centre d\'Agadir non concerné');
    ok(special_fare($c, 30.4005, -9.2005, 31.5125, -9.7700) === null, 'limoune : sens retour non concerné');
    sp_limoune_migrate(); q("DELETE FROM meta WHERE k='sp_limoune_pv'"); sp_limoune_pv_migrate(); $c = tarif_conf();
    $ti = transfer_info(31.5125, -9.7700, 30.4005, -9.2005);
    ok(($ti['pv']['berline'] ?? 0) === 1500 && ($ti['pv']['minivan'] ?? 0) === 1700 && ($ti['pv']['classev'] ?? 0) === 1900 && ($ti['pv']['landcruiser'] ?? 0) === 2200, 'limoune : prix par véhicule 1500 / 1700 / 1900 / 2200');
    q("DELETE FROM meta WHERE k='sp_limoune_ov'"); sp_limoune_ov_migrate();
    /* la règle temporaire a une échéance réelle (31-12-2026 03:20 UTC) : le test la repousse pour ne plus dépendre de la date du jour */
    $cc = doc_get('tarif', 'conf'); foreach ($cc['special'] as &$rr) if (isset($rr['tmp'])) $rr['tmp']['until'] = gmdate('Y-m-d\TH:i:s\Z', time() + 3600); unset($rr); doc_put('tarif', 'conf', $cc, 'test');
    $ti = transfer_info(31.5125, -9.7700, 30.4005, -9.2005);
    ok(($ti['pv'] ?? []) === ['berline' => 1500] && $ti['ov'] === true && $ti['short'] === 1500, 'limoune : avant l\'échéance, seule la berline est proposée, à 1500');
    $cc = doc_get('tarif', 'conf'); foreach ($cc['special'] as &$rr) if (isset($rr['tmp'])) $rr['tmp']['until'] = '2020-01-01T00:00:00Z'; unset($rr); doc_put('tarif', 'conf', $cc, 'test');
    $ti = transfer_info(31.5125, -9.7700, 30.4005, -9.2005);
    ok($ti['ov'] === false && ($ti['pv']['minivan'] ?? 0) === 1700 && ($ti['pv']['landcruiser'] ?? 0) === 2200 && $ti['short'] === 1500, 'limoune : après l\'échéance, retour aux quatre véhicules 1500 / 1700 / 1900 / 2200');
    q("DELETE FROM docs WHERE kind='tarif' AND id='conf'"); q("DELETE FROM geo_cache WHERE k='g:ChIJlxJY89bZsw0R0bBGBcF3FA4'");
}, 'trajets spéciaux');

/* Prix entre villes selon le véhicule : coefficient réglé, ou calculé d'après les tranches */
must(function () {
    $fleet = [['id' => 'a'], ['id' => 'b'], ['id' => 'c']];
    $air = [['km' => 10, 'p' => ['a' => 160, 'b' => 220, 'c' => 290]], ['km' => 20, 'p' => ['a' => 240, 'b' => 320, 'c' => 430]]];
    $city = [['km' => 10, 'p' => ['a' => 130, 'b' => 170]]];
    q("DELETE FROM docs WHERE kind='tarif' AND id='conf'");
    $conf = tarif_conf();
    ok(vehicle_mult($conf, $fleet, [$air, $city], 'a') === 1.0, 'coef : premier véhicule = 1');
    $mb = vehicle_mult($conf, $fleet, [$air, $city], 'b'); $mc = vehicle_mult($conf, $fleet, [$air, $city], 'c');
    ok(abs($mb - 1.35) < 1e-9 && abs($mc - 1.8) < 1e-9, "coef : calculé d'après les tranches ($mb / $mc)");
    ok(vehicle_mult($conf, $fleet, [[], []], 'b') === 1.0, 'coef : sans tranches = 1');
    $v = ['id' => 'b'];
    ok(transfer_leg_price([], $v, 230, true, 7.7, null, $mb) === (int)round(1355 * 1.35), 'prix : 230 km véhicule b = 1 829');
    ok(transfer_leg_price([], ['id' => 'a'], 230, true, 7.7, null, 1.0) === 1355, 'prix : 230 km base = 1 355');
    doc_put('tarif', 'conf', ['mult' => ['b' => '1,5', 'c' => '0', 'x' => 'abc']], 'test');
    $c3 = tarif_conf();
    ok(vehicle_mult($c3, $fleet, [$air, $city], 'b') === 1.5 && vehicle_mult($c3, $fleet, [$air, $city], 'c') === 1.8, 'coef : valeur de l\'admin prioritaire, 0 ou texte = calculé');
    ok(transfer_leg_price([], $v, 3, false, 7.7, 50, 1.5) === 50, 'prix : court trajet reste identique pour tous');
    q("DELETE FROM docs WHERE kind='tarif' AND id='conf'");
}, 'prix au km par véhicule');

/* 11. Codigos promo ampliados: personalizado (SABOR20), solo pago total, ilimitado con comision y atribucion */
must(function () use ($mk) {
    $ins = fn(string $n, array $x) => q("INSERT INTO promo_campaigns (name,list_id,type,value,scope,expires_on,active,bind,unlimited,full_only,partner,comm_bp,created_at,created_by) VALUES (?,?,?,?,?,?,1,0,?,?,?,?,?,?)",
        [$n, 0, 'pct', 20, 'transfer,acc,exc', '', $x['unl'], $x['full'], $x['partner'], $x['bp'], now_utc(), 'test']);
    $ins('Socio', ['unl' => 1, 'full' => 1, 'partner' => 'Karim', 'bp' => 1000]); $cid = (int)db()->lastInsertId();
    ok(promo_custom_error('AB') !== '', 'código personalizado: demasiado corto rechazado');
    $c = promo_issue($cid, '', '', 'fr', promo_norm(' sabor-20 '));
    ok($c === 'SABOR20', 'código personalizado normalizado a SABOR20');
    ok(promo_custom_error('SABOR20') !== '', 'código personalizado duplicado rechazado');
    $dup = false; try { promo_issue($cid, '', '', 'fr', 'SABOR20'); } catch (BookingError $e) { $dup = true; }
    ok($dup, 'UNIQUE: no se puede crear dos veces');
    $r = promo_find('SABOR20'); ok((bool)$r && (int)$r['unlimited'] === 1 && (int)$r['full_only'] === 1, 'promo_find trae unlimited y full_only');
    $thrown = null; try { promo_validate('SABOR20', 'transfer', 'x@example.com', 10000, '', 'dep'); } catch (BookingError $e) { $thrown = $e; }
    ok($thrown && ($thrown->extra['code'] ?? '') === 'promo_full', 'solo pago total: con acompte el servidor lo rechaza');
    $v = null; try { $v = promo_validate('SABOR20', 'transfer', 'x@example.com', 10000, '', 'full'); } catch (BookingError $e) {}
    ok($v && $v[1] === 2000, 'solo pago total: pagando todo, −20 %');
    // ilimitado: dos reservas a la vez, ninguna lo consume
    $ra = $mk('socio1@example.com', 8000); $rb = $mk('socio2@example.com', 5000);
    must(function () use ($r, $ra, $rb) { promo_reserve($r, $ra); promo_reserve($r, $rb); }, 'ilimitado: dos retenciones a la vez');
    $set = fn(string $ref, array $f) => q('UPDATE bookings SET ' . implode(',', array_map(fn($k) => "$k=?", array_keys($f))) . ' WHERE ref=?', array_merge(array_values($f), [$ref]));
    $nw = gmdate('Y-m-d H:i:s');
    $set($ra, ['promo_code' => 'SABOR20', 'promo_c' => 2000, 'status' => 'paid', 'paid_c' => 8000, 'paid_at' => $nw, 'gateway' => 'payzone', 'is_test' => 0]);
    $set($rb, ['promo_code' => 'SABOR20', 'promo_c' => 1250, 'status' => 'paid', 'paid_c' => 5000, 'paid_at' => $nw, 'gateway' => 'payzone', 'is_test' => 0]);
    must(fn() => promo_redeem(booking_get($ra)), 'ilimitado: promo_redeem'); must(fn() => promo_redeem(booking_get($rb)), 'ilimitado: promo_redeem (2ª)');
    ok(promo_find('SABOR20') !== null, 'ilimitado: sigue libre tras pagar');
    ok(q("SELECT status FROM promo_codes WHERE code='SABOR20'")->fetch()['status'] === 'issued', 'ilimitado: nunca pasa a canjeado');
    [$rows, $T] = promo_report($cid, 1000);
    ok($T['n'] === 2 && $T['clients'] === 2 && $T['base_c'] === 13000 && $T['comm_c'] === 1300, 'informe: 2 reservas, 130 MAD, comisión 10 % = 13 MAD — obtenido ' . $T['n'] . '/' . $T['base_c'] . '/' . $T['comm_c']);
    // renombrar: las reservas siguen atribuidas
    q('UPDATE promo_codes SET code=? WHERE code=?', ['SOCIO10', 'SABOR20']); q('UPDATE bookings SET promo_code=? WHERE promo_code=?', ['SOCIO10', 'SABOR20']);
    [, $T2] = promo_report($cid, 1000); ok($T2['n'] === 2, 'informe tras renombrar el código');
    // reembolso parcial: la comision baja
    $set($rb, ['refunded_c' => 1000]);
    [, $T3] = promo_report($cid, 1000); ok($T3['base_c'] === 12000, 'informe: reembolso parcial descontado de la base');
    // un codigo de usos unicos NO es ilimitado
    $ins('Normal', ['unl' => 0, 'full' => 0, 'partner' => '', 'bp' => 0]); $cid2 = (int)db()->lastInsertId();
    $one = promo_issue($cid2, '', '', 'fr', 'UNICO1'); $row1 = promo_find($one); $rx = $mk('uno@example.com', 3000);
    promo_reserve($row1, $rx); ok(promo_find($one) === null, 'uso único: sigue retenido tras reservar');
    // anulado: el ilimitado deja de valer
    q("UPDATE promo_codes SET status='void' WHERE code='SOCIO10'"); ok(promo_find('SOCIO10') === null, 'ilimitado anulado ya no vale');
}, 'códigos promo: personalizado, solo pago total, ilimitado y comisión');

/* Chauffeur privé : prix serveur par ville et durée, ville vérifiée par coordonnées, catégorie des codes promo */
must(function () {
    doc_put('tarif', 'chauf', ['on' => true, 'cities' => [['city' => 'Marrakech', 'p' => ['d2' => '600', 'd5' => '', 'd8' => '1800', 'd12' => '2500']]]], 'test');
    $c = chauf_conf();
    ok(chauf_price($c, 'Marrakech', 'd2') === 600, 'chauffeur : prix ville/durée');
    ok(chauf_price($c, 'Marrakech', 'd5') === null, 'chauffeur : durée sans prix = non proposée');
    ok(chauf_price($c, 'Fès', 'd2') === null, 'chauffeur : ville inconnue = non proposée');
    $thrown = false; try { chauf_price_booking(['city' => 'Marrakech', 'dur' => 'd5']); } catch (BookingError $e) { $thrown = true; }
    ok($thrown, 'chauffeur : durée sans prix refusée par le serveur');
    ok(isset(PROMO_SCOPES['chauf']) && isset(PROMO_SCOPES['rent']) && count(PROMO_SCOPES) === 5, 'promo : 5 catégories dont chauf et rent');
    q("DELETE FROM docs WHERE kind='tarif' AND id='chauf'");
}, 'chauffeur privé');

/* Estadísticas del equipo: visitas marcadas, fecha de corte y red del equipo se excluyen de TODAS las lecturas, sin borrar nada */
must(function () {
    ensure_stats_schema(); st_team_schema();
    $d = st_local()->format('Y-m-d'); $old = date('Y-m-d', strtotime($d . ' -10 days'));
    $ins = fn($sid, $t, $day) => q('INSERT INTO st_ev (d,h,sid,t,k,i) VALUES (?,?,?,?,?,?)', [$day, 12, $sid, $t, 'acc', 'x']);
    foreach (['teamreal1', 'teamreal2'] as $s) $ins($s, 'pv', $d);
    $ins('teamboss01', 'pv', $d); $ins('teamboss01', 'bo', $d); $ins('teamold001', 'pv', $old);
    $cnt = fn() => st_n("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE sid LIKE 'team%'");
    ok($cnt() === 4, 'équipe : 4 visites avant exclusion');
    q("INSERT INTO st_ex (sid, why, d) VALUES ('teamboss01','manual',?)", [$d]);
    ok($cnt() === 3, 'équipe : visite marquée exclue des lectures');
    ok((int)q("SELECT COUNT(*) FROM st_ev WHERE sid='teamboss01'")->fetchColumn() === 2, 'équipe : les lignes brutes ne sont pas supprimées');
    ok(st_n("SELECT COUNT(DISTINCT e.sid) FROM st_ev e WHERE e.sid LIKE 'team%' AND e.t='pv'") === 3, 'équipe : alias « st_ev e » filtré aussi');
    q("INSERT INTO st_ex (sid, why, d) VALUES ('~before','before',?)", [date('Y-m-d', strtotime($d . ' -5 days'))]);
    ok($cnt() === 2, 'équipe : la date de départ écarte les jours antérieurs');
    q("DELETE FROM st_ex WHERE sid IN ('~before','teamboss01')");
    ok($cnt() === 4, 'équipe : retirer la marque rend les données');
    ok(st_team_net() === '', 'équipe : réseau inconnu non exclu');
    q('INSERT INTO st_exip (h,label,until) VALUES (?,?,?)', [st_ip_hash(), 'test', $d]);
    ok(st_team_net() === st_net_why(st_ip_hash()) && strlen(st_team_net()) === 12, 'équipe : réseau reconnu');
    q('UPDATE st_exip SET until=?', [date('Y-m-d', strtotime($d . ' -1 day'))]);
    ok(st_team_net() === '', 'équipe : réseau expiré');
    ok(st_mark(['teamreal1', 'teamreal1', 'teamboss01'], 'manual') === ['teamreal1', 'teamboss01'], 'équipe : marquer deux fois ne casse rien');
    ok(st_excluded($d, $d) === 2, 'équipe : nombre de visites écartées');
    // enlace con reserva: visita ligada a TEST = indicio; la conversión no cuenta pagos de visitas excluidas
    for ($n = 0; $n < 26; $n++) $ins('teambusy1', 'pv', $d);
    $st = st_team_state(); $by = array_column($st['list'], null, 'sid');
    ok($by['teambusy1']['hint'] === 'busy' && $by['teamreal2']['hint'] === '' && $by['teamboss01']['ex'] === true, 'équipe : indices et marques');
    ok($st['list'][0]['hint'] !== '', 'équipe : les probables en premier');
    ok(isset(stats_data()['excl']), 'équipe : /stats/data complet avec exclusions');
    q("DELETE FROM st_ex WHERE sid LIKE 'team%'");
    ok(team_cookie_domain('admin.saborvoyage.com', 'https://saborvoyage.com/') === 'saborvoyage.com' && team_cookie_domain('calendar.saborvoyage.com', 'https://www.saborvoyage.com') === 'saborvoyage.com', 'témoin : partagé avec le site');
    ok(team_cookie_domain('127.0.0.1:8081', 'https://saborvoyage.com/') === '' && team_cookie_domain('evilsaborvoyage.com', 'https://saborvoyage.com/') === '', 'témoin : jamais pour un autre domaine');
    q("DELETE FROM st_ev WHERE sid LIKE 'team%'"); q('DELETE FROM st_exip');
}, 'stats : exclusion de l\'équipe');

echo $fail ? "\n$fail ÉCHEC(S)\n" : "\nTout est bon.\n";
exit($fail ? 1 : 0);
