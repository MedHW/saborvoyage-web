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
ok(err(fn() => $do($T, 'start', [], $omar)) === 'notmine' && err(fn() => $do($T, 'start', [], $co)) === 'forbidden', 'solo el chófer asignado comienza');
$t = $do($T, 'start', [], null, ['lat' => 31.6, 'lng' => -8.03]); ok($t['stage'] === 'manifest' && $t['status'] === 'run' && app_find($T)['state'] === 'doing', 'comenzar → manifiesto, servicio en curso');
ok(err(fn() => $do($T, 'odo_start', ['km' => '1000', 'img' => $img(2)])) === 'order', 'no se salta el manifiesto');
ok(err(fn() => $do($T, 'manifest')) === 'img_none' && task_get($T)['stage'] === 'manifest', 'sin foto del manifiesto no se avanza');
ok(err(fn() => $do($T, 'manifest', ['img' => base64_encode(str_repeat('<?php echo 1;', 60))])) === 'img_bad', 'un archivo que no es una foto se rechaza');
ok(err(fn() => $do($T, 'send')) === 'order' && err(fn() => $do($T, 'arrive')) === 'order' && err(fn() => $do($T, 'odo_end', ['km' => 5, 'img' => $img(3)])) === 'order', 'no se termina desde el principio');
$t = $do($T, 'manifest', ['img' => 'data:image/jpeg;base64,' . $img(4)]); ok($t['stage'] === 'odo_start', 'manifiesto → cuentakilómetros');
ok(err(fn() => $do($T, 'odo_start', ['img' => $img(5)])) === 'km' && err(fn() => $do($T, 'odo_start', ['km' => 'abc', 'img' => $img(5)])) === 'km' && err(fn() => $do($T, 'odo_start', ['km' => '45 120'])) === 'img_none', 'cuentakilómetros: foto Y número');
ok((int)q("SELECT COUNT(*) c FROM app_rec WHERE ev=? AND kind='odo_start'", [$T])->fetch()['c'] === 0, 'un intento incompleto no deja rastro a medias');
$t = $do($T, 'odo_start', ['km' => '45 120', 'img' => $img(6)]); ok($t['stage'] === 'road' && (int)$t['km_start'] === 45120, 'cuentakilómetros guardado (45 120) → en ruta');
/* este recorrido es el de una app instalada antes del 26-dic: manda el coche antes de la ruta; se guarda y no se vuelve a pedir */
ok(err(fn() => $do($T, 'car', ['checks' => ['oil' => 0]])) === 'checks' && err(fn() => $do($T, 'car', ['checks' => ['oil' => 2] + $chk])) === 'car_note', 'estado del coche completo, y un problema se explica');
$t = $do($T, 'car', ['checks' => ['oil' => 1] + $chk]); ok($t['stage'] === 'road', 'app antigua: el coche se guarda y sigue en ruta');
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
$t = task_get($T); $v = task_view($t, 'full'); $fl = $v['flags']; sort($fl); ok($fl === ['dup', 'far', 'km_long', 'noticket', 'paymiss'], 'avisos (paymiss = app antigua sin paso de pago) a dirección: foto repetida, lejos del destino, muchos km, sin ticket → ' . implode(',', $fl));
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
$do($A, 'manifest', ['img' => $img(17)]); ok(task_get($A)['stage'] === 'docs', 'check-in: tras el manifiesto vienen los documentos');
$vl = task_view(task_get($A), 'own', (int)$ali['id'], true); ok($vl['stage'] === 'docs' ? false : ($vl['stage'] === 'road' && !in_array('docs', $vl['flow'], true)), 'una app antigua no ve la etapa de documentos: sigue como si fuera «en el lugar»');
$do($A, 'arrive'); ok(task_get($A)['stage'] === 'close' && in_array('docs_legacy', task_flags(task_get($A), task_recs($A)), true), 'app antigua: el check-in pasa y queda señalado a dirección'); ok($do($A, 'send')['status'] === 'sent', 'check-in completo');
/* ---------- Documentos de los clientes (check-in) ---------- */
$B = $mk('acc', ['guests' => 2, 'arr' => '16:00'], $day); $as($B, 'Ali T'); $dv = ['dv' => 2]; nt_meta_set('docs_couple', '1');
$do($B, 'start'); $do($B, 'manifest', ['img' => $img(30)]);
ok(err(fn() => $do($B, 'arrive', $dv)) === 'order' && err(fn() => $do($B, 'send', $dv)) === 'order', 'con la app nueva, los documentos no se saltan');
ok(err(fn() => $do($B, 'doc', ['n' => 0, 'ty' => 'id', 'img' => $img(31)])) === 'doc_bad' && err(fn() => $do($B, 'doc', ['n' => 1, 'ty' => 'x', 'img' => $img(31)])) === 'doc_bad' && err(fn() => $do($B, 'doc', ['n' => 1, 'ty' => 'id'])) === 'img_none', 'documento: persona y tipo válidos, y con foto');
ok(err(fn() => $do($B, 'docs_done', ['pax' => 2, 'couple' => false] + $dv)) === 'docs_miss', 'sin las fotos no se avanza, ni diciendo que no son pareja');
$do($B, 'doc', ['n' => 1, 'ty' => 'id', 'img' => $img(32)]); $do($B, 'doc', ['n' => 2, 'ty' => 'id', 'img' => $img(33)]);
ok(err(fn() => $do($B, 'docs_done', ['pax' => 2, 'couple' => true] + $dv)) === 'docs_wed', 'pareja sin acta: no se avanza si no se explica');
ok(task_get($B)['stage'] === 'docs', 'sigue en documentos');
$t = $do($B, 'docs_done', ['pax' => 2, 'couple' => true, 'text' => 'Extranjeros, sin acta'] + $dv); ok($t['stage'] === 'road', 'con motivo, se avanza');
ok(in_array('docs_gap', task_flags($t, task_recs($B)), true), 'falta de documento señalada a dirección');
$fo = q("SELECT * FROM app_file WHERE ev=? AND kind='idc' ORDER BY id", [$B])->fetchAll(); ok(count($fo) === 2, 'dos fotos de identidad guardadas');
ok(!app_file_can($ali, $fo[0]) && !app_file_can($omar, $fo[0]) && !app_file_can($co, $fo[0]) && app_file_can($boss, $fo[0]), 'las identidades solo las abre la dirección; ni el chófer que las hizo');
$vo = task_view(task_get($B), 'own', (int)$ali['id']); ok(!array_filter($vo['recs'], fn($r) => $r['kind'] === 'doc' || $r['file'] && in_array((int)$r['file'], array_map(fn($f) => (int)$f['id'], $fo), true)) && $vo['docs']['ids'] === [1, 2], 'el chófer ve «hecho», nunca las fotos ni sus números');
$vf = task_view(task_get($B), 'full'); ok(count(array_filter($vf['recs'], fn($r) => $r['kind'] === 'doc' && $r['file'])) === 2 && $vf['docs']['ids'] === [1, 2], 'la dirección ve las dos fotos');
ok(task_view(task_get($B), 'stage', 0) + ['recs' => null] === task_view(task_get($B), 'stage', 0) + ['recs' => null] && !isset(task_view(task_get($B), 'stage')['recs']), 'recepción/coordinación: solo la etapa');
$do($B, 'arrive', $dv); $do($B, 'send', $dv); $B2 = $mk('acc', ['guests' => 1, 'arr' => '17:00'], $day); $as($B2, 'Ali T'); $do($B2, 'start'); $do($B2, 'manifest', ['img' => $img(34)]);
$do($B2, 'doc', ['n' => 1, 'ty' => 'id', 'img' => $img(35)]); $do($B2, 'doc', ['n' => 1, 'ty' => 'wed', 'img' => $img(36)]); $t = $do($B2, 'docs_done', ['pax' => 1, 'couple' => true] + $dv);
ok($t['stage'] === 'road' && !array_intersect(['docs_gap', 'docs_legacy'], task_flags($t, task_recs($B2))), 'documentos completos: sin aviso');
nt_meta_set('docs_couple', '0'); $B3 = $mk('acc', ['guests' => 1, 'arr' => '18:00'], $day); $as($B3, 'Ali T'); $do($B3, 'start'); $do($B3, 'manifest', ['img' => $img(37)]); $do($B3, 'doc', ['n' => 1, 'ty' => 'id', 'img' => $img(38)]);
$t = $do($B3, 'docs_done', ['pax' => 1, 'couple' => true] + $dv); ok($t['stage'] === 'road' && !in_array('docs_gap', task_flags($t, task_recs($B3)), true) && task_view($t, 'own', (int)$ali['id'])['docs']['couple_q'] === false, 'interruptor apagado (de serie): sin pregunta de pareja ni acta; la identidad sigue siendo obligatoria');
ok(err(fn() => $do($B3, 'docs_done', ['pax' => 1] + $dv)) !== '' , 'ya enviado: no se repite');
/* plazo de borrado: preparado, apagado */
ok(task_docs_purge() === 0 && task_docs_purge(null, false) === 0, 'borrado de identidades apagado de serie');
q("UPDATE app_file SET created_at='2020-01-01 00:00:00' WHERE kind IN ('idc','wed')"); $pf = app_file_path($fo[0]['name']);
ok(task_docs_purge(30, true) === 5 && is_file($pf) && task_docs_purge(30, false) === 5 && !is_file($pf) && app_file_get((int)$fo[0]['id']), 'el plazo (30 d) cuenta en seco y, si se activa, borra el fichero y conserva la fila');
ok($do("$A-co", 'start', [], $omar)['stage'] === 'road' && err(fn() => $do("$A-co", 'manifest', ['img' => $img(18)], $omar)) === 'order', 'check-out: sin manifiesto');
ok($do($X, 'start')['stage'] === 'manifest' && task_flow('exc') === TASK_CAR, 'excursión: recorrido completo');
/* ---------- Orden nuevo: el coche, penúltimo, justo antes del pago ---------- */
$n0 = count($HOOK['veh']); $V = $mk('transfer', $P) . '-out'; $as($V, 'Ali T'); $d3 = ['dv' => 3];
ok(TASK_CAR === ['manifest', 'odo_start', 'road', 'odo_end', 'car', 'close'], 'orden: manifiesto, km, ruta, km final, coche, cierre');
$do($V, 'start', $d3); $do($V, 'manifest', ['img' => $img(201, 652)] + $d3); $t = $do($V, 'odo_start', ['km' => '2000', 'img' => $img(202, 652)] + $d3); ok($t['stage'] === 'road', 'km iniciales → en ruta');
ok(err(fn() => $do($V, 'car', ['checks' => $chk] + $d3)) === 'order', 'el coche no se adelanta');
$do($V, 'arrive', $d3, null, ['lat' => 31.63, 'lng' => -8.0]); ok(err(fn() => $do($V, 'car', ['checks' => $chk] + $d3)) === 'order', 'ni antes de los km finales');
$t = $do($V, 'odo_end', ['km' => '2015', 'img' => $img(203, 652)] + $d3); ok($t['stage'] === 'car' && count($HOOK['veh']) === $n0, 'km finales → coche');
ok(err(fn() => $do($V, 'send', ['pay' => 'online'] + $d3)) === 'order', 'sin el control del coche no se llega al pago');
$t = $do($V, 'car', ['checks' => ['oil' => 1] + $chk] + $d3); $hv = array_slice($HOOK['veh'], $n0); ok($t['stage'] === 'close' && count($hv) === 2 && $hv[0][1] === 'start' && $hv[0][2]['km'] === 2000 && $hv[0][2]['oil'] === 1 && $hv[1][1] === 'end' && $hv[1][2]['km'] === 2015 && $hv[1][2]['km_photo'] > 0, 'coche → cierre; la ficha recibe salida, estado y llegada');
ok(err(fn() => $do($V, 'car', ['checks' => $chk] + $d3)) === 'order' && err(fn() => $do($V, 'car', ['checks' => $chk])) === 'order', 'no se repite');
ok($do($V, 'send', ['pay' => 'online'] + $d3)['status'] === 'sent', 'y se envía con el pago');
$W = $mk('transfer', $P) . '-out'; $as($W, 'Ali T'); $do($W, 'start', $d3); $do($W, 'manifest', ['img' => $img(204, 652)] + $d3); $do($W, 'odo_start', ['km' => '2100', 'img' => $img(205, 652)] + $d3);
q("UPDATE app_task SET stage='car' WHERE ev=?", [$W]); ok(task_marks([$W])[$W]['stage'] === 'road' && task_get($W)['stage'] === 'road' && $do($W, 'arrive', $d3)['stage'] === 'odo_end', 'servicio empezado con el orden antiguo: no se queda atascado');
/* ---------- Último control: el pago ---------- */
$bk = function (int $total, int $paid, string $kind = 'transfer') use ($mk, $P, $as) { $r = $mk($kind, $P); q('UPDATE bookings SET total_c=?, paid_c=? WHERE ref=?', [$total, $paid, $r]); $e = $r . '-out'; $as($e, 'Ali T'); return $e; };
$sd = 100; $toClose = function (string $e) use ($do, $img, $chk, &$sd) { $do($e, 'start'); $do($e, 'manifest', ['img' => $img($sd += 7)]); $do($e, 'odo_start', ['km' => '1000', 'img' => $img($sd += 7)]); $do($e, 'car', ['checks' => $chk]); $do($e, 'arrive', [], null, ['lat' => 31.63, 'lng' => -8.0]); $do($e, 'odo_end', ['km' => '1020', 'img' => $img($sd += 7)]); };
$rec = fn(string $e) => q("SELECT * FROM app_rec WHERE ev=? AND kind='pay'", [$e])->fetchAll();
$fl = function (string $e) { $f = task_view(task_get($e), 'full')['flags']; sort($f); return $f; };
$boss_n = fn(string $k) => (int)q("SELECT COUNT(*) c FROM app_msg WHERE kind=? AND user_id=?", [$k, $boss['id']])->fetch()['c'];
/* a) reserva con anticipo: quedan 336 MAD por cobrar */
$E1 = $bk(48000, 14400); $toClose($E1);
$sv = array_column(app_services($day, 'Ali T'), null, 'id')[$E1]; $pub = app_public($sv, false, false, true);
ok($pub['pay'] === ['known' => true, 'full' => false, 'due' => 33600, 'cur' => 'MAD'] && !isset($pub['total']) && !isset($pub['paid']), 'el chófer ve cuánto debe cobrar y si está pagado, nunca el total ni lo pagado online');
ok(!isset(app_public($sv, true, false, false)['pay']) && !isset(app_public($sv, false, false, false)['pay']), 'recepción y coordinación no reciben el estado de cobro');
ok(err(fn() => $do($E1, 'send', ['pay' => 'online'])) === 'pay_online' && err(fn() => $do($E1, 'send', ['pay' => 'none'])) === 'pay_none' && err(fn() => $do($E1, 'send', ['pay' => 'bitcoin'])) === 'pay', 'con saldo pendiente no se puede decir «ya pagado online» ni «nada que cobrar», ni inventar una forma');
ok(err(fn() => $do($E1, 'send', ['pay' => 'cash', 'pay_amount' => '400'])) === 'pay_over' && err(fn() => $do($E1, 'send', ['pay' => 'card', 'pay_amount' => 'abc'])) === 'amount' && err(fn() => $do($E1, 'send', ['pay' => 'unpaid'])) === 'pay_text', 'no se cobra de más, el importe debe ser válido, y «no pagó» se explica');
ok(task_get($E1)['status'] === 'run' && !$rec($E1) && !q("SELECT 1 FROM app_rec WHERE ev=? AND kind IN ('sent','tip')", [$E1])->fetch(), 'un envío rechazado no deja nada a medias');
$t = $do($E1, 'send', ['pay' => 'cash', 'pay_amount' => '', 'stars' => 5]); $r = $rec($E1);
ok($t['status'] === 'sent' && count($r) === 1 && $r[0]['cat'] === 'cash' && (int)$r[0]['amount'] === 33600 && !$fl($E1) && !array_diff($fl($E1), []), 'efectivo sin escribir importe = lo que faltaba (336 MAD); sin avisos');
ok(task_pay_state(substr($E1, 0, 10))['due'] === 0 && task_pay_state(substr($E1, 0, 10))['full'] === false, 'lo cobrado queda descontado de lo que falta');
$own = task_view(task_get($E1), 'own', (int)$ali['id']); ok(in_array('pay', array_column($own['recs'], 'kind'), true) && !isset($own['flags']), 'el chófer ve lo que cobró en mano');
$car = task_view(task_get($E1), 'car'); $st = task_view(task_get($E1), 'stage'); ok(!in_array('pay', array_column($car['recs'], 'kind'), true) && !isset($st['recs']), 'jefe de conductores y coordinación no ven nada del cobro');
/* b) todo pagado online: un toque, y el servidor lo comprueba */
$E2 = $bk(48000, 48000); $toClose($E2); $pub = app_public(array_column(app_services($day, 'Ali T'), null, 'id')[$E2], false, false, true);
ok($pub['pay']['full'] && $pub['pay']['due'] === 0 && $pub['rest'] === '', 'pagado del todo: la app lo sabe');
ok(err(fn() => $do($E2, 'send', ['pay' => 'cash', 'pay_amount' => '10'])) === 'pay_paid' && err(fn() => $do($E2, 'send', ['pay' => 'unpaid', 'pay_text' => 'x'])) === 'pay_paid' && err(fn() => $do($E2, 'send', ['pay' => 'none'])) === 'pay_none', 'pagado del todo: no se inventa un cobro');
$do($E2, 'send', ['pay' => 'online']); $r = $rec($E2); ok(count($r) === 1 && $r[0]['cat'] === 'online' && $r[0]['amount'] === null && !$fl($E2), 'pagado online confirmado: sin importes en el registro y sin avisos');
/* c) cobro parcial y cliente que no paga: el chófer no se queda bloqueado, dirección se entera */
$E3 = $bk(48000, 14400); $toClose($E3); $a0 = $boss_n('unpaid'); $do($E3, 'send', ['pay' => 'card', 'pay_amount' => '100']);
ok($fl($E3) === ['payshort'] && $boss_n('unpaid') === $a0 + 1 && task_get($E3)['status'] === 'sent', 'cobro parcial: se envía, queda marcado y dirección recibe aviso');
$E4 = $bk(48000, 14400); $toClose($E4); $do($E4, 'send', ['pay' => 'unpaid', 'pay_text' => 'El cliente no tenía efectivo']);
ok($fl($E4) === ['unpaid'] && $boss_n('unpaid') === $a0 + 2 && $rec($E4)[0]['body'] === 'El cliente no tenía efectivo' && $rec($E4)[0]['amount'] === null, '«no pagó»: se envía con su explicación, marcado y avisado');
/* d) importe desconocido (reserva externa o sin total) */
$E5 = $bk(0, 0); $toClose($E5); $pub = app_public(array_column(app_services($day, 'Ali T'), null, 'id')[$E5], false, false, true);
ok($pub['pay']['known'] === false && err(fn() => $do($E5, 'send', ['pay' => 'online'])) === 'pay_online' && err(fn() => $do($E5, 'send', ['pay' => 'cash'])) === 'pay_amount', 'importe desconocido: «online» no se puede comprobar y el efectivo exige importe');
$do($E5, 'send', ['pay' => 'none', 'stars' => 3]); ok($rec($E5)[0]['cat'] === 'none' && !$fl($E5), 'importe desconocido: «nada que cobrar» es una salida válida');
/* e) check-in cobra, check-out ya no tiene nada que cobrar (lo cobrado en la app cuenta) */
$A2 = $mk('acc', ['guests' => 2, 'arr' => '15:00'], $day); q('UPDATE bookings SET total_c=48000, paid_c=0 WHERE ref=?', [$A2]); $as($A2, 'Ali T'); $as("$A2-co", 'Omar T');
$do($A2, 'start'); $do($A2, 'manifest', ['img' => $img(26)]); $do($A2, 'arrive', [], null, ['lat' => 31.6, 'lng' => -8.0]); $do($A2, 'send', ['pay' => 'cash', 'pay_amount' => '480']);
$do("$A2-co", 'start', [], $omar); $do("$A2-co", 'arrive', [], $omar, ['lat' => 31.6, 'lng' => -8.0]);
ok(err(fn() => $do("$A2-co", 'send', ['pay' => 'cash', 'pay_amount' => '10'], $omar)) === 'pay_paid', 'check-out: lo cobrado en el check-in ya no se vuelve a cobrar');
$do("$A2-co", 'send', ['pay' => 'online'], $omar); ok($rec("$A2-co")[0]['cat'] === 'prior', 'check-out: queda anotado como ya cobrado antes, no como pago online');
/* f) servicio devuelto: completar y reenviar no vuelve a pedir el pago */
$by2 = ['id' => null, 'name' => 'Jefa T', 'username' => 'cal:tkboss']; task_review($by2, $E1, 'back', 'Falta una foto'); $do($E1, 'photo', ['img' => $img(25)]);
ok($do($E1, 'send')['status'] === 'sent' && count($rec($E1)) === 1, 'reenviar tras una devolución no repite ni duplica el pago');
ok(task_get($E1) && (int)q("SELECT COUNT(*) c FROM app_rec WHERE kind='pay' AND ev=?", [$E1])->fetch()['c'] === 1, 'el registro de cobro es único e inmutable');
/* g0) letra Y: lo que el chófer declara en su última etapa se ve en la reserva en cuanto lo envía */
$dm = booking_declared([substr($E1, 0, 10), substr($E3, 0, 10), substr($E4, 0, 10), substr($E2, 0, 10), 'x; DROP']); $d1 = $dm[substr($E1, 0, 10)] ?? [];
ok(count($d1) === 1 && $d1[0]['who'] === 'Ali T' && $d1[0]['cat'] === 'cash' && $d1[0]['amount'] === 33600 && $d1[0]['status'] === 'sent', 'declarado: quién, forma, importe y «por validar»');
ok(($dm[substr($E3, 0, 10)][0]['cat'] ?? '') === 'card' && ($dm[substr($E4, 0, 10)][0]['cat'] ?? '') === 'unpaid' && !isset($dm[substr($E2, 0, 10)]) && count($dm) === 3, 'declarado: parcial con datáfono, «no pagó» con su motivo; lo pagado online no aparece');
$svA = array_column(app_services($day, null), null, 'id')[$E1]; $pa = app_public($svA, true, true, false);
ok(($pa['decl'][0]['who'] ?? '') === 'Ali T' && $pa['decl'][0]['cat'] === 'cash' && !isset(app_public($svA, true, false, false)['decl']) && !isset(app_public($svA, false, false, true)['decl']), 'app: dirección ve lo declarado; recepción, coordinación y chófer no');
/* g) letra Y: al validar un servicio cobrado del todo en mano, la reserva queda «saldo cobrado»; cobro parcial o impago, no */
$bal = fn(string $e) => q('SELECT balance_paid_at, balance_how, balance_by FROM bookings WHERE ref=?', [substr($e, 0, 10)])->fetch();
ensure_collect_columns(); ok($bal($E1)['balance_paid_at'] === null, 'mientras dirección no valida, la reserva sigue con saldo pendiente');
task_review($by2, $E1, 'ok', ''); $x = $bal($E1); ok($x['balance_paid_at'] !== null && $x['balance_how'] === 'cash' && $x['balance_by'] === 'Jefa T', 'validado y cobrado del todo en efectivo: la reserva queda cobrada, con forma de cobro y quién validó');
ok((int)q("SELECT COUNT(*) c FROM audit WHERE action='solde_encaisse' AND ref=?", [substr($E1, 0, 10)])->fetch()['c'] === 1, 'el cobro queda en el historial una sola vez');
task_review($by2, $E3, 'ok', ''); task_review($by2, $E4, 'ok', ''); ok($bal($E3)['balance_paid_at'] === null && $bal($E4)['balance_paid_at'] === null, 'cobro parcial o «no pagó»: la reserva NO se marca sola');
$b3 = booking_get(substr($E3, 0, 10)); $dir = ['id' => null, 'username' => 'cal:tkboss', 'name' => 'Jefa T'];
ok(isset(booking_collect($b3, 'bitcoin', $dir)['err']) && isset(booking_collect($b3, '', $dir)['err']) && $bal($E3)['balance_paid_at'] === null, 'sin forma de cobro válida no se marca nada');
ok(isset(booking_collect($b3, 'transfer', $dir)['ok']) && $bal($E3)['balance_how'] === 'transfer' && isset(booking_collect($b3, 'cash', $dir)['err']) && $bal($E3)['balance_how'] === 'transfer', 'a mano: se marca una vez; el segundo intento se rechaza y no cambia nada');
$b2 = booking_get(substr($E2, 0, 10)); ok(isset(booking_collect($b2, 'cash', $dir)['err']), 'pagada del todo online: no hay nada que cobrar');
/* ---------- Dirección rellena en lugar del chófer ---------- */
$T3 = $mk('transfer', $P) . '-out'; $as($T3, 'Ali T');
$boss2 = $mkU('tkboss2', 'Jefe B', 'boss', 'tr,ex,ac', 'edit'); $bossv = $mkU('tkbossv', 'Jefe V', 'boss', 'tr,ex,ac', 'view'); $by3 = ['id' => null, 'name' => 'Jefe B', 'username' => 'cal:tkboss2'];
ok(err(fn() => $do($T3, 'start', [], $co)) === 'forbidden' && err(fn() => $do($T3, 'start', [], $bossv)) === 'forbidden' && err(fn() => $do($T3, 'start', [], $omar)) === 'notmine', 'solo dirección con permiso de edición actúa por el chófer; coordinación, lectura u otro chófer no');
$U1 = $mk('transfer', $P) . '-out'; ok(err(fn() => $do($U1, 'start', [], $boss)) === 'nodriver', 'sin chófer asignado, dirección no puede rellenar');
$t = $do($T3, 'start', [], $boss, ['lat' => 10, 'lng' => 10]); ok($t['stage'] === 'manifest' && $t['who'] === 'Ali T' && (int)$t['uid'] === (int)$ali['id'] && app_find($T3)['state'] === 'doing', 'dirección comienza: el servicio sigue a nombre del chófer asignado');
ok(err(fn() => $do($T3, 'manifest', ['img' => $img(31)], $ali)) === '' && task_get($T3)['stage'] === 'odo_start', 'el chófer también puede seguir la misma tarea');
ok(err(fn() => $do($T3, 'manifest', ['img' => $img(32)], $boss)) === 'order' && (int)q("SELECT COUNT(*) c FROM app_rec WHERE ev=? AND kind='manifest'", [$T3])->fetch()['c'] === 1, 'dos a la vez: gana el primero, el segundo recibe «order» y nada se pisa');
$do($T3, 'odo_start', ['km' => '1000', 'img' => $img(33)], $boss); $do($T3, 'car', ['checks' => $chk], $boss); $do($T3, 'photo', ['img' => $img(34), 'text' => 'dir'], $boss, ['lat' => 10, 'lng' => 10]); $do($T3, 'arrive', [], $boss, ['lat' => 10, 'lng' => 10]); $do($T3, 'odo_end', ['km' => '1015', 'img' => $img(35)], $boss);
$t = $do($T3, 'send', ['pay' => 'online', 'tip' => '20', 'stars' => 5], $boss);
ok($t['status'] === 'sent' && $t['who'] === 'Ali T' && (int)$t['uid'] === (int)$ali['id'], 'enviado por dirección: queda a nombre del chófer (ganancias, avisos)');
$rs = q("SELECT * FROM app_rec WHERE ev=? AND kind IN ('manifest','photo','odo_end','sent','tip') ORDER BY id", [$T3])->fetchAll();
$dirs = array_filter($rs, fn($r) => str_contains((string)$r['data'], '"dir":"tkboss"')); $mine = array_filter($rs, fn($r) => $r['kind'] === 'manifest' && $r['by_name'] === 'Ali T');
ok(count($dirs) === count($rs) - 1 && count($mine) === 1 && array_reduce($dirs, fn($a, $r) => $a && $r['by_name'] === 'Direction · Jefa T' && $r['lat'] === null && $r['created_at'] !== '', true), 'cada línea de dirección lleva su nombre y hora, sin posición; lo del chófer queda intacto');
$fl = task_view(task_get($T3), 'full')['flags']; ok(in_array('by_dir', $fl, true) && !in_array('nopos', $fl, true), 'la dirección ve el aviso «rellenado por dirección»');
ok(err(fn() => $do($T3, 'photo', ['img' => $img(36)], $ali)) === 'locked' && err(fn() => $do($T3, 'photo', ['img' => $img(37)], $boss)) === 'locked', 'enviado: ni chófer ni dirección añaden más');
$HOOK['bank'] = []; $t = task_review($by, $T3, 'ok', 'ok'); ok($t['status'] === 'ok' && $HOOK['bank'] === [[$T3, (int)$ali['id'], 'ok']] && in_array('same_dir', task_view($t, 'full')['flags'], true), 'la misma persona puede validar: el banco paga al chófer asignado y el dossier lo señala');
ok((int)q("SELECT COUNT(*) c FROM audit WHERE action='service_direction'")->fetch()['c'] === 7, 'cada acción de dirección queda en el registro de auditoría');
ok(task_level($boss, task_get($T3)) === 'full' && task_level($co, task_get($T3)) === 'stage' && task_level($omar, task_get($T3)) === '', 'los niveles de lectura no cambian');
/* ---------- Nada se borra ---------- */
$src = ''; foreach (glob("$root/src/*.php") as $f) $src .= file_get_contents($f); $src .= file_get_contents(dirname($root) . '/calendar/index.php');
ok(!preg_match('/(DELETE\s+FROM|UPDATE|TRUNCATE(\s+TABLE)?|DROP\s+TABLE(\s+IF\s+EXISTS)?)\s+(app_rec|app_file)\b/i', $src) && !preg_match('/DELETE\s+FROM\s+(app_task|app_chat|app_svc)\b/i', $src), 'el código no contiene ningún borrado de registros, fotos, dossiers ni mensajes');
$clean(); echo $fail ? "\n$fail fallo(s) de $n\n" : "Todo correcto ($n comprobaciones).\n"; exit($fail ? 1 : 0);
