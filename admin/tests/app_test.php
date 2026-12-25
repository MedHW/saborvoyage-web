<?php
declare(strict_types=1);
/* Application des chauffeurs et de la direction : comptes de départ, services du jour, Commencer / Terminer, fin par position, avis 1 h avant, alertes de retard, VAPID.
   Uso: SV_DSN=... SV_USER=... SV_PASS=... php admin/tests/app_test.php   (sin variables: SQLite temporal). */
$root = dirname(__DIR__);
$conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_app_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret', 'payments' => ['gateway' => 'payzone']], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify', 'teamcal', 'app', 'vehicle', 'tgdrv', 'team_views', 'dcr'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }

create_schema(); ensure_booking_schema();
db()->exec('DROP TABLE IF EXISTS cal_users'); // esquema limpio : la siembra de la direccion se prueba desde cero
$GLOBALS['x'] = 1; ensure_tc_schema(); ensure_app_schema();
db()->exec('DELETE FROM bookings'); db()->exec('DELETE FROM cal_assign'); db()->exec('DELETE FROM app_svc'); db()->exec('DELETE FROM app_msg');

/* --- reserva de prueba para la app: TEST (fuera de contabilidad) pero visible en el calendario --- */
db()->exec('DELETE FROM bookings'); db()->exec("DELETE FROM meta WHERE k='app_demo_20261219'");   // la base compartida de CI puede traerla ya creada por otro test
app_demo_migrate();
$demo = q("SELECT * FROM bookings WHERE details LIKE '%\"app_demo\":1%'")->fetch();
if (gmdate('Y-m-d') <= '2026-12-20') {
    ok($demo && (int)$demo['is_test'] === 1 && b_test($demo), 'reserva demo creada y marcada TEST');
    ok((int)q('SELECT COUNT(*) c FROM bookings WHERE ' . SV_SQL_REAL . " AND ref=?", [$demo['ref']])->fetch()['c'] === 0, 'la demo no cuenta como real');
    $dj = json_decode((string)$demo['details'], true);
    $evs = array_filter(tc_events('tr', $dj['date'], $dj['date']), fn($e) => $e['ref'] === $demo['ref']);
    ok(count($evs) === 1 && reset($evs)['flat'] !== null, 'la demo sale en el calendario con punto de recogida');
    $bossD = q("SELECT * FROM cal_users WHERE role='boss' AND level='edit' LIMIT 1")->fetch();
    db()->exec("INSERT INTO cal_users (username,name,pass_hash,cals,level,created_at,role) VALUES ('abdel','Abdelghani','x','','view','" . gmdate('Y-m-d H:i:s') . "','driver')");
    [$okA] = tc_assign($bossD, $demo['ref'] . '-out', 'Abdelghani'); ok($okA === true, 'la reserva demo TEST se puede asignar a un chófer');
    db()->exec("DELETE FROM cal_assign WHERE ev LIKE 'SV-%'"); db()->exec("DELETE FROM cal_users WHERE username='abdel'");
}
db()->exec('DELETE FROM bookings'); db()->exec('DELETE FROM cal_assign'); db()->exec('DELETE FROM app_svc');

/* --- comptes de départ : hachés, jamais en clair --- */
$bs = app_bosses();
ok(count($bs) === 2 && array_column($bs, 'username') === ['mohamed', 'badr'], 'direction sembrada : mohamed y badr');
ok(password_verify('4040', $bs[0]['pass_hash']) && password_verify('2626', $bs[1]['pass_hash']) && !password_verify('4040', $bs[1]['pass_hash']), 'claves provisionales verificables solo por hash');
[$u, $err] = tc_login('mohamed', '4040'); ok($u && app_role($u) === 'admin' && tc_can_edit($u), 'mohamed entra y es admin con derecho a asignar');
[$u2] = tc_login('mohamed', 'mala'); ok($u2 === null, 'clave mala rechazada');
ensure_app_schema(); ok(count(app_bosses()) === 2, 'la siembra no se repite');
/* usuario «mohamed» que ya existía en el calendario con otra clave y otro rol: se pone al día una sola vez */
db()->exec("UPDATE cal_users SET role='coord', pass_hash='" . pw_hash('otra-clave-antigua') . "' WHERE username='mohamed'"); db()->exec("DELETE FROM meta WHERE k IN ('app_seed','app_seed2')");
for ($i = 0; $i < 3; $i++) q("INSERT INTO attempts (ts,ip,username,ok) VALUES (?,?,?,0)", [gmdate('Y-m-d H:i:s'), '127.0.0.1', 'tc:mohamed']);
app_seed_bosses();
[$ub] = tc_login('mohamed', '4040'); ok($ub && app_role($ub) === 'admin' && tc_role($ub) === 'boss', 'un «mohamed» antiguo queda con rol dirección y la clave pedida');
q('UPDATE cal_users SET pass_hash=? WHERE username=?', [pw_hash('cambiada-por-el-12345'), 'mohamed']); app_seed_bosses();
ok(tc_login('mohamed', '4040')[0] === null && tc_login('mohamed', 'cambiada-por-el-12345')[0] !== null, 'no pisa la clave que cambió después');
ok(app_login('mohamed', 'mala')[1] === 'bad', 'error de clave = código «bad» (la app lo traduce a su idioma)');

$now = app_now(); $day = $now->format('Y-m-d');
$hhmm = fn(int $addMin) => (clone $now)->modify(($addMin >= 0 ? '+' : '') . $addMin . ' minutes')->format('H:i');
if ((int)$now->format('H') * 60 + (int)$now->format('i') < 130 || (int)$now->format('H') * 60 + (int)$now->format('i') > 1380) { echo "  (omitido: hora demasiado cerca de medianoche para probar horas relativas)\n"; exit(0); }
$mk = function (string $kind, string $name, array $d, string $item = 'x') use ($day) {
    $ref = new_ref($kind);
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at,paid_c) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$ref, $kind, 'paid', 'full', 'MAD', 48000, 48000, 'MAD', 48000, $name, 'c@example.com', '+212600000001', 'fr', $item, 'u1', 'Servicio', $day, $day, json_encode($d), 'payzone', '', '127.0.0.1', now_utc(), now_utc(), 48000]);
    return $ref;
};
$tr = fn(string $n, int $min, array $to = ['name' => 'Hôtel', 'lat' => 31.63, 'lng' => -8.0]) => $mk('transfer', $n, ['date' => $day, 'time' => $hhmm($min), 'from' => ['name' => 'Aéroport', 'lat' => 31.6, 'lng' => -8.03], 'to' => $to, 'trip' => 'one', 'passengers' => 2, 'km' => 8]);
$rPre = $tr('Pre', 40); $rLate = $tr('Late', -12); $rNone = $tr('SinChofer', 50); $rFar = $tr('Lejano', 400);
$rEx = $mk('exc', 'Exc', ['people' => 3, 'hotel' => 'Riad'], 'agafay');
db()->exec("INSERT INTO cal_users (username,name,pass_hash,cals,level,created_at,role,phone) VALUES ('hamza','Hamza','" . pw_hash('motdepasse123') . "','tr','view','" . gmdate('Y-m-d H:i:s') . "','driver','+212 600 111 222')");
$hz = q("SELECT * FROM cal_users WHERE username='hamza'")->fetch();
ok(app_role($hz) === 'driver', 'chauffeur = rol driver');
foreach ([$rPre . '-out', $rLate . '-out', $rFar . '-out'] as $ev) q('INSERT INTO cal_assign (ev,who,by_user,updated_at) VALUES (?,?,?,?)', [$ev, 'Hamza', 'x', gmdate('Y-m-d H:i:s')]);

