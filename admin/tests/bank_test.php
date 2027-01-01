<?php
declare(strict_types=1);
/* Gains des chauffeurs : valeur par tâche, validation, semaines du lundi, commission 50/50, code promo, paiement, y compris l'étanchéité entre chauffeurs.
   Uso: php admin/tests/bank_test.php (SQLite temporal) o SV_DSN=... SV_USER=... SV_PASS=... */
$root = dirname(__DIR__);
$conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_bank_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret', 'payments' => ['gateway' => 'payzone']], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify', 'teamcal', 'app', 'vehicle', 'tgdrv', 'team_views', 'dcr', 'task', 'bank'] as $f) require_once "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }

create_schema(); ensure_booking_schema(); ensure_tc_schema(); ensure_app_schema(); promo_ensure(); amb_ensure(); bank_ensure();
foreach (['bookings', 'cal_assign', 'app_svc', 'bank_lines', 'bank_collab', 'bank_payouts', 'bank_vals', 'promo_codes', 'promo_campaigns', 'amb_payouts'] as $t) db()->exec("DELETE FROM $t");
db()->exec("DELETE FROM meta WHERE k='bank_conf'"); db()->exec("DELETE FROM cal_users WHERE username IN ('bk1','bk2')");

/* --- monday / pay day --- */
ok(bank_monday('2026-12-24') === '2026-12-21' && bank_monday('2026-12-21') === '2026-12-21' && bank_monday('2026-12-27') === '2026-12-21', 'la semaine va du lundi au dimanche');
ok(bank_pay_on('2026-12-21') === '2026-12-28' && bank_pay_on('2026-12-27') === '2026-12-28' && bank_pay_on('2026-12-28') === '2027-01-04', 'se paie le lundi suivant');
ok(bank_amount_in('50') === 5000 && bank_amount_in('12,5') === 1250 && bank_amount_in('abc') === null && bank_amount_in('999999') === null, 'importes: coma, rechazo de texto y de lo absurdo');

$day = today_ma();
$mk = function (string $kind, string $name, array $d, string $item = 'x', int $total = 48000) use ($day) {
    $ref = new_ref($kind);
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at,paid_c) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$ref, $kind, 'paid', 'full', 'MAD', $total, $total, 'MAD', $total, $name, 'c@example.com', '+212600000001', 'fr', $item, 'u1', 'Servicio', $day, $day, json_encode($d), 'payzone', '', '127.0.0.1', now_utc(), now_utc(), $total]);
    return $ref;
};
$apt = ['name' => 'Aéroport Marrakech-Ménara (RAK)', 'type' => 'air', 'lat' => 31.6, 'lng' => -8.03]; $hot = ['name' => 'Hôtel', 'lat' => 31.63, 'lng' => -8.0]; $far = ['name' => 'Palmeraie', 'lat' => 31.66, 'lng' => -7.97]; $casa = ['name' => 'Casablanca', 'lat' => 33.59, 'lng' => -7.61];
$rA = $mk('transfer', 'Alice', ['date' => $day, 'time' => '10:00', 'from' => $apt, 'to' => $hot, 'trip' => 'one', 'passengers' => 2, 'km' => 8]);
$rV = $mk('transfer', 'Víctor', ['date' => $day, 'time' => '12:00', 'from' => $hot, 'to' => $far, 'trip' => 'one', 'passengers' => 2, 'km' => 9]);
$rC = $mk('acc', 'Carla', ['arr' => '15:00']);
$pw = pw_hash('motdepasse123'); $t0 = now_utc();
foreach (['bk1' => 'Hamza', 'bk2' => 'Said'] as $un => $nm) db()->exec("INSERT INTO cal_users (username,name,pass_hash,cals,level,created_at,role) VALUES ('$un','$nm','$pw','tr','view','$t0','driver')");
$d1 = q("SELECT * FROM cal_users WHERE username='bk1'")->fetch(); $d2 = q("SELECT * FROM cal_users WHERE username='bk2'")->fetch();
foreach ([$rA . '-out', $rV . '-out'] as $ev) q('INSERT INTO cal_assign (ev,who,by_user,updated_at) VALUES (?,?,?,?)', [$ev, 'Hamza', 'x', $t0]);

