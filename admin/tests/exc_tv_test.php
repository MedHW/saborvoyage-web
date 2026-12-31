<?php
declare(strict_types=1);
/* Les Trois Vallées : la migration l'ajoute une seule fois, sans toucher aux autres fiches ; 700 MAD par personne, minimum 2. Uso: php admin/tests/exc_tv_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_tv_' . getmypid() . '.db';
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
exc_tv_migrate();
ok(doc_get('exc', 'trois-vallees') !== null && (doc_get('exc', 'trois-vallees')['t'] ?? '') === 'exc', 'trois-vallees ajoutée');
ok((doc_get('exc', 'essaouira')['p'] ?? 0) === 777, 'fiche existante intacte');
ok((bool)q('SELECT 1 FROM meta WHERE k=?', ['exc_tv'])->fetch(), 'marqueur exc_tv posé');
$d = date('Y-m-d', strtotime('+10 days'));
$try = function (int $n, string $mode = '') use ($d) { try { return price_booking(['kind' => 'exc', 'item' => 'trois-vallees', 'd' => $d, 'n' => $n, 'mode' => $mode]); } catch (BookingError $e) { return $e; } };
ok($try(1) instanceof BookingError, 'Trois Vallées : 1 personne refusée (minimum 2)');
$r = $try(2); ok(!($r instanceof Throwable) && $r['total_c'] === 140000, '700 MAD par personne, 2 personnes = 1 400 MAD (l\'offre −30 % est une offre flash séparée)');
$r = $try(3, 'priv'); ok(!($r instanceof Throwable) && $r['total_c'] === 210000, '3 personnes = 2 100 MAD, sans formule privée/groupe');
echo $fail ? "$fail échecs\n" : "OK\n"; exit($fail ? 1 : 0);