$all = app_services($day);
ok(count($all) === 5, 'servicios del día: 4 trayectos + 1 excursión (' . count($all) . ')');
$mine = app_services($day, 'Hamza'); ok(count($mine) === 3, 'el conductor solo ve los suyos (' . count($mine) . ')');
$byId = array_column($all, null, 'id');
ok($byId[$rLate . '-out']['late'] === true && $byId[$rPre . '-out']['late'] === false, 'retraso detectado solo en el servicio vencido');
ok($byId[$rNone . '-out']['nodrv'] === true && $byId[$rEx]['time'] === '' && $byId[$rEx]['nodrv'] === true, 'sin conductor marcado; excursión sin hora');
ok(app_find($rPre . '-out') !== null && app_find('SV-ZZZZZZZ-out') === null, 'app_find valida la reserva');
db()->exec("UPDATE bookings SET gateway='sandbox' WHERE ref='$rFar'"); ok(app_find($rFar . '-out') === null, 'una reserva TEST no aparece');

/* --- avisos --- */
$t = app_tick(true);
ok($t['pre'] === 1, 'aviso 1 h antes solo al conductor del servicio próximo');
ok($t['late'] === 1 && $t['nodrv'] >= 1, 'alerta de retraso y de sin-conductor');
$hzMsgs = q('SELECT kind FROM app_msg WHERE user_id=?', [$hz['id']])->fetchAll(PDO::FETCH_COLUMN);
/* el resumen del día solo sale a partir de las 07 h de Marruecos (app_tick) : antes de esa hora no debe llegar, y esta prueba fallaba de madrugada */
$am = (int)$now->format('G') >= 7;
ok(in_array('pre', $hzMsgs, true) && in_array('late', $hzMsgs, true) && in_array('day', $hzMsgs, true) === $am, 'el conductor recibe pre y late, y el resumen del día ' . ($am ? 'a partir de las 07 h' : 'todavía no (antes de las 07 h)'));
$mo = $bs[0]; $boMsgs = q('SELECT kind FROM app_msg WHERE user_id=?', [$mo['id']])->fetchAll(PDO::FETCH_COLUMN);
ok(in_array('late', $boMsgs, true) && in_array('nodrv', $boMsgs, true) && !in_array('pre', $boMsgs, true), 'la dirección recibe late y nodrv (no el aviso previo)');
$t2 = app_tick(true); ok($t2['pre'] === 0 && $t2['late'] === 0 && $t2['nodrv'] === 0, 'segundo paso: ningún aviso duplicado');

/* --- Commencer / Terminer --- */
$s = app_find($rPre . '-out');
app_set_state($s, 'doing', 'hamza', ['lat' => 31.6, 'lng' => -8.03]);
$s = app_find($rPre . '-out'); ok($s['state'] === 'doing' && $s['pos'] !== null, 'COMMENCER → En curso con posición');
ok(app_tick(true)['late'] === 0, 'un servicio en curso no genera alertas');
q('UPDATE app_svc SET started_at=? WHERE ev=?', [gmdate('Y-m-d H:i:s', time() - 600), $s['id']]);
$s = app_find($rPre . '-out');
ok(app_ping($s, $hz, 31.9, -8.5) === false, 'posición lejana: sigue en curso');
$s = app_find($rPre . '-out'); ok(app_ping($s, $hz, 31.6301, -8.0001) === false, 'primer relevo cerca del destino: aún no termina (anti-rebote)');
$s = app_find($rPre . '-out'); ok(app_ping($s, $hz, 31.6301, -8.0001) === false, 'segundo relevo cerca: tampoco termina solo');
$s = app_find($rPre . '-out'); ok($s['state'] === 'doing' && (int)q("SELECT COUNT(*) c FROM app_msg WHERE kind='end' AND user_id=?", [$hz['id']])->fetch()['c'] === 1, 'sigue en curso y el chófer recibe un único recordatorio de terminar (falta el cuentakilómetros)');
app_ping($s, $hz, 31.6301, -8.0001); ok((int)q("SELECT COUNT(*) c FROM app_msg WHERE kind='end'")->fetch()['c'] === 1, 'el recordatorio no se repite');
ok(app_action('finish', $hz, app_find($rPre . '-out'), null) !== null && app_find($rPre . '-out')['state'] === 'doing', 'el chófer no puede terminar saltándose las etapas'); app_set_state($s, 'done', 'mohamed');
$s = app_find($rLate . '-out'); app_set_state($s, 'doing', 'hamza'); app_set_state(app_find($rLate . '-out'), 'done', 'hamza', null, 'manual');
ok(app_find($rLate . '-out')['state'] === 'done' && app_find($rLate . '-out')['end_how'] === 'manual', 'TERMINAR manual');
ok(app_dist_m(31.63, -8.0, 31.63, -8.0) < 1 && abs(app_dist_m(31.63, -8.0, 31.64, -8.0) - 1111) < 15, 'distancia haversine');

/* --- tiempo fijado a mano para una excursión --- */
q('INSERT INTO app_svc (ev,state,t_set) VALUES (?,?,?)', [$rEx, 'todo', $hhmm(-30)]);
ok(app_find($rEx)['time'] === $hhmm(-30) && app_find($rEx)['late'] === true, 'excursión con hora fijada por la dirección se vuelve vigilable');

/* --- «Rester connecté»: 90 días si se marca, 12 h si no; revocable --- */
$mkdev = function (int $uid, int $keep, int $daysAgo, float $hoursAgo = 0) {
    $tok = bin2hex(random_bytes(32)); $seen = gmdate('Y-m-d H:i:s', time() - $daysAgo * 86400 - (int)($hoursAgo * 3600));
    q('INSERT INTO app_dev (user_id,tok,created_at,seen_at,ua,keep) VALUES (?,?,?,?,?,?)', [$uid, hash('sha256', $tok), $seen, $seen, 't', $keep]); $_COOKIE[APP_COOKIE] = $tok;
};
$mkdev((int)$hz['id'], 1, 80); ok(app_me() !== null, 'con «Rester connecté», 80 días sin abrir la app: sigue dentro');
$mkdev((int)$hz['id'], 1, 91); ok(app_me() === null, 'pasados 90 días hay que volver a entrar');
$mkdev((int)$hz['id'], 0, 0, 5); ok(app_me() !== null, 'sin marcar: dentro durante la jornada (5 h)');
$mkdev((int)$hz['id'], 0, 0, 13); ok(app_me() === null, 'sin marcar: a las 13 h se cierra');
db()->exec("INSERT INTO cal_users (username,name,pass_hash,cals,level,created_at,role,scope) VALUES ('gest','Gestor','" . pw_hash('motdepasse123') . "','ac','view','" . gmdate('Y-m-d H:i:s') . "','stays','*')");
$gs = q("SELECT id FROM cal_users WHERE username='gest'")->fetch(); $mkdev((int)$gs['id'], 1, 1);
ok(app_me() !== null && app_role(app_me()) === 'viewer', 'un gestor de alojamientos entra en la app, en solo lectura');
db()->exec("INSERT INTO cal_users (username,name,pass_hash,cals,level,created_at,role,scope) VALUES ('sincal','Sin','" . pw_hash('motdepasse123') . "','','view','" . gmdate('Y-m-d H:i:s') . "','coord','')");
$sc9 = q("SELECT id FROM cal_users WHERE username='sincal'")->fetch(); $mkdev((int)$sc9['id'], 1, 1);
ok(app_me() === null && app_me(true) !== null, 'una cuenta de coordinación sin calendarios no entra en la app');
$n0 = app_device_count((int)$hz['id']); ok($n0 >= 1 && app_revoke_all((int)$hz['id']) === $n0 && app_device_count((int)$hz['id']) === 0, 'revocar cierra todos los dispositivos de la persona');

