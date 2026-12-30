<?php
declare(strict_types=1);
/* Un logement NUEVO debe poder sincronizarse con Airbnb/Booking desde el primer minuto:
   su clave del enlace iCal existe sin recargar, el enlace exportado funciona y la lectura automática lo incluye.
   Uso: php admin/tests/ical_new_unit_test.php (SQLite temporal; falla si admin/config.local.php existe). */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_icalnew_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret'], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema(); ensure_booking_schema();

$acc = ['name' => 'Nouvelle résidence', 'loc' => 'Marrakech', 'units' => [['id' => 'uabc12', 'n' => 'Appart 1', 'p' => 500, 'ph' => []], ['id' => 'uabc13', 'n' => 'Appart 2', 'p' => 600, 'ph' => []]]];
doc_put('acc', 'nouvelle', $acc, 'test');

// 1) les clés se calculent côté serveur pour chaque appartement, y compris tout juste créé
$t = ical_tokens_for('nouvelle', $acc);
ok(array_keys($t) === ['nouvelle--uabc12', 'nouvelle--uabc13'], 'une clé par appartement nouveau');
ok($t['nouvelle--uabc12'] === ical_token('nouvelle--uabc12') && strlen($t['nouvelle--uabc12']) === 24, 'la clé est celle que vérifie le lien exporté');
ok($t['nouvelle--uabc12'] !== $t['nouvelle--uabc13'], 'chaque appartement a sa clé');

// 2) le lien exporté d'un appartement nouveau contient ses dates
$key = 'nouvelle--uabc12';
cal_update($key, function (array $c) { $c['blocks'][] = ['a' => ics_add_days(today_ma(), 5), 'b' => ics_add_days(today_ma(), 8), 'src' => 'manuel', 't' => '']; return $c; }, 'test');
$ics = ical_export($key, 'airbnb');
ok(str_contains($ics, 'BEGIN:VEVENT') && str_contains($ics, str_replace('-', '', ics_add_days(today_ma(), 5))), 'le iCal exporté contient les nuits fermées');

// 3) un lien Airbnb collé sur un appartement nouveau est pris en charge par la lecture automatique
cal_update($key, function (array $c) { $c['urls']['airbnb'] = 'https://invalid.invalid/cal.ics'; return $c; }, 'test');
$done = ical_sync_due(0, 30);
ok(in_array($key, $done, true), 'la lecture automatique inclut l\'appartement nouveau');
$d = doc_get('cal', $key);
ok(!empty($d['sync']['airbnb']['tried']), 'la tentative de lecture est enregistrée (visible dans Synchronisation)');
ok(count($d['blocks']) === 1, 'une lecture qui échoue ne perd pas les dates déjà connues');
exit($fail ? 1 : 0);
