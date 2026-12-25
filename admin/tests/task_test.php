<?php
declare(strict_types=1);
/* Service par étapes du chauffeur : ordre imposé, photos obligatoires, rien ne s'efface, envois répétés, validation par la direction, cloisonnement.
   Uso: SV_DSN=... SV_USER=... SV_PASS=... php admin/tests/task_test.php   (sin variables: SQLite temporal). */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dir = sys_get_temp_dir() . '/sv_task_' . getmypid(); mkdir($dir);
register_shutdown_function(function () use ($conf, $dir) { @unlink($conf); exec('rm -rf ' . escapeshellarg($dir)); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => getenv('SV_DSN') ?: "sqlite:$dir/t.db", 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret', 'files_dir' => "$dir/files", 'payments' => ['gateway' => 'payzone']], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify', 'support', 'teamcal', 'app', 'tgdrv'] as $f) require_once "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test'; $fail = 0; $n = 0;
function ok(bool $c, string $w): void { global $fail, $n; $n++; if (!$c) { $fail++; echo " FAIL $w\n"; } elseif (getenv('SV_V')) echo "  ok  $w\n"; }
function err(callable $f): string { try { $f(); return ''; } catch (TaskError $e) { return $e->getMessage(); } }
/* módulos vecinos simulados: el servicio los llama solo si existen */
$HOOK = ['veh' => [], 'bank' => []];
function veh_log(array $u, string $ev, string $ph, array $d): array { $GLOBALS['HOOK']['veh'][] = [$ev, $ph, $d]; return []; }
function bank_task_value(string $ev, array $in, array $by): ?string { return ($in['bank_amount'] ?? '') === 'x' ? 'bank' : null; }
function bank_task_approved(array $t, array $by): void { $GLOBALS['HOOK']['bank'][] = [$t['ev'], (int)$t['uid'], $t['status']]; }

create_schema(); ensure_booking_schema(); ensure_task_schema();
$clean = function () { foreach (['bookings', 'cal_assign', 'app_svc', 'app_msg', 'app_task', 'app_rec', 'app_file'] as $t) db()->exec("DELETE FROM $t"); db()->exec("DELETE FROM cal_users WHERE username LIKE 'tk%'"); }; $clean();
$now = gmdate('Y-m-d H:i:s'); $day = today_ma();
$mkU = function (string $un, string $name, string $role, string $cals = '', string $lv = 'view') use ($now) { q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at) VALUES (?,?,?,?,?,?,?,?,?)', [$un, $name, 'x', $cals, $lv, 0, $role, '', $now]); return q('SELECT * FROM cal_users WHERE username=?', [$un])->fetch(); };
$ali = $mkU('tkali', 'Ali T', 'driver'); $omar = $mkU('tkomar', 'Omar T', 'driver'); $boss = $mkU('tkboss', 'Jefa T', 'boss', 'tr,ex,ac', 'edit'); $co = $mkU('tkcoord', 'Coord T', 'coord', 'tr', 'edit');
$mk = function (string $kind, array $d, ?string $end = null) use ($day, $now) { $ref = new_ref($kind);
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at,paid_c) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$ref, $kind, 'paid', 'full', 'MAD', 48000, 48000, 'MAD', 48000, 'Cliente', 'c@example.com', '+212600000001', 'fr', 'x', 'u1', 'Servicio', $day, $end ?? $day, json_encode($d), 'payzone', '', '127.0.0.1', $now, $now, 48000]); return $ref; };
$P = ['date' => $day, 'time' => '23:50', 'passengers' => 2, 'km' => 12, 'from' => ['name' => 'Aéroport', 'lat' => 31.6, 'lng' => -8.03], 'to' => ['name' => 'Hôtel', 'lat' => 31.63, 'lng' => -8.0]];
$T = $mk('transfer', $P) . '-out'; $T2 = $mk('transfer', $P) . '-out'; $A = $mk('acc', ['guests' => 2, 'arr' => '15:00'], $day); $X = $mk('exc', ['people' => 2]);
$as = fn(string $ev, string $w) => tc_assign($boss, $ev, $w); foreach ([$T, $T2, $A, $X] as $e) $as($e, 'Ali T');
$c = 0; $do = function (string $ev, string $act, array $in = [], ?array $u = null, ?array $pos = null) use (&$c, $ali) { return task_do($u ?? $ali, $ev, $act, $in + ['cid' => 'cid-' . str_pad((string)++$c, 8, '0', STR_PAD_LEFT)], $pos); };
$img = function (int $seed, int $w = 640, int $h = 480): string { $i = imagecreatetruecolor($w, $h); imagefill($i, 0, 0, imagecolorallocate($i, $seed % 255, 90, 60)); ob_start(); imagejpeg($i, null, 80); return base64_encode((string)ob_get_clean()); };
$chk = array_fill_keys(TASK_CHECKS, 0);