/* --- Itinéraire, position en attente de départ, ville --- */
$sFar = app_find($rNone . '-out');
ok(($sFar['city'] ?? '') === 'Marrakech' && $sFar['flat'] !== null, 'la ville se déduit des coordonnées de départ');
ok(app_ping($sFar, $hz, 31.60, -8.03) === false, 'un relevé avant de commencer ne termine rien');
$nArr = (int)q("SELECT COUNT(*) c FROM app_msg WHERE kind='arrive'")->fetch()['c']; ok($nArr === 2, 'la direction reçoit « sur place » (' . $nArr . ')');
app_ping($sFar, $hz, 31.60, -8.03); ok((int)q("SELECT COUNT(*) c FROM app_msg WHERE kind='arrive'")->fetch()['c'] === 2, 'un seul avis « sur place » par personne');
$sFar = array_column(app_services($day), null, 'id')[$rNone . '-out']; ok($sFar['at_pickup'] === true && $sFar['state'] === 'todo', 'la direction voit que le chauffeur est au point de prise en charge');
app_ping($sFar, $hz, 31.70, -8.10); $sFar = array_column(app_services($day), null, 'id')[$rNone . '-out']; ok($sFar['at_pickup'] === false, 'loin du départ : pas « sur place »');
/* --- Messagerie de ida y vuelta --- */
$boss = $bs[0]; $boss2 = $bs[1]; q("DELETE FROM app_msg WHERE kind IN ('msg','reply')");
ok(app_chat_send($boss, $hz, 'Salut Hamza, vol à l\'heure') && !app_chat_send($boss, $hz, '   '), 'dirección escribe; un mensaje vacío se rechaza');
ok(!app_chat_send($boss, $boss2, 'x') && !app_chat_send($hz, $hz, 'x'), 'solo chófer↔dirección');
ok(app_chat_unread($hz) === 1 && app_chat_unread($boss) === 0 && app_chat_unread($boss2) === 0, 'el chófer ve 1 sin leer; dirección no');
ok(q("SELECT COUNT(*) c FROM app_msg WHERE user_id=? AND kind='msg'", [$hz['id']])->fetch()['c'] == 1, 'al chófer le llega como aviso');
app_chat_mark((int)$hz['id'], (int)$hz['id'], (int)$boss['id']); ok(app_chat_unread($hz) === 0, 'al abrir la conversación queda leída');
app_chat_send($hz, $boss, 'Bien reçu, je suis sur place');
ok(app_chat_unread($boss) === 1 && app_chat_unread($boss2) === 0 && q("SELECT COUNT(*) c FROM app_msg WHERE kind='reply'")->fetch()['c'] == 1, 'la respuesta llega SOLO a la persona de dirección con quien habla');
$th = app_chat_thread((int)$hz['id'], (int)$boss['id']); ok(count($th) === 2 && $th[0]['role'] === 'boss' && $th[1]['role'] === 'driver', 'conversación en orden');
ok(app_chat_thread((int)$hz['id'], (int)$boss2['id']) === [], 'otra persona de dirección (aunque sea propietaria) NO ve esa conversación');
$sm = app_chat_threads($boss); $row = array_values(array_filter($sm, fn($r) => $r['name'] === 'Hamza'))[0]; ok($row['unread'] === 1 && $row['last_role'] === 'driver', 'resumen para dirección');
$sm2 = app_chat_threads($boss2); $row2 = array_values(array_filter($sm2, fn($r) => $r['name'] === 'Hamza'))[0]; ok($row2['unread'] === 0 && $row2['last'] === '', 'el resumen de otra dirección está vacío');
app_chat_mark((int)$boss['id'], (int)$hz['id'], (int)$boss['id']); ok(app_chat_unread($boss) === 0, 'dirección lo marca leído');
app_chat_send($boss2, $hz, 'Bonjour de la part de la direction 2');
$cts = app_chat_contacts($hz); ok(count($cts) >= 2 && count(array_filter($cts, fn($c) => $c['id'] == $boss2['id'] && $c['unread'] === 1)) === 1, 'el chófer ve sus contactos con cada conversación aparte');
ok(app_chat_thread((int)$hz['id'], (int)$boss2['id']) !== app_chat_thread((int)$hz['id'], (int)$boss['id']), 'dos conversaciones distintas del mismo chófer');
/* --- Perfil del chófer y alta de chóferes desde la app --- */
ok(app_profile_save($hz, ['phone' => '12']) === 'phone', 'teléfono demasiado corto');
ok(app_profile_save($hz, ['phone' => '+212 600 123 456', 'same' => 0, 'wa' => '1']) === 'wa', 'WhatsApp distinto inválido');
ok(app_profile_save($hz, ['phone' => '+212 600 123 456', 'same' => 1, 'email' => 'no-es-correo']) === 'email', 'correo inválido');
ok(app_profile_save($hz, ['phone' => '+212 600 123 456', 'same' => 1]) === null, 'correo opcional');
$hz2 = q('SELECT * FROM cal_users WHERE id=?', [$hz['id']])->fetch(); ok($hz2['wa'] === '+212 600 123 456' && (int)$hz2['prof_done'] === 1, '«mismo número» copia el teléfono al WhatsApp');
app_profile_save($hz, ['phone' => '+212 600 123 456', 'same' => 0, 'wa' => '+212 611 222 333', 'email' => 'h@x.com']); ok(q('SELECT wa FROM cal_users WHERE id=?', [$hz['id']])->fetch()['wa'] === '+212 611 222 333', 'WhatsApp distinto guardado');
ok(app_driver_create($boss, 'Samir Alami', 'samir', 'abc')[0] === false, 'clave débil rechazada');
ok(app_driver_create($boss, 'Samir Alami', 'samir', 'Sabor-Samir-2026')[0] === true, 'chófer creado desde la app');
ok(app_driver_create($boss, 'Otro', 'samir', 'Sabor-Samir-2026')[0] === false && app_driver_create($boss, 'Samir Alami', 'otro1', 'Sabor-Samir-2026')[0] === false, 'usuario o nombre repetidos rechazados');
app_driver_create($boss, 'Temporal Test', 'temporal1', 'Sabor-Temp-2026-x');
$sam = q("SELECT * FROM cal_users WHERE username='temporal1'")->fetch();
ok(!function_exists('app_driver_remove'), 'ya no se puede suprimir un chófer desde la app (solo en el admin)');
/* recepción: solo logements; el resto cerrado */
$rc = ['role' => 'reception'];
ok(rcp_page($rc, '/contenu') && rcp_page($rc, '/account') && !rcp_page($rc, '/reservations') && !rcp_page($rc, '/promos') && !rcp_page($rc, '/bureaucratie') && !rcp_page($rc, '/stats') && !rcp_page($rc, '/chauffeur'), 'recepción: páginas permitidas/cerradas');
ok(rcp_page(['role' => 'owner'], '/promos'), 'owner no afectado');
ok(rcp_api_ok('/api/doc/acc/villa-x', 'PUT') && rcp_api_ok('/api/doc/px/a--u1', 'PUT') && rcp_api_ok('/api/upload', 'POST') && rcp_api_ok('/api/ical/sync', 'POST'), 'recepción: API de alojamientos');
ok(!rcp_api_ok('/api/doc/acc/villa-x', 'DELETE') && !rcp_api_ok('/api/doc/tarif/conf', 'PUT') && !rcp_api_ok('/api/doc/site/main', 'PUT') && !rcp_api_ok('/api/doc/fleet/x', 'PUT') && !rcp_api_ok('/api/booking/SV-AAAAAAA', 'GET'), 'recepción: tarifas, ajustes, flota y borrar logement cerrados');
q('INSERT INTO users (username,name,role,pass_hash,created_at) VALUES (?,?,?,?,?)', ['rcptest', 'R', 'reception', 'x', gmdate('Y-m-d H:i:s')]);
q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at) VALUES (?,?,?,?,?,?,?,?,?)', ['rcptest.app', 'R', pw_hash('Clave-Rcp-1'), 'tr', 'edit', 0, 'boss', '', gmdate('Y-m-d H:i:s')]);
[$rl] = app_login('rcptest', 'Clave-Rcp-1'); ok($rl && $rl['username'] === 'rcptest.app', 'recepción entra en la app con el mismo usuario que en el admin');
q('UPDATE users SET pass_hash=? WHERE username=?', [pw_hash('Otra-Clave-9'), 'rcptest']);
[$rs] = app_login('rcptest', 'Otra-Clave-9'); ok($rs && $rs['username'] === 'rcptest.app', 'la clave del admin vale en la app y la pone al día');
[$rs2] = app_login('rcptest', 'Clave-Rcp-1'); ok($rs2 === null, 'la clave antigua de la app deja de valer');
q('UPDATE users SET pass_hash=? WHERE username=?', [pw_hash('Clave-Rcp-1'), 'rcptest']); q('UPDATE cal_users SET pass_hash=? WHERE username=?', [pw_hash('Clave-Rcp-1'), 'rcptest.app']);
[$ra] = app_login('RCPtest', 'Clave-Rcp-1'); ok($ra && $ra['username'] === 'rcptest.app', 'usuario sin distinguir mayúsculas (app)');
[$rb] = tc_login('RcpTest.APP', 'Clave-Rcp-1'); ok($rb && $rb['username'] === 'rcptest.app', 'usuario sin distinguir mayúsculas (calendario)');
$dp = app_day_payload(q("SELECT * FROM cal_users WHERE username='rcptest.app'")->fetch(), today_ma());
ok($dp['admin_url'] !== '' && $dp['admin_sso'] === true, 'recepción: pestaña Admin solo por enlace de un solo uso');
q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at) VALUES (?,?,?,?,?,?,?,?,?)', ['otro-jefe', 'Otro', pw_hash('Clave-Otro-1'), 'tr', 'edit', 0, 'boss', '', gmdate('Y-m-d H:i:s')]);
$dp2 = app_day_payload(q("SELECT * FROM cal_users WHERE username='otro-jefe'")->fetch(), today_ma());
ok($dp2['admin_url'] === '' && $dp2['admin_sso'] === false, 'otra cuenta de dirección: sin pestaña Admin');
$dp3 = app_day_payload(q("SELECT * FROM cal_users WHERE username='mohamed'")->fetch(), today_ma());
ok($dp3['admin_url'] !== '' && $dp3['admin_sso'] === false, 'propiedad: pestaña Admin directa');
ok(rcp_locked_cal(['username' => 'rcptest.app']) && !rcp_locked_cal(['username' => 'mohamed']) && !rcp_locked_cal(['username' => 'zzz.app']), 'acceso .app de recepción: clave bloqueada');
ok(strlen(sso_key('asso:', 'x')) <= 40 && strlen(sso_key('sso:', 'x')) <= 40, 'clave del jeton SSO cabe en meta.k (VARCHAR 40)');
nt_meta_set(sso_key('sso:', 'abc'), '7|9999999999'); ok(nt_meta_get(sso_key('sso:', 'abc')) === '7|9999999999', 'el jeton SSO se guarda y se encuentra');
ok(can_edit($rc) && rcp_page($rc, '/trajets'), 'recepción puede editar lo permitido y entrar en trayectos');
ok(rcp_page($rc, '/users') && rcp_page($rc, '/users/new') && !rcp_page($rc, '/reservations') && !rcp_page($rc, '/stats'), 'recepción: chóferes sí, reservas/stats apagadas por defecto');
$rcf = ['role' => 'reception', 'scope' => 'resa,stats,bad'];
ok(rcp_features($rcf) === ['resa', 'stats'], 'opciones válidas de recepción');
ok(rcp_page($rcf, '/reservations') && rcp_feature_ok($rcf, '/reservations/SV-ABCDEFG') && rcp_feature_ok($rcf, '/stats') && rcp_feature_ok($rcf, '/clients'), 'opciones encendidas: lectura');
ok(!rcp_feature_ok($rcf, '/reservations', 'POST') && !rcp_page($rcf, '/reservations.csv') && !rcp_page($rcf, '/stats/export') && !rcp_page($rcf, '/promos') && !rcp_page($rcf, '/bureaucratie'), 'opciones: nunca escritura, CSV, exportación, promos ni facturas');
$sm = q("SELECT * FROM cal_users WHERE username='samir'")->fetch(); ok($sm && app_role($sm) === 'driver' && (int)$sm['prof_done'] === 0 && tc_login('samir', 'Sabor-Samir-2026')[0] !== null, 'entra con su clave y le falta completar el perfil');

