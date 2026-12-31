<?php
declare(strict_types=1);
/* 31-12 : contenu descriptif de Trois Vallées, Cooking class et Merzouga ; ne remplace jamais un texte écrit par l'équipe.
   Uso: php admin/tests/exc_content_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_ct_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret'], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema();
foreach (['docs', 'meta'] as $t) { try { db()->exec("DELETE FROM $t"); } catch (Throwable $e) {} }
db()->exec('CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL)');
q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_prices_1231', 'test']);
doc_put('exc', 'trois-vallees', ['n' => 'TV', 'p' => 700, 't' => 'exc', 's' => "Trois vallées de l'Atlas, villages berbères et grands paysages, en une journée depuis Marrakech.", 'prog' => [['8 h', 'Départ de Marrakech']], 'take' => 'Ecrit par l\'équipe'], 't');
doc_put('exc', 'cooking-class', ['n' => 'CC', 'p' => 500, 't' => 'att', 's' => 'Texte écrit par Badr', 'inc' => "Atelier, ingrédients, thé à la menthe et repas."], 't');
doc_put('exc', 'merzouga', ['n' => 'M', 'p' => 1800, 't' => 'exc'], 't');
exc_content_migrate();
$t = doc_get('exc', 'trois-vallees'); $c = doc_get('exc', 'cooking-class'); $m = doc_get('exc', 'merzouga');
ok(count($t['prog']) === 5 && strpos($t['s'], 'de vallée en vallée') !== false && strpos($t['ninc'], 'pourboires') !== false, 'Trois Vallées : présentation, 5 étapes, non compris');
ok($t['take'] === "Ecrit par l'équipe", 'Trois Vallées : le « à emporter » écrit par l\'équipe est gardé');
ok($c['s'] === 'Texte écrit par Badr' && strpos($c['inc'], "\n") !== false && $c['know'] === "Jusqu'à 12 personnes par atelier", 'Cooking class : texte de l\'équipe gardé, inclus et bon à savoir ajoutés');
ok(strpos($m['s'], 'col du Tichka') !== false && substr_count($m['take'], "\n") === 3, 'Merzouga : présentation et à emporter');
echo $fail ? "$fail échecs\n" : "OK\n"; exit($fail ? 1 : 0);