/* --- valor por tarea: fijo (aeropuerto) o variable (la dirección lo pone) --- */
ok(bank_default_c('arrive') === 4000 && bank_default_c('ci') === 5000 && bank_default_c('co') === 5000 && bank_default_c('ville') === 2500, 'valores por defecto: aeropuerto, ciudad, check-in, check-out fijos');
/* la direction vide le champ « En ville » : ces trajets redeviennent variables (cas testés ci-dessous) */
nt_meta_set('bank_conf', json_encode(['trip_v' => 1, 'def' => ['depart' => 4000, 'arrive' => 4000]]));
$i = bank_task_info($rA . '-out'); ok($i && $i['kc'] === 'arrive', 'la llegada al aeropuerto se reconoce');
ok(bank_confirm_task($rV . '-out', 'admin', null) !== null, 'una tarea variable sin importe no se puede validar');
ok(bank_confirm_task($rV . '-out', 'admin', 20000) === null, 'tarea variable validada con 200 MAD');
ok(bank_confirm_task($rV . '-out', 'admin', 20000) !== null, 'validar dos veces no duplica');
ok(bank_confirm_task($rA . '-out', 'admin') === null, 'tarea fija validada con su valor (40 MAD)');
$pl = bank_driver_payload($d1);
ok($pl['due_c'] === 24000, 'el chófer ve 240 MAD a cobrar el lunes (' . $pl['due_c'] . ')');
$pl2 = bank_driver_payload($d2);
ok($pl2['due_c'] === 0 && !array_filter($pl2['periods'], fn($p) => $p['lines']), 'otro chófer no ve nada de los importes de Hamza');
ok(bank_confirm_task($rA . '-out', 'admin', null, $d2) !== null && bank_driver_payload($d2)['due_c'] === 0, 'el mismo servicio no se paga dos veces a otro chófer');

/* --- importe fijo por trayecto concreto y por excursión --- */
$rK = $mk('transfer', 'Karim', ['date' => $day, 'time' => '09:00', 'from' => $apt, 'to' => ['name' => 'Gueliz', 'lat' => 31.64, 'lng' => -8.01], 'trip' => 'one', 'passengers' => 2, 'km' => 7]);
$rX = $mk('exc', 'Xavi', ['date' => $day], 'exc-demo');
ok(bank_default_c('ville', null, bank_task_info($rK . '-out')) === null, 'campo «ciudad» vacío y sin ruta fijada: variable');
nt_meta_set('bank_conf', json_encode(['trip_v' => 1, 'def' => ['depart' => 4000, 'arrive' => 4000], 'routes' => [['from' => ['t' => 'city', 'v' => 'Marrakech'], 'to' => ['t' => 'place', 'v' => 'rak'], 'amount_c' => 5000, 'both' => true]], 'exc' => ['exc-demo' => 12000]]));
ok(bank_default_c('arrive', null, bank_task_info($rK . '-out')) === 5000 || bank_fixed_c(bank_task_info($rK . '-out'), bank_conf()) === 5000, 'Marrakech ↔ aeropuerto: 50 MAD fijos para ese trayecto');
ok(bank_fixed_c(bank_task_info($rV . '-out'), bank_conf()) === null, 'Un trayecto dentro de la ciudad no tiene importe fijo: lo pone la dirección');
ok(bank_default_c('exc', null, bank_task_info($rX)) === 12000, 'la excursión lleva su importe');
ok(strpos(bank_task_field(['ev' => $rK . '-out']), 'value="50"') !== false, 'al validar, el campo sale relleno con el importe fijo');
ok(bank_task_value($rV . '-out', [], ['username' => 'admin']) === 'bank_need', 'sin importe, el error es una clave traducible');

