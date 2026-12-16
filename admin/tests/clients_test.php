<?php
declare(strict_types=1);
/* Clients : agrégats, filtres, tri et rendu de la page. SQLite temporaire. Uso: php admin/tests/clients_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : config.local.php existe.\n"); exit(2); }
$dbf = sys_get_temp_dir() . '/sv_cl_' . getmypid() . '.db';
file_put_contents($conf, '<?php return ' . var_export(['dsn' => 'sqlite:' . $dbf, 'user' => null, 'pass' => null, 'secret' => 't', 'payments' => ['gateway' => 'sandbox']], true) . ';');
register_shutdown_function(function () use ($conf, $dbf) { @unlink($conf); @unlink($dbf); });
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis', 'promo_views', 'resa_views', 'clients'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0; function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema(); ensure_booking_schema();
$n = 0;
function bk(string $kind, string $name, string $email, string $phone, string $status, int $paid, int $ref = 0, string $gw = 'payzone', int $test = 0): void {
    global $n; $n++;
    q("INSERT INTO bookings (ref,kind,status,pay_mode,total_c,due_c,paid_c,refunded_c,customer_name,email,phone,gateway,is_test,created_at,updated_at,paid_at,details,note) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
      ['SV-T' . str_pad((string)$n, 6, '0', STR_PAD_LEFT), $kind, $status, 'full', $paid, $paid, $paid, $ref, $name, $email, $phone, $gw, $test, '2026-12-01 10:00:00', '2026-12-01 10:00:00', '2026-12-01 10:00:00', '{}', '']);
}
bk('transfer', 'Ana García López', 'Ana@x.com', '+34600', 'paid', 10000);
bk('transfer', 'Ana García López', 'ana@x.com', '', 'paid', 20000);
bk('acc', 'Ana García López', 'ana@x.com', '', 'paid', 50000, 10000);   // reembolso parcial
bk('exc', 'Karim', 'k@x.com', '+2126', 'paid', 4000);
bk('transfer', 'Zed', 'z@x.com', '', 'pending', 9999);                  // no pagada
bk('transfer', 'Test', 't@x.com', '', 'paid', 9999, 0, 'sandbox');      // sandbox
bk('transfer', 'Test2', 't2@x.com', '', 'paid', 9999, 0, 'payzone', 1); // is_test
bk('exc', 'Bob', 'b@x.com', '', 'refunded', 4000);
$all = clients_aggregate();
ok(count($all) === 2, 'solo 2 clientes reales con pago (' . count($all) . ')');
$a = array_values(array_filter($all, fn($c) => $c['email'] === 'ana@x.com'))[0];
ok($a['transfer'] === 2 && $a['acc'] === 1 && $a['exc'] === 0 && $a['n'] === 3, 'contadores de Ana');
ok($a['cents'] === 70000, 'importe neto de reembolsos');
ok($a['first'] === 'Ana' && $a['last'] === 'García López' && $a['phone'] === '+34600', 'nombre en dos partes y teléfono');
$k = array_values(array_filter($all, fn($c) => $c['email'] === 'k@x.com'))[0];
ok($k['first'] === 'Karim' && $k['last'] === '', 'solo nombre: sin apellido');
ok(count(clients_segment($all, ['min_n' => 3])) === 1, 'segmento min_n=3');
ok(count(clients_segment($all, ['kind' => 'exc', 'min_n' => 1])) === 1, 'segmento por servicio');
ok(count(clients_segment($all, ['min_mad' => 500])) === 1, 'segmento por importe');
ok(count(clients_segment($all, ['q' => 'GARCÍA'])) === 1, 'búsqueda sin mayúsculas');
ok(clients_sort($all, 'mad', 'asc')[0]['email'] === 'k@x.com', 'orden por importe asc');
ok(clients_sort($all, 'name', 'asc')[0]['first'] === 'Ana', 'orden por nombre');
ok(clients_split('  ') === ['', ''], 'nombre vacío');
$u = ['username' => 'm', 'role' => 'owner'];
$_GET = ['min_n' => '2', 's' => 'transfer']; $_SERVER['REQUEST_METHOD'] = 'GET';
ob_start(); try { clients_page($u); } catch (Throwable $e) { echo 'EXC ' . $e->getMessage(); } $html = ob_get_clean();
ok(str_contains($html, 'Ana') && str_contains($html, 'García López') && !str_contains($html, 'Karim') && str_contains($html, 'new_list') && str_contains($html, 'aria-sort'), 'página renderizada con filtro y botón de lista promo');
exit($fail ? 1 : 0);
