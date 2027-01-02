<?php
declare(strict_types=1);
/* Offres flash : validation, meilleure remise, séjour nuit par nuit, excursion, droits. Uso: php admin/tests/flash_test.php (SQLite temporal; falla si admin/config.local.php existe). */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_fl_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret', 'rate_limit_off' => true, 'public_url' => 'https://saborvoyage.example', 'admin_url' => 'https://admin.example', 'payments' => ['gateway' => 'payzone', 'ip_hourly' => 1000, 'ip_pending_acc' => 50, 'payzone' => ['paywall_url' => 'https://paywall.example/pay', 'merchant_account' => 'FAKE', 'paywall_secret' => 'x', 'notification_key' => 'y']]], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify', 'stats'] as $f) require "$root/src/$f.php";
function flash_test_live(string $id): array { $o = doc_get('flash', $id); $o['until'] = '2099-12-31T23:59'; doc_put('flash', $id, $o, 'test'); return $o; }   /* les offres réelles finissent : le test ne dépend pas de la date du jour */
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema(); ensure_booking_schema();
$t = today_ma(); $d1 = ics_add_days($t, 10); $d3 = ics_add_days($t, 12);
/* validation */
[$o, $e] = flash_clean(['cat' => 'acc', 'item' => 'villa', 'unit' => 'u1', 'from' => $d1, 'to' => $d3, 'mode' => 'pct', 'v' => 20, 'on' => 1]);
ok($o !== null && $o['v'] == 20.0 && $o['timer'] === false, 'offre valide acceptée');
ok(flash_clean(['cat' => 'acc', 'item' => 'villa', 'from' => $d3, 'to' => $d1, 'mode' => 'pct', 'v' => 20])[1] !== null, 'dates à l\'envers refusées');
ok(flash_clean(['cat' => 'acc', 'item' => 'villa', 'from' => $d1, 'to' => $d3, 'mode' => 'pct', 'v' => 95])[1] !== null, 'plus de 80 % refusé');
ok(flash_clean(['cat' => 'acc', 'from' => $d1, 'to' => $d3, 'mode' => 'pct', 'v' => 20])[1] !== null, 'logement sans service refusé');
ok(flash_clean(['cat' => 'trf', 'from' => $d1, 'to' => $d3, 'mode' => 'fix', 'v' => 50])[1] !== null, 'prix fixe refusé pour un transfert');
ok(flash_clean(['cat' => 'acc', 'item' => 'villa', 'from' => $d1, 'to' => $d3, 'mode' => 'pct', 'v' => 20, 'timer' => 1, 'until' => 'nimporte'])[1] !== null, 'compte à rebours sans date refusé');
ok(flash_clean(['cat' => 'x', 'from' => $d1, 'to' => $d3, 'mode' => 'pct', 'v' => 20])[1] !== null, 'catégorie inconnue refusée');
ok(flash_clean(['cat' => 'chauf', 'item' => 'zz', 'from' => $d1, 'to' => $d3, 'mode' => 'pct', 'v' => 10])[0]['item'] === '', 'voiture : pas de service précis');
/* meilleure remise, sans cumul */
$A = ['id' => 'a', 'cat' => 'acc', 'item' => 'villa', 'unit' => '', 'from' => $d1, 'to' => $d3, 'mode' => 'pct', 'v' => 20.0, 'timer' => false, 'until' => '', 'on' => true];
$B = ['id' => 'b', 'cat' => 'acc', 'item' => 'villa', 'unit' => 'u1', 'from' => $d1, 'to' => $d1, 'mode' => 'fix', 'v' => 300.0, 'timer' => false, 'until' => '', 'on' => true];
$off = ['id' => 'c', 'on' => false] + $A;
ok(flash_best('acc', 'villa', 'u1', $d1, 500.0, [$A, $B])['id'] === 'b', 'prix fixe 300 sur 500 = 40 % : bat 20 %');
ok(flash_best('acc', 'villa', 'u1', $d3, 500.0, [$A, $B])['id'] === 'a', 'hors période de B, A s\'applique');
ok(flash_best('acc', 'villa', 'u2', $d1, 500.0, [$A, $B])['id'] === 'a', 'B ne vaut que pour l\'appartement u1');
ok(flash_best('acc', 'autre', 'u1', $d1, 500.0, [$A, $B]) === null, 'autre logement : rien');
ok(flash_best('acc', 'villa', 'u1', $d1, 500.0, [$off]) === null, 'offre désactivée : rien');
ok(flash_best('acc', 'villa', 'u1', ics_add_days($d3, 1), 500.0, [$A]) === null, 'après la période : rien');
ok(flash_best('acc', 'villa', 'u1', $d1, 200.0, [$B]) === null, 'prix fixe au-dessus du prix de base : aucune remise');
/* nuits minimum et nombre de personnes */
$M = ['id' => 'm', 'cat' => 'acc', 'item' => 'coral', 'unit' => 'u1', 'from' => $d1, 'to' => $d3, 'mode' => 'fix', 'v' => 500, 'on' => true, 'min' => 2, 'pax' => 5, 'tr' => true];
ok(flash_best('acc', 'coral', 'u1', $d1, 650.0, [$M], null, 1, 2) === null, 'séjour d\'1 nuit : pas d\'offre (2 nuits minimum)');
ok(flash_best('acc', 'coral', 'u1', $d1, 650.0, [$M], null, 2, 5)['id'] === 'm', '2 nuits, 5 personnes : offre');
ok(flash_best('acc', 'coral', 'u1', $d1, 650.0, [$M], null, 2, 6) === null, '6 personnes : pas d\'offre');
$r = flash_stay(['total_c' => 130000, 'nights_c' => [65000, 65000], 'why' => []], 'coral', 'u1', $d1, [$M], 4);
ok($r['total_c'] === 100000 && $r['flash_tr'] === true, 'séjour de 2 nuits à 500 : 1000 MAD, transferts notés');
[$o, $e] = flash_clean(['cat' => 'acc', 'item' => 'coral', 'unit' => 'u1', 'from' => $d1, 'to' => $d3, 'mode' => 'fix', 'v' => 500, 'min' => 2, 'pax' => 5, 'tr' => 1, 'web' => 1, 'img' => 'img/flash-coralia.jpg', 'on' => 1]);
ok($o && $o['min'] === 2 && $o['pax'] === 5 && $o['tr'] && $o['web'], 'flash_clean garde min, pax, transferts, web');
[$o, $e] = flash_clean(['cat' => 'acc', 'item' => 'coral', 'from' => $d1, 'to' => $d3, 'v' => 10, 'img' => '../x.jpg']);
ok($o === null, 'image avec « .. » refusée');
/* compte à rebours */
$past = ['timer' => true, 'until' => '2020-01-01T10:00'] + $A; $fut = ['timer' => true, 'until' => '2099-01-01T10:00'] + $A;
ok(!flash_live($past) && flash_live($fut), 'compte à rebours : fini = fermé, à venir = ouvert');
ok(flash_best('acc', 'villa', 'u1', $d1, 500.0, [$past]) === null, 'vente finie : le serveur ne remise plus');
/* séjour : 3 nuits, la 1re à -300 fixe, les autres -20 % */
$stay = ['total_c' => 150000, 'nights_c' => [50000, 50000, 50000], 'why' => []];
$r = flash_stay($stay, 'villa', 'u1', $d1, [$A, $B]);
ok($r['nights_c'] === [30000, 40000, 40000] && $r['total_c'] === 110000, 'séjour nuit par nuit : 300 + 400 + 400');
ok(count($r['flash']) === 3, 'trois nuits marquées');
/* transfert et chauffeur */
[$c1, $o1] = flash_total('trf', 'v1', $d1, 10000, [['id' => 't', 'cat' => 'trf', 'item' => '', 'unit' => '', 'from' => $d1, 'to' => $d3, 'mode' => 'pct', 'v' => 15.0, 'timer' => false, 'until' => '', 'on' => true]]);
ok($c1 === 8500 && $o1 !== null, 'transfert -15 %');
[$c2] = flash_total('trf', 'v1', ics_add_days($d3, 5), 10000, []); ok($c2 === 10000, 'sans offre : prix intact');
/* excursion : même règle que la promotion fixe, la plus forte gagne */
doc_put('exc', 'quad', ['n' => 'Quad', 'p' => 400, 'promo' => ['on' => true, 'pct' => 10, 'from' => '', 'to' => '']], 'test');
doc_put('flash', 'fx', ['cat' => 'exc', 'item' => 'quad', 'unit' => '', 'from' => $d1, 'to' => $d3, 'mode' => 'pct', 'v' => 25, 'timer' => false, 'until' => '', 'label' => '', 'on' => true, 'o' => 1], 'test');
$x = doc_get('exc', 'quad') + ['id' => 'quad'];
$e = exc_price($x, $t, '', $d1);
ok($e['price_c'] === 30000 && ($e['flash'] ?? '') === 'fx', 'excursion : flash 25 % bat promo 10 %');
$e = exc_price($x, $t, '', ics_add_days($d3, 3));
ok($e['price_c'] === 36000 && !isset($e['flash']), 'hors période : promo 10 % seule');
$e = exc_price($x, $t, '', '');
ok($e['price_c'] === 36000, 'sans date : pas d\'offre flash');
/* catalogue public */
$pub = flash_public();
ok(count($pub) === 1 && $pub[0]['id'] === 'fx' && !isset($pub[0]['on']) && !isset($pub[0]['o']), 'catalogue : offre publique sans champs internes');
/* droits */
ok(flash_can(['role' => 'owner']) && flash_can(['role' => 'manager']), 'direction autorisée');
ok(!flash_can(['role' => 'reception']) && !flash_can(['role' => 'driver']) && !flash_can(['role' => 'support']) && !flash_can([]), 'réception, chauffeur, soutien : refusés');
/* offre réelle Coralia : créée une seule fois, ensuite respectée */
if (doc_get('acc', 'coralia') === null) { doc_put('acc', 'coralia', ['name' => 'Coralia', 'units' => [['id' => 'u1', 'n' => 'Coralia', 'p' => 650]]], 'test'); }
doc_del('flash', 'coralia-2027'); q('DELETE FROM meta WHERE k=?', ['flash_coralia']);
flash_coralia_run();
$c = doc_get('flash', 'coralia-2027');
ok($c && (float)$c['v'] === 500.0 && $c['min'] === 2 && $c['pax'] === 5 && $c['tr'] && $c['web'] && $c['timer'] && $c['until'] === '2026-12-31T23:59', 'migration : offre Coralia créée');
$c = flash_test_live('coralia-2027');
$st = ['total_c' => 195000, 'nights_c' => [65000, 65000, 65000], 'why' => []];
$r = flash_stay($st, 'coralia', 'u1', '2027-02-10', [$c + ['id' => 'coralia-2027']], 3);
ok($r['total_c'] === 150000, '3 nuits à 650 → 3 × 500 = 1 500 MAD');
$r = flash_stay(['total_c' => 65000, 'nights_c' => [65000], 'why' => []], 'coralia', 'u1', '2027-02-10', [$c + ['id' => 'coralia-2027']], 1);
ok($r['total_c'] === 65000, '1 nuit : prix normal');
doc_del('flash', 'coralia-2027'); flash_coralia_run();
ok(doc_get('flash', 'coralia-2027') === null, 'une seule fois : supprimée ensuite, elle ne revient pas');
q('DELETE FROM meta WHERE k=?', ['flash_coralia']); flash_coralia_run(); $c0 = doc_get('flash', 'coralia-2027');   // ancienne offre sans la mention : la migration l'ajoute une fois
doc_put('flash', 'coralia-2027', ['fam' => false] + $c0 + ['fam' => false], 'test'); q('DELETE FROM meta WHERE k=?', ['flash_coralia_fam']);
flash_coralia_fam_run();
ok(!empty(doc_get('flash', 'coralia-2027')['fam']), 'migration : mention familles et couples mariés ajoutée');
flash_test_live('coralia-2027');
$r = flash_stay(['total_c' => 130000, 'nights_c' => [65000, 65000], 'why' => []], 'coralia', 'u1', '2027-02-10', [doc_get('flash', 'coralia-2027') + ['id' => 'coralia-2027']], 2);
ok($r['flash_fam'] === true && $r['flash_tr'] === true, 'le séjour porte les conditions (familles, transferts)');
doc_put('flash', 'coralia-2027', ['img' => 'img/flash-coralia.jpg'] + doc_get('flash', 'coralia-2027'), 'test'); q('DELETE FROM meta WHERE k=?', ['flash_coralia_img']);
flash_coralia_img_run();
ok(doc_get('flash', 'coralia-2027')['img'] === 'img/flash-coralia-chambre.jpg', 'migration : photo de l\'appartement');
doc_del('flash', 'coralia-2027');
/* offre non cumulable et réservée aux familles : le serveur applique, la web n'a pas le dernier mot */
q('DELETE FROM meta WHERE k=?', ['flash_coralia']); doc_del('flash', 'coralia-2027'); flash_coralia_run();
$cc = flash_test_live('coralia-2027'); ok(!empty($cc['np']) && !empty($cc['fam']), 'offre Coralia : non cumulable et familles');
try { $pp = price_booking(['kind' => 'acc', 'item' => 'coralia', 'unit' => 'u1', 'a' => '2027-02-10', 'b' => '2027-02-12', 'n' => 3]);
  ok($pp['total_c'] === 100000 && !empty($pp['details']['flash_nopromo']) && !empty($pp['details']['flash_fam']), '2 nuits : 1 000 MAD, non cumulable, familles');
  $p1 = price_booking(['kind' => 'acc', 'item' => 'coralia', 'unit' => 'u1', 'a' => '2027-02-10', 'b' => '2027-02-11', 'n' => 3]);
  ok(empty($p1['details']['flash_nopromo']) && empty($p1['details']['flash']),  '1 nuit : prix normal, sans l\'offre');
  $p6 = price_booking(['kind' => 'acc', 'item' => 'coralia', 'unit' => 'u1', 'a' => '2027-02-10', 'b' => '2027-02-12', 'n' => 6]);
  ok(empty($p6['details']['flash']) && empty($p6['details']['flash_nopromo']), '6 personnes : prix normal, sans l\'offre');
} catch (Throwable $e) { ok(false, 'price_booking Coralia : ' . $e->getMessage()); }
$thrown = ''; try { promo_api_check(['code' => 'ABCDEFGH', 'kind' => 'acc', 'item' => 'coralia', 'unit' => 'u1', 'a' => '2027-02-10', 'b' => '2027-02-12', 'n' => 2]); } catch (BookingError $e) { $thrown = (string)($e->extra['code'] ?? ''); }
ok($thrown === 'promo_flash', 'le code promo est refusé sur l\'offre non cumulable (même un code partenaire)');
$base = ['kind' => 'acc', 'item' => 'coralia', 'unit' => 'u1', 'a' => '2027-02-10', 'b' => '2027-02-12', 'n' => 2, 'pay' => 'full', 'accepted' => true, 'customer' => ['name' => 'Test Test', 'email' => 'flash@example.com', 'phone' => '+212600000000'], 'el' => 60000, 'website' => '', 'lang' => 'fr'];
foreach (['fam' => $base, 'promo_flash' => $base + ['fam_ok' => 1, 'promo' => 'ZZZZ9999AAAA']] as $want => $inp) {
    $got = ''; try { booking_create($inp); $got = 'ok'; } catch (BookingError $e) { $got = (string)($e->extra['code'] ?? $e->getMessage()); }
    ok($got === $want, 'réservation : ' . $want . ' refusé par le serveur (obtenu : ' . $got . ')');
}
doc_del('flash', 'coralia-2027');
/* montgolfière : un seul prix (1 200), offre à 550 jusqu'au 2 janvier, première de la liste ; l'ancienne fiche est sauvegardée */
doc_put('exc', 'montgolfiere-agafay', ['id' => 'montgolfiere-agafay', 'n' => 'Montgolfière', 't' => 'att', 'p' => 1200, 'g' => 900, 'o' => 11], 'test');
q('DELETE FROM meta WHERE k=?', ['flash_globo']); doc_del('flash', 'globo-2027'); flash_globo_run();
$gx = doc_get('exc', 'montgolfiere-agafay'); $gf = doc_get('flash', 'globo-2027');
ok($gx && (float)$gx['g'] === 0.0 && (float)$gx['p'] === 1200.0 && (int)$gx['o'] === -1, 'montgolfière : sans formule groupe/privée, première');
ok($gf && (float)$gf['v'] === 550.0 && $gf['until'] === '2027-01-02T23:59' && $gf['to'] === '2027-01-02', 'offre flash montgolfière créée');
flash_test_live('globo-2027');
$r = exc_price($gx, '2026-12-31', '', '2027-01-01'); ok($r['price_c'] === 55000 && ($r['flash'] ?? '') === 'globo-2027', 'le serveur facture 550 MAD pendant l\'offre');
$r = exc_price($gx, '2026-12-31', '', '2027-01-03'); ok($r['price_c'] === 120000, 'après le 2 janvier : 1 200 MAD');
flash_globo_run(); ok((float)doc_get('exc', 'montgolfiere-agafay')['g'] === 0.0, 'migration une seule fois');
doc_del('flash', 'globo-2027');
echo $fail ? "\n$fail échec(s)\n" : "\nTout est bon.\n"; exit($fail ? 1 : 0);
