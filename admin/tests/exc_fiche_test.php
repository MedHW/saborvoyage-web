<?php
declare(strict_types=1);
/* Nouvelle fiche d'excursion : la migration ne remplit que les champs vides, sans toucher aux prix. Uso: php admin/tests/exc_fiche_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_fi_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret'], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema();
foreach (['docs', 'meta'] as $t) { try { db()->exec("DELETE FROM $t"); } catch (Throwable $e) {} }
db()->exec('CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL)');
doc_put('exc', 'ouzoud', ['n' => 'Ouzoud', 'p' => 777, 't' => 'exc', 'o' => 1, 'promo' => ['on' => true, 'pct' => 20]], 't');
doc_put('exc', 'essaouira', ['n' => 'Essaouira', 'p' => 430, 't' => 'exc', 'o' => 2, 'hl' => "Ma ligne"], 't');
doc_put('exc', 'quad-palmeraie', ['n' => 'Quad', 'p' => 450, 't' => 'att', 'o' => 3], 't');
exc_fiche_migrate();
$o = doc_get('exc', 'ouzoud');
ok(str_contains($o['hl'] ?? '', 'Les plus hautes chutes') && str_contains($o['take'] ?? '', 'Eau') && ($o['geo'] ?? '') === '32.0147, -6.7189', 'Ouzoud : points forts, à emporter et carte remplis');
ok(($o['p'] ?? 0) === 777 && ($o['promo']['pct'] ?? 0) === 20 && ($o['o'] ?? 0) === 1, 'prix, offre et ordre intacts');
ok(doc_get('exc', 'essaouira')['hl'] === 'Ma ligne', 'texte déjà écrit par l\'équipe conservé');
ok(!isset(doc_get('exc', 'quad-palmeraie')['geo']), 'pas de carte pour une attraction');
ok((bool)q('SELECT 1 FROM meta WHERE k=?', ['exc_fiche_1231'])->fetch(), 'marqueur posé');
doc_put('exc', 'agafay', ['n' => 'Agafay', 'p' => 380, 't' => 'exc', 'o' => 4], 't');
doc_put('exc', 'kik', ['n' => 'Kik', 'p' => 400, 't' => 'exc', 'o' => 5, 'more' => 'Mon texte'], 't');
doc_put('exc', 'trois-vallees', ['n' => 'TV', 'p' => 700, 't' => 'exc', 'o' => 6], 't');
exc_more_migrate();
ok(str_contains(doc_get('exc', 'agafay')['more'] ?? '', 'quarante minutes') && (doc_get('exc', 'agafay')['p'] ?? 0) === 380, 'description ajoutée sans toucher au prix');
ok((doc_get('exc', 'kik')['more'] ?? '') === 'Mon texte', 'description écrite par l\'équipe conservée');
ok(!isset(doc_get('exc', 'trois-vallees')['more']), 'Trois Vallées non concernée');
$g = 'Transport aller-retour climatisé, chauffeur, guide local.';
doc_put('exc', 'ourika', ['n' => 'O', 'p' => 430, 't' => 'exc', 'o' => 7, 'inc' => $g], 't');
doc_put('exc', 'aitbenhaddou', ['n' => 'A', 'p' => 380, 't' => 'exc', 'o' => 8, 'inc' => 'Texte corrigé à la main'], 't');
doc_put('exc', 'trois-vallees', ['n' => 'TV', 'p' => 700, 't' => 'exc', 'o' => 6, 'inc' => $g, 'ninc' => 'Déjeuner, boissons et pourboires.'], 't');
doc_put('exc', 'chefchaouen', ['n' => 'C', 'p' => 380, 't' => 'exc', 'o' => 9, 'inc' => $g], 't');
doc_put('exc', 'essaouira', ['n' => 'E', 'p' => 430, 't' => 'exc', 'o' => 10, 'inc' => $g, 'ninc' => 'Pourboires'], 't');
exc_lunch_migrate();
ok(str_ends_with(doc_get('exc', 'ourika')['inc'], 'guide local et déjeuner.') && (doc_get('exc', 'ourika')['p'] ?? 0) === 430, 'Ourika : déjeuner compris, prix intact');
ok(doc_get('exc', 'aitbenhaddou')['inc'] === 'Texte corrigé à la main', 'texte corrigé à la main conservé');
ok(str_ends_with(doc_get('exc', 'trois-vallees')['inc'], 'et déjeuner.') && doc_get('exc', 'trois-vallees')['ninc'] === 'Boissons et pourboires.', 'Trois Vallées : déjeuner compris, retiré du non compris');
ok((doc_get('exc', 'chefchaouen')['ninc'] ?? '') === 'Déjeuner' && doc_get('exc', 'essaouira')['ninc'] === 'Pourboires', 'Chefchaouen : déjeuner non compris ; texte existant d\'Essaouira conservé');
echo $fail ? "\n$fail échec(s)\n" : "\nTout est bon.\n";
exit($fail ? 1 : 0);
