<?php
declare(strict_types=1);
/* Courbe de prix unique des transferts (remplace tranches et prix au km).
   Base SQLite jetable, sans réseau (distance_daily = 0). Uso: php admin/tests/curve_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$db = sys_get_temp_dir() . '/sv_curve_' . getmypid() . '.db';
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
$price = function (array $f, array $t, string $kind = 'air', string $trip = 'one') use ($veh, $day) {
    $in = ['kind' => 'transfer', 'tkind' => $kind, 'from' => $f, 'to' => $t, 'd' => $day, 't' => '10:00', 'n' => 2, 'vehicle' => $veh, 'trip' => $trip];
    if ($trip === 'ret') $in += ['rd' => gmdate('Y-m-d', time() + 22 * 86400), 'rt' => '10:00'];
    return price_booking($in);
};
$L = loc_base();
$pl = fn(string $id) => ['id' => $id, 'name' => $L[$id]['name'], 'city' => $L[$id]['city'], 'type' => $L[$id]['type'], 'lat' => $L[$id]['lat'], 'lng' => $L[$id]['lng']];
$conf0 = doc_get('tarif', 'conf') ?? [];
$set = function (?array $cv) use ($conf0) { $c = $conf0; unset($c['curve']); if ($cv !== null) $c['curve'] = $cv; doc_put('tarif', 'conf', $c, 't'); };
$mad = fn(array $r) => (int)round($r['total_c'] / 100);
$cv = curve_conf(null);

/* 1. la formule : (km, aéroport, facteur ville, coefficient véhicule) => prix. Les mêmes cas sont dans tests/curve-parity.js (transfer.js). */
foreach ([[4, true, 1.0, 1.0, 190], [4, false, 1.0, 1.0, 140], [8, true, 1.0, 1.28, 245], [30, true, 1.0, 1.0, 335], [33, false, 1.0, 1.0, 360], [63, false, 1.0, 1.85, 1065], [185, false, 1.0, 1.0, 1335], [230, false, 1.0, 2.15, 3420], [525, false, 1.0, 1.0, 3145], [550, false, 1.1, 1.28, 4600], [1000, false, 1.0, 1.0, 5385]] as [$km, $air, $rf, $m, $want])
    ok(curve_price($cv, (float)$km, $air, $rf, $m) === $want, "$km km ×$m (ville ×$rf) = $want MAD");
ok(curve_price($cv, 1000.0, false, 1.0, 1.0) > curve_price($cv, 999.0, false, 1.0, 1.0) - 1, 'courbe croissante');
$prev = 0; $bad = 0; for ($k = 1; $k <= 1500; $k++) { $p = curve_price($cv, (float)$k, false, 1.0, 1.0); if ($p < $prev) $bad++; $prev = $p; }
ok($bad === 0, 'jamais de baisse quand la distance augmente (pas de saut entre tranches)');
$bad = 0; for ($k = 1; $k <= 1500; $k += 7) { $a = curve_price($cv, (float)$k, false, 1.0, 1.0); foreach ([1.28, 1.85, 2.15] as $i => $m) { $b = curve_price($cv, (float)$k, false, 1.0, $m); if ($b < $a) $bad++; } if (curve_price($cv, (float)$k, false, 1.0, 2.15) < curve_price($cv, (float)$k, false, 1.0, 1.85)) $bad++; }
ok($bad === 0, 'le 4x4 n\'est jamais moins cher que le van premium, ni le van que la berline');

/* 1b. minimum : un prix fixe (court trajet, trajet spécial) ne passe jamais sous 140 ; 0 = véhicule non proposé reste 0 ; courbe éteinte : prix fixe tel quel */
$v0 = ['id' => 'berline'];
ok(transfer_leg_price([], $v0, 3, false, 7.7, 50, 1.0, $cv, false, 7.7) === 140 && transfer_leg_price([], $v0, 3, false, 7.7, 50, 1.0, $cv, true, 7.7) === 190, 'court trajet à 50 MAD : 140 MAD, 190 MAD avec un aéroport');
ok(transfer_leg_price([], $v0, 3, false, 7.7, 80, 1.0, $cv, false, 7.7) === 140 && transfer_leg_price([], $v0, 3, false, 7.7, 300, 1.0, $cv, false, 7.7) === 300, 'prix fixe 80 → 140 ; 300 reste 300');
ok(transfer_leg_price([], $v0, 3, false, 7.7, 0, 1.0, $cv, false, 7.7) === 0, 'véhicule non proposé : reste 0');
ok(transfer_leg_price([], $v0, 3, false, 7.7, 50, 1.0, ['on' => false] + $cv, false, 7.7) === 50, 'courbe éteinte : ancien prix fixe');

/* 2. configuration : valeurs absurdes ignorées, « on » éteint la courbe */
ok(curve_conf(['b' => 'abc', 'e' => 5, 'min' => -3])['b'] === 65.0 && curve_conf(['e' => 5])['e'] === 0.85 && curve_conf(['min' => -3])['min'] === 140, 'valeurs hors limites : retour à la valeur de base');
ok(curve_conf(null)['amin'] === 190 && curve_conf(null)['min'] === 140, 'minimums : 140, 190 avec aéroport');
ok(curve_conf(['on' => 'off'])['on'] === false && curve_conf(null)['on'] === true, 'interrupteur : par défaut allumée');

/* 3. de bout en bout : prix d'une réservation (berline) */
$set(null);
$cc = $conf0; unset($cc['curve']); $cc['short_price'] = 50; $cc['short_on'] = 'on'; doc_put('tarif', 'conf', $cc, 't');
$sh = $mad($price($pl('mk-fourseasons'), $pl('mk-radisson'), 'city'));
ok($sh >= 140, "trajet de ville de 2-3 km avec tarif court à 50 MAD : $sh MAD (au moins 140)");
$set(null);
ok($mad($price($pl('rak'), $pl('mk-fourseasons'))) === 190, 'aéroport → Four Seasons : 190 MAD (minimum aéroport)');
ok($mad($price($pl('rak'), $pl('cmn'))) === 1590, 'aéroport RAK → aéroport Casablanca : 1 590 MAD (avant : 1 355)');
ok($mad($price($pl('rak'), $pl('mk-fourseasons'), 'air', 'ret')) === 380, 'aller-retour = deux fois le trajet');
ok($mad($price($pl('mk-fourseasons'), $pl('mk-royalmansour'), 'city')) === 140, 'hôtel → hôtel (même près de l\'aéroport) : 140 MAD, pas 190');
ok($mad($price($pl('mk-royalmansour'), $pl('rak'))) === 190 && $mad($price($pl('rak'), $pl('mk-royalmansour'))) === 190, 'avec l\'aéroport (dans les deux sens) : 190 MAD');
$set(['on' => false]);
ok($mad($price($pl('rak'), $pl('cmn'))) === 1355, 'courbe éteinte : les anciens tarifs reviennent (aéroport RAK → CMN : 1 355 MAD)');
$set(['b' => 100, 'm' => ['berline' => 1.0]]);
ok($mad($price($pl('rak'), $pl('cmn'))) > 1590, 'la base se règle dans doc tarif/conf (clé curve)');
$set(null);

echo $fail ? "\n$fail ECHEC(S)\n" : "\nOK\n"; exit($fail ? 1 : 0);
