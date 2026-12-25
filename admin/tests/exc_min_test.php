<?php
declare(strict_types=1);
/* Excursion avec minimum de personnes (Plateau du Kik : 2 à 4), contrôlé côté serveur. Uso: php admin/tests/exc_min_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_em_' . getmypid() . '.db';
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
doc_put('exc', 'kik', ['n' => 'Kik', 'p' => 400, 'min' => 2, 'max' => 4, 't' => 'exc'], 't');
doc_put('exc', 'essaouira', ['n' => 'Essaouira', 'p' => 380, 't' => 'exc'], 't');
$d = date('Y-m-d', strtotime('+10 days'));
$try = function (string $item, int $n) use ($d) { try { return price_booking(['kind' => 'exc', 'item' => $item, 'd' => $d, 'n' => $n]); } catch (BookingError $e) { return $e; } };
ok($try('kik', 1) instanceof BookingError, 'Kik : 1 personne refusée par le serveur');
$r = $try('kik', 2); ok(!($r instanceof Throwable) && $r['total_c'] === 80000, 'Kik : 2 personnes = 800 MAD (400 par personne)');
$r = $try('kik', 4); ok(!($r instanceof Throwable) && $r['total_c'] === 160000, 'Kik : 4 personnes = 1 600 MAD');
ok($try('kik', 5) instanceof BookingError, 'Kik : 5 personnes refusées');
$r = $try('essaouira', 1); ok(!($r instanceof Throwable) && $r['total_c'] === 38000, 'Essaouira : 1 personne reste possible');
/* véhicule premium avec minimum de passagers (réglage éteint par défaut) */
doc_put('fleet', 'prem', ['n' => 'Premium', 'seats' => 6, 'bags' => 6, 'min' => 2], 't');
doc_put('fleet', 'std', ['n' => 'Standard', 'seats' => 3, 'bags' => 3], 't');
$tr = fn(string $veh, int $n) => (function () use ($veh, $n, $d) { try { return price_booking(['kind' => 'transfer', 'tkind' => 'air', 'from' => ['id' => 'rak', 'name' => 'x', 'city' => 'Marrakech', 'lat' => 31.6069, 'lng' => -8.0363], 'to' => ['id' => 'mk-jemaa', 'name' => 'x', 'city' => 'Marrakech', 'lat' => 31.6258, 'lng' => -7.9891], 'd' => date('Y-m-d', strtotime('+10 days')), 't' => '14:00', 'n' => $n, 'vehicle' => $veh, 'trip' => 'one']); } catch (BookingError $e) { return $e; } })();
$r1 = $tr('prem', 1); ok($r1 instanceof BookingError && str_contains($r1->getMessage(), 'indisponible'), 'premium : 1 passager refusé (minimum 2)');
$r2 = $tr('std', 1); ok(!($r2 instanceof BookingError) || !str_contains($r2->getMessage(), 'indisponible'), 'standard : sans minimum, 1 passager non bloqué par ce réglage');
echo $fail ? "$fail échecs\n" : "OK\n"; exit($fail ? 1 : 0);
