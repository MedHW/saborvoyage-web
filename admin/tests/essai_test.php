<?php
declare(strict_types=1);
/* Reservas de ENSAYO del equipo: código PRUEBAREALSIMO (solo con el modo ensayo abierto), creación desde el admin, que no cuenten en nada real y borrado definitivo
   solo de lo marcado. Uso: php admin/tests/essai_test.php   (con SV_ES_PROD=1 prueba el sitio REAL: sin entorno de pruebas)
   Uso: php admin/tests/essai_test.php  (SQLite temporal, o SV_DSN/SV_USER/SV_PASS). */
$sm = sys_get_temp_dir() . '/sv_es_' . getmypid();
if (!getenv('SV_ES_CHILD')) {
    file_put_contents($sm, "#!/bin/sh\ncat >> $sm.log\n"); chmod($sm, 0755);
    passthru('SV_ES_CHILD=' . escapeshellarg($sm) . ' ' . escapeshellarg(PHP_BINARY) . ' -d sendmail_path=' . escapeshellarg($sm) . ' ' . escapeshellarg(__FILE__), $rc); @unlink($sm); @unlink($sm . '.log'); exit($rc);
}
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_es_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret', 'gs_fixture' => "$root/tests/gs_fixture", 'essai_env' => !getenv('SV_ES_PROD'),
    'payments' => ['gateway' => 'payzone', 'min_form_ms' => 0, 'ip_hourly' => 999, 'ip_pending_acc' => 999], 'notify_email' => 'test@example.com', 'mail_from' => 'noreply@example.com', 'public_url' => 'https://saborvoyage.test/'], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis', 'notify', 'reminder', 'teamcal', 'app', 'vehicle', 'tgdrv', 'team_views', 'task', 'bank', 'dcr'] as $f) require_once "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0; function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema(); ensure_booking_schema(); ensure_bureau_schema(); promo_ensure(); ensure_tc_schema(); ensure_app_schema(); ensure_task_schema();
$seed = json_decode((string)file_get_contents("$root/src/seed.json"), true);
foreach (['acc', 'exc', 'fleet', 'loc', 'tarif'] as $k) foreach ($seed[$k] ?? [] as $i => $d) { $id = $d['id']; unset($d['id']); $d['o'] = $i; doc_put($k, $id, $d, 'install'); }
doc_put('site', 'main', $seed['site'] ?? [], 'install'); mad_mark();
db()->exec("DELETE FROM bookings WHERE ref LIKE 'SV-%'"); 
$off = random_int(100, 3000); $day = fn(int $n) => gmdate('Y-m-d', time() + 86400 * ($n + $off));
$cat = doc_all(); $exc = null; foreach ($cat['exc'] as $e) if ((float)($e['p'] ?? 0) > 0 && empty($e['soldout'])) { $exc = $e; break; }
$acc = $cat['acc'][0]; $unit = null; foreach ($acc['units'] as $u) if ((float)($u['p'] ?? 0) > 0) { $unit = $u; break; }
$in = fn(array $x, string $promo = ESSAI_CODE) => $x + ['essai_key' => essai_pin_token(), 'accepted' => true, 'el' => 99999, 'website' => '', 'pay' => 'full', 'method' => 'card', 'promo' => $promo, 'customer' => ['name' => 'Léa Martin', 'email' => 'lea@example.com', 'phone' => '+33 6 12 34 56 78']];
$mkExc = fn(int $n) => $in(['kind' => 'exc', 'item' => $exc['id'], 'd' => $day($n), 'n' => 2, 'hotel' => 'Riad Test']);
$webSoon = function () use ($in, $day) { $soon = (new DateTime('now', new DateTimeZone('Africa/Casablanca')))->modify('+10 minutes'); $msg = ''; try { booking_create(['kind' => 'transfer', 'from' => ['id' => 'rak', 'name' => 'x', 'city' => 'Marrakech', 'lat' => 31.6069, 'lng' => -8.0363], 'to' => ['id' => 'mk-jemaa', 'name' => 'x', 'city' => 'Marrakech', 'lat' => 31.6258, 'lng' => -7.9891], 'd' => $soon->format('Y-m-d'), 't' => $soon->format('H:i'), 'n' => 2, 'vehicle' => essai_vehicle('', 2), 'trip' => 'one'] + $in([], '')); } catch (BookingError $e) { $msg = $e->getMessage(); } return $msg; };

