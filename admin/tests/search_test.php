<?php
declare(strict_types=1);
/* Recherche admin : chaque rôle ne trouve que ce qu'il a le droit de voir. Uso : php admin/tests/search_test.php (SQLite temporal). */
$root = dirname(__DIR__);
$conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : config.local.php existe.\n"); exit(2); }
file_put_contents($conf, '<?php return ' . var_export(['dsn' => 'sqlite:' . sys_get_temp_dir() . '/sv_search_' . getmypid() . '.db', 'secret' => 't', 'payments' => ['gateway' => 'sandbox']], true) . ';');
register_shutdown_function(function () use ($conf) { @unlink($conf); });
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis', 'support', 'clients', 'resa_views', 'search'] as $f) if (is_file("$root/src/$f.php")) require_once "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema(); ensure_booking_schema();
$now = gmdate('Y-m-d H:i:s');
q("INSERT INTO bookings (ref,kind,status,pay_mode,total_c,due_c,customer_name,email,phone,item_label,starts_on,created_at,updated_at) VALUES ('SV-ABCDEF1','stay','paid','full',100,100,'Fatima Zahra','f@x.ma','+212600','Villa Targa','2026-12-30',?,?)", [$now, $now]);
doc_put('acc', 'villa', ['id' => 'villa', 'name' => 'Villa Targa', 'loc' => 'Marrakech', 'units' => [['n' => 'Garden', 'id' => 'u1']]], 't');
doc_put('exc', 'agafay', ['id' => 'agafay', 'n' => 'Désert d\'Agafay', 's' => 'Quad'], 't');
$titles = fn(array $r) => json_encode($r, JSON_UNESCAPED_UNICODE);
$owner = ['role' => 'owner', 'username' => 'o', 'name' => 'O'];
$r = search_run($owner, 'fatima'); ok(isset($r['Réservations']) && $r['Réservations'][0]['h'] === '/reservations/SV-ABCDEF1', 'owner : trouve le client');
$r = search_run($owner, 'agafay quad'); ok(isset($r['Excursions']), 'owner : trouve l\'excursion (plusieurs mots, accents)');
$r = search_run($owner, 'sv-abcdef1'); ok(isset($r['Réservations']), 'owner : trouve la référence');
$r = search_run($owner, 'statist'); ok(isset($r['Pages']), 'owner : trouve une page');
$rcp = ['role' => 'reception', 'username' => 'r', 'name' => 'R', 'scope' => ''];
$r = search_run($rcp, 'fatima'); ok(!isset($r['Réservations']) && !isset($r['Clients']), 'réception sans option : aucune réservation');
$r = search_run($rcp, 'agafay'); ok(!isset($r['Excursions']), 'réception : aucune excursion');
$r = search_run($rcp, 'villa'); ok(isset($r['Logements']), 'réception : trouve ses logements');
$r = search_run($rcp, 'statist'); ok(!isset($r['Pages']), 'réception : pas la page Statistiques');
$r = search_run($rcp, 'factures'); ok(!isset($r['Pages']), 'réception : pas la page Factures');
$rcp2 = $rcp; $rcp2['scope'] = 'resa';
$r = search_run($rcp2, 'fatima'); ok(isset($r['Réservations']), 'réception avec option Réservations : voit la réservation');
$v = ['role' => 'viewer', 'username' => 'v', 'name' => 'V', 'scope' => 'stats'];
$r = search_run($v, 'fatima'); ok(!isset($r['Réservations']), 'lecture seule (stats) : aucune réservation');
$r = search_run($v, 'villa'); ok(!isset($r['Logements']), 'lecture seule (stats) : aucun logement');
$r = search_run($v, 'statist'); ok(isset($r['Pages']) && count($r['Pages']) === 1, 'lecture seule (stats) : seulement Statistiques');
$mg = ['role' => 'manager', 'username' => 'm', 'name' => 'M'];
$r = search_run($mg, 'utilisateurs'); ok(!isset($r['Pages']), 'gestionnaire : pas la page Équipe');
echo $fail ? "ÉCHEC ($fail)\n" : "OK\n"; exit($fail ? 1 : 0);