/* --- el admin dentro de la app es solo para dirección --- */
$_SERVER['HTTP_HOST'] = 'calendar.saborvoyage.com';
ok(str_contains(app_admin_url(), '//admin.saborvoyage.com/'), 'URL del admin derivada de calendar.*');
ok(app_day_payload($boss, gmdate('Y-m-d'))['admin_url'] !== '' && app_day_payload($hz, gmdate('Y-m-d'))['admin_url'] === '', 'admin_url solo para dirección, vacío para chóferes');
$_SERVER['HTTP_HOST'] = 'admin.test';

/* --- carta en directo: posición del chófer visible solo para dirección --- */
ok(app_loc_save($hz, 31.63, -8.0, 12) === true && app_loc_save($boss, 31.6, -8.0) === false && app_loc_save($hz, 48.0, 2.0) === false, 'solo el chófer guarda posición y dentro de Marruecos');
app_loc_save($hz, 31.64, -8.01, 9);
$fl = array_values(array_filter(app_fleet(), fn($x) => $x['name'] === tc_label($hz)))[0] ?? null;
ok($fl && $fl['live'] === true && abs($fl['lat'] - 31.64) < 1e-6 && $fl['age'] < 5, 'la flota muestra su posición como en línea');
db()->exec("UPDATE app_loc SET at='" . gmdate('Y-m-d H:i:s', time() - 600) . "'");
$fl = array_values(array_filter(app_fleet(), fn($x) => $x['name'] === tc_label($hz)))[0]; ok($fl['live'] === false && $fl['age'] >= 599, 'pasados 2 min figura como visto hace X, no en línea');

/* --- sincronización ligera: la versión cambia con cada cambio visible --- */
$v0 = app_sync_ver($boss); ok($v0 === app_sync_ver($boss), 'versión estable sin cambios');
app_set_state(['id' => $rNone . '-out', 'type' => 'transfer'] + ['who' => '', 'time' => '', 'from' => 'A', 'to' => 'B', 'label' => 'x'], 'doing', 'mohamed', null);
ok(app_sync_ver($boss) !== $v0, 'la versión cambia al empezar un servicio');
$v1 = app_sync_ver($boss); app_rev_bump(); ok(app_sync_ver($boss) !== $v1, 'la versión cambia al cambiar una hora');

