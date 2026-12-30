<?php
declare(strict_types=1);
/* Vallée de l'Ourika : photos et étapes du 30-12-2026, une seule fois, sans toucher aux prix. Uso: php admin/tests/exc_ourika_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_eo_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret'], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema();
foreach (['docs', 'meta'] as $t) { try { db()->exec("DELETE FROM $t"); } catch (Throwable $e) {} }
db()->exec('CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL)');
$old = ['o' => 3, 't' => 'exc', 'n' => "Vallée de l'Ourika", 'd' => '12 h', 'p' => 900, 'g' => 290, 'pn' => 2, 'pe' => 200, 's' => "Setti Fatma, les villages berbères et les cascades au pied de l'Atlas.", 'inc' => 'Transport', 'ph' => ['p172', 'u_ourika'], 'prog' => [['9 h', 'Départ de Marrakech']]];
doc_put('exc', 'ourika', $old, 't');
exc_ourika_migrate();
$o = doc_get('exc', 'ourika');
ok(count($o['ph']) === 5 && $o['ph'][0] === 'u_ourika_village', 'cinq photos, le village en premier');
ok(count($o['prog']) === 5 && $o['prog'][2][0] === 'Dar da Ali' && max(array_map(fn($x) => mb_strlen($x[1]), $o['prog'])) <= 90, 'cinq étapes, Dar da Ali au milieu, une ligne chacune');
ok(str_contains($o['w'], '31.2402737, -7.8762989'), 'lieu = point d\'arrivée');
ok(mb_strlen($o['s']) <= 150, 'texte de carte court');
ok($o['p'] === 900 && $o['g'] === 290 && $o['pn'] === 2 && $o['pe'] === 200 && $o['o'] === 3 && $o['inc'] === 'Transport', 'prix, ordre et « compris » intacts');
$bk = json_decode((string)q('SELECT v FROM meta WHERE k=?', ['bak_exc_ourika'])->fetchColumn(), true);
ok($bk['ph'] === ['p172', 'u_ourika'] && $bk['prog'][0][1] === 'Départ de Marrakech', 'fiche d\'avant sauvegardée');
foreach ($o['ph'] as $p) ok(is_file(dirname($root) . "/img/$p.jpg"), "image $p présente");
echo $fail ? "$fail échecs\n" : "OK\n"; exit($fail ? 1 : 0);
