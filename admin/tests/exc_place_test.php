<?php
declare(strict_types=1);
/* 31-12 : lugar de la cooking class (villa; si está ocupada, terraza Prestigia; si las dos, no se vende).
   Uso: php admin/tests/exc_place_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_pl_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret'], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema();
foreach (['docs', 'meta'] as $t) { try { db()->exec("DELETE FROM $t"); } catch (Throwable $e) {} }
db()->exec('CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL)');
q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_content_1231', 'test']);
doc_put('exc', 'cooking-class', ['n' => 'Cooking', 'p' => 500, 't' => 'att', 'd' => '3 h', 'max' => 12, 'w' => 'Cycas Villa Targa, Marrakech', 'meet' => "Cycas Villa Targa\nTarga, Marrakech", 'mgeo' => '31.676872, -8.052919'], 't');
exc_cooking_place_migrate();
$c = doc_get('exc', 'cooking-class');
ok(($c['host']['acc'] ?? '') === 'villa' && ($c['alt']['acc'] ?? '') === 'prestigia-luxury-golf-pool-view-residenc', 'cooking class : villa y lugar de reemplazo configurados');
$d1 = gmdate('Y-m-d', time() + 10 * 86400); $d2 = gmdate('Y-m-d', time() + 20 * 86400); $d3 = gmdate('Y-m-d', time() + 30 * 86400);
doc_put('cal', 'villa--u1', ['blocks' => [['a' => $d2, 'b' => gmdate('Y-m-d', strtotime($d2) + 3 * 86400), 'src' => 'airbnb'], ['a' => $d3, 'b' => gmdate('Y-m-d', strtotime($d3) + 2 * 86400), 'src' => 'airbnb']]], 't');
doc_put('cal', 'prestigia-luxury-golf-pool-view-residenc--umxnu73hu', ['blocks' => [['a' => $d3, 'b' => gmdate('Y-m-d', strtotime($d3) + 1 * 86400), 'src' => 'booking']]], 't');
$cust = ['name' => 'T', 'email' => 't@example.com', 'phone' => '+212600000000'];
$p = fn($d) => price_booking(['kind' => 'exc', 'item' => 'cooking-class', 'd' => $d, 'n' => 2, 'mode' => '', 'customer' => $cust]);
$r = $p($d1); ok(empty($r['details']['place']['alt']) && strpos($r['details']['place']['meet'], 'Villa Targa') !== false, 'dia libre : en la villa');
$r = $p($d2); ok(!empty($r['details']['place']['alt']) && strpos($r['details']['place']['meet'], 'Prestigia') !== false && $r['details']['place']['map'] !== '', 'villa ocupada : terraza Prestigia, con mapa');
try { $p($d3); ok(false, 'las dos ocupadas : debe rechazarse'); } catch (BookingError $e) { ok($e->getMessage() !== '', 'las dos ocupadas : no se vende'); }
$pub = exc_places_public(doc_get('exc', 'cooking-class') + ['id' => 'cooking-class']);
ok(($pub['pl']['d']->{$d2} ?? '') === 'a' && ($pub['pl']['d']->{$d3} ?? '') === 'x' && !isset($pub['pl']['d']->{$d1}), 'la API pública marca solo los días que cambian');
$sv = doc_all(); $cc = null; foreach ($sv['exc'] as $e) if ($e['id'] === 'cooking-class') $cc = $e;
echo $fail ? "$fail échecs\n" : "OK\n"; exit($fail ? 1 : 0);