/* ---------- Orden de las etapas ---------- */
ok(err(fn() => $do($T, 'manifest', ['img' => $img(1)])) === 'notstarted', 'sin comenzar no se envía nada');
ok(err(fn() => $do($T, 'start', [], $omar)) === 'notmine' && err(fn() => $do($T, 'start', [], $boss)) === 'forbidden', 'solo el chófer asignado comienza');
$t = $do($T, 'start', [], null, ['lat' => 31.6, 'lng' => -8.03]); ok($t['stage'] === 'manifest' && $t['status'] === 'run' && app_find($T)['state'] === 'doing', 'comenzar → manifiesto, servicio en curso');
ok(err(fn() => $do($T, 'odo_start', ['km' => '1000', 'img' => $img(2)])) === 'order', 'no se salta el manifiesto');
ok(err(fn() => $do($T, 'manifest')) === 'img_none' && task_get($T)['stage'] === 'manifest', 'sin foto del manifiesto no se avanza');
ok(err(fn() => $do($T, 'manifest', ['img' => base64_encode(str_repeat('<?php echo 1;', 60))])) === 'img_bad', 'un archivo que no es una foto se rechaza');
ok(err(fn() => $do($T, 'send')) === 'order' && err(fn() => $do($T, 'arrive')) === 'order' && err(fn() => $do($T, 'odo_end', ['km' => 5, 'img' => $img(3)])) === 'order', 'no se termina desde el principio');
$t = $do($T, 'manifest', ['img' => 'data:image/jpeg;base64,' . $img(4)]); ok($t['stage'] === 'odo_start', 'manifiesto → cuentakilómetros');
ok(err(fn() => $do($T, 'odo_start', ['img' => $img(5)])) === 'km' && err(fn() => $do($T, 'odo_start', ['km' => 'abc', 'img' => $img(5)])) === 'km' && err(fn() => $do($T, 'odo_start', ['km' => '45 120'])) === 'img_none', 'cuentakilómetros: foto Y número');
ok((int)q("SELECT COUNT(*) c FROM app_rec WHERE ev=? AND kind='odo_start'", [$T])->fetch()['c'] === 0, 'un intento incompleto no deja rastro a medias');
$t = $do($T, 'odo_start', ['km' => '45 120', 'img' => $img(6)]); ok($t['stage'] === 'car' && (int)$t['km_start'] === 45120, 'cuentakilómetros guardado (45 120)');
ok(err(fn() => $do($T, 'car', ['checks' => ['oil' => 0]])) === 'checks' && err(fn() => $do($T, 'car', ['checks' => ['oil' => 2] + $chk])) === 'car_note', 'estado del coche completo, y un problema se explica');
$t = $do($T, 'car', ['checks' => ['oil' => 1] + $chk]); ok($t['stage'] === 'road', 'coche → en ruta');
ok(count($HOOK['veh']) === 1 && $HOOK['veh'][0][1] === 'start' && $HOOK['veh'][0][2]['km'] === 45120 && $HOOK['veh'][0][2]['oil'] === 1 && $HOOK['veh'][0][2]['km_photo'] > 0, 'la ficha del coche recibe km, foto y estado');
/* ---------- En ruta ---------- */
$do($T, 'photo', ['img' => $img(7), 'text' => 'Vista']); $do($T, 'comment', ['text' => '<b>Parada</b> en ruta']);
ok(err(fn() => $do($T, 'comment', ['text' => '  '])) === 'text' && err(fn() => $do($T, 'expense', ['cat' => 'fuel', 'amount' => '300'])) === 'img_none' && err(fn() => $do($T, 'expense', ['cat' => 'fuel', 'amount' => '-3', 'img' => $img(8)])) === 'amount' && err(fn() => $do($T, 'expense', ['cat' => 'x', 'amount' => '3'])) === 'cat', 'gasto: tipo, importe y factura');
$do($T, 'expense', ['cat' => 'fuel', 'amount' => '300,50', 'img' => $img(8)]); $do($T, 'expense', ['cat' => 'parking', 'amount' => '10']);
$ex = q("SELECT * FROM app_rec WHERE ev=? AND kind='exp' ORDER BY id", [$T])->fetchAll(); ok((int)$ex[0]['amount'] === 30050 && $ex[0]['file'] && (int)$ex[1]['amount'] === 1000 && !$ex[1]['file'], 'gastos: 300,50 con factura, parking sin ticket');
/* ---------- Reenvíos tras un corte ---------- */
$k = ['cid' => 'mismo-envio-1', 'text' => 'una vez']; $do($T, 'comment', $k); $do($T, 'comment', $k); ok((int)q("SELECT COUNT(*) c FROM app_rec WHERE body='una vez'")->fetch()['c'] === 1, 'el mismo envío repetido no se duplica');
/* ---------- Fin ---------- */
$t = $do($T, 'arrive', [], null, ['lat' => 31.7, 'lng' => -8.1]); ok($t['stage'] === 'odo_end', 'finalizar → cuentakilómetros final');
ok(err(fn() => $do($T, 'send')) === 'order', 'no se envía sin el cuentakilómetros final');
ok(err(fn() => $do($T, 'odo_end', ['km' => '45100', 'img' => $img(9)])) === 'km_less', 'los km finales no pueden ser menos que los iniciales');
$t = $do($T, 'odo_end', ['km' => '45290', 'img' => $img(6)]); ok($t['stage'] === 'close' && app_find($T)['state'] === 'doing', 'km finales → cierre');
ok(err(fn() => $do($T, 'send', ['stars' => 6])) === 'stars', 'puntuación de 1 a 5');
$t = $do($T, 'send', ['tip' => '20', 'cur' => 'EUR', 'stars' => 4, 'text' => 'Muy amables']); ok($t['status'] === 'sent' && app_find($T)['state'] === 'done', 'enviado a administración, servicio terminado');
ok(err(fn() => $do($T, 'comment', ['text' => 'tarde'])) === 'locked' && err(fn() => $do($T, 'send')) === 'locked', 'una vez enviado, no se toca');
ok($as($T, 'Omar T')[0] === false && $as($T, '')[0] === false, 'un servicio hecho no cambia de chófer');
ok((int)q("SELECT COUNT(*) c FROM app_msg WHERE kind='review' AND user_id=?", [$boss['id']])->fetch()['c'] === 1 && (int)q("SELECT COUNT(*) c FROM app_msg WHERE kind='review' AND user_id=?", [$co['id']])->fetch()['c'] === 0, 'solo la dirección recibe «por validar»');
/* ---------- Quién ve qué ---------- */
$t = task_get($T); $v = task_view($t, 'full'); $fl = $v['flags']; sort($fl); ok($fl === ['dup', 'far', 'km_long', 'noticket'], 'avisos a dirección: foto repetida, lejos del destino, muchos km, sin ticket → ' . implode(',', $fl));
ok(task_level($ali, $t) === 'own' && task_level($omar, $t) === '' && task_level($boss, $t) === 'full' && task_level($co, $t) === 'stage', 'nivel por persona');
ok(!isset(task_view($t, 'stage')['recs']) && !isset(task_view($t, 'stage')['km_start']), 'coordinación: solo en qué etapa va');
$car = task_view($t, 'car'); ok(!array_intersect(array_column($car['recs'], 'kind'), ['tip', 'exp', 'manifest', 'rate', 'photo', 'comment']) && in_array('odo_end', array_column($car['recs'], 'kind'), true), 'jefe de conductores: cuentakilómetros y coche, ni importes ni manifiesto');
$own = task_view($t, 'own', (int)$ali['id']); ok(!isset($own['flags']) && in_array('tip', array_column($own['recs'], 'kind'), true), 'el chófer ve lo suyo, sin los avisos internos');
$fm = app_file_get((int)q("SELECT file FROM app_rec WHERE ev=? AND kind='manifest'", [$T])->fetch()['file']); $p = app_file_path($fm['name']);
ok(app_file_can($ali, $fm) && app_file_can($boss, $fm) && !app_file_can($omar, $fm) && !app_file_can($co, $fm), 'foto del manifiesto: su chófer y la dirección, nadie más');
ok($p && str_starts_with($p, "$dir/files") && app_file_path('../../config.local.php') === null && app_file_path('2026-12/x.jpg') === null, 'foto fuera de la web, sin rutas inventadas');
/* ---------- Visto bueno ---------- */
$by = ['id' => null, 'name' => 'Jefa T', 'username' => 'cal:tkboss'];
ok(err(fn() => task_review($by, $T, 'back', '')) === 'text', 'devolver exige un motivo');
$t = task_review($by, $T, 'back', 'Falta el manifiesto del regreso'); ok($t['status'] === 'back' && !$HOOK['bank'] && count(task_open_for($ali, '2000-01-01')) === 1, 'devuelto: el chófer lo ve pendiente');
$do($T, 'manifest', ['img' => $img(11)]); $do($T, 'photo', ['img' => $img(12)]); $t = task_get($T); ok($t['stage'] === 'close' && (int)q("SELECT COUNT(*) c FROM app_rec WHERE ev=? AND kind='manifest'", [$T])->fetch()['c'] === 2, 'completar añade, nunca sustituye');
$do($T, 'send'); ok(err(fn() => task_review($by, $T, 'ok', '', ['bank_amount' => 'x'])) === 'bank' && task_get($T)['status'] === 'sent', 'si el importe no vale, no se confirma nada');
$t = task_review($by, $T, 'ok', 'Bien'); ok($t['status'] === 'ok' && $t['ok_by'] === 'Jefa T' && $HOOK['bank'] === [[$T, (int)$ali['id'], 'ok']], 'visto bueno → banco avisado una vez');
ok(err(fn() => task_review($by, $T, 'ok', '')) === 'locked' && err(fn() => task_review($by, $T, 'back', 'x')) === 'locked' && err(fn() => $do($T, 'photo', ['img' => $img(13)])) === 'locked', 'confirmado es definitivo');
ok((int)q("SELECT COUNT(*) c FROM app_msg WHERE user_id=? AND kind IN ('approved','returned')", [$ali['id']])->fetch()['c'] === 2, 'el chófer recibe ambos avisos');
/* ---------- Cambio de chófer a mitad ---------- */
$do($T2, 'start'); $do($T2, 'manifest', ['img' => $img(14)]); $as($T2, 'Omar T'); $t = task_get($T2);
ok(err(fn() => $do($T2, 'comment', ['text' => 'x'])) === 'notmine' && task_level($ali, $t) === '' && task_level($omar, $t) === 'own' && task_view($t, 'own', (int)$omar['id'])['recs'] === [], 'reasignado: el anterior ya no lo ve; el nuevo sigue desde esa etapa sin ver lo del otro');
$do($T2, 'odo_start', ['km' => 900, 'img' => $img(15)], $omar); ok(task_get($T2)['who'] === 'Omar T', 'el nuevo chófer continúa');
q("UPDATE bookings SET status='cancelled' WHERE ref=?", [substr($T2, 0, 10)]); app_booking_closed(booking_get(substr($T2, 0, 10)));
ok(task_get($T2) !== null && count(task_recs($T2)) >= 3, 'anular la reserva no borra lo registrado');
/* ---------- Check-in y check-out ---------- */
$l = array_column(app_services($day, 'Ali T'), null, 'id'); ok(isset($l[$A], $l["$A-co"], $l[$X]), 'el chófer ve su check-in, su check-out y su excursión');
$as("$A-co", 'Omar T'); $l = array_column(app_services($day, 'Ali T'), null, 'id'); $l2 = array_column(app_services($day, 'Omar T'), null, 'id'); ok(isset($l[$A]) && !isset($l["$A-co"]) && isset($l2["$A-co"]) && !isset($l2[$A]), 'check-in y check-out pueden ser de chóferes distintos');
$as("$A-co", ''); ok(array_column(app_services($day), null, 'id')["$A-co"]['who'] === '', 'check-out sin chófer');  $as("$A-co", 'Omar T');
ok($do($A, 'start')['stage'] === 'manifest' && err(fn() => $do($A, 'odo_start', ['km' => 1, 'img' => $img(16)])) === 'order', 'check-in: manifiesto, sin cuentakilómetros');
$do($A, 'manifest', ['img' => $img(17)]); $do($A, 'arrive'); ok($do($A, 'send')['status'] === 'sent', 'check-in completo');
ok($do("$A-co", 'start', [], $omar)['stage'] === 'road' && err(fn() => $do("$A-co", 'manifest', ['img' => $img(18)], $omar)) === 'order', 'check-out: sin manifiesto');
ok($do($X, 'start')['stage'] === 'manifest' && task_flow('exc') === TASK_CAR, 'excursión: recorrido completo');
/* ---------- Nada se borra ---------- */
$src = ''; foreach (glob("$root/src/*.php") as $f) $src .= file_get_contents($f); $src .= file_get_contents(dirname($root) . '/calendar/index.php');
ok(!preg_match('/(DELETE\s+FROM|UPDATE|TRUNCATE(\s+TABLE)?|DROP\s+TABLE(\s+IF\s+EXISTS)?)\s+(app_rec|app_file)\b/i', $src) && !preg_match('/DELETE\s+FROM\s+(app_task|app_chat|app_svc)\b/i', $src), 'el código no contiene ningún borrado de registros, fotos, dossiers ni mensajes');
$clean(); echo $fail ? "\n$fail fallo(s) de $n\n" : "Todo correcto ($n comprobaciones).\n"; exit($fail ? 1 : 0);
