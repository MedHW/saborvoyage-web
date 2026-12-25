<?php
declare(strict_types=1);
/* Lista de metodos de pago: solo salen los activados en el admin Y con proveedor listo; el codigo de PayWall viaja en el payload firmado.
   Uso: php admin/tests/pay_methods_test.php   (SQLite temporal; escribe admin/config.local.php solo si no existe y lo borra) */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_pm_' . getmypid() . '.db';
file_put_contents($conf, '<?php return ' . var_export([
    'dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret',
    'payments' => ['gateway' => 'payzone', 'payzone' => ['paywall_url' => 'https://paywall.example/pay', 'merchant_account' => 'FAKE', 'paywall_secret' => 's', 'notification_key' => 'n', 'method_codes' => ['gpay' => 'GOOGLE_PAY']]],
], true) . ';');
register_shutdown_function(fn() => @unlink($conf));
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'notify'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = '127.0.0.1';
$fail = 0; function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema(); ensure_booking_schema();

ok(pay_methods_available() === ['card'], 'por defecto solo tarjeta');
nt_meta_set('pay_methods', json_encode(['card' => true, 'gpay' => true, 'apple' => true, 'paypal' => true]));
ok(pay_methods_available() === ['card', 'gpay', 'apple'], 'activados todos: salen tarjeta, Google Pay (con codigo) y Apple Pay (lleva a la pagina de Payzone); PayPal sin proveedor');
nt_meta_set('pay_methods', json_encode(['card' => false, 'gpay' => false]));
ok(pay_methods_available() === ['card'], 'la tarjeta no se puede apagar; Google Pay oculto');
nt_meta_set('pay_methods', '{rota');
ok(pay_methods_available() === ['card'], 'ajuste corrupto: solo tarjeta');
ok(pay_method_code('apple') === '' && pay_method_code('gpay') === 'GOOGLE_PAY' && pay_method_code('card') === 'CREDIT_CARD', 'codigos PayWall');
$b = ['ref' => 'SV-TEST123', 'lang' => 'fr', 'email' => 'a@b.c', 'customer_name' => 'A', 'charge_c' => 12000];
$p = json_decode(gw_payzone_payload($b + ['d' => ['pay_method' => 'gpay']], 'SV-TEST123-ab')['payload'], true);
ok($p['paymentMethod'] === 'GOOGLE_PAY', 'payload firmado lleva GOOGLE_PAY');
$p = json_decode(gw_payzone_payload($b + ['d' => ['pay_method' => 'apple']], 'SV-TEST123-ab')['payload'], true);
ok($p['paymentMethod'] === 'CREDIT_CARD', 'metodo sin codigo cae a tarjeta en el payload (nunca se llega: booking_create lo rechaza antes)');
try { booking_create(['method' => 'paypal', 'el' => 99999, 'customer' => ['name' => 'Ana Test', 'email' => 'a@b.co', 'phone' => '+212600000000'], 'accepted' => true, 'kind' => 'transfer']); ok(false, 'PayPal debe rechazarse'); }
catch (BookingError $e) { ok(($e->extra['code'] ?? '') === 'method', 'booking_create rechaza PayPal con code=method'); }
echo $fail ? "\n$fail fallo(s)\n" : "\nTodo bien\n"; exit($fail ? 1 : 0);