/* --- importe fijado al asignar al chófer --- */
$rN = $mk('transfer', 'Nadia', ['date' => $day, 'time' => '16:00', 'from' => $hot, 'to' => $far, 'trip' => 'one', 'passengers' => 2, 'km' => 9]);
ok(bank_plan_c($rN . '-out') === null, 'trayecto variable: sin importe previo');
ok(bank_plan_set($rN . '-out', '250', 'admin') === null && bank_plan_c($rN . '-out') === 25000, 'importe fijado al asignar (250 MAD)');
ok(bank_plan_set($rN . '-out', 'abc', 'admin') !== null && bank_plan_c($rN . '-out') === 25000, 'importe inválido: rechazado y el anterior se conserva');
ok(strpos(bank_task_field(['ev' => $rN . '-out']), 'value="250"') !== false, 'al validar, el campo sale relleno con el importe fijado al asignar');
bank_plan_set($rN . '-out', '', 'admin'); ok(bank_plan_c($rN . '-out') === null, 'vaciar el importe lo devuelve a variable');

/* --- enganche del otro hilo --- */
ok(bank_task_value($rV . '-back', ['bank_amount' => 'x'], ['username' => 'admin']) !== null, 'importe inválido rechazado en la confirmación');
bank_task_value($rA . '-back', ['bank_amount' => '75'], ['username' => 'admin']);
ok((int)q('SELECT amount_c FROM bank_vals WHERE ev=?', [$rA . '-back'])->fetch()['amount_c'] === 7500, 'importe fijado en la pantalla de confirmación');
bank_task_approved(['ev' => $rC, 'uid' => $d1['id']], ['username' => 'admin']); bank_task_approved(['ev' => $rC, 'uid' => $d1['id']], ['username' => 'admin']);
ok((int)q("SELECT COUNT(*) c FROM bank_lines WHERE ev=?", [$rC])->fetch()['c'] === 1 && q("SELECT kind FROM bank_lines WHERE ev=?", [$rC])->fetch()['kind'] === 'ci', 'check-in confirmado: una sola línea de tipo check-in (50 MAD)');

/* --- comisión colaboración 50/50 --- */
[$okc] = bank_collab_declare($d1, $rA . '-out', 'Alfombra', 500000); ok($okc, 'el chófer declara una comisión de bazar');
[$okx] = bank_collab_declare($d2, $rA . '-out', 'Trampa', 500000); ok(!$okx, 'no puede declararla sobre un servicio de otro');
ok(bank_driver_payload($d1)['due_c'] === 24000 + 5000, 'declarada pero sin validar: no suma (' . bank_driver_payload($d1)['due_c'] . ')');
$cid = (int)q('SELECT id FROM bank_collab')->fetch()['id'];
ok(bank_collab_decide($cid, true, 'admin') === null, 'la dirección valida');
ok(bank_collab_decide($cid, true, 'admin') !== null, 'validar dos veces no duplica');
ok(bank_driver_payload($d1)['due_c'] === 24000 + 5000 + 250000, '5000 MAD del bazar: 2500 para el chófer');
ok(!array_filter(bank_driver_payload($d2)['collab']), 'otro chófer no ve esa declaración');

/* --- código promo del chófer (embajador) --- */
q("INSERT INTO promo_campaigns (name,list_id,type,value,scope,expires_on,active,bind,unlimited,full_only,partner,partner_email,comm_bp,created_at,created_by) VALUES ('Chauffeur · Hamza',0,'pct',20,'transfer',  '',1,0,1,0,'Hamza','',1000,?,?)", [$t0, 'x']);
$camp = (int)db()->lastInsertId(); promo_issue($camp, '', '', 'fr', 'HAMZA20');
$rP = $mk('transfer', 'Pablo', ['date' => $day, 'time' => '09:00', 'from' => $apt, 'to' => $hot, 'trip' => 'one', 'passengers' => 2, 'km' => 8], 'x', 40000);
q("UPDATE bookings SET promo_code='HAMZA20' WHERE ref=?", [$rP]);
$pa = bank_pending_amb(); ok(count($pa) === 1 && $pa[0]['comm_c'] === 4000, '10 % de lo que pagó el cliente (40 MAD sobre 400)');
ok(bank_confirm_amb($rP, (int)$d2['id'], 'admin') !== null, 'no se puede validar a otro chófer');
ok(bank_confirm_amb($rP, (int)$d1['id'], 'admin') === null && bank_confirm_amb($rP, (int)$d1['id'], 'admin') !== null && !bank_pending_amb(), 'comisión validada una sola vez');

