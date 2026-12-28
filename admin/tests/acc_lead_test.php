<?php
declare(strict_types=1);
/* Règle de réservation par appartement : avance minimum, heure limite du jour même, date d'ouverture, mois d'avance.
   Uso: php admin/tests/acc_lead_test.php (SQLite temporal; falla si admin/config.local.php existe). */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_lead_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret'], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema(); ensure_booking_schema();
$seed = json_decode(file_get_contents("$root/src/seed.json"), true);
foreach ($seed['acc'] as $i => $d) { $id = $d['id']; unset($d['id']); $d['o'] = $i; doc_put('acc', $id, $d, 'install'); }
$tz = new DateTimeZone('Africa/Casablanca');
$at = fn(string $s) => new DateTimeImmutable($s, $tz);

// calcul pur
ok(acc_window([], $at('2027-03-10 23:30')) === ['first' => '2027-03-10', 'last' => null], 'sans règle : dès aujourd\'hui, sans limite');
ok(acc_window(['cut' => 18], $at('2027-03-10 17:59'))['first'] === '2027-03-10', 'jour même avant l\'heure limite');
ok(acc_window(['cut' => 18], $at('2027-03-10 18:00'))['first'] === '2027-03-11', 'jour même après l\'heure limite : demain');
ok(acc_window(['lead' => 2, 'cut' => 12], $at('2027-03-10 20:00'))['first'] === '2027-03-12', '2 jours d\'avance (l\'heure limite ne compte plus)');
ok(acc_window(['lead' => 1, 'from' => '2027-04-01'], $at('2027-03-10 10:00'))['first'] === '2027-04-01', 'date d\'ouverture plus tardive que l\'avance');
ok(acc_window(['lead' => 3, 'from' => '2027-03-01'], $at('2027-03-10 10:00'))['first'] === '2027-03-13', 'date d\'ouverture passée : l\'avance commande');
ok(acc_window(['ahead' => 6], $at('2027-03-10 10:00'))['last'] === '2027-09-10', '6 mois d\'avance au maximum');
ok(acc_rule_clean(['n' => 'A', 'lead' => 99, 'cut' => 77, 'from' => '2027-02-31', 'ahead' => -4]) === ['n' => 'A', 'lead' => 30], 'valeurs hors bornes nettoyées');
ok(acc_rule_clean(['n' => 'A', 'lead' => 0, 'cut' => 24, 'from' => '', 'ahead' => 0]) === ['n' => 'A'], 'règle vide : aucun champ gardé');

// réservation réelle : le serveur refuse hors règle
$acc = null; foreach (doc_all()['acc'] as $r) if ($r['id'] === 'villa') $acc = $r;
$set = function (array $rule) use (&$acc) { $d = $acc; unset($d['id']); $d['units'][0] = acc_rule_clean($rule + $d['units'][0]); doc_put('acc', 'villa', $d, 'test'); };
$try = function (int $in, int $n = 2) { try { price_booking(['kind' => 'acc', 'item' => 'villa', 'unit' => 'u1', 'a' => ics_add_days(today_ma(), $in), 'b' => ics_add_days(today_ma(), $in + $n)]); return 'ok'; } catch (BookingError $e) { return $e->extra['code'] ?? 'err'; } };
ok($try(0) === 'ok', 'sans règle : arrivée aujourd\'hui acceptée');
$set(['lead' => 3]);
ok($try(2) === 'lead' && $try(3) === 'ok', '3 jours d\'avance : J+2 refusé, J+3 accepté');
$r = avail_public('villa', 'u1');
ok($r['first'] === ics_add_days(today_ma(), 3) && $r['last'] === null, 'le calendrier public donne la première arrivée');
$set(['from' => ics_add_days(today_ma(), 40), 'ahead' => 2]);
ok($try(39) === 'lead' && $try(40) === 'ok', 'date d\'ouverture : veille refusée, jour même accepté');
ok($try(70) === 'lead', 'au-delà des mois d\'avance : refusé');
essai_bypass(true); ok($try(1) === 'ok', 'réservation d\'essai du personnel : la règle ne bloque pas'); essai_bypass(false);
$set([]);
ok($try(0) === 'ok' && avail_public('villa', 'u1')['first'] === today_ma(), 'règle retirée : comme avant');
ok(avail_public('villa', 'u2')['first'] === today_ma(), 'un autre appartement n\'est pas touché');
exit($fail ? 1 : 0);