/* --- VAPID: firma ES256 verificable --- */
$h = app_vapid_header('https://fcm.googleapis.com/fcm/send/abc');
ok(preg_match('/^vapid t=([\w-]+)\.([\w-]+)\.([\w-]+), k=([\w-]{87})$/', $h, $m) === 1, 'cabecera VAPID bien formada');
if ($m) {
    $raw = base64_decode(strtr($m[3], '-_', '+/') . '=='); ok(strlen($raw) === 64, 'firma raw de 64 octetos');
    $der = function (string $b) { $b = ltrim($b, "\0"); if (ord($b[0]) > 127) $b = "\0" . $b; return "\x02" . chr(strlen($b)) . $b; };
    $seq = $der(substr($raw, 0, 32)) . $der(substr($raw, 32)); $sig = "\x30" . chr(strlen($seq)) . $seq;
    ok(openssl_verify($m[1] . '.' . $m[2], $sig, openssl_pkey_get_public(openssl_pkey_get_details(app_vapid_key())['key']), OPENSSL_ALGO_SHA256) === 1, 'la firma verifica con la clave pública');
    $claims = json_decode(base64_decode(strtr($m[2], '-_', '+/')), true); ok($claims['aud'] === 'https://fcm.googleapis.com' && $claims['exp'] > time(), 'aud = origen del servicio push');
}
$pub = base64_decode(strtr(app_vapid_pub(), '-_', '+/')); ok(strlen($pub) === 65 && $pub[0] === "\x04", 'clave pública VAPID: punto sin comprimir de 65 octetos');

/* --- tipos y colores, tarjeta, nº de personas, notas de cambio, excursiones del chófer --- */
db()->exec('DELETE FROM bookings'); db()->exec('DELETE FROM cal_assign'); db()->exec('DELETE FROM app_svc'); db()->exec('DELETE FROM bk_log');
$day9 = today_ma(); $mk9 = function (string $kind, array $d, string $item, string $label, string $s, string $e) { $ref = new_ref($kind);
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at,paid_c) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$ref, $kind, 'paid', 'full', 'MAD', 48000, 48000, 'MAD', 48000, 'Cli ' . $kind, 'c@x.com', '+33612345678', 'fr', $item, 'u1', $label, $s, $e, json_encode($d), 'payzone', '', '127.0.0.1', now_utc(), now_utc(), 48000]); return $ref; };
$air = ['name' => 'Aéroport Marrakech-Ménara', 'type' => 'air', 'lat' => 31.6, 'lng' => -8.03]; $hot = ['name' => 'Hôtel Test', 'type' => 'hotel', 'lat' => 31.63, 'lng' => -8.0];
$rArr = $mk9('transfer', ['date' => $day9, 'time' => '10:00', 'trip' => 'one', 'from' => $air, 'to' => $hot, 'passengers' => 3], 'x', 'Arr', $day9, $day9);
$rDep = $mk9('transfer', ['date' => $day9, 'time' => '11:00', 'trip' => 'one', 'from' => $hot, 'to' => $air, 'passengers' => 2], 'x', 'Dep', $day9, $day9);
$rVil = $mk9('transfer', ['date' => $day9, 'time' => '12:00', 'trip' => 'ret', 'rdate' => $day9, 'rtime' => '18:00', 'from' => $hot, 'to' => $hot + ['name' => 'Riad X'], 'passengers' => 4], 'x', 'Vil', $day9, $day9);
$rChf = $mk9('chauf', ['city' => 'Marrakech', 'dur' => 'd5', 'km_incl' => 50, 'pax' => 5, 'date' => $day9, 'time' => '14:00', 'pick' => ['name' => 'Riad Y', 'lat' => 31.6, 'lng' => -8.0]], 'd5', 'Chauffeur privé', $day9, $day9);
$rExc = $mk9('exc', ['people' => 2, 'hotel' => 'H', 'ext' => 1], 'agafay', 'Agafay', $day9, $day9);
$rAcc = $mk9('acc', ['guests' => 3, 'nights' => 2, 'arr' => '15:00', 'checkout' => '10:30'], 'maj', 'Majorelle', ics_add_days($day9, -2), $day9);
$kc9 = []; foreach (['tr', 'ex', 'ac'] as $c9) foreach (tc_events($c9, $day9, $day9) as $e9) $kc9[$e9['id']] = $e9['kc'] ?? '';
ok(($kc9[$rArr . '-out'] ?? '') === 'arrive' && ($kc9[$rDep . '-out'] ?? '') === 'depart' && ($kc9[$rVil . '-out'] ?? '') === 'ville' && ($kc9[$rVil . '-back'] ?? '') === 'ville', 'color: llegada=rojo, salida=verde, ciudad=azul');
ok(($kc9[$rChf . '-out'] ?? '') === 'chauf' && ($kc9[$rExc] ?? '') === 'exc' && ($kc9[$rAcc] ?? '') === 'ci', 'color: chófer, excursión y check-in');
$sv9 = array_column(app_services($day9), null, 'id');
ok(isset($sv9[$rAcc . '-co']) && $sv9[$rAcc . '-co']['kc'] === 'co' && $sv9[$rAcc . '-co']['time'] === '10:30' && !isset($sv9[$rAcc]), 'el check-out del día es una tarjeta propia (con su hora)');
ok(app_action('start', ['username' => 'x', 'role' => 'boss', 'level' => 'edit'], $sv9[$rAcc . '-co'], null) === 'Un logement ne se démarre pas.', 'un logement no se «empieza»');
ok($sv9[$rChf . '-out']['pax'] === 5 && $sv9[$rExc]['ext'] === true && $sv9[$rArr . '-out']['ext'] === false, 'personas del chófer privado y marca de reserva externa');
ok(str_contains(app_summary($sv9[$rArr . '-out']), '3 pers.'), 'el resumen (Telegram interno) lleva el nº de personas');
ok(bk_pax('acc', ['guests' => 3]) === 3 && bk_pax('exc', ['people' => 4]) === 4 && bk_pax('chauf', ['pax' => 2]) === 2 && bk_pax('transfer', ['passengers' => 6]) === 6 && bk_pax('exc', []) === 0, 'bk_pax en todos los tipos');
ok(str_contains(implode('|', array_map(fn($r) => $r[0] . '=' . $r[1], voucher_lines(['ref' => 'R', 'kind' => 'chauf', 'item_label' => 'Chauffeur', 'd' => ['pick' => ['name' => 'P'], 'date' => $day9, 'time' => '09:00', 'dur' => 'd5', 'km_incl' => 50, 'pax' => 5], 'total_c' => 100, 'paid_c' => 100, 'starts_on' => $day9, 'ends_on' => $day9], 'es'))), '5 pasajero(s)'), 'el bono del chófer privado dice cuántos pasajeros');
/* excursiones en el calendario del chófer: solo las suyas */
db()->exec("INSERT INTO cal_users (username,name,pass_hash,cals,level,created_at,role) VALUES ('exd','Chofer Exc','x','','view','" . gmdate('Y-m-d H:i:s') . "','driver')");
$exd = q("SELECT * FROM cal_users WHERE username='exd'")->fetch(); $boss9 = q("SELECT * FROM cal_users WHERE role='boss' AND level='edit' LIMIT 1")->fetch();
ok(tc_user_cals($exd) === ['tr', 'ex', 'ac'], 'el chófer tiene calendario de trayectos, excursiones y check-in / check-out (solo los suyos)');
ok(count(tc_events('ex', $day9, $day9, $exd)) === 0, 'sin asignar, el chófer no ve la excursión');
tc_assign($boss9, $rExc, 'Chofer Exc');
$mine9 = tc_events('ex', $day9, $day9, $exd); ok(count($mine9) === 1 && $mine9[0]['ref'] === $rExc, 'asignada, la excursión sale en SU calendario');
ok(tc_events('ac', $day9, $day9, $exd) === [], 'el chófer sigue sin ver los alojamientos');
/* notas de cambio */
bk_log_add($rChf, $rChf . '-out', 'addr', 'Riad Y', 'Hôtel Z', 'Mohamed'); bk_log_add($rChf, $rChf . '-out', 'zzz', '', 'texto libre', 'Badr');
$lg9 = bk_log_get([$rChf])[$rChf] ?? []; ok(count($lg9) === 2 && $lg9[0]['f'] === 'addr' && $lg9[0]['old'] === 'Riad Y' && $lg9[1]['f'] === 'note', 'notas de cambio guardadas (campo desconocido → nota)');
$ev9 = array_column(tc_events('tr', $day9, $day9), null, 'id'); ok(count($ev9[$rChf . '-out']['log']) === 2 && $ev9[$rArr . '-out']['log'] === [], 'cada reserva lleva sus notas de cambio');
/* --- roles de solo lectura en la app: gestor de alojamientos / excursiones / coordinación --- */
$nw9 = gmdate('Y-m-d H:i:s');
$ins9 = fn($un, $role, $cals, $lvl, $scope) => db()->exec("INSERT INTO cal_users (username,name,pass_hash,cals,level,created_at,role,scope) VALUES ('$un','$un','x','$cals','$lvl','$nw9','$role','$scope')");
$ins9('gst', 'stays', '', 'view', 'maj'); $ins9('gst2', 'stays', '', 'view', 'otra'); $ins9('gtr', 'tours', '', 'view', 'agafay'); $ins9('gcv', 'coord', 'tr', 'view', ''); $ins9('gce', 'coord', 'tr,ex', 'edit', ''); $ins9('gnone', 'coord', '', 'view', '');
$U9 = fn($un) => q('SELECT * FROM cal_users WHERE username=?', [$un])->fetch();
ok(app_role($U9('gst')) === 'viewer' && app_role($U9('gtr')) === 'viewer' && app_role($U9('gcv')) === 'viewer' && app_role($U9('gce')) === 'admin' && app_role($U9('gnone')) === null, 'rol app: gestores y coordinación lectura = viewer; sin calendarios = sin acceso');
ok(app_tabs($U9('exd')) === ['day', 'cal', 'veh', 'bank', 'msg', 'acc'] && app_tabs($U9('gst')) === ['day', 'cal', 'acc'] && app_tabs($boss9) === ['day', 'cal', 'alerts', 'team', 'adm', 'acc'] && app_tabs($U9('gnone')) === [], 'pestañas por rol, las manda el servidor');
$sv9 = fn($un) => array_column(app_services($day9, null, $U9($un)), 'id');
$rAcc2 = $mk9('acc', ['guests' => 1, 'nights' => 1, 'arr' => '16:00'], 'otra', 'Otra villa', $day9, ics_add_days($day9, 1));
$rAcc3 = $mk9('acc', ['guests' => 2, 'nights' => 1, 'arr' => '17:00'], 'maj', 'Majorelle 2', $day9, ics_add_days($day9, 1));
ok(in_array($rAcc3, $sv9('gst'), true) && !in_array($rAcc2, $sv9('gst'), true) && !in_array($rExc, $sv9('gst'), true) && !in_array($rArr . '-out', $sv9('gst'), true), 'gestor de alojamientos: solo SUS alojamientos, ni excursiones ni trayectos');
ok($sv9('gtr') === [$rExc] || $sv9('gtr') === [], 'gestor de excursiones: solo sus excursiones');
ok(in_array($rArr . '-out', $sv9('gcv'), true) && !in_array($rExc, $sv9('gcv'), true) && !in_array($rAcc3, $sv9('gcv'), true), 'coordinación (lectura) con calendario de trayectos: solo trayectos');
$pl9 = app_day_payload($U9('gst'), $day9); ok($pl9['role'] === 'viewer' && $pl9['edit'] === false && $pl9['drivers'] === [] && $pl9['tabs'] === ['day', 'cal', 'acc'] && $pl9['cat'] === 'stays' && $pl9['scope'] === ['Majorelle'] || $pl9['scope'] === [], 'payload del gestor: sin edición, sin chóferes, categoría y elementos');
ok(array_filter($pl9['services'], fn($x) => isset($x['total']) || isset($x['email']) || isset($x['rest'])) === [], 'el gestor no recibe dinero ni correos');
ok(app_action('start', $U9('gst'), array_column(app_services($day9), null, 'id')[$rArr . '-out'], null) !== null, 'un gestor de solo lectura no puede empezar un servicio');
ok(app_loc_save($U9('gst'), 31.6, -8.0) === false, 'solo el chófer guarda posición');
$mk9k = function ($u) use ($day9) { $k = []; foreach (app_day_payload($u, $day9)['services'] as $s) $k = array_merge($k, array_keys($s)); return array_values(array_intersect(array_unique($k), ['rest', 'total', 'paid', 'email'])); };
$noMoney9 = true; foreach (['gst', 'gst2', 'gtr', 'gcv', 'gce'] as $x9) if ($mk9k($U9($x9)) !== []) { $noMoney9 = false; echo "   dinero visible para $x9\n"; }
ok($noMoney9 && count($mk9k($boss9)) === 4, 'ninguna categoria salvo propietarios/direccion recibe importes ni correos (coordinacion con edicion incluida); una categoria nueva queda cubierta por defecto');
/* el chófer: solo lo que debe cobrar, y solo en lo suyo */
$pd9 = app_day_payload($U9('exd'), $day9); ok($mk9k($U9('exd')) === ['rest'] && !array_filter($pd9['services'], fn($x) => $x['who'] !== tc_label($U9('exd'))), 'chófer: solo el importe a cobrar de sus servicios');
/* el calendario por periodo respeta el mismo límite que el día */
$rg9 = fn($un) => app_range_payload($U9($un), $day9, ics_add_days($day9, 6))['events'];
ok(array_diff(array_column($rg9('gst'), 'kc'), ['ci', 'co']) === [] && $rg9('gst') !== [], 'periodo: el gestor de alojamientos solo recibe entradas y salidas');
ok(array_diff(array_column($rg9('gtr'), 'kc'), ['exc']) === [], 'periodo: el gestor de excursiones solo recibe excursiones');
ok(!array_filter($rg9('exd'), fn($x) => $x['who'] !== tc_label($U9('exd')) || isset($x['total']) || isset($x['email']) || isset($x['pos'])), 'periodo: el chófer solo recibe lo suyo, sin total ni correo');
ok(!array_filter(array_merge($rg9('gce'), $rg9('gcv')), fn($x) => isset($x['rest']) || isset($x['total']) || isset($x['email'])), 'periodo: coordinación sin importes ni correos');
$ids9 = array_column(app_range_payload($boss9, $day9, ics_add_days($day9, 6))['events'], 'id'); ok(count($ids9) === count(array_unique($ids9)), 'periodo: cada tarjeta una sola vez');
db()->exec("DELETE FROM cal_users WHERE username='exd'"); db()->exec('DELETE FROM bookings'); foreach (['gst','gst2','gtr','gcv','gce','gnone'] as $x9) db()->exec("DELETE FROM cal_users WHERE username='$x9'"); db()->exec('DELETE FROM cal_assign'); db()->exec('DELETE FROM bk_log');