/* --- corrección sin borrar --- */
$lid = (int)q("SELECT id FROM bank_lines WHERE kind='amb'")->fetch()['id'];
ok(bank_reverse($lid, 'admin', 'prueba') === null && bank_reverse($lid, 'admin', 'prueba') !== null, 'se corrige con una línea de anulación, una sola vez');
ok((int)q('SELECT COUNT(*) c FROM bank_lines WHERE id=?', [$lid])->fetch()['c'] === 1, 'la línea original sigue ahí: nada se borra');

/* --- pago del lunes --- */
$next = bank_pay_on(today_ma()); $due = bank_driver_payload($d1)['due_c'];
ok($due === 24000 + 5000 + 250000, 'total a pagar de la semana');
ok(bank_pay((int)$d2['id'], $next, 'admin') === 'Rien à verser.', 'nada que pagar a quien no tiene nada');
ok(bank_pay((int)$d1['id'], $next, 'admin') === null, 'pago registrado');
ok(bank_pay((int)$d1['id'], $next, 'admin') === 'Rien à verser.', 'no se paga dos veces');
ok((int)q('SELECT amount_c FROM bank_payouts')->fetch()['amount_c'] === $due && bank_driver_payload($d1)['due_c'] === 0 && bank_driver_payload($d1)['periods'][0]['paid'] === true, 'el chófer ve la semana como pagada');
ok((int)q('SELECT COALESCE(SUM(amount_c),0) s FROM amb_payouts')->fetch()['s'] === 0, 'con la anulación del código, nada se paga como embajador');

/* --- gastos y propinas del chófer: solo los suyos, solo para consultarlos --- */
ensure_task_schema(); db()->exec("DELETE FROM app_rec WHERE ev LIKE 'BKT-%'"); db()->exec("DELETE FROM app_task WHERE ev LIKE 'BKT-%'");
q('INSERT INTO app_task (ev,kind,uid,who,day,stage,status,km_start,km_end,snap,started_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)', ['BKT-1', 'car', (int)$d1['id'], 'Hamza', $day, 'close', 'ok', 1000, 1042, json_encode(['kc' => 'ville', 'time' => '09:00', 'client' => 'Cliente Privado', 'phone' => '+212600000009', 'to' => 'Hôtel Palmeraie', 'label' => 'x']), now_utc()]);
foreach ([[$d1, 'exp', 12050, 'MAD', 'fuel'], [$d1, 'tip', 2000, 'EUR', ''], [$d2, 'exp', 777700, 'MAD', 'toll'], [$d2, 'tip', 888800, 'MAD', '']] as [$w, $k, $c, $cu, $ca]) q('INSERT INTO app_rec (ev,uid,kind,amount,cur,cat,cid,created_at) VALUES (?,?,?,?,?,?,?,?)', ['BKT-1', (int)$w['id'], $k, $c, $cu, $ca, 'bkt-' . $c, now_utc()]);
$p1 = bank_driver_payload($d1); $p2 = bank_driver_payload($d2); $by = array_column($p1['slips'], null, 'kind');
ok(count($p1['slips']) === 2 && $by['exp']['c'] === 12050 && $by['exp']['cat'] === 'fuel' && $by['tip']['cur'] === 'EUR' && $by['exp']['day'] === $day && $by['exp']['title'] === 'Hôtel Palmeraie', 'el chófer ve su gasto y su propina, con su servicio');
ok(!preg_match('/777700|888800/', json_encode($p1)) && count($p2['slips']) === 2 && !preg_match('/12050|Palmeraie/', json_encode($p2)), 'ninguno ve los gastos ni las propinas del otro, ni en un servicio compartido');
ok(!preg_match('/Cliente Privado|212600000009/', json_encode($p1)), 'el banco no lleva ni el nombre ni el teléfono del cliente del servicio');
ok($p1['due_c'] === 0 && $p2['due_c'] === 0, 'gastos y propinas nunca se suman a lo que se cobra el lunes');
ok($p1['week'] === [bank_monday($day), gmdate('Y-m-d', strtotime(bank_monday($day)) + 6 * 86400)], 'la semana mostrada va de lunes a domingo');
db()->exec("DELETE FROM app_rec WHERE ev LIKE 'BKT-%'"); db()->exec("DELETE FROM app_task WHERE ev LIKE 'BKT-%'");

