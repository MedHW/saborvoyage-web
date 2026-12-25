<?php
declare(strict_types=1);
/* Excursions « Complet » (25-12-2026) : Désert d'Agafay (9 h) et montgolfière. Le serveur refuse la réservation, aussi par appel direct.
   Uso: php admin/tests/exc_soldout_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_so_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret'], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema();
foreach (['docs', 'meta'] as $t) { try { db()->exec("DELETE FROM $t"); } catch (Throwable $e) {} }
db()->exec('CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL)');
doc_put('exc', 'agafay', ['o' => 1, 'n' => "Désert d'Agafay", 'p' => 380, 't' => 'exc', 's' => 'Court.'], 't');
doc_put('exc', 'essaouira', ['o' => 2, 'n' => 'Essaouira', 'p' => 430, 't' => 'exc', 's' => 'Court.'], 't');
doc_put('exc', 'agafay-sunset', ['o' => 3, 'n' => 'Agafay au coucher du soleil', 'p' => 500, 'g' => 390, 't' => 'exc', 's' => 'Court.'], 't');
doc_put('exc', 'montgolfiere-agafay', ['o' => 4, 'n' => 'Montgolfière', 'p' => 900, 't' => 'exc', 's' => 'Court.', 'pick' => 'geo', 'slots' => [['h1', 'Au lever du soleil']]], 't');
exc_soldout_migrate();
$d = date('Y-m-d', strtotime('+10 days'));
$try = function (string $id, array $more = []) use ($d): ?string {
    try { price_booking(array_merge(['kind' => 'exc', 'item' => $id, 'd' => $d, 'n' => 2], $more)); return null; }
    catch (BookingError $e) { return $e->getMessage(); }
};
ok(doc_get('exc', 'agafay')['soldout'] === true && doc_get('exc', 'montgolfiere-agafay')['soldout'] === true, 'migration : les deux fiches sont Complet');
ok(empty(doc_get('exc', 'agafay-sunset')['soldout']) && empty(doc_get('exc', 'essaouira')['soldout']), 'les autres excursions ne bougent pas');
ok(str_contains((string)$try('agafay'), 'complète'), "Désert d'Agafay : réservation refusée par le serveur");
ok(str_contains((string)$try('montgolfiere-agafay', ['slot' => 'h1']), 'complète'), 'montgolfière : réservation refusée par le serveur');
ok($try('essaouira') === null, 'Essaouira : reste réservable');
ok($try('agafay-sunset', ['mode' => 'priv']) === null, 'Agafay au coucher du soleil : reste réservable');
$a = doc_get('exc', 'agafay'); unset($a['soldout']); doc_put('exc', 'agafay', $a, 't');
exc_soldout_migrate();
ok($try('agafay') === null, 'la direction remet « Disponible » : réservable, la migration ne repasse pas');
echo $fail ? "$fail échecs\n" : "OK\n"; exit($fail ? 1 : 0);