$h0 = $_SERVER['HTTP_HOST']; $hh = [];
foreach (['essai.saborvoyage.com' => true, 'admin-essai.saborvoyage.com' => true, 'calendar-essai.saborvoyage.com' => true, 'saborvoyage.com' => false, 'admin.saborvoyage.com' => false, 'calendar.saborvoyage.com' => false, 'www.saborvoyage.com' => false, 'essai.evil.com.saborvoyage.com' => true, 'xessai.saborvoyage.com' => false] as $h => $want) { $_SERVER['HTTP_HOST'] = $h; $hh[] = essai_host() === $want; }
$_SERVER['HTTP_HOST'] = $h0; ok(!in_array(false, $hh, true), 'el entorno de pruebas se reconoce solo por su nombre de sitio (essai, admin-essai, calendar-essai)');
$ov = essai_overrides(['payments' => ['gateway' => 'payzone', 'payzone' => ['paywall_secret' => 'x']], 'smtp' => ['host' => 'real'], 'telegram' => ['bot_token' => 't'], 'admin_url' => 'https://admin.saborvoyage.com']);
ok($ov['payments']['gateway'] === 'sandbox' && $ov['payments']['payzone'] === [] && $ov['smtp'] === null && $ov['telegram'] === [] && $ov['mail_off'] && $ov['telegram_off'], 'las claves reales (Payzone, SMTP, Telegram) se anulan aunque estén en la configuración');
/* Guesser como botón de la app: solo en el entorno de pruebas; en la app real, ni botón ni permiso (en los dos modos de esta prueba) */
$mo = q("SELECT * FROM cal_users WHERE username='mohamed'")->fetch();
ok($mo && app_guesser_ok($mo) === essai_env() && in_array('gs', app_tabs($mo), true) === essai_env(), 'Guesser en la app: ' . (essai_env() ? 'visible para la propiedad en pruebas' : 'ausente en la app real'));
require_once "$root/src/guesser.php"; $gd = gs_data(); $gon = array_column($gd['sources'], 'on', 'k');
ok($gon['rail'] === essai_env() && ($gd['units']['rail'] === 'tn') === essai_env() && (essai_env() || (!$gon['flights'] && !$gon['weather'] && !$gon['traffic'] && nt_meta_get('gs:wx') === null)), 'Guesser, fuentes externas: ' . (essai_env() ? 'encendidas en pruebas' : 'ninguna llamada en lo real'));
/* --- sitio REAL (sin entorno de pruebas): el código es un código cualquiera inexistente y la página no existe --- */
if (getenv('SV_ES_PROD')) {
    ok(!essai_env() && cfg()['payments']['gateway'] === 'payzone', 'sitio real: no es entorno de pruebas');
    $msg = ''; try { promo_api_check(['code' => ESSAI_CODE, 'kind' => 'exc', 'email' => 'a@b.co']); } catch (BookingError $e) { $msg = $e->getMessage(); }
    $msg2 = ''; try { promo_api_check(['code' => 'ZZZZZZZZZZ', 'kind' => 'exc', 'email' => 'a@b.co']); } catch (BookingError $e) { $msg2 = $e->getMessage(); }
    ok($msg !== '' && $msg === $msg2, 'sitio real: PRUEBAREALSIMO se rechaza igual que un código inexistente');
    $n0 = (int)q('SELECT COUNT(*) c FROM bookings')->fetch()['c']; $thrown = false;
    try { booking_create($mkExc(30)); } catch (BookingError $e) { $thrown = true; }
    ok($thrown && (int)q('SELECT COUNT(*) c FROM bookings')->fetch()['c'] === $n0, 'sitio real: el código no crea ninguna reserva');
    $thr = false; try { essai_import_catalogue(['username' => 'x'], '{}'); } catch (BookingError $e) { $thr = true; }
    ok($thr, 'sitio real: la importación de catálogo está bloqueada');
    ok($webSoon() !== '', 'sitio real: el plazo mínimo sigue vigente para la web pública');
    ensure_tc_schema(); q("INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at) VALUES ('poli','Poli','x','','view',0,'driver','',?)", [gmdate('Y-m-d H:i:s')]);
    $pu = q("SELECT * FROM cal_users WHERE username='poli'")->fetch();
    ok(!poli_active($pu) && !poli_set_role($pu, 'boss') && poli_create('1234567890123') !== null && q("SELECT role FROM cal_users WHERE username='poli'")->fetch()['role'] === 'driver', 'sitio real: «poli» no cambia de rol ni se crea');
    /* un servicio TEST en lo real nunca genera ganancias */
    $tref = 'SV-TREAL02'; $nw = now_utc();
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at,paid_c,is_test) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [$tref,'exc','paid','full','MAD',100,100,'MAD',100,'TEST x','a@b.co','+2126','fr','x','','x',gmdate('Y-m-d'),gmdate('Y-m-d'),'{}','sandbox','','1.1.1.1',$nw,$nw,100,1]);
    bank_ensure(); $l0 = (int)q('SELECT COUNT(*) c FROM bank_lines')->fetch()['c'];
    ok(bank_post(1, 'task', 'task:x', $tref . '-x', $tref, 'x', gmdate('Y-m-d'), 5000, 'm') === null && (int)q('SELECT COUNT(*) c FROM bank_lines')->fetch()['c'] === $l0, 'sitio real: un servicio TEST no genera ganancias');
    ok((int)q('SELECT COUNT(*) c FROM bookings WHERE ref=? AND ' . SV_SQL_REAL, [$tref])->fetch()['c'] === 0 && (int)q('SELECT COUNT(*) c FROM bookings b WHERE b.ref=? AND ' . sql_real('b'), [$tref])->fetch()['c'] === 0, 'sitio real: una reserva TEST sigue fuera de contabilidad, stats y clientes');
    echo $fail ? "$fail fallos\n" : "OK\n"; exit($fail ? 1 : 0);
}
ok(essai_env() && cfg()['payments']['gateway'] === 'sandbox' && !empty(cfg()['mail_off']) && !empty(cfg()['telegram_off']), 'entorno de pruebas: pasarela simulada, sin correos ni Telegram');
ok(mailer_send('a@b.co', 'x', 'x', '<p>x</p>') === true, 'entorno de pruebas: ningún correo sale (mailer_send no envía)');
ok(tg_ready() === false, 'entorno de pruebas: Telegram apagado');

