<?php
declare(strict_types=1);
/* Trajets personnalisés : « Agadir » (ville) n'est jamais l'aéroport d'Agadir, ni l'inverse ; règles ville↔ville, ville↔aéroport ; qui peut changer quoi.
   Base SQLite jetable, sans réseau. Uso: php admin/tests/trajets_perso_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$db = sys_get_temp_dir() . '/sv_trp_' . getmypid() . '.db';
file_put_contents($conf, '<?php return ' . var_export(['dsn' => 'sqlite:' . $db, 'secret' => 't', 'admin_url' => 'http://127.0.0.1', 'public_url' => 'https://x.test/', 'distance_daily' => 0], true) . ';');
register_shutdown_function(function () use ($conf, $db) { @unlink($conf); @unlink($db); });
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis', 'notify', 'trajets'] as $f) if (is_file("$root/src/$f.php")) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = '127.0.0.1';
$fail = 0; function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema(); ensure_booking_schema();
$seed = json_decode(file_get_contents("$root/src/seed.json"), true);
foreach (['acc', 'exc', 'fleet', 'loc', 'tarif'] as $k) foreach ($seed[$k] ?? [] as $i => $d) { $id = $d['id']; unset($d['id']); $d['o'] = $i; doc_put($k, $id, $d, 'install'); }
$L = loc_base();
$c0 = doc_get('tarif', 'conf') ?? []; $c0['special'] = [];
doc_put('tarif', 'conf', $c0, 't');
$own = ['id' => 1, 'username' => 'm', 'role' => 'owner']; $gst = ['id' => 2, 'username' => 'k', 'role' => 'gestion'];
$price = fn(string $a, string $b) => special_fare(tarif_conf(), $L[$a]['lat'], $L[$a]['lng'], $L[$b]['lat'], $L[$b]['lng']);
$ess = array_keys(array_filter($L, fn($b) => $b['city'] === 'Essaouira' && $b['type'] !== 'air'))[0];
$agc = array_keys(array_filter($L, fn($b) => $b['city'] === 'Agadir' && $b['type'] !== 'air'))[0];

/* dir. : ajout par la direction */
ok(trp_do($own, 'add', ['fk' => 'city', 'fv' => 'Agadir', 'tk' => 'city', 'tv' => 'Essaouira', 'price' => '800', 'both' => '1']) === '', 'direction : Agadir ville ↔ Essaouira ville = 800');
ok(trp_do($own, 'add', ['fk' => 'air', 'fv' => 'aga', 'tk' => 'city', 'tv' => 'Essaouira', 'price' => '1000', 'both' => '1']) === '', 'direction : aéroport d\'Agadir ↔ Essaouira = 1000');
ok(trp_do($own, 'add', ['fk' => 'city', 'fv' => 'Agadir', 'tk' => 'city', 'tv' => 'Essaouira', 'price' => '900']) !== '', 'doublon refusé');
ok(trp_do($own, 'add', ['fk' => 'city', 'fv' => 'Agadir', 'tk' => 'city', 'tv' => 'Agadir', 'price' => '900']) !== '', 'même départ et arrivée refusé');
ok(trp_do($own, 'add', ['fk' => 'city', 'fv' => 'Nulle-part', 'tk' => 'city', 'tv' => 'Agadir', 'price' => '900']) !== '', 'ville inconnue refusée');

/* serveur : ville ≠ aéroport */
ok($price($agc, $ess) === 800, "point d'Agadir ville → Essaouira : 800");
ok($price('aga', $ess) === 1000, "aéroport d'Agadir → Essaouira : 1000, pas 800");
ok($price($ess, 'aga') === 1000 && $price($ess, $agc) === 800, 'sens inverse : mêmes prix');
ok($price('esu', $agc) === null, 'aéroport d\'Essaouira ↔ Agadir ville : aucune règle (ni 800 ni 1000)');

/* règle aéroport seul : la ville ne la prend pas */
doc_put('tarif', 'conf', ['special' => []] + (doc_get('tarif', 'conf') ?? []), 't');
trp_do($own, 'add', ['fk' => 'air', 'fv' => 'aga', 'tk' => 'city', 'tv' => 'Essaouira', 'price' => '1000']);
$c = doc_get('tarif', 'conf'); $c['special'] = array_values(array_filter($c['special'], fn($r) => $r['from']['t'] === 'place')); doc_put('tarif', 'conf', $c, 't');
ok($price($agc, $ess) === null, 'seule la règle aéroport existe : un départ en ville ne la prend pas');

/* droits */
$sig = trp_sig(trp_rules()[0]);
ok(str_contains(trp_do($gst, 'price', ['sig' => $sig, 'price' => '1100']), 'ne pouvez pas'), 'Coordination, interrupteur éteint : ne change pas le prix');
nt_meta_set('pxr_gestion', json_encode(['exc', 'att', 'acc', 'trf']));
ok(trp_do($gst, 'price', ['sig' => $sig, 'price' => '1100']) === '' && $price('aga', $ess) === 1100, 'Coordination, interrupteur allumé : change le prix');
ok(trp_do($gst, 'del', ['sig' => $sig]) !== '' && trp_do($gst, 'on', ['sig' => $sig]) !== '' && trp_do($gst, 'add', ['fk' => 'city', 'fv' => 'Fès', 'tk' => 'city', 'tv' => 'Rabat', 'price' => '500']) !== '' , 'Coordination ne retire, ne désactive, n\'ajoute rien, ne touche pas à l\'interrupteur');
nt_meta_set('pxr_gestion', json_encode(['exc', 'att', 'acc'])); ok(trp_can_price($gst) === false, 'interrupteur Transferts éteint : plus de droit');
ok(!trp_can_price(['role' => 'reception']) && !trp_can_price(['role' => 'driver']), 'autres rôles : aucun droit');

/* lieux précis anciens : conservés, prix intact, listés à part */
$c = doc_get('tarif', 'conf'); $c['special'][] = ['from' => ['t' => 'city', 'v' => 'Essaouira'], 'to' => ['t' => 'gid', 'v' => 'ChIJlxJY89bZsw0R0bBGBcF3FA4', 'n' => 'Le Domaine Limoune'], 'price' => 1500, 'both' => false, 'on' => true]; doc_put('tarif', 'conf', $c, 't');
$sp = array_values(array_filter(trp_rules(), fn($r) => trp_kind($r['to']) === 'precise'));
ok(count($sp) === 1 && $sp[0]['price'] === 1500, 'Limoune reste dans la liste, 1500 MAD, classé « lieu précis »');
trp_do($own, 'add', ['fk' => 'city', 'fv' => 'Fès', 'tk' => 'city', 'tv' => 'Rabat', 'price' => '500']);
ok(count(array_filter(trp_rules(), fn($r) => trp_kind($r['to']) === 'precise' && $r['price'] === 1500)) === 1, 'ajouter un trajet ne touche pas à Limoune');

echo $fail ? "\n$fail échec(s)\n" : "\nTout est bon\n"; exit($fail ? 1 : 0);
