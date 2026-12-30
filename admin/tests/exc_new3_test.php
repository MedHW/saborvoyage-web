<?php
declare(strict_types=1);
/* Cooking class, Trois Vallées et Merzouga : la migration les ajoute une seule fois, sans toucher aux fiches existantes, et le serveur les prix. Uso: php admin/tests/exc_new3_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_n3_' . getmypid() . '.db';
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
q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_att', 'test']);
doc_put('exc', 'essaouira', ['n' => 'Essaouira', 'p' => 777, 't' => 'exc', 'o' => 1], 't');
exc_new3_migrate();
foreach (['cooking-class', 'trois-vallees', 'merzouga'] as $id) ok(doc_get('exc', $id) !== null && (doc_get('exc', $id)['t'] ?? '') === 'exc', "$id ajoutée");
ok((doc_get('exc', 'essaouira')['p'] ?? 0) === 777, 'fiche existante intacte');
/* marqueur posé : la migration ne repasse plus (l'équipe peut modifier ou supprimer les fiches) */
ok((bool)q('SELECT 1 FROM meta WHERE k=?', ['exc_new3'])->fetch(), 'marqueur exc_new3 posé');
$m = doc_get('exc', 'merzouga'); $m['p'] = 2500; doc_put('exc', 'merzouga', $m, 't');
$d = date('Y-m-d', strtotime('+10 days'));
$try = function (string $item, int $n, string $mode = '') use ($d) { try { return price_booking(['kind' => 'exc', 'item' => $item, 'd' => $d, 'n' => $n, 'mode' => $mode]); } catch (BookingError $e) { return $e; } };
$r = $try('cooking-class', 2); ok(!($r instanceof Throwable) && $r['total_c'] === 80000, 'cooking class : 2 personnes = 800 MAD');
$r = $try('trois-vallees', 1, 'priv'); ok(!($r instanceof Throwable) && $r['total_c'] === 90000, 'Trois Vallées : privé 1 personne = 900 MAD');
$r = $try('merzouga', 2); ok(!($r instanceof Throwable) && $r['total_c'] === 500000, 'Merzouga : 2 personnes = 5 000 MAD (prix de la fiche modifiée, 2 500)');
$r = $try('trois-vallees', 3, 'grp'); ok(!($r instanceof Throwable) && $r['total_c'] === 105000, 'Trois Vallées : en groupe 3 personnes = 3 × 350 MAD');
$r = $try('trois-vallees', 3, 'priv'); ok(!($r instanceof Throwable) && $r['total_c'] === 110000, 'Trois Vallées : privé 3 personnes = 1 100 MAD (900 + 200)');
echo $fail ? "$fail échecs\n" : "OK\n"; exit($fail ? 1 : 0);
