<?php
declare(strict_types=1);
/* Attribuer un chauffeur depuis la fiche de réservation (interne o externa): svc_assign, aviso, doble servicio, permisos por rol.
   Uso: php admin/tests/assign_test.php   (SQLite temporal si no hay SV_DSN). */
$root = dirname(__DIR__);
$conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_asg_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret', 'payments' => ['gateway' => 'payzone']], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify', 'teamcal', 'app', 'vehicle', 'tgdrv', 'team_views', 'dcr', 'partner', 'admcal', 'resa_views', 'assign'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema(); ensure_booking_schema(); ensure_tc_schema(); ensure_app_schema();
db()->exec('DELETE FROM bookings'); db()->exec('DELETE FROM cal_assign'); db()->exec('DELETE FROM app_msg');
$now = gmdate('Y-m-d H:i:s'); $day = ics_add_days(today_ma(), 3);
db()->exec("DELETE FROM cal_users WHERE username IN ('asg_karim','asg_samir')");
foreach (['Karim', 'Samir'] as $n) db()->exec("INSERT INTO cal_users (username,name,pass_hash,cals,level,created_at,role,active) VALUES ('asg_" . strtolower($n) . "','$n','x','','view','$now','driver',1)");
$boss = ['username' => 'boss', 'name' => 'Boss', 'role' => 'boss', 'level' => 'edit', 'cals' => 'tr,ex,ac'];
$mk = function (array $d, bool $ext) use ($day) {
    $ref = new_ref('transfer'); $d += ['date' => $day, 'trip' => 'one', 'from' => ['id' => 'a', 'name' => 'Aéroport', 'city' => 'Marrakech'], 'to' => ['id' => 'b', 'name' => 'Hôtel', 'city' => 'Marrakech'], 'passengers' => 2] + ($ext ? ['ext' => 1] : []);
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at,paid_c) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$ref, 'transfer', 'paid', 'full', 'MAD', 40000, 40000, 'MAD', 40000, 'Client', 'c@example.com', '+212600000000', 'fr', 'x', 'u1', 'Transfert', $d['date'], $d['date'], json_encode($d), $ext ? 'manual' : 'payzone', '', '127.0.0.1', gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s'), $ext ? 0 : 40000]);
    return $ref;
};
$r1 = $mk(['time' => '10:00'], false); $r2 = $mk(['time' => '11:00'], true); $r3 = $mk(['time' => '20:00'], false);
foreach ([$r1, $r2] as $r) { [$ok, $w] = svc_assign($boss, $r . '-out', 'Karim'); ok($ok && $w === 'Karim', "interna/externa $r: se asigna con la misma función"); }
ok(count(svc_busy('Karim', $r2 . '-out', $day, '11:00')) === 1, 'aviso: Karim ya tiene un servicio a esa hora');
ok(!svc_busy('Karim', $r3 . '-out', $day, '20:00') && !svc_busy('Samir', $r2 . '-out', $day, '11:00'), 'sin aviso si hay 3 h o más, o es otro chófer');
[$ok2] = svc_assign($boss, $r2 . '-out', 'Samir'); ok($ok2 && q('SELECT who FROM cal_assign WHERE ev=?', [$r2 . '-out'])->fetch()['who'] === 'Samir', 'cambiar de chófer');
$own = ['username' => 'own', 'name' => 'Own', 'role' => 'owner'];
ok(count(svc_legs(booking_get($r1))) === 1 && svc_block($own, booking_get($r1)) !== '', 'la ficha muestra el bloque Chauffeur a dirección');
$rec = ['username' => 'rec', 'name' => 'Rec', 'role' => 'reception', 'level' => 'edit'];
ok(svc_block($rec, booking_get($r1)) === '' && !admcal_can_assign($rec), 'recepción: ni bloque ni permiso');
$bk = booking_get($r1); $ev = $r1 . '-out';
ok(str_contains(resa_who($bk, [], [], true), 'rs-who need') && str_contains(resa_who($bk, [], [], true), "/reservations/$r1#chauffeur"), 'lista: sin chófer, botón que lleva a elegirlo');
ok(str_contains(resa_who($bk, [$ev => 'Karim'], [], true), 'Karim') && !str_contains(resa_who($bk, [$ev => 'Karim'], [], true), 'need'), 'lista: con chófer, su nombre y se puede cambiar');
ok(!str_contains(resa_who($bk, [], [], false), 'href'), 'lista: sin permiso, solo texto');
$tx = resa_who($bk, [], [$ev => ['ev' => $ev]], true); ok(str_contains($tx, 'Géré par un tiers') && str_contains($tx, '#chauffeur') && !str_contains($tx, 'need'), 'lista: gestionada por terceros, lo dice y se puede recuperar');
[$bad] = svc_assign($boss, $r1 . '-out', 'Inventado'); ok(!$bad, 'un nombre fuera de la lista se rechaza');
db()->exec("DELETE FROM cal_users WHERE username IN ('asg_karim','asg_samir')"); db()->exec('DELETE FROM cal_assign'); db()->exec('DELETE FROM bookings');
echo $fail ? "\n$fail fallo(s)\n" : "\nTodo bien\n"; exit($fail ? 1 : 0);