/* --- permisos de las pantallas de dirección --- */
foreach (['owner' => true, 'manager' => false, 'reception' => false, 'viewer' => false] as $role => $exp) ok(bank_allowed(['role' => $role]) === $exp, "página /gains: $role " . ($exp ? 'sí' : 'NO'));
ok(app_tabs($d1) === ['day', 'cal', 'veh', 'bank', 'msg', 'acc'], 'el chófer tiene la pestaña Gains');   /* unión 188+189: Véhicule y Gains juntos */
foreach (['boss', 'coord', 'stays', 'tours'] as $r) { $u = ['role' => $r, 'level' => 'edit', 'cals' => 'tr,ex,ac', 'username' => 'x']; ok(!in_array('bank', app_tabs($u), true), "$r no tiene pestaña Gains"); }

/* Code du chauffeur mis à la corbeille puis supprimé : il ne compte plus comme « code actif » (on peut lui en créer un autre), ses commissions restent */
$cid = (int)q("SELECT id FROM promo_campaigns WHERE partner='Hamza'")->fetch()['id'];
ok(count(bank_amb_live($d1)) === 1 && count(bank_amb_campaigns($d1)) === 1, 'code vivant : actif et compté');
q('UPDATE promo_campaigns SET trashed_at=? WHERE id=?', [$t0, $cid]);
ok(bank_amb_live($d1) === [] && count(bank_amb_campaigns($d1)) === 1, 'code à la corbeille : plus actif, commissions conservées');
promo_purge($cid, 'x');
ok(bank_amb_live($d1) === [] && count(bank_amb_campaigns($d1)) === 1, 'code supprimé pour toujours : plus actif, commissions conservées (archive)');

/* --- comisión desde la tarea (solo excursiones y atracciones) --- */
db()->exec("DELETE FROM bank_collab"); db()->exec("DELETE FROM app_rec"); db()->exec("DELETE FROM app_task");
$rE = $mk('exc', 'Elena', ['people' => 2], 'exc1'); $rT = $mk('transfer', 'Tomás', ['date' => $day, 'time' => '09:00', 'from' => $apt, 'to' => $hot, 'trip' => 'one', 'passengers' => 2, 'km' => 8]);
foreach ([$rE, $rT . '-out'] as $ev) q('INSERT INTO cal_assign (ev,who,by_user,updated_at) VALUES (?,?,?,?)', [$ev, 'Hamza', 'x', $t0]);
$cn = 0; $dt = function (string $ev, string $act, array $in = [], ?array $u = null) use (&$cn, $d1) { try { task_do($u ?? $d1, $ev, $act, $in + ['cid' => 'cc-' . str_pad((string)++$cn, 8, '0', STR_PAD_LEFT)], null); return ''; } catch (TaskError $e) { return $e->getMessage(); } };
$dt($rE, 'start'); $dt($rT . '-out', 'start');
ok($dt($rT . '-out', 'collab', ['text' => 'Alfombra', 'amount' => '500']) === 'collab_kind', 'en un transfer no se puede declarar comisión');
ok($dt($rE, 'collab', ['text' => 'A', 'amount' => '500']) === 'collab_concept' && $dt($rE, 'collab', ['text' => 'Alfombra', 'amount' => '0,5']) === 'collab_amount' && $dt($rE, 'collab', ['text' => 'Alfombra']) === 'collab_amount', 'concepto e importe obligatorios');
ok($dt($rE, 'collab', ['text' => 'Alfombra', 'amount' => '500'], $d2) === 'notmine', 'otro chófer no declara sobre mi excursión');
ok($dt($rE, 'collab', ['text' => 'Alfombra', 'amount' => '500']) === '', 'en una excursión se declara desde la tarea');
$cl = q('SELECT * FROM bank_collab')->fetchAll(); ok(count($cl) === 1 && $cl[0]['ev'] === $rE && (int)$cl[0]['received_c'] === 50000 && $cl[0]['status'] === 'pending', 'queda ligada al servicio, pendiente de la dirección');
ok($dt($rE, 'collab', ['text' => ' alfombra ', 'amount' => '500']) === 'collab_dup' && (int)q('SELECT COUNT(*) c FROM bank_collab')->fetch()['c'] === 1, 'la misma comisión no se declara dos veces sin querer');
$dt($rE, 'collab', ['text' => 'Alfombra', 'amount' => '500', 'cid' => 'cc-reenvio1']); $dt($rE, 'collab', ['text' => 'Cerámica', 'amount' => '120', 'cid' => 'cc-reenvio2']); $dt($rE, 'collab', ['text' => 'Cerámica', 'amount' => '120', 'cid' => 'cc-reenvio2']);
ok((int)q('SELECT COUNT(*) c FROM bank_collab')->fetch()['c'] === 2, 'otra comisión distinta sí; un reenvío tras un corte no duplica');
ok(bank_collab_decide((int)$cl[0]['id'], true, 'admin') === null && (int)q("SELECT amount_c FROM bank_lines WHERE kind='collab' AND ev='$rE'")->fetch()['amount_c'] === 25000, 'misma validación y 50/50 que en Gains');
ok(in_array('collab', array_column(task_view(task_get($rE), 'own', (int)$d1['id'])['recs'], 'kind'), true) && !in_array('collab', array_column(task_view(task_get($rE), 'car')['recs'], 'kind'), true), 'el chófer ve la suya; el jefe de conductores no');

