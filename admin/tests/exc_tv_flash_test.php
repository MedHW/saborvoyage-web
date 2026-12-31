<?php
declare(strict_types=1);
/* 31-12 : Kik sans cadre spécial ; Les Trois Vallées passe à une offre flash −30 % (jamais cumulée avec la promotion fixe) jusqu'au 6 janvier 23:59.
   Uso: php admin/tests/exc_tv_flash_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_tvf_' . getmypid() . '.db';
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
/* état de la web réelle avant : Kik spécial, Trois Vallées avec promotion fixe de 30 % et photos de départ */
doc_put('exc', 'kik', ['n' => 'Kik', 'p' => 400, 'min' => 2, 'max' => 4, 't' => 'exc', 'special' => true], 't');
doc_put('exc', 'trois-vallees', ['n' => 'Les Trois Vallées', 'p' => 700, 'min' => 2, 't' => 'exc', 'ph' => ['u_vallees_1', 'u_vallees_2'], 'cr' => '© x', 'promo' => ['on' => true, 'pct' => 30, 'label' => 'Offre de lancement', 'from' => '', 'to' => '']], 't');
exc_tv_flash_migrate();
ok(empty(doc_get('exc', 'kik')['special']), 'Kik : plus de cadre spécial');
ok((doc_get('exc', 'kik')['p'] ?? 0) === 400, 'Kik : le reste de la fiche est intact');
$t = doc_get('exc', 'trois-vallees');
ok(!isset($t['promo']) && !isset($t['cr']) && ($t['ph'][0] ?? '') === 'u_tv_1', 'Trois Vallées : plus de promotion fixe ni de crédit, nouvelles photos');
$f = doc_get('flash', 'trois-vallees-lancement');
ok($f !== null && $f['cat'] === 'exc' && $f['item'] === 'trois-vallees' && (float)$f['v'] === 30.0 && $f['to'] === '2027-01-06' && $f['until'] === '2027-01-06T23:59' && !empty($f['on']), 'offre flash −30 % créée, fin le 6 janvier 23:59');
$now = new DateTime('2026-12-31 10:00', flash_tz('2026-12-31'));
$b = flash_best('exc', 'trois-vallees', '', '2027-01-06', 700.0, flash_all(), $now);
ok($b !== null && (float)$b['v'] === 30.0, 'offre en cours le 6 janvier');
ok(flash_best('exc', 'trois-vallees', '', '2027-01-07', 700.0, flash_all(), $now) === null, 'plus d\'offre pour une sortie le 7 janvier');
ok(!flash_live($f, new DateTime('2027-01-07 00:30', flash_tz('2027-01-07'))), 'offre fermée à la vente après le 6 janvier 23:59');
ok(flash_live($f, new DateTime('2027-01-06 23:30', flash_tz('2027-01-06'))), 'offre encore ouverte le 6 janvier à 23:30');
/* prix payé : pas de double remise */
$d = date('Y-m-d', strtotime('+3 days'));
$r = (function () use ($d) { try { return price_booking(['kind' => 'exc', 'item' => 'trois-vallees', 'd' => $d, 'n' => 2, 'mode' => '']); } catch (BookingError $e) { return $e; } })();
$live = flash_live($f) && $d <= '2027-01-06';
$want = $live ? 98000 : 140000;
ok(!($r instanceof Throwable) && $r['total_c'] === $want, 'prix payé pour 2 personnes : ' . ($live ? '980 MAD (−30 % une seule fois)' : '1 400 MAD (offre terminée)'));
$again = q("SELECT COUNT(*) c FROM docs WHERE kind='flash'")->fetch()['c'];
ok((int)$again === 1, 'une seule offre créée');
echo $fail ? "$fail échecs\n" : "OK\n"; exit($fail ? 1 : 0);
