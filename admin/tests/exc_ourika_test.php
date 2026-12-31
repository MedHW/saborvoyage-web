<?php
declare(strict_types=1);
/* Ourika : photos d'avant, groupe 300, et formule privée à prix fixe avec son propre minimum et maximum (pmin, pmax), contrôlés par le serveur.
   Uso: php admin/tests/exc_ourika_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_ou_' . getmypid() . '.db';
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
$old = ['n' => "Vallée de l'Ourika", 'p' => 900, 'pn' => 2, 'pe' => 200, 'g' => 290, 'min' => 2, 't' => 'exc', 'o' => 3, 'w' => 'Dar da Ali',
    'ph' => ['u_ourika_village', 'u_ourika_dar_terrasse', 'u_ourika_dar_salon', 'u_ourika_dar_vue', 'u_ourika_riviere_haut']];
doc_put('exc', 'ourika', $old, 't');
doc_put('exc', 'trois-vallees', ['n' => 'TV', 'p' => 700, 't' => 'exc', 'o' => 15, 'ph' => ['u_tv_1', 'u_tv_2']], 't');
exc_ourika_fix_migrate();
$o = doc_get('exc', 'ourika');
ok(($o['ph'] ?? []) === ['p172', 'u_ourika'], 'photos d\'avant rétablies, dans leur ordre');
ok(($o['g'] ?? 0) === 300, 'groupe : 300 MAD');
ok(($o['p'] ?? 0) === 800 && ($o['pn'] ?? 0) === 2 && ($o['pe'] ?? 0) === 200 && ($o['pmin'] ?? 0) === 2 && ($o['pmax'] ?? 0) === 17 && ($o['o'] ?? 0) === 3, 'privée : 800 pour 2, +200, de 2 à 17 ; ordre intact');
ok(doc_get('exc', 'trois-vallees')['ph'] === ['u_tv_1', 'u_tv_2'], 'Les Trois Vallées garde ses photos');
ok(json_decode((string)q('SELECT v FROM meta WHERE k=?', ['bak_exc_ourika_ph'])->fetch()['v'], true) === $old['ph'], 'liste des photos retirées gardée dans meta');
/* règle privée : 800 pour 2, +200 par personne en plus, de 2 à 17 ; le groupe ne change pas */
ok(!isset($o['min']), 'le minimum de 2 ne vaut plus que pour la privée');
$d = date('Y-m-d', strtotime('+10 days'));
$try = function (int $n, string $mode) use ($d) { try { return price_booking(['kind' => 'exc', 'item' => 'ourika', 'd' => $d, 'n' => $n, 'mode' => $mode]); } catch (BookingError $e) { return $e; } };
foreach ([[2, 80000], [3, 100000], [17, 380000]] as [$n, $c]) { $r = $try($n, 'priv'); ok(!($r instanceof Throwable) && $r['total_c'] === $c, "privée $n personnes = " . ($c / 100) . ' MAD'); }
ok($try(1, 'priv') instanceof BookingError, 'privée : 1 personne refusée');
ok($try(18, 'priv') instanceof BookingError, 'privée : 18 personnes refusées');
foreach ([[1, 30000], [2, 60000], [5, 150000]] as [$n, $c]) { $r = $try($n, 'grp'); ok(!($r instanceof Throwable) && $r['total_c'] === $c, "groupe $n personnes = " . ($c / 100) . ' MAD'); }
/* sans pmax, la privée reste limitée à 4 comme avant (autres excursions) */
doc_put('exc', 'kik', ['n' => 'Kik', 'p' => 400, 'g' => 300, 'min' => 2, 't' => 'exc'], 't');
$r = price_booking(['kind' => 'exc', 'item' => 'kik', 'd' => $d, 'n' => 4, 'mode' => 'priv']); ok($r['total_c'] === 160000, 'autre excursion : privée à 4 personnes inchangée');
try { price_booking(['kind' => 'exc', 'item' => 'kik', 'd' => $d, 'n' => 5, 'mode' => 'priv']); ok(false, 'autre excursion : 5 en privé refusé'); } catch (BookingError $e) { ok(true, 'autre excursion : 5 en privé toujours refusé'); }
echo $fail ? "$fail échecs\n" : "OK\n"; exit($fail ? 1 : 0);
