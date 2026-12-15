<?php
declare(strict_types=1);
/* Trajets entre villes : le lieu choisi garde ses coordonnées et le prix suit la distance réelle (bug Ouarzazate → « Marrakech centre-ville » à 130 MAD).
   Base SQLite jetable, sans réseau (distance_daily = 0 : estimation à vol d'oiseau). Uso: php admin/tests/transfer_places.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$db = sys_get_temp_dir() . '/sv_tp_' . getmypid() . '.db';
file_put_contents($conf, '<?php return ' . var_export(['dsn' => 'sqlite:' . $db, 'secret' => 't', 'admin_url' => 'http://127.0.0.1', 'public_url' => 'https://x.test/', 'distance_daily' => 0], true) . ';');
register_shutdown_function(function () use ($conf, $db) { @unlink($conf); @unlink($db); });
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = '127.0.0.1';
$fail = 0; function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema(); ensure_booking_schema();
$seed = json_decode(file_get_contents("$root/src/seed.json"), true);
foreach (['acc', 'exc', 'fleet', 'loc', 'tarif'] as $k) foreach ($seed[$k] ?? [] as $i => $d) { $id = $d['id']; unset($d['id']); $d['o'] = $i; doc_put($k, $id, $d, 'install'); }
doc_put('site', 'main', $seed['site'] ?? [], 'install');
$veh = doc_all()['fleet'][0]['id']; $day = gmdate('Y-m-d', time() + 20 * 86400);
$price = function (array $f, array $t, string $kind = 'city') use ($veh, $day) {
    return price_booking(['kind' => 'transfer', 'tkind' => $kind, 'from' => $f, 'to' => $t, 'd' => $day, 't' => '10:00', 'n' => 2, 'vehicle' => $veh, 'trip' => 'one']);
};
$L = loc_base();
$pl = fn(string $id) => ['id' => $id, 'name' => $L[$id]['name'], 'city' => $L[$id]['city'], 'type' => $L[$id]['type'], 'lat' => $L[$id]['lat'], 'lng' => $L[$id]['lng']];
/* 1. le bug : texte libre « Marrakech centre-ville » avec les coordonnées d'Ouarzazate → refusé, jamais facturé 130 MAD */
$bad = ['id' => 'free', 'name' => 'Marrakech centre-ville', 'city' => 'Ouarzazate', 'type' => 'autre', 'lat' => $L['oz-centre']['lat'], 'lng' => $L['oz-centre']['lng']];
try { $r = $price($pl('oz-centre'), $bad); ok(false, 'texte libre Marrakech placé à Ouarzazate accepté à ' . $r['total_c'] / 100 . ' MAD'); } catch (BookingError $e) { ok(true, 'texte libre « Marrakech… » placé à Ouarzazate refusé'); }
/* 2. texte libre correctement placé à Marrakech : prix de ~190 km */
$good = ['id' => 'free', 'name' => 'Marrakech centre-ville', 'city' => 'Marrakech', 'type' => 'autre', 'lat' => $L['mk-centre']['lat'], 'lng' => $L['mk-centre']['lng']];
$r = $price($pl('oz-centre'), $good); ok($r['total_c'] / 100 > 1000, 'Ouarzazate → texte libre Marrakech : ' . $r['total_c'] / 100 . ' MAD');
/* 3. paires de villes, dans les deux sens : prix identique ou voisin, km réalistes */
$min = ['oz-centre|mk-centre' => 150, 'ca-centre|mk-centre' => 200, 'fe-ville|mk-centre' => 400, 'es-medina|mk-centre' => 120, 'ag-centre|mk-centre' => 200, 'oz-centre|ag-centre' => 300, 'ca-centre|fe-ville' => 200];
foreach ($min as $k => $km0) { [$a, $b] = explode('|', $k);
    foreach ([[$a, $b], [$b, $a]] as [$x, $y]) { $r = $price($pl($x), $pl($y)); $km = $r['details']['km'];
        ok($km >= $km0 && $r['total_c'] / 100 >= 500, "$x → $y : $km km, " . $r['total_c'] / 100 . ' MAD'); } }
/* 4. coordonnées du navigateur falsifiées pour un lieu de la base : le serveur garde celles de la base */
$f = $pl('mk-centre'); $f['lat'] = $L['oz-centre']['lat']; $f['lng'] = $L['oz-centre']['lng'];
$r = $price($pl('oz-centre'), $f); ok($r['details']['to']['lat'] == $L['mk-centre']['lat'] && $r['details']['km'] > 150, 'coordonnées falsifiées ignorées : ' . $r['details']['km'] . ' km');
/* 5. deux villes différentes à quelques km : refusé (point mal résolu) */
$x = ['id' => 'free', 'name' => 'Mon riad', 'city' => 'Marrakech', 'type' => 'autre', 'lat' => $L['mk-centre']['lat'], 'lng' => $L['mk-centre']['lng']];
$y = $pl('oz-centre'); $y['id'] = 'oz-centre'; /* base : coordonnées imposées, donc trajet réel */
$r = $price($y, $x); ok($r['details']['km'] > 150, 'oz-centre → free Marrakech : ' . $r['details']['km'] . ' km');
echo $fail ? "\n$fail échec(s)\n" : "\nOK\n"; exit($fail ? 1 : 0);
