<?php
declare(strict_types=1);
/* Salida en JSON de los cálculos de oferta flash del servidor, para compararlos con flash.js (node tests/flash-parity.js). Misma base temporal que flash_test.php. */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = 'sqlite:' . sys_get_temp_dir() . '/sv_flp_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf, $dsn) { @unlink($conf); @unlink(substr($dsn, 7)); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => null, 'pass' => null, 'secret' => 'test-secret'], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
create_schema(); ensure_booking_schema();
$fx = json_decode(file_get_contents(dirname($root) . '/tests/flash-fixtures.json'), true);
foreach ($fx['flash'] as $o) doc_put('flash', $o['id'], $o, 'test');
$out = ['stays' => [], 'excs' => [], 'totals' => []];
foreach ($fx['stays'] as $s) { $st = px_stay($s['doc'], (float)$s['base'], $s['a'], $s['b'], null); $r = flash_stay($st, $s['acc'], $s['unit'], $s['a'], null, $s['guests'] ?? null); $out['stays'][] = ['total_c' => $r['total_c'], 'nights_c' => $r['nights_c']]; }
foreach ($fx['excs'] as $e) { $x = $e['x']; $r = exc_price($x, '2031-01-01', '', $e['d']); $out['excs'][] = ['price_c' => $r['price_c'], 'pct' => (float)$r['pct']]; }
foreach ($fx['totals'] as $t) { [$c] = flash_total($t['cat'], $t['item'], $t['d'], (int)round($t['price'] * 100)); $out['totals'][] = ['price_c' => $c]; }
echo json_encode($out);
