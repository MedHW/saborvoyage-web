<?php
declare(strict_types=1);
/* Calendrier de prix des attractions : prix par défaut, prix du jour, saison, deux formules, excursions non touchées, réception exclue.
   Uso: php admin/tests/exc_px_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_px_' . getmypid() . '.db';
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
q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_fix900_v1', 'test']);   // fiches de test : prix privés par personne, sans passage à 900 / 200
doc_put('exc', 'quad', ['n' => 'Quad', 'p' => 450, 't' => 'att'], 't');
doc_put('exc', 'duo', ['n' => 'Duo', 'p' => 500, 'g' => 390, 't' => 'att'], 't');
doc_put('exc', 'essa', ['n' => 'Essaouira', 'p' => 430, 't' => 'exc'], 't');
$d1 = date('Y-m-d', strtotime('+10 days')); $d2 = date('Y-m-d', strtotime('+11 days')); $d3 = date('Y-m-d', strtotime('+12 days'));
$tot = function (string $item, string $d, int $n, string $mode = '') { try { return price_booking(['kind' => 'exc', 'item' => $item, 'd' => $d, 'n' => $n, 'mode' => $mode])['total_c']; } catch (Throwable $e) { return -1; } };
ok($tot('quad', $d1, 2) === 90000, 'sans calendrier : prix par défaut (450 × 2)');
doc_put('px', exc_px_key('quad', 'priv'), px_clean(['days' => [$d1 => 600], 'seasons' => [['a' => $d2, 'b' => $d3, 'p' => 520, 'n' => 'Haute', 'yr' => false]]]), 't');
ok($tot('quad', $d1, 2) === 120000, 'prix du jour : 600 × 2');
ok($tot('quad', $d2, 1) === 52000, 'saison : 520');
ok($tot('quad', date('Y-m-d', strtotime('+30 days')), 1) === 45000, 'hors calendrier : retour au prix par défaut');
doc_put('px', exc_px_key('duo', 'grp'), px_clean(['days' => [$d1 => 350]]), 't');
ok($tot('duo', $d1, 1, 'grp') === 35000, 'formule en groupe : prix du jour 350');
ok($tot('duo', $d1, 1, 'priv') === 50000, 'formule privée : intacte, 500');
doc_put('px', exc_px_key('essa', 'priv'), px_clean(['days' => [$d1 => 100]]), 't');
ok($tot('essa', $d1, 1) === 10000, 'excursion : le calendrier de prix s\'applique aussi (prix du jour 100)');
ok($tot('essa', $d2, 1) === 43000, 'excursion : jour sans prix spécial = prix de la fiche (aucun prix changé)');
/* jours fermés */
doc_put('px', exc_px_key('essa', 'priv'), px_clean(['days' => [$d1 => 100], 'off' => [$d2 => 1]]), 't');
ok($tot('essa', $d2, 1) === -1, 'jour fermé : réservation refusée par le serveur');
ok($tot('essa', $d1, 1) === 10000 && $tot('essa', $d3, 1) === 43000, 'jours ouverts : toujours réservables');
ok(!empty(px_clean(['off' => [$d2 => 1, 'zzz' => 1]])['off']->$d2) && count((array)px_clean(['off' => ['zzz' => 1]])['off']) === 0, 'px_clean garde les jours fermés valides seulement');
require_once "$root/src/dgm.php";
$bk = ['kind' => 'exc', 'status' => 'paid', 'item_id' => 'essa', 'lang' => 'fr', 'starts_on' => $d3, 'ends_on' => $d3];
ok(exc_closed(['id' => $bk['item_id']], $d2) && !exc_closed(['id' => $bk['item_id']], $d3), 'changement de date : jour fermé reconnu à partir de la réservation');
/* promo fixe : s'applique sur le prix du jour */
doc_put('exc', 'quad', ['n' => 'Quad', 'p' => 450, 't' => 'att', 'promo' => ['on' => true, 'pct' => 10, 'from' => '', 'to' => '']], 't');
ok($tot('quad', $d1, 1) === 54000, 'promo 10 % sur le prix du jour : 600 → 540');
/* réception : jamais d'accès aux prix des attractions */
ok(rcp_api_ok('/api/doc/px/' . exc_px_key('quad', 'priv'), 'PUT') === false && rcp_api_ok('/api/doc/px/' . exc_px_key('quad', 'priv'), 'GET') === false, 'réception : prix des attractions interdits (lecture et écriture)');
ok(rcp_api_ok('/api/doc/px/majorelle--u1', 'PUT') === true, 'réception : prix des logements toujours permis');
echo $fail ? "$fail échecs\n" : "OK\n"; exit($fail ? 1 : 0);