/* --- bonus des transferts entre villes : formule au km, minimum, destinations fixées à la main --- */
db()->exec("DELETE FROM meta WHERE k='bank_conf'");
$cf = bank_conf();
ok($cf['km_rate_c'] === 3500 && $cf['km_min_c'] === 10000 && count($cf['dests']) === 13 && $cf['def']['depart'] === 4000, 'réglages d\'origine : 35 MAD par 50 km, minimum 100, 13 destinations, aéroport 40');
ok(bank_km_bonus_c(196, $cf) === 13000 && bank_km_bonus_c(226, $cf) === 15000 && bank_km_bonus_c(242, $cf) === 16000 && bank_km_bonus_c(250, $cf) === 17000 && bank_km_bonus_c(579, $cf) === 40000, 'formule : Ouarzazate 130, Casa aéroport 150, Casa centre 160, Agadir 170, Tanger 400');
ok(bank_km_bonus_c(15, $cf) === 10000 && bank_km_bonus_c(63, $cf) === 10000 && bank_km_bonus_c(0, $cf) === 10000, 'sous le minimum : 100 MAD');
ok(bank_km_bonus_c(250, ['km_rate_c' => 5000, 'km_min_c' => 0]) === 25000 && bank_km_bonus_c(319.8, ['km_rate_c' => 5000, 'km_min_c' => 0]) === 31000, 'arrondi à la dizaine inférieure');
$mar = ['name' => 'Riad', 'lat' => 31.63, 'lng' => -7.99];
$tr = function (string $n, array $from, array $to, float $km) use ($mk, $day) { return bank_task_info($mk('transfer', $n, ['date' => $day, 'time' => '08:00', 'from' => $from, 'to' => $to, 'trip' => 'one', 'passengers' => 2, 'km' => $km]) . '-out'); };
$iE = $tr('Ess', $mar, ['name' => 'Essaouira', 'lat' => 31.513, 'lng' => -9.77], 186);
ok(bank_default_c($iE['kc'], null, $iE) === 15000, 'Marrakech → Essaouira : 150 MAD fixés à la main, pas la formule');
$iE2 = $tr('Ess2', ['name' => 'Essaouira', 'lat' => 31.513, 'lng' => -9.77], $mar, 186);
ok(bank_default_c($iE2['kc'], null, $iE2) === 15000, 'dans l\'autre sens aussi');
$iC = $tr('Casa', $mar, $casa, 247);
ok(bank_default_c($iC['kc'], null, $iC) === 16000, 'Marrakech → Casablanca centre : la formule sur les km de la liste (242 km, 160 MAD), pas sur ceux du trajet');
$iF = $tr('Fes', $mar, ['name' => 'Fès', 'lat' => 34.0331, 'lng' => -5.0003], 530);
ok(bank_default_c($iF['kc'], null, $iF) === 37000, 'destination hors liste : formule sur les km du trajet (530 km, 370 MAD)');
$iS = $tr('Camp', $mar, ['name' => 'Camp', 'lat' => 31.36, 'lng' => -8.33], 45);
ok(bank_default_c($iS['kc'], null, $iS) === 10000, 'trajet de 45 km hors liste : minimum de 100 MAD');
$iA = $tr('Air', $apt, $mar, 8);
ok($iA['kc'] === 'arrive' && bank_default_c($iA['kc'], null, $iA) === 4000, 'aéroport de Marrakech → riad : 40 MAD, jamais le minimum de 100');
$iCA = $tr('CasaAir', $mar, ['name' => 'Aéroport Mohammed V (CMN)', 'type' => 'air', 'lat' => 33.3675, 'lng' => -7.5898], 226);
ok(bank_default_c($iCA['kc'], null, $iCA) === 15000, 'Marrakech → aéroport de Casablanca : 150 MAD par la formule, pas les 40 de l\'aéroport');
$iP = $tr('Palm', ['name' => 'Hôtel Palmeraie', 'lat' => 31.69, 'lng' => -8.02], $mar, 11);
ok(bank_default_c($iP['kc'], null, $iP) === 2500, 'un hôtel voisin de Chez Ali → médina reste un trajet en ville : 25 MAD');
$iCh = $tr('ChezAli', $mar, ['name' => 'Chez Ali', 'lat' => 31.707, 'lng' => -8.057], 15);
ok(bank_default_c($iCh['kc'], null, $iCh) === 10000, 'Marrakech → Chez Ali : 100 MAD');
nt_meta_set('bank_conf', json_encode(['trip_v' => 1, 'km_rate_c' => 5000, 'km_min_c' => 0, 'def' => ['depart' => 5000], 'dests' => [['n' => 'Essaouira', 'lat' => 31.5085, 'lng' => -9.7595, 'km' => 183, 'amount_c' => null], ['n' => 'x', 'lat' => 0, 'lng' => 0, 'km' => 5]]]));
$cf = bank_conf();
ok(count($cf['dests']) === 1 && $cf['def']['depart'] === 5000 && bank_default_c($iE['kc'], null, $iE) === 18000 && bank_default_c($iF['kc'], null, $iF) === 53000, 'réglages enregistrés : tarif 50, sans montant à la main la formule reprend, entrée invalide ignorée, aéroport choisi respecté');
ok(bank_plan_set($iE['ev'], '210', 'admin') === null && bank_plan_c($iE['ev']) === 21000, 'la direction peut toujours changer le montant proposé avant de l\'envoyer au chauffeur');
/* montants validés hors tarif : listés, corrigés par une ligne de plus, jamais deux fois */
db()->exec("DELETE FROM meta WHERE k='bank_conf'"); db()->exec('DELETE FROM bank_lines'); db()->exec('DELETE FROM bank_vals');
$iV = $tr('Ville', ['name' => 'Hôtel', 'lat' => 31.62, 'lng' => -7.98], $mar, 4);
ok($iV['kc'] === 'ville' && bank_confirm_task($iV['ev'], 'admin', 1000, $d1) === null, 'un trajet en ville validé à 10 MAD');
$off = bank_off_tasks(); ok(count($off) === 1 && $off[0]['want'] === 2500, 'il est signalé à 25 MAD');
ok(bank_fix($iV['ev'], 'admin') === null && bank_fix($iV['ev'], 'admin') !== null && !bank_off_tasks(), 'corrigé une seule fois');
$sum = (int)q('SELECT SUM(amount_c) s FROM bank_lines WHERE ev=?', [$iV['ev']])->fetch()['s']; ok($sum === 2500 && (int)q('SELECT COUNT(*) n FROM bank_lines WHERE ev=?', [$iV['ev']])->fetch()['n'] === 2, 'la ligne de 10 reste, plus 15');
db()->exec("DELETE FROM meta WHERE k='bank_conf'"); db()->exec('DELETE FROM bank_lines'); db()->exec('DELETE FROM bank_vals');