/* --- abierto por un propietario: reserva de la web, idéntica pero de ensayo --- */
$r = promo_api_check(['code' => ESSAI_CODE, 'kind' => 'exc', 'email' => 'a@b.co']);
ok($r['ok'] === true && $r['type'] === 'test' && $r['value'] === 0, 'modo abierto: el código se acepta y no rebaja nada');
$res = booking_create($mkExc(30)); $b = booking_get($res['ref']); $d = json_decode((string)$b['details'], true);
ok($b['status'] === 'paid' && (int)$b['is_test'] === 1 && b_test($b), 'reserva del código: pagada y marcada TEST');
ok(!empty($d['test_demo']) && !empty($d['app_demo']) && !empty($d['test_web']), 'lleva los marcadores de ensayo');
ok(str_starts_with((string)$b['customer_name'], 'TEST'), 'el nombre empieza por TEST');
ok((int)q('SELECT COUNT(*) c FROM bookings WHERE ref=? AND ' . SV_SQL_REAL, [$b['ref']])->fetch()['c'] === 1 && (int)q('SELECT COUNT(*) c FROM bookings b WHERE b.ref=? AND ' . sql_real('b'), [$b['ref']])->fetch()['c'] === 1, 'en el entorno de pruebas el ensayo SÍ se ve en Accueil, Réservations, Clients y estadísticas (base aparte)');
ok($res['pay_url'] === 'https://saborvoyage.test/paiement/' . $b['ref'] . '/' . book_k($b['ref']), 'la web vuelve a la página de confirmación, sin pasar por Payzone');
ok((int)q("SELECT COUNT(*) c FROM promo_codes WHERE code=?", [ESSAI_CODE])->fetch()['c'] === 0, 'no existe como código promo real (nada que canjear ni exportar)');
$ev = array_filter(tc_events('ex', $b['starts_on'], $b['starts_on']), fn($e) => $e['ref'] === $b['ref']);
ok(count($ev) === 1, 'sale en el calendario y en la app como una reserva normal');
ok((int)q("SELECT COUNT(*) c FROM bookings WHERE status='paid' AND is_test=0 AND gateway<>'sandbox' AND ref=?", [$b['ref']])->fetch()['c'] === 0, 'no entra en los recordatorios del día anterior (y correo y Telegram están apagados)');
/* alojamiento de ensayo: no bloquea fechas reales */
$a = booking_create($in(['kind' => 'acc', 'item' => $acc['id'], 'unit' => $unit['id'], 'a' => $day(50), 'b' => $day(53), 'arr' => '17:30'])); $ba = booking_get($a['ref']);
ok($ba['status'] === 'paid' && (int)$ba['is_test'] === 1, 'alojamiento de ensayo creado');
ok(acc_clash((string)$acc['id'], (string)$unit['id'], $day(50), $day(53), '') === null, 'un alojamiento de ensayo no bloquea las fechas reales');
$msg = $webSoon();
ok($msg === '', 'en el entorno de pruebas la web tampoco aplica el plazo mínimo (ensayo del mismo día)');
/* --- PIN de la web de pruebas --- */
$noKey = $in(['kind' => 'exc', 'item' => $exc['id'], 'd' => $day(40), 'n' => 2, 'hotel' => 'x']); unset($noKey['essai_key']);
$c403 = 0; try { booking_create($noKey); } catch (BookingError $e) { $c403 = $e->http; }
ok($c403 === 403, 'web de pruebas: sin PIN no se puede reservar (403)');
$bad = ['essai_key' => 'zz'] + $noKey; $c2 = 0; try { booking_create($bad); } catch (BookingError $e) { $c2 = $e->http; }
ok($c2 === 403, 'web de pruebas: una clave falsa tampoco');
$ok1 = essai_access_api(['pin' => '4865']);
ok(!empty($ok1['ok']) && $ok1['key'] === essai_pin_token() && essai_access_api(['key' => $ok1['key']])['ok'] === true && essai_access_api(['key' => 'x'])['ok'] === false, 'PIN de arranque correcto → clave válida; clave falsa → no');
$w = 0; try { essai_access_api(['pin' => '1111']); } catch (BookingError $e) { $w = $e->http; }
ok($w === 403, 'PIN incorrecto → 403');
essai_pin_set('7391'); $k0 = $ok1['key'];
ok(essai_key_ok($k0) === false && essai_access_api(['pin' => '7391'])['ok'] === true, 'un propietario cambia el PIN: las claves antiguas dejan de valer');
$short = false; try { essai_pin_set('12'); } catch (BookingError $e) { $short = true; } ok($short, 'el PIN exige 4 a 8 cifras');
$lim = 0; for ($i = 0; $i < 24; $i++) { try { essai_access_api(['pin' => '0000']); } catch (BookingError $e) { $lim = $e->http; } }
ok($lim === 429, 'intentos de PIN limitados (429)');
/* --- cliente de la web SIN código, el mismo día (guion de la reunión): todo es ensayo y llega al calendario/app --- */
$pl = fn($id) => essai_place($id, 'x');
$cities = array_values(array_filter(loc_base(), fn($l) => ($l['type'] ?? '') !== 'airport' && ($l['city'] ?? '') === 'Marrakech'));
$tn = (new DateTime('now', new DateTimeZone('Africa/Casablanca')))->modify('+15 minutes'); $tdy = $tn->format('Y-m-d');
$w1 = booking_create($in(['kind' => 'transfer', 'from' => $pl($cities[0]['id']), 'to' => $pl($cities[1]['id']), 'd' => $tdy, 't' => $tn->format('H:i'), 'n' => 2, 'vehicle' => essai_vehicle('', 2), 'trip' => 'one'], ''), null);
$w2 = booking_create($in(['kind' => 'transfer', 'from' => $pl('rak'), 'to' => $pl($cities[0]['id']), 'd' => $tdy, 't' => $tn->format('H:i'), 'n' => 2, 'vehicle' => essai_vehicle('', 2), 'trip' => 'one'], ''), null);
$tm = (new DateTime($tdy))->modify('+1 day')->format('Y-m-d'); $yd = (new DateTime($tdy))->modify('-1 day')->format('Y-m-d');
$w3 = booking_create($in(['kind' => 'acc', 'item' => $acc['id'], 'unit' => $unit['id'], 'a' => $tdy, 'b' => $tm, 'arr' => '17:30'], ''), null);
$w4 = booking_create($in(['kind' => 'acc', 'item' => $acc['id'], 'unit' => $unit['id'], 'a' => $yd, 'b' => $tdy, 'arr' => '17:30'], ''), null);
$w5 = booking_create($in(['kind' => 'exc', 'item' => $exc['id'], 'd' => $tdy, 'n' => 2, 'hotel' => 'Riad Test'], ''), null);
foreach ([$w1, $w2, $w3, $w4, $w5] as $k => $w) { $bw = booking_get($w['ref']); $dw = json_decode((string)$bw['details'], true);
    ok($bw['status'] === 'paid' && (int)$bw['is_test'] === 1 && !empty($dw['app_demo']) && str_starts_with((string)$bw['customer_name'], 'TEST'), 'cliente sin código #' . ($k + 1) . ': pagada de mentira, TEST y visible en la app'); }
