<?php
declare(strict_types=1);
/* Supplément « hôtels de luxe » sur les transferts : ajouté une fois par trajet quand le départ ou l'arrivée est un hôtel de la liste (admin : Transferts > Hôtels de luxe).
   Base SQLite jetable, sans réseau (distance_daily = 0). Uso: php admin/tests/lux_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$db = sys_get_temp_dir() . '/sv_lux_' . getmypid() . '.db';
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
$set = function (?array $lux) use ($conf0) { $c = $conf0; if ($lux !== null) $c['lux'] = $lux; doc_put('tarif', 'conf', $c, 't'); };
$mad = fn(array $r) => (int)round($r['total_c'] / 100);

/* 0. sans liste : rien ne change */
$set(null);
$b_fs = $mad($price($pl('rak'), $pl('mk-fourseasons'))); $b_rad = $mad($price($pl('rak'), $pl('mk-radisson'))); $b_city = $mad($price($pl('mk-fourseasons'), $pl('mk-radisson'), 'city'));
ok(transfer_info($L['rak']['lat'], $L['rak']['lng'], $L['mk-fourseasons']['lat'], $L['mk-fourseasons']['lng'])['lux'] === 0, "sans liste : aucun supplément (aéroport → Four Seasons $b_fs MAD)");

/* 1. Four Seasons dans la liste (point Google, à 450 m du point du catalogue ; lié au catalogue par 'ref') */
$fs = ['n' => 'Four Seasons Resort Marrakech', 'lat' => 31.6096, 'lng' => -8.0218, 'r' => 200, 'ref' => 'mk-fourseasons', 'on' => true];
$set(['on' => true, 'price' => 50, 'list' => [$fs]]);
$r = $price($pl('rak'), $pl('mk-fourseasons'));
ok($mad($r) === $b_fs + 50 && $r['details']['lux_c'] === 5000 && $r['details']['lux_n'] === 'Four Seasons Resort Marrakech', 'arrivée au Four Seasons (lieu du catalogue) : + 50 MAD, noté dans la réservation');
ok($mad($price($pl('mk-fourseasons'), $pl('rak'))) === $b_fs + 50, 'départ du Four Seasons : + 50 MAD aussi');
$r = $price($pl('rak'), $pl('mk-radisson'));
ok($mad($r) === $b_rad && !isset($r['details']['lux_c']), 'hôtel hors liste : prix inchangé, rien de noté');
ok($mad($price($pl('rak'), $pl('mk-fourseasons'), 'air', 'ret')) === 2 * ($b_fs + 50), 'aller-retour : le supplément compte sur chaque trajet');
ok($mad($price($pl('mk-fourseasons'), $pl('mk-radisson'), 'city')) === $b_city + 50, 'trajet en ville depuis le Four Seasons : + 50 MAD');

/* 2. point Google : même hôtel choisi dans Google (coordonnées Google), puis un voisin à 150 m et un autre à 600 m */
$ti = fn(float $la, float $ln) => transfer_info($L['rak']['lat'], $L['rak']['lng'], $la, $ln);
ok($ti(31.6096, -8.0218)['lux'] === 50 && $ti(31.6096, -8.0218)['lux_n'] === 'Four Seasons Resort Marrakech', 'point Google de l\'hôtel : supplément');
ok($ti(31.6096 + 0.00135, -8.0218)['lux'] === 50, 'à 150 m (dans le domaine) : supplément');
ok($ti(31.6096 + 0.0054, -8.0218 - 0.006)['lux'] === 0, 'à plus de 600 m des deux points : pas de supplément');

/* 3. deux hôtels de la liste aux deux bouts : compté une seule fois, le plus élevé */
$set(['on' => true, 'price' => 50, 'list' => [$fs, ['n' => 'La Mamounia', 'lat' => $L['mk-mamounia']['lat'], 'lng' => $L['mk-mamounia']['lng'], 'r' => 150, 'price' => 80]]]);
$r = $price($pl('mk-fourseasons'), $pl('mk-mamounia'), 'city');
ok($r['details']['lux_c'] === 8000 && $r['details']['lux_n'] === 'La Mamounia', 'Four Seasons → La Mamounia : un seul supplément, le plus élevé (80 MAD)');
ok(transfer_info($L['rak']['lat'], $L['rak']['lng'], $L['mk-mamounia']['lat'], $L['mk-mamounia']['lng'])['lux'] === 80, 'prix propre à un hôtel (80 MAD) au lieu du prix général');

/* 4. interrupteurs : un hôtel désactivé, puis toute la règle désactivée */
$set(['on' => true, 'price' => 50, 'list' => [['on' => false] + $fs]]);
ok($mad($price($pl('rak'), $pl('mk-fourseasons'))) === $b_fs, 'hôtel désactivé : prix inchangé');
$set(['on' => false, 'price' => 50, 'list' => [$fs]]);
ok($mad($price($pl('rak'), $pl('mk-fourseasons'))) === $b_fs, 'règle désactivée : prix inchangé');

/* 5. le supplément s'ajoute aussi à un trajet spécial et au court trajet en ville */
$c = $conf0; $c['special'] = [['from' => ['t' => 'place', 'v' => 'rak'], 'to' => ['t' => 'city', 'v' => 'Marrakech'], 'price' => 200, 'both' => true, 'on' => true]]; $c['lux'] = ['on' => true, 'price' => 50, 'list' => [$fs]];
doc_put('tarif', 'conf', $c, 't');
ok($mad($price($pl('rak'), $pl('mk-fourseasons'))) === 250 && $mad($price($pl('rak'), $pl('mk-radisson'))) === 200, 'trajet spécial 200 MAD : 250 MAD vers le Four Seasons, 200 MAD ailleurs');

/* 6. données abîmées ou hostiles dans la configuration : ignorées, jamais d'erreur ni de prix négatif */
$set(['on' => true, 'price' => -500, 'list' => ['x', ['n' => '', 'lat' => 31.6, 'lng' => -8], ['n' => 'Hors Maroc', 'lat' => 48.8, 'lng' => 2.3], ['n' => 'Prix fou', 'lat' => 31.6096, 'lng' => -8.0218, 'price' => -40, 'r' => 999999]]]);
$lx = tarif_conf()['lux'];
ok($lx['price'] === 50 && count($lx['list']) === 1 && $lx['list'][0]['price'] === null && $lx['list'][0]['r'] === 1000, 'lignes invalides écartées, prix et rayon bornés');
ok($ti(31.6096, -8.0218)['lux'] === 50, 'prix négatif remplacé par le prix général');
echo $fail ? "\n$fail échec(s)\n" : "\nOK\n"; exit($fail ? 1 : 0);