/* --- de l'attribution jusqu'à « Gains », sans rien saisir : aéroport 40, ville 25, entre villes à la formule, destination de la liste --- */
db()->exec('DELETE FROM app_task'); db()->exec('DELETE FROM app_svc');
$cases = [
    'arrivée aéroport 40' => [$apt, $mar, 8, 4000], 'départ aéroport 40' => [$mar, $apt, 8, 4000], 'trajet en ville 25' => [['name' => 'Hôtel', 'lat' => 31.62, 'lng' => -7.98], $mar, 4, 2500],
    'entre villes à la formule 370' => [$mar, ['name' => 'Fès', 'lat' => 34.0331, 'lng' => -5.0003], 530, 37000], 'destination de la liste 150' => [$mar, ['name' => 'Essaouira', 'lat' => 31.513, 'lng' => -9.77], 186, 15000],
];
$before = bank_driver_payload($d1)['due_c']; $want = 0;
foreach ($cases as $name => [$f, $t, $km, $amt]) {
    $ev = $tr($name, $f, $t, $km)['ev']; q('INSERT INTO cal_assign (ev,who,by_user,updated_at) VALUES (?,?,?,?)', [$ev, 'Hamza', 'chef', $t0]);
    $planned = bank_plan_c($ev); bank_task_approved(['ev' => $ev, 'uid' => $d1['id']], ['username' => 'admin']); $want += $amt;
    ok($planned === $amt && (int)(q("SELECT amount_c FROM bank_lines WHERE ev=?", [$ev])->fetch()['amount_c'] ?? 0) === $amt, $name . ' : proposé à l\'attribution et inscrit à la validation');
}
ok(bank_driver_payload($d1)['due_c'] === $before + $want, 'le chauffeur voit exactement la somme dans Gains');