ok(count(array_filter(tc_events('tr', $tdy, $tdy), fn($e) => in_array($e['ref'], [$w1['ref'], $w2['ref']], true))) >= 2, 'los dos transfers del cliente salen en el calendario de trayectos');
ok(count(array_filter(tc_events('ac', $tdy, $tdy), fn($e) => in_array($e['ref'], [$w3['ref'], $w4['ref']], true))) >= 2, 'check-in y check-out de hoy salen en el calendario de logements');
/* tope por IP */
$over = false; for ($i = 0; $i < 65; $i++) { try { booking_create($mkExc(31 + $i)); } catch (BookingError $e) { if ($e->http === 429) { $over = true; break; } } }
ok($over, 'tope de ensayos por hora y por IP (429)');

/* --- creación desde el admin (propietario) --- */
$boss = ['username' => 'mohamed', 'name' => 'Mohamed', 'role' => 'owner', 'level' => 'edit'];
$soon = (new DateTime('now', new DateTimeZone('Africa/Casablanca')))->modify('+10 minutes');
$rs = essai_create(['kind' => 'transfer', 'from' => 'rak', 'to' => 'mk-jemaa', 'date' => $soon->format('Y-m-d'), 'time' => $soon->format('H:i'), 'pax' => 2, 'name' => 'Ahora'], $boss);
ok($rs !== '' && (int)booking_get($rs)['is_test'] === 1, 'un ensayo se puede crear para dentro de 10 minutos (sin plazo mínimo)');
$ref = essai_create(['kind' => 'transfer', 'from' => 'rak', 'to' => 'mk-jemaa', 'date' => $day(20), 'time' => '14:00', 'pax' => 2, 'name' => 'Cliente', 'pay' => 'dep'], $boss); $t = booking_get($ref);
ok((int)$t['is_test'] === 1 && str_starts_with((string)$t['customer_name'], 'TEST') && (int)$t['total_c'] > 0 && $t['status'] === 'paid', 'transfer de ensayo creado desde el admin con el precio real');
ok((int)$t['paid_c'] > 0 && (int)$t['paid_c'] < (int)$t['total_c'], 'con acompte queda un resto a cobrar en destino, como una real');
$rc = essai_create(['kind' => 'chauf', 'from2' => 'mk-jemaa', 'dur' => 'd5', 'date' => $day(21), 'time' => '10:00', 'pax' => 2, 'name' => 'Chof'], $boss); ok((int)booking_get($rc)['is_test'] === 1 && booking_get($rc)['kind'] === 'chauf', 'chófer privado de ensayo');
$re = essai_create(['kind' => 'exc', 'item' => $exc['id'], 'date' => $day(22), 'pax' => 2, 'name' => 'Exc'], $boss); ok((int)booking_get($re)['is_test'] === 1 && booking_get($re)['kind'] === 'exc', 'excursión de ensayo');
$ra = essai_create(['kind' => 'acc', 'acc' => $acc['id'] . '|' . $unit['id'], 'date' => $day(60), 'end' => $day(63), 'time' => '17:00', 'pax' => 2, 'name' => 'Acc'], $boss); ok((int)booking_get($ra)['is_test'] === 1 && booking_get($ra)['kind'] === 'acc', 'logement de ensayo');
$ev = array_filter(tc_events('ac', $day(60), $day(63)), fn($e) => $e['ref'] === $ra); ok(count($ev) >= 1, 'el logement de ensayo sale en el calendario (check-in / check-out)');
/* modificaciones y cancelaciones: mismos caminos que una reserva real */
dgm_schema(); $rr = dgm_cancel(booking_get($rc)); ok(booking_get($rc)['status'] === 'cancelled' && !empty($rr['mod']), 'cancelación del cliente sobre un ensayo');
$r2 = essai_create(['kind' => 'transfer', 'from' => 'rak', 'to' => 'mk-jemaa', 'date' => $day(25), 'time' => '14:00', 'pax' => 2, 'name' => 'Mod'], $boss);
$rm = dgm_change(booking_get($r2), ['date' => $day(23), 'time' => '15:30']); ok(!empty($rm['tier']) && in_array($rm['tier'], ['auto', 'request'], true), 'modificación del cliente sobre un ensayo (' . ($rm['tier'] ?? '?') . ')');
ok(dgm_manage_url(booking_get($ref)) !== '', 'el enlace del cliente para gestionar el ensayo existe');
$evs = array_filter(tc_events('tr', $day(20), $day(20)), fn($e) => $e['ref'] === $ref); ok(count($evs) === 1, 'sale en el calendario de trayectos');
db()->exec("INSERT INTO cal_users (username,name,pass_hash,cals,level,created_at,role) VALUES ('abdel','Abdelghani','x','','view','" . gmdate('Y-m-d H:i:s') . "','driver')");
$bossC = ['username' => 'mohamed', 'name' => 'Mohamed', 'role' => 'boss', 'level' => 'edit', 'cals' => 'tr,ex,ac'];
[$okA] = tc_assign($bossC, $ref . '-out', 'Abdelghani'); ok($okA === true, 'se puede asignar a un chófer, como una real');
$bad = 0; foreach (['', 'zz', 'rak'] as $to) { try { essai_create(['kind' => 'transfer', 'from' => 'rak', 'to' => $to, 'date' => $day(20), 'time' => '14:00'], $boss); $bad++; } catch (BookingError $e) {} }
ok($bad === 0, 'solo lugares del catálogo (sin texto libre) y origen distinto de destino');
bank_ensure(); $lc0 = (int)q('SELECT COUNT(*) c FROM bank_lines')->fetch()['c'];
$e2 = bank_post(1, 'task', 'task:' . $ref . '-out', $ref . '-out', $ref, 'x', $day(20), 5000, 'mohamed');
ok($e2 !== null && (int)q('SELECT COUNT(*) c FROM bank_lines')->fetch()['c'] === $lc0 + 1, 'en el entorno de pruebas el banco del chófer SÍ se ensaya (BD aparte)');
$fx = ['error' => 0, 'size' => 10, 'tmp_name' => '/nonexistent'];
ok(photo_save($fx)[0] === null && stripos(photo_save($fx)[1], 'essai') !== false, 'entorno de pruebas: no se puede escribir en admin/uploads (carpeta compartida)');
$js = json_encode(['exc' => [['id' => 'zz-complet', 'n' => 'Excursion complète', 'p' => 100, 'soldout' => true, 'o' => 9]], 'acc' => [], 'cal' => ['x' => ['blocks' => [['a' => '2030-01-01', 'b' => '2030-01-05']]]], 'site' => ['tel1' => '+212600000000']]);
$ni = essai_import_catalogue($boss, $js);
$ex = doc_get('exc', 'zz-complet');
ok($ni === 2 && !empty($ex['soldout']) && (int)q("SELECT COUNT(*) c FROM docs WHERE kind='cal' AND id='x'")->fetch()['c'] === 0, 'catálogo real: copia fichas (agotadas incluidas) y no copia calendarios');
/* un trozo de servicio y su foto, para comprobar el borrado completo */
q('INSERT INTO app_svc (ev,state,t_set,by_user,end_how,near) VALUES (?,?,?,?,?,?)', [$ref . '-out', 'doing', '', 'abdel', '', 0]);
q('INSERT INTO bk_log (ref,ev,field,old_v,new_v,by_name,at_ts) VALUES (?,?,?,?,?,?,?)', [$ref, $ref . '-out', 'time', '', '', 'x', now_utc()]);

