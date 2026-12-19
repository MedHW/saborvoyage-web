<?php
declare(strict_types=1);
/* Registro permanente de fechas + exportación/importación. Uso: SV_DSN=... SV_USER=... SV_PASS=... php admin/tests/caldata_test.php  (sin variables: SQLite temporal). */
$root = dirname(__DIR__);
$conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_cd_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret'], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'caldata'] as $f) require "$root/src/$f.php";
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }

create_schema(); ensure_caldata_schema();
db()->exec("DELETE FROM docs WHERE kind='cal'"); db()->exec('DELETE FROM cal_dates'); db()->exec("DELETE FROM meta WHERE k='cal_ledger_v1'");
$K = 'villa-x--u1';
// calendario antiguo (sin registro): el backfill lo recoge
doc_put('cal', $K, ['urls' => ['airbnb' => 'https://example.com/a.ics'], 'blocks' => [['a' => '2027-01-10', 'b' => '2027-01-15', 'src' => 'airbnb', 't' => 'Reserved', 'uid' => 'u-1']]], 'test');
cal_ledger_backfill();
ok((int)q('SELECT COUNT(*) FROM cal_dates')->fetchColumn() === 1, 'backfill: 1 fila');
// cambios por cal_update: nuevo bloque manual; el de Airbnb desaparece
cal_update($K, function (array $c) { $c['blocks'] = [['a' => '2027-02-01', 'b' => '2027-02-03', 'src' => 'manuel', 't' => 'Obras']]; return $c; }, 'test');
$rows = q('SELECT a,src,gone_at FROM cal_dates ORDER BY a')->fetchAll();
ok(count($rows) === 2 && $rows[0]['gone_at'] !== null && $rows[1]['gone_at'] === null, 'lo retirado se conserva con gone_at, lo nuevo está activo');
// reaparece
cal_update($K, function (array $c) { $c['blocks'][] = ['a' => '2027-01-10', 'b' => '2027-01-15', 'src' => 'airbnb', 't' => 'Reserved', 'uid' => 'u-1']; return $c; }, 'test');
ok((int)q('SELECT COUNT(*) FROM cal_dates')->fetchColumn() === 2 && q("SELECT gone_at FROM cal_dates WHERE src='airbnb'")->fetchColumn() === null, 'reaparecer reactiva la misma fila (sin duplicar)');
// exportación
$ex = cal_export_data(true);
ok($ex['format'] === CD_FORMAT && $ex['version'] === 1 && count($ex['calendars']) === 1 && count($ex['calendars'][0]['dates']) === 2, 'export JSON v1');
ok(($ex['calendars'][0]['urls']['airbnb'] ?? '') === 'https://example.com/a.ics' && (array)cal_export_data(false)['calendars'][0]['urls'] === [], 'enlaces iCal solo si se piden (propietario)');
// importar en una base "nueva"
$json = json_decode(json_encode($ex), true);
$json['calendars'][0]['dates'][] = ['a' => '2026-05-01', 'b' => '2026-05-04', 'src' => 'booking', 'title' => '', 'uid' => '', 'first_seen' => '2026-04-01 10:00:00', 'gone_at' => '2026-04-20 09:00:00'];
doc_del('cal', $K); db()->exec('DELETE FROM cal_dates');
$r = cal_import_data($json, 'test', true);
ok($r['added'] === 2 && $r['history'] === 1 && $r['urls'] === 1, 'import en base vacía: ' . json_encode($r));
ok(count(doc_get('cal', $K)['blocks']) === 2, 'las fechas vivas vuelven al calendario');
$r2 = cal_import_data($json, 'test', true);
ok($r2['added'] === 0 && $r2['known'] === 2 && $r2['history'] === 0, 'segundo import: idempotente');
// rechazos
foreach ([['format' => 'x'], ['format' => CD_FORMAT, 'version' => 9], ['format' => CD_FORMAT, 'version' => 1, 'calendars' => [['key' => 'bad key', 'dates' => []]]],
          ['format' => CD_FORMAT, 'version' => 1, 'calendars' => [['key' => $K, 'dates' => [['a' => '2027-03-05', 'b' => '2027-03-01', 'src' => 'airbnb']]]]]] as $i => $bad) {
    try { cal_import_data($bad, 't', false); ok(false, "rechazo $i"); } catch (RuntimeException $e) { ok(true, "rechazo $i"); }
}
echo $fail ? "\n$fail FALLO(S)\n" : "\nTodo bien\n"; exit($fail ? 1 : 0);
