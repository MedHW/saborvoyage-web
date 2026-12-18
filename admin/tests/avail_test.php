<?php
declare(strict_types=1);
/* Disponibilidad publica: bloqueos del calendario + reservas en curso, sin origen. Uso: php admin/tests/avail_test.php (SQLite temporal; falla si admin/config.local.php existe). */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_av_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret'], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema(); ensure_booking_schema();
$a = ics_add_days(today_ma(), 5); $b = ics_add_days(today_ma(), 8);
cal_update('villa--u1', function (array $d) use ($a, $b) { $d['blocks'][] = ['a' => $a, 'b' => $b, 'src' => 'airbnb', 't' => 'Reserved', 'uid' => 'x']; return $d; }, 'test');
$r = avail_public('villa', 'u1');
ok(count($r['blocks']) === 1 && $r['blocks'][0] === ['a' => $a, 'b' => $b], 'bloque iCal visible (solo a y b)');
ok(!isset($r['blocks'][0]['src']) && !isset($r['blocks'][0]['t']), 'sin origen ni notas');
ok($r['linked'] === [] && $r['age'] === null, 'sin enlaces: sin edad de sync');
$c = ics_add_days(today_ma(), 20);
q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
  ['SV-AVTEST1', 'acc', 'pending', 'full', 'MAD', 1000, 1000, 'MAD', 1000, 'A', 'a@example.com', '+212600000000', 'fr', 'villa', 'u1', 'Villa', $c, ics_add_days($c, 2), gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s')]);
$r = avail_public('villa', 'u1');
ok(count($r['blocks']) === 2, 'reserva en curso de pago bloquea');
ok(count(avail_public('villa', 'u2')['blocks']) === 0, 'otro apartamento libre');
// Noche entre dos reservas: 3→5 y 6→10 dejan libre la noche del 5 al 6 (check-out 11:00, check-in 15:00 el mismo dia)
$d0 = ics_add_days(today_ma(), 60);
cal_update('villa--u3', function (array $d) use ($d0) { $d['blocks'][] = ['a' => $d0, 'b' => ics_add_days($d0, 2), 'src' => 'site', 't' => 'T1']; $d['blocks'][] = ['a' => ics_add_days($d0, 3), 'b' => ics_add_days($d0, 7), 'src' => 'site', 't' => 'T2']; return $d; }, 'test');
ok(acc_clash('villa', 'u3', ics_add_days($d0, 2), ics_add_days($d0, 3), '') === null, 'la noche entre dos estancias sigue libre');
ok(acc_clash('villa', 'u3', ics_add_days($d0, 1), ics_add_days($d0, 3), '') !== null, 'solapar una noche ocupada se rechaza');
ok(acc_clash('villa', 'u3', ics_add_days($d0, 2), ics_add_days($d0, 4), '') !== null, 'invadir la noche siguiente se rechaza');
exit($fail ? 1 : 0);
