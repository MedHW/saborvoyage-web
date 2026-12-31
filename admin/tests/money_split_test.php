<?php
declare(strict_types=1);
/* Dos cuentas de dinero: Payzone vs fuera de Payzone (money_split). SQLite temporal. Uso: php admin/tests/money_split_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : config.local.php existe.\n"); exit(2); }
$dbf = sys_get_temp_dir() . '/sv_ms_' . getmypid() . '.db';
file_put_contents($conf, '<?php return ' . var_export(['dsn' => 'sqlite:' . $dbf, 'user' => null, 'pass' => null, 'secret' => 't', 'payments' => ['gateway' => 'sandbox']], true) . ';');
register_shutdown_function(function () use ($conf, $dbf) { @unlink($conf); @unlink($dbf); });
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis', 'promo_views', 'resa_views', 'notify'] as $f) require_once "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0; function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema(); ensure_booking_schema(); ensure_collect_columns();
$n = 0;
function bk(string $kind, int $total, int $paid, int $ref = 0, ?string $bal = null, ?string $how = null, int $test = 0, string $gw = 'payzone'): void {
    global $n; $n++;
    q("INSERT INTO bookings (ref,kind,status,pay_mode,total_c,due_c,paid_c,refunded_c,customer_name,email,phone,gateway,is_test,created_at,updated_at,paid_at,balance_paid_at,balance_how,details,note,item_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
      ['SV-T' . $n, $kind, 'paid', 'full', $total, $paid, $paid, $ref, 'N', 'a@x.com', '', $gw, $test, '2026-12-01', '2026-12-01', '2026-12-02 10:00:00', $bal, $how, '{}', '', '']);
}
bk('transfer', 100000, 100000);                                       // todo por Payzone
bk('acc', 100000, 30000, 0, '2026-12-03 09:00:00', 'cash');           // 30 % Payzone + 70 000 en efectivo
bk('exc', 50000, 25000, 0, '2026-12-04 09:00:00', 'card');            // 25 000 Payzone + 25 000 TPE
bk('transfer', 40000, 40000, 10000);                                  // reembolso parcial: 30 000 netos
bk('transfer', 99900, 99900, 0, null, null, 1);                       // TEST: ignorada
bk('acc', 80000, 20000);                                              // saldo aún sin cobrar: no cuenta
bk('transfer', 60000, 0, 0, null, null, 0, 'manual');                  // externa sin cobrar: solo en su cuenta
bk('acc', 90000, 0, 0, '2026-12-05 09:00:00', 'cash', 0, 'manual');     // externa cobrada en mano: tampoco entra en «fuera de Payzone»
$m = money_split('2026-12-01', '2026-12-31');
ok($m['payzone'] === 100000 + 30000 + 25000 + 30000 + 20000, 'Payzone = solo lo pasado por la pasarela, neto de reembolsos');
ok($m['hand']['cash'] === 70000 && $m['hand']['card'] === 25000 && $m['hand']['transfer'] === 0, 'fuera de Payzone por forma de cobro');
ok($m['outside'] === 95000 && $m['hand_n'] === 2, 'total fuera de Payzone y nº de reservas');
ok(money_split('2026-12-05', '2026-12-31')['outside'] === 0, 'el periodo se aplica a la fecha de cada cuenta');
ok(money_split('2026-12-01', '2026-12-31', 'exc')['payzone'] === 25000, 'filtro por servicio');
$x = $m['ext'];
ok($x['sold'] === 150000 && $x['sold_n'] === 2 && $x['collected'] === 90000 && $x['pending'] === 60000 && $x['pending_n'] === 1, 'externas: vendido, cobrado y por cobrar, aparte');
ok(money_split('2026-12-01', '2026-12-31', 'acc')['ext']['sold'] === 90000, 'externas: filtro por servicio');
echo $fail ? "$fail fallos\n" : "OK\n"; exit($fail ? 1 : 0);
