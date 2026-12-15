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
/* 1. le bug : plus d'adresse libre. Tout « texte libre » (id free), même bien placé, est refusé : il faut un lieu du catalogue, de Google ou d'OSM */
foreach ([['Marrakech centre-ville', 'Ouarzazate', 'oz-centre'], ['Marrakech centre-ville', 'Marrakech', 'mk-centre']] as [$nm, $ct, $zid]) {
    $free = ['id' => 'free', 'name' => $nm, 'city' => $ct, 'type' => 'autre', 'lat' => $L[$zid]['lat'], 'lng' => $L[$zid]['lng']];
    try { $r = $price($pl('oz-centre'), $free); ok(false, "id free ($ct) accepté à " . $r['total_c'] / 100 . ' MAD'); } catch (BookingError $e) { ok(true, "id free ($ct) refusé"); }
}
/* 2. un identifiant inventé est refusé aussi */
try { $price($pl('oz-centre'), ['id' => 'zz', 'name' => 'X', 'city' => 'Marrakech', 'lat' => 31.6, 'lng' => -8.0]); ok(false, 'id inconnu accepté'); } catch (BookingError $e) { ok(true, 'id inconnu refusé'); }
/* 3. paires de villes, dans les deux sens : prix identique ou voisin, km réalistes */
$min = ['oz-centre|mk-centre' => 150, 'ca-centre|mk-centre' => 200, 'fe-ville|mk-centre' => 400, 'es-medina|mk-centre' => 120, 'ag-centre|mk-centre' => 200, 'oz-centre|ag-centre' => 300, 'ca-centre|fe-ville' => 200];
foreach ($min as $k => $km0) { [$a, $b] = explode('|', $k);
    foreach ([[$a, $b], [$b, $a]] as [$x, $y]) { $r = $price($pl($x), $pl($y)); $km = $r['details']['km'];
        ok($km >= $km0 && $r['total_c'] / 100 >= 500, "$x → $y : $km km, " . $r['total_c'] / 100 . ' MAD'); } }
/* 4. coordonnées du navigateur falsifiées pour un lieu de la base : le serveur garde celles de la base */
$f = $pl('mk-centre'); $f['lat'] = $L['oz-centre']['lat']; $f['lng'] = $L['oz-centre']['lng'];
$r = $price($pl('oz-centre'), $f); ok($r['details']['to']['lat'] == $L['mk-centre']['lat'] && $r['details']['km'] > 150, 'coordonnées falsifiées ignorées : ' . $r['details']['km'] . ' km');
/* 6. TOUTES les paires de lieux de la base, dans les deux sens, en choisissant dans la liste :
      aucun refus injustifié, et jamais un prix « de ville » (< 300 MAD) entre deux villes éloignées de plus de 100 km à vol d'oiseau. */
$ids = array_keys($L); $n = 0; $bad = [];
foreach ($ids as $a) foreach ($ids as $b) { if ($a === $b) continue; $fa = $L[$a]; $fb = $L[$b];
    $raw = haversine_km([$fa['lat'], $fa['lng']], [$fb['lat'], $fb['lng']]) / 1.3; if ($fa['city'] === $fb['city']) continue;
    foreach ([[$pl($a), $pl($b)]] as [$x, $y]) {
        try { $r = $price($x, $y); $n++; if ($raw > 100 && $r['total_c'] / 100 < 300) $bad[] = "{$a}→{$b} " . $r['total_c'] / 100; }
        catch (BookingError $e) { if ($raw > 15 && !str_contains($e->getMessage(), 'trop long')) $bad[] = "{$a}→{$b} refusé : " . $e->getMessage(); } } }
ok(!$bad, "$n trajets entre villes testés" . ($bad ? ' ; anormaux : ' . implode(' | ', array_slice($bad, 0, 8)) : ''));
/* 7. le garde-fou lui-même */
$s = transfer_sanity(['lat' => 30.92, 'lng' => -6.89, 'name' => 'A'], ['lat' => 31.63, 'lng' => -7.98, 'name' => 'B'], 3, 130, 7.7, 1.0);
ok($s['reject'] !== null, 'distance 3 km pour 140 km de ligne droite : refusé');
$s = transfer_sanity(['lat' => 30.92, 'lng' => -6.89, 'name' => 'A'], ['lat' => 31.63, 'lng' => -7.98, 'name' => 'B'], 170, 300, 7.7, 1.0);
ok($s['reject'] !== null, 'prix 300 MAD pour 170 km : refusé');
$s = transfer_sanity(['lat' => 30.92, 'lng' => -6.89, 'name' => 'A'], ['lat' => 31.63, 'lng' => -7.98, 'name' => 'B'], 170, 1000, 7.7, 1.0);
ok($s['reject'] === null && $s['alerts'], 'prix bas mais plausible : créé avec alerte rouge');
echo $fail ? "\n$fail échec(s)\n" : "\nOK\n"; exit($fail ? 1 : 0);