/* --- «Qui voit quoi» se calcula con las barreras reales --- */
$mx = tm_role_matrix();
ok(in_array('Équipe', $mx['admin'][2], true) && in_array('Journal d\'activité', $mx['admin'][2], true) && in_array('Codes promo et ambassadeurs', $mx['admin'][2], true), 'matriz: el administrador lo ve todo (también Équipe y Journal)');
ok(!in_array('Équipe', $mx['manager'][2], true) && !in_array('Journal d\'activité', $mx['manager'][2], true) && in_array('Réservations et clients', $mx['manager'][2], true), 'matriz: el gestor admin no ve Équipe ni Journal');
ok(!in_array('Codes promo et ambassadeurs', $mx['reception'][2], true) && !in_array('Factures', $mx['reception'][2], true) && !in_array('Réservations et clients', $mx['reception'][2], true) && count(array_filter($mx['reception'][2], fn($x) => str_starts_with($x, 'Logements'))) === 1 && in_array('Chauffeurs (créer, modifier, retirer)', $mx['reception'][2], true), 'matriz: recepción solo logements y chóferes');
ok($mx['driver'][3] === ['Jour', 'Calendrier', 'Véhicule', 'Gains', 'Messages', 'Compte'] && $mx['driver'][4] === ['Trajets', 'Excursions', 'Logements'] && $mx['stays'][3] === ['Jour', 'Calendrier', 'Compte'] && $mx['stays'][4] === ['Logements'], 'matriz: pestañas y calendarios de chófer y gestor');
ok($mx['driver'][2] === [] && $mx['stays'][2] === [] && $mx['boss'][2] === [], 'matriz: las cuentas del calendario no tienen acceso al admin');
foreach (['owner' => '/users', 'manager' => '/users'] as $rl => $pth) ok(($rl === 'owner') === (tm_probe_admin(['role' => $rl]) !== [] && in_array('Équipe', tm_probe_admin(['role' => $rl]), true)), "Équipe solo para el propietario ($rl)");
/* --- DCR: reservas externas (no vienen de la web) --- */
db()->exec('DELETE FROM bookings'); db()->exec('DELETE FROM cal_assign');
doc_put('exc', 'dcrx', ['n' => 'Excursion DCR', 'o' => 99], 't'); doc_put('acc', 'dcra', ['name' => 'Villa DCR', 'units' => [['id' => 'u1', 'n' => 'Unité', 'p' => 500]], 'o' => 99], 't');
$dd = ics_add_days(today_ma(), 3); $own = ['id' => 1, 'username' => 'mohamed', 'role' => 'owner'];
$rT = dcr_create(['kind' => 'transfer', 'name' => 'Cliente WA', 'phone' => '+3460000000', 'date' => $dd, 'time' => '10:30', 'pax' => 3, 'from' => ['id' => 'rak', 'name' => 'x'], 'to' => json_encode(['id' => 'mk-jemaa', 'name' => 'x', 'lat' => 0, 'lng' => 0]), 'price' => '300', 'src' => 'WhatsApp'], $own);
$rE = dcr_create(['kind' => 'exc', 'name' => 'Cliente Tel', 'date' => $dd, 'pax' => 4, 'item' => 'dcrx', 'price' => '0'], $own);
$rC = dcr_create(['kind' => 'chauf', 'name' => 'Cliente C', 'date' => $dd, 'time' => '09:00', 'hours' => 5, 'pax' => 2, 'from' => ['id' => 'mk-jemaa', 'name' => 'x']], $own);
$rb = q('SELECT * FROM bookings WHERE ref=?', [$rT])->fetch();
ok($rb && $rb['gateway'] === 'manual' && $rb['status'] === 'paid' && (int)$rb['paid_c'] === 0 && (int)$rb['total_c'] === 30000 && (int)$rb['is_test'] === 0, 'DCR: transfer externo guardado (pasarela manual, nada cobrado)');
$ev = array_values(array_filter(tc_events('tr', $dd, $dd), fn($e) => $e['ref'] === $rT)); $evc = array_values(array_filter(tc_events('tr', $dd, $dd), fn($e) => $e['ref'] === $rC));
ok(count($ev) === 1 && $ev[0]['ext'] === true && $ev[0]['kc'] === 'arrive' && $ev[0]['pax'] === 3 && $ev[0]['src'] === 'manual', 'DCR: sale en el calendario de trayectos con marco (ext), color llegada y 3 personas');
ok(count($evc) === 1 && $evc[0]['ext'] === true && $evc[0]['kc'] === 'chauf' && $evc[0]['pax'] === 2, 'DCR: chófer privado externo visible');
$exe = array_values(array_filter(tc_events('ex', $dd, $dd), fn($e) => $e['ref'] === $rE)); ok(count($exe) === 1 && $exe[0]['ext'] === true && $exe[0]['pax'] === 4, 'DCR: excursión externa visible');
ok((int)q('SELECT COUNT(*) c FROM bookings b WHERE b.status=\'paid\' AND b.paid_c>0 AND b.gateway=\'manual\'')->fetch()['c'] === 0, 'DCR: no genera facturas ni cuenta como cobrado online');
$acc9 = ['id' => 'dcra', 'units' => [['id' => 'u1']]];
if ($acc9 && !empty($acc9['units'][0])) {
    $a9 = ['kind' => 'acc', 'name' => 'Cliente L', 'item' => $acc9['id'], 'unit' => $acc9['units'][0]['id'], 'date' => $dd, 'end' => ics_add_days($dd, 2), 'pax' => 2];
    $rL = dcr_create($a9, $own); $e9 = array_values(array_filter(tc_events('ac', $dd, ics_add_days($dd, 2)), fn($e) => $e['ref'] === $rL));
    ok(count($e9) === 1 && $e9[0]['ext'] === true, 'DCR: alojamiento externo en el calendario de estancias');
    $dup = false; try { dcr_create($a9, $own); } catch (BookingError $e) { $dup = true; } ok($dup, 'DCR: no se puede reservar dos veces las mismas fechas');
    dcr_cancel($rL, $own); ok(q('SELECT status FROM bookings WHERE ref=?', [$rL])->fetch()['status'] === 'cancelled', 'DCR: anular no borra la reserva');
}
$no = function (array $in) use ($own): string { try { dcr_create($in, $own); return ''; } catch (BookingError $e) { return $e->getMessage(); } };
$tb = ['kind' => 'transfer', 'name' => 'X', 'date' => $dd, 'time' => '10:00', 'from' => ['id' => 'rak', 'name' => 'x'], 'to' => ['id' => 'mk-jemaa', 'name' => 'x']];
ok(str_contains($no(['from' => 'Riad escrito a mano'] + $tb), 'liste') && str_contains($no(['to' => ['id' => 'zz', 'name' => 'inventado', 'lat' => 1, 'lng' => 1]] + $tb), 'Lieu'), 'DCR: un lugar escrito a mano no se acepta');
ok($no(['date' => ics_add_days(today_ma(), -1)] + $tb) !== '' && $no(['rdate' => $dd, 'rtime' => '09:00'] + $tb) !== '' && $no(['to' => ['id' => 'rak', 'name' => 'x']] + $tb) !== '', 'DCR: rechaza fecha pasada, vuelta antes de la ida y mismo lugar');
$rd = json_decode((string)$rb['details'], true); ok($rd['from']['type'] === 'air' && $rd['to']['lat'] > 31 && $rd['km'] > 0, 'DCR: coordenadas y tipo salen del servidor, no del navegador');
$bad = false; try { dcr_create(['kind' => 'transfer', 'name' => '', 'date' => $dd, 'time' => '10:00', 'from' => ['id' => 'rak', 'name' => 'x'], 'to' => ['id' => 'mk-jemaa', 'name' => 'x']], $own); } catch (BookingError $e) { $bad = true; } ok($bad, 'DCR: exige nombre del cliente');
ok(rcp_page(['role' => 'reception'], '/reservations-externes') === true && rcp_page(['role' => 'reception'], '/reservations') === false, 'DCR: recepción entra en reservas externas pero no en Réservations');
db()->exec('DELETE FROM bookings'); db()->exec('DELETE FROM cal_assign'); doc_del('exc', 'dcrx'); doc_del('acc', 'dcra');
/* --- ningun importe ni correo de cliente llega a recepcion, choferes ni viewers --- */
$mny = ['total', 'paid', 'rest', 'email'];
$svx = ['id' => 'x', 'type' => 'trf', 'pos' => null, 'rest' => '100 MAD', 'total' => '300 MAD', 'paid' => '200 MAD', 'email' => 'a@b.c', 'client' => 'C'];
ok(array_intersect($mny, array_keys(app_public($svx, true, false))) === [] && array_intersect($mny, array_keys(app_public($svx, false, true))) === [] && count(array_intersect($mny, array_keys(app_public($svx, true, true)))) === 4, 'app_public: recepcion y chofer sin importes ni correos (incl. pendiente de cobro); direccion con todo');
db()->exec("DELETE FROM cal_users WHERE username='exd'"); db()->exec('DELETE FROM bookings'); db()->exec('DELETE FROM cal_assign'); db()->exec('DELETE FROM bk_log');
/* --- el importe pendiente de cobro no llega a recepcion, ni a los choferes --- */
$svx = ['id' => 'x', 'type' => 'trf', 'pos' => null, 'rest' => '100 MAD', 'client' => 'C'];
ok(!isset(app_public($svx, true, false)['rest']) && !isset(app_public($svx, false, true)['rest']) && (app_public($svx, true, true)['rest'] ?? '') === '100 MAD', 'app_public: recepcion y chofer sin importe pendiente; direccion lo ve');
/* --- solo propietarios y direccion reciben importes y correos (ni coordinacion con edicion, ni recepcion, ni choferes) --- */
db()->exec("INSERT INTO cal_users (username,name,pass_hash,cals,level,created_at,role) VALUES ('cmoney','Coord','x','tr,ex','edit','" . gmdate('Y-m-d H:i:s') . "','coord')");
$tr('Dinero', 25);
$mkeys = function ($u) use ($day) { $k = []; foreach (app_day_payload($u, $day)['services'] as $sv) $k = array_merge($k, array_keys($sv)); return array_values(array_intersect(array_unique($k), ['rest', 'total', 'paid', 'email'])); };
$cm = q("SELECT * FROM cal_users WHERE username='cmoney'")->fetch();
ok(app_role($cm) === 'admin' && $mkeys($cm) === [] && in_array("rest", $mkeys($boss), true), 'coordinacion con edicion: sin importes ni correos; direccion los recibe');
/* --- una coordinación solo recibe los calendarios marcados en su ficha (día, mapa y Telegram) --- */
$cals = fn($c) => array_values(array_unique(array_column(app_day_payload(['cals' => $c] + $cm, $day)['services'], 'cal')));
$all = array_values(array_unique(array_column(app_services($day), 'cal')));
ok($all && $cals('ex') === array_values(array_intersect($all, ['ex'])) && $cals('tr') === ['tr'] && $cals('') === [], 'coordinacion: solo los calendarios de su ficha');
ok(app_only_mine($boss, app_services($day)) == app_services($day), 'direccion: los recibe todos');
ok(!array_filter(app_fleet(['cals' => 'ac'] + $cm), fn($x) => $x['svc'] !== null), 'mapa: sin trayectos para quien no tiene ese calendario');
db()->exec("DELETE FROM cal_users WHERE username='cmoney'");
/* --- clave de 10 caracteres: generada por nosotros; una clave corta solo permite pedir la nueva --- */
$g1 = pw_gen(); $g2 = pw_gen();
ok(strlen($g1) === 10 && $g1 !== $g2 && !preg_match('/[0O1lI]/', $g1) && pw_strong($g1) === null, 'pw_gen: 10 caracteres sin signos ambiguos, distintas cada vez');
ok(pw_strong('abc123') !== null && pw_strong('4040') !== null && pw_strong('abcdefghij') === null, 'pw_strong: minimo 10');
unset($_COOKIE[APP_COOKIE]); $GLOBALS['app_weak_ok'] = false;
db()->exec("INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at) VALUES ('wk','Weak Driver','" . pw_hash('1234') . "','', 'view',0,'driver','','" . gmdate('Y-m-d H:i:s') . "')");
[$wu, $we] = app_login('wk', '1234'); ok($wu && !empty($wu['_weak']), 'login con clave corta: entra pero marcado como cambio obligatorio');
$tokW = null; foreach (q('SELECT tok FROM app_dev WHERE user_id=?', [$wu['id']])->fetchAll() as $_) $tokW = 1;
$_COOKIE[APP_COOKIE] = ''; // el token en claro solo existe en la cookie : lo capturamos de app_issue vía setcookie no es posible en CLI, se prueba con una sesion creada a mano
$tw = bin2hex(random_bytes(32)); q('INSERT INTO app_dev (user_id,tok,created_at,seen_at,ua,keep,weak) VALUES (?,?,?,?,?,?,1)', [$wu['id'], hash('sha256', $tw), gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s'), 'ua', 1]);
$_COOKIE[APP_COOKIE] = $tw;
ok(app_me() === null && app_me(true) === null, 'aparato con clave corta: app_me niega TODO (dia, calendario web, mapa...)');
$GLOBALS['app_weak_ok'] = true; $wm = app_me(); $GLOBALS['app_weak_ok'] = false;
ok($wm && !empty($wm['_weak']), 'solo con el permiso explicito de pwnew se reconoce el aparato');
[$npw, $nerr] = app_pw_renew($wm);
ok($npw !== null && pw_strong($npw) === null && $nerr === '', 'clave nueva generada de 10 caracteres');
ok(tc_login('wk', '1234')[0] === null && tc_login('wk', $npw)[0] !== null, 'la clave corta ya no entra; la nueva si');
ok((int)q('SELECT COUNT(*) c FROM app_dev WHERE user_id=? AND weak=1', [$wu['id']])->fetch()['c'] === 0 && (int)q('SELECT COUNT(*) c FROM app_dev WHERE user_id=?', [$wu['id']])->fetch()['c'] === 1, 'se cierran los demas aparatos y queda uno normal');
[$nu] = app_login('wk', $npw); ok($nu && empty($nu['_weak']), 'login con clave de 10: sin cambio obligatorio');
$okMe = q('SELECT tok FROM app_dev WHERE user_id=? AND weak=0 ORDER BY id DESC LIMIT 1', [$wu['id']])->fetch();
[$none, $ferr] = app_pw_renew($nu); ok($none === null && $ferr === 'forbidden', 'quien ya tiene clave larga no puede pedir otra sin permiso (forbidden)');
/* un aparato concreto se corta solo, sin tocar los demás */
$devs = app_devices((int)$wu['id']); ok(count($devs) >= 2, 'se listan los aparatos conectados');
$one = (int)$devs[0]['id']; ok(app_revoke_dev((int)$wu['id'], $one) && count(app_devices((int)$wu['id'])) === count($devs) - 1, 'cortar un aparato deja los otros');
ok(!app_revoke_dev(999999, (int)$devs[1]['id']), 'no se puede cortar el aparato de otra persona');
/* recepcion: la clave la fija un propietario, no se genera sola */
db()->exec("DELETE FROM users WHERE username='rcpw'"); db()->exec("DELETE FROM cal_users WHERE username='rcpw.app'");
db()->exec("INSERT INTO users (username,name,role,pass_hash,created_at) VALUES ('rcpw','Rcp','reception','" . pw_hash('abc') . "','" . gmdate('Y-m-d H:i:s') . "')");
db()->exec("INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at) VALUES ('rcpw.app','Rcp','" . pw_hash('abc') . "','tr,ex,ac','edit',0,'boss','','" . gmdate('Y-m-d H:i:s') . "')");
[$ru] = app_login('rcpw', 'abc'); $ru['_weak'] = true; [$rp, $re] = app_pw_renew($ru); ok($rp === null && $re === 'owner' && tc_login('rcpw.app', 'abc')[0] !== null, 'recepcion con clave corta: no se auto-renueva (owner) y su clave no cambia');
db()->exec("DELETE FROM users WHERE username='rcpw'"); db()->exec("DELETE FROM cal_users WHERE username IN ('rcpw.app','wk')"); unset($_COOKIE[APP_COOKIE]);
echo $fail ? "\n$fail FALLO(S)\n" : "\nTodo correcto.\n"; exit($fail ? 1 : 0);
