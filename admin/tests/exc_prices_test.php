<?php
declare(strict_types=1);
/* 31-12 : precios definitivos (cooking class 500, máx. 12 ; Merzouga 1 800 con oferta flash a 1 400 hasta el 6-1 23:59).
   Uso: php admin/tests/exc_prices_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_pr_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret'], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema();
foreach (['docs', 'meta'] as $t) { try { db()->exec("DELETE FROM $t"); } catch (Throwable $e) {} }
db()->exec('CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL)');
q('INSERT INTO meta (k,v) VALUES (?,?)', ['base_mad', 'test']);
q('INSERT INTO meta (k,v) VALUES (?,?)', ['tv_flash', 'test']);
doc_put('exc', 'cooking-class', ['n' => 'Cooking', 'p' => 400, 't' => 'att', 'd' => '3 h'], 't');
doc_put('exc', 'merzouga', ['n' => 'Merzouga', 'p' => 2200, 't' => 'exc', 'd' => '3 jours', 'inc' => 'x'], 't');
exc_prices_migrate();
$c = doc_get('exc', 'cooking-class'); $m = doc_get('exc', 'merzouga');
ok($c['p'] === 500 && $c['max'] === 12, 'cooking class : 500 MAD, máximo 12');
ok($m['p'] === 1800 && substr_count($m['inc'], "\n") === 5 && strpos($m['ninc'], 'Pourboires') !== false, 'Merzouga : 1 800 MAD, lista de incluido y no incluido');
$f = doc_get('flash', 'merzouga-lancement');
ok($f !== null && $f['mode'] === 'fix' && (float)$f['v'] === 1400.0 && $f['until'] === '2027-01-06T23:59' && $f['to'] === '2027-01-06', 'oferta flash Merzouga 1 400 hasta el 6-1 23:59');
$d = '2027-01-05';
$r = price_booking(['kind' => 'exc', 'item' => 'merzouga', 'd' => $d, 'n' => 2, 'mode' => '']);
$live = flash_live($f);
ok($r['total_c'] === ($live ? 280000 : 360000), 'precio cobrado 2 personas : ' . ($live ? '2 800 MAD (1 400 cada una)' : '3 600 MAD (oferta terminada)'));
$r = price_booking(['kind' => 'exc', 'item' => 'cooking-class', 'd' => $d, 'n' => 2, 'mode' => '']);
ok($r['total_c'] === 100000, 'cooking class 2 personas : 1 000 MAD');
echo $fail ? "$fail échecs\n" : "OK\n"; exit($fail ? 1 : 0);
