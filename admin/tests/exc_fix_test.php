<?php
declare(strict_types=1);
/* Sortie privée à prix fixe : `p` pour 1 à `pn` personnes, puis `pe` par voyageur supplémentaire. Contrôlé côté serveur.
   Sans `pe`, le prix reste par personne (fiches d'avant). Uso: php admin/tests/exc_fix_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_ef_' . getmypid() . '.db';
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
q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_fix900_v1', 'test']);   // fiches de test : pas de passage automatique à 900 / 200
$d = date('Y-m-d', strtotime('+10 days'));
doc_put('exc', 'fixe', ['n' => 'Essaouira', 'p' => 900, 'pn' => 2, 'pe' => 200, 'g' => 350, 't' => 'exc'], 't');
doc_put('exc', 'seule', ['n' => 'Kik', 'p' => 900, 'pn' => 2, 'pe' => 150, 'max' => 6, 't' => 'exc'], 't');
doc_put('exc', 'avant', ['n' => 'Ourika', 'p' => 400, 'g' => 290, 't' => 'exc'], 't');
doc_put('exc', 'promo', ['n' => 'Ouzoud', 'p' => 900, 'pn' => 2, 'pe' => 200, 'g' => 350, 't' => 'exc', 'promo' => ['on' => true, 'pct' => 10, 'label' => '', 'from' => '', 'to' => '']], 't');
doc_put('exc', 'zero', ['n' => 'Tout compris', 'p' => 900, 'pn' => 4, 'pe' => 0, 't' => 'exc', 'max' => 4], 't');
$try = function (string $item, int $n, string $mode = '') use ($d) { try { return price_booking(['kind' => 'exc', 'item' => $item, 'd' => $d, 'n' => $n, 'mode' => $mode]); } catch (BookingError $e) { return $e; } };
$tot = function ($r) { return $r instanceof Throwable ? -1 : $r['total_c']; };
ok($tot($try('fixe', 1, 'priv')) === 90000, 'privée : 1 personne = 900 MAD');
ok($tot($try('fixe', 2, 'priv')) === 90000, 'privée : 2 personnes = 900 MAD');
ok($tot($try('fixe', 3, 'priv')) === 110000, 'privée : 3 personnes = 1 100 MAD');
$r = $try('fixe', 4, 'priv'); ok($tot($r) === 130000, 'privée : 4 personnes = 1 300 MAD');
ok(!($r instanceof Throwable) && ($r['details']['fixed'] ?? false) === true && $r['details']['incl'] === 2 && $r['details']['extra_n'] === 2 && (float)$r['details']['extra_price'] === 200.0, 'le détail garde personnes incluses, voyageurs en plus et leur prix');
ok($try('fixe', 5, 'priv') instanceof BookingError, 'privée : 5 personnes refusées (4 au maximum)');
ok($tot($try('fixe', 3, 'grp')) === 105000, 'en groupe : 3 personnes = 3 × 350, le prix fixe ne s\'applique pas');
ok($tot($try('fixe', 3)) === 105000, 'sans formule envoyée : en groupe par défaut');
ok($tot($try('seule', 2)) === 90000 && $tot($try('seule', 5)) === 135000, 'formule unique à prix fixe : 900 pour 2, 1 350 pour 5');
ok($tot($try('avant', 3, 'priv')) === 120000 && $tot($try('avant', 3, 'grp')) === 87000, 'fiche d\'avant (sans frais par voyageur) : toujours par personne');
ok($tot($try('promo', 2, 'priv')) === 81000 && $tot($try('promo', 4, 'priv')) === 117000, 'promotion de 10 % : sur le prix fixe et sur les voyageurs en plus');
ok($tot($try('zero', 4)) === 90000, 'frais à 0 : même prix jusqu\'au maximum');
/* le calendrier de prix (attractions) change le prix fixe du jour, pas les frais par voyageur */
doc_put('exc', 'vol', ['n' => 'Montgolfière', 'p' => 900, 'pn' => 2, 'pe' => 200, 't' => 'att'], 't');
doc_put('px', exc_px_key('vol', 'priv'), px_clean(['days' => [$d => 1000]]), 't');
ok($tot($try('vol', 3)) === 120000, 'prix du jour 1 000 : 3 personnes = 1 200 MAD');
/* migration du 28-12 : les fiches avec privée + groupe passent à 900 pour 1 à 2, puis 200 ; les autres ne bougent pas ; une seule fois */
doc_put('exc', 'ballon', ['n' => 'Montgolfière', 'p' => 1200, 'g' => 900, 't' => 'att'], 't');
q('DELETE FROM meta WHERE k=?', ['exc_fix900_v1']);
exc_fix900_migrate(true);
$a = doc_get('exc', 'avant'); $bl = doc_get('exc', 'ballon'); $fx = doc_get('exc', 'fixe'); $se = doc_get('exc', 'seule');
ok($a['p'] == 900 && $a['pn'] == 2 && $a['pe'] == 200 && $a['g'] == 290, 'migration : Ourika (400 par personne) passe à 900 / 2 / 200, groupe intact');
ok($bl['p'] == 900 && $bl['pe'] == 200 && $bl['g'] == 900, 'migration : montgolfière aussi');
ok($fx['pe'] == 200 && $se['pe'] == 150 && doc_get('exc', 'zero')['pe'] == 0, 'migration : fiches déjà réglées ou sans groupe non touchées');
$bak = json_decode((string)q('SELECT v FROM meta WHERE k=?', ['bak_exc_fix900'])->fetch()['v'], true);
ok(($bak['avant'] ?? 0) == 400 && ($bak['ballon'] ?? 0) == 1200 && !isset($bak['fixe'], $bak['seule']), 'migration : prix d\'avant gardés (Ourika 400, montgolfière 1 200)');
ok($tot($try('avant', 4, 'priv')) === 130000 && $tot($try('avant', 2, 'grp')) === 58000, 'après migration : privée 4 personnes = 1 300, groupe inchangé');
/* 29-12 : les attractions reprennent leur prix d'avant ; les excursions gardent 900 / 2 / 200 ; une fiche retouchée n'est pas écrasée */
doc_put('exc', 'show', ['n' => 'Chez Ali', 'p' => 950, 'pn' => 2, 'pe' => 200, 'g' => 550, 't' => 'att'], 't');   // retouchée par l'équipe après le passage à 900
q('UPDATE meta SET v=? WHERE k=?', [json_encode($bak + ['show' => 550]), 'bak_exc_fix900']);
exc_fix900_att_migrate(true);
$bl = doc_get('exc', 'ballon'); $a = doc_get('exc', 'avant'); $sh = doc_get('exc', 'show');
ok($bl['p'] == 1200 && !isset($bl['pn']) && !isset($bl['pe']) && $bl['g'] == 900, 'attraction : montgolfière revient à 1 200 par personne en privé, groupe 900');
ok($a['p'] == 900 && $a['pe'] == 200, 'excursion : Ourika garde 900 / 2 / 200');
ok($sh['p'] == 950 && $sh['pe'] == 200, 'attraction retouchée depuis : non écrasée');
ok($tot($try('ballon', 2, 'priv')) === 240000 && $tot($try('ballon', 2, 'grp')) === 180000, 'montgolfière : 2 personnes = 2 400 en privé, 1 800 en groupe');
$bl['p'] = 900; $bl['pn'] = 2; $bl['pe'] = 200; doc_put('exc', 'ballon', $bl, 't'); exc_fix900_att_migrate(true);
ok(doc_get('exc', 'ballon')['p'] == 900, 'une seule fois : un 900 remis à la main ensuite est respecté');
echo $fail ? "$fail échecs\n" : "OK\n"; exit($fail ? 1 : 0);