/* --- borrado definitivo: solo lo marcado --- */
$real = 'SV-TREAL01'; $now = now_utc();
q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at,paid_c,is_test) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
  [$real, 'transfer', 'paid', 'full', 'MAD', 10000, 10000, 'MAD', 10000, 'Cliente real', 'x@y.co', '+212600', 'fr', 'transfer', '', 'Transfert', $day(5), $day(5), '{"time":"10:00"}', 'payzone', '', '1.1.1.1', $now, $now, 10000, 0]);
$man = 'SV-TMANU01'; q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at,paid_c,is_test) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
  [$man, 'transfer', 'paid', 'full', 'MAD', 10000, 10000, 'MAD', 10000, 'Marcada a mano', 'x@y.co', '+212600', 'fr', 'transfer', '', 'Transfert', $day(5), $day(5), '{"time":"10:00"}', 'payzone', '', '1.1.1.1', $now, $now, 10000, 1]);
ok(essai_purge($real, $boss) === false && booking_get($real) !== null, 'una reserva REAL nunca se borra');
ok(essai_purge($man, $boss) === false && booking_get($man) !== null, 'una reserva marcada TEST a mano (sin marcador de ensayo) tampoco');
ok(essai_purge($ref, $boss) === true && booking_get($ref) === null, 'el ensayo se borra del todo');
ok((int)q("SELECT COUNT(*) c FROM app_svc WHERE ev LIKE ?", [$ref . '%'])->fetch()['c'] === 0 && (int)q('SELECT COUNT(*) c FROM bk_log WHERE ref=?', [$ref])->fetch()['c'] === 0 && (int)q('SELECT COUNT(*) c FROM cal_assign WHERE ev LIKE ?', [$ref . '%'])->fetch()['c'] === 0, 'desaparecen el servicio, la asignación y el historial');
$cnt = essai_purge_all($boss); ok($cnt >= 2 && !essai_rows(), 'borrar todo deja cero ensayos');
ok(booking_get($real) !== null && booking_get($man) !== null, 'tras borrar todo, las reservas reales siguen ahí');
db()->exec("DELETE FROM bookings WHERE ref IN ('$real','$man')"); db()->exec("DELETE FROM cal_users WHERE username='abdel'");
echo $fail ? "$fail fallos\n" : "OK\n"; exit($fail ? 1 : 0);
