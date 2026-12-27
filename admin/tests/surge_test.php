<?php
declare(strict_types=1);
/* Hausses automatiques des logements : été +70 %, fêtes et vacances +30 %, pas de cumul, prix à la main prioritaire, motif jamais public, JS = serveur.
   Uso: php admin/tests/surge_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_sg_' . getmypid() . '.db';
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
doc_put('acc', 'maj', ['name' => 'Maj', 'loc' => 'Marrakech', 'units' => [['id' => 'u1', 'n' => 'A', 'p' => 540]]], 't');
$R = sg_rules();
$n = fn(string $d, ?array $doc = null, float $base = 540.0) => px_night($doc, $base, $d, $R);
$y = max(2027, (int)date('Y') + 1);

ok($n("$y-07-10") === 918.0 && $n("$y-08-31") === 918.0, 'juillet et août : 540 → 918 (+70 %)');
ok($n("$y-09-01") === 540.0 && $n("$y-06-30") === 540.0, 'hors été : prix de base');
ok(px_night(null, 650, '2027-07-15', $R) === 1105.0, '650 → 1105 en été');
ok($n('2026-12-31') === 540.0, 'avant 2027 : aucune hausse');
ok($n('2027-12-31') === 702.0 && $n('2027-11-06') === 702.0 && $n('2027-11-05') === 702.0 && $n('2027-11-08') === 540.0, 'Marche verte : veille et jour +30 %, hors vacances normal');
ok($n('2027-02-13') === 702.0 && $n('2027-02-28') === 702.0 && $n('2027-03-08') === 540.0, 'vacances d\'hiver 2027 (zones A, B, C) : +30 %, reprise normale');
ok($n('2027-05-15') === 702.0 && $n('2027-05-20') === 702.0, 'Aïd al-Adha estimé : +30 %');
$i = px_night_info(null, 540, '2027-02-20', $R);
ok($i['k'] === 'surge' && $i['pct'] === 30 && str_contains($i['n'], 'zone'), 'motif fourni : ' . $i['n']);
$i = px_night_info(null, 540, '2027-07-20', $R);
ok($i['pct'] === 70 && $i['n'] === 'Été', 'motif de l\'été');
$both = [['n' => 'Été', 'a' => '2027-07-01', 'b' => '2027-08-31', 'pct' => 70, 'yr' => true], ['n' => 'Fête', 'a' => '2027-07-10', 'b' => '2027-07-12', 'pct' => 30, 'yr' => false]];
ok(px_night(null, 100, '2027-07-11', $both) === 170.0, 'pas de cumul : le 70 % l\'emporte sur le 30 %');
/* prix à la main */
$doc = json_decode(json_encode(px_clean(['days' => ["$y-07-11" => 500], 'seasons' => [['a' => "$y-07-12", 'b' => "$y-07-13", 'p' => 600, 'n' => 'Perso', 'yr' => false]]])), true);
ok(px_night($doc, 540, "$y-07-11", $R) === 500.0, 'prix du jour fixé à la main : respecté');
ok(px_night($doc, 540, "$y-07-12", $R) === 600.0, 'saison fixée à la main : respectée');
ok(px_night($doc, 540, "$y-07-14", $R) === 918.0, 'les autres nuits : hausse');
ok(px_night(null, 540, '2027-07-10', null) === 540.0, 'sans règles (attractions) : jamais de hausse');
/* réservation */
doc_put('px', 'maj--u1', $doc, 't');
$p = price_booking(['kind' => 'acc', 'item' => 'maj', 'unit' => 'u1', 'a' => "$y-07-10", 'b' => "$y-07-14", 'n' => 2]);
ok($p['total_c'] === (918 + 500 + 600 + 600) * 100, 'total de la réservation du 10 au 14 juillet : 918 + 500 (à la main) + 600 + 600 (saison)');
ok(!empty($p['details']['surge']) && $p['details']['surge'][0]['pct'] === 70, 'le motif est gardé dans la réservation (admin)');
/* modification par l'admin, public sans motif, réception */
$d = sg_clean(['rules' => [['id' => 'x1', 'n' => 'Test', 'a' => '2027-03-01', 'b' => '2027-03-05', 'pct' => 20, 'yr' => false], ['n' => 'mauvais', 'a' => '2027-03-01', 'b' => '2027-03-05', 'pct' => 0], ['n' => 'dates', 'a' => '2027-13-01', 'b' => '2027-03-05', 'pct' => 20], ['n' => 'trop', 'a' => '2027-03-01', 'b' => '2027-03-05', 'pct' => 900]]]);
ok(count($d['rules']) === 1, 'sg_clean refuse pourcentage 0, 900 et date invalide');
doc_put('sg', 'main', $d, 't');
ok(px_night(null, 100, '2027-07-10', sg_rules()) === 100.0 && px_night(null, 100, '2027-03-02', sg_rules()) === 120.0, 'les règles enregistrées remplacent celles du code');
$cat = catalogue(); $pub = $cat['sg'];
ok(count($pub) === 1 && array_keys($pub[0]) === ['a', 'b', 'pct', 'yr', 'from'], 'le site reçoit dates et pourcentage, jamais le motif');
ok(!str_contains(json_encode($cat), 'Test'), 'le motif n\'apparaît nulle part dans le catalogue public');
ok(rcp_api_ok('/api/doc/sg/main', 'PUT') === false && rcp_api_ok('/api/doc/sg/main', 'GET') === false, 'réception : aucune écriture ni lecture des hausses');
/* parité avec px.js */
doc_del('sg', 'main'); $R = sg_rules(); $nights = [];
for ($t = strtotime('2027-01-01'); $t <= strtotime('2029-12-31'); $t += 86400) { $d0 = gmdate('Y-m-d', $t); $nights[$d0] = px_night($doc, 540, $d0, $R); }
$f = sys_get_temp_dir() . '/sv_sg_par_' . getmypid() . '.json';
file_put_contents($f, json_encode(['doc' => $doc, 'base' => 540, 'rules' => ['rules' => $R], 'nights' => $nights]));
$node = trim((string)@shell_exec('command -v node'));
if ($node === '') echo "  --  node absent : parité JS ignorée\n";
else { $out = []; exec(escapeshellarg($node) . ' ' . escapeshellarg(dirname($root) . '/tests/surge-parity.js') . ' ' . escapeshellarg($f) . ' 2>&1', $out, $rc); ok($rc === 0, 'px.js (site et admin) = serveur : ' . implode(' ', $out)); }
@unlink($f);
echo $fail ? "$fail échecs\n" : "OK\n"; exit($fail ? 1 : 0);