/* --- anciens réglages enregistrés (10 MAD en ville, 50 à l'aéroport) : remplacés une fois, montants recopiés d'office oubliés, montant choisi conservé --- */
$old = $tr('Old', ['name' => 'Hôtel', 'lat' => 31.62, 'lng' => -7.98], $mar, 4)['ev']; $kept = $tr('Kept', $mar, ['name' => 'Hôtel', 'lat' => 31.62, 'lng' => -7.98], 4)['ev'];
nt_meta_set('bank_conf', json_encode(['km_rate_c' => 3500, 'def' => ['ville' => 1000, 'depart' => 5000, 'arrive' => 5000]]));
q('INSERT INTO bank_vals (ev,amount_c,by_user,at_ts) VALUES (?,?,?,?)', [$old, 1000, 'x', $t0]); q('INSERT INTO bank_vals (ev,amount_c,by_user,at_ts) VALUES (?,?,?,?)', [$kept, 6000, 'x', $t0]);
bank_trip_migrate(true); $cf = bank_conf();
ok($cf['def']['ville'] === 2500 && $cf['def']['arrive'] === 4000 && $cf['def']['depart'] === 4000, 'les anciens montants passent à 25 et 40');
ok(bank_plan_c($old) === 2500 && bank_plan_c($kept) === 6000, 'le 10 recopié disparaît, le 60 choisi à la main reste');
db()->exec("DELETE FROM meta WHERE k='bank_conf'");

foreach (['bookings', 'cal_assign', 'app_svc', 'bank_lines', 'bank_collab', 'bank_payouts', 'bank_vals', 'promo_codes', 'promo_campaigns'] as $t) db()->exec("DELETE FROM $t");
db()->exec("DELETE FROM cal_users WHERE username IN ('bk1','bk2')");
echo $fail ? "\n$fail FALLO(S)\n" : "\nTodo correcto.\n"; exit($fail ? 1 : 0);
