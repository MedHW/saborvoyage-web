<?php
declare(strict_types=1);
/* Estimation de départ du chauffeur privé : remplit les prix vides, n'écrase jamais un prix saisi, une seule fois. Uso: php admin/tests/chauf_prices_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_cp_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret'], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema();
if (getenv('SV_RESET')) { foreach (['docs', 'meta'] as $t) { try { db()->exec("DELETE FROM $t"); } catch (Throwable $e) {} } }
doc_put('exc', 'x', ['n' => 'x', 'p' => 1], 't');
/* prix saisi à la main pour Casablanca d5 : doit rester */
doc_put('tarif', 'chauf', ['on' => true, 'cities' => [['city' => 'Casablanca', 'p' => ['d5' => 999]]]], 't');
chauf_prices_migrate();
$c = chauf_conf();
ok(chauf_price($c, 'Casablanca', 'd5') === 999, 'prix saisi à la main conservé');
ok(chauf_price($c, 'Casablanca', 'd2') === 450, 'Casablanca d2 = 450');
ok(chauf_price($c, 'Marrakech', 'd12') === 2400 && chauf_price($c, 'Marrakech', 'd2') === 400, 'Marrakech de base');
ok(chauf_price($c, 'Ouarzazate', 'd8') === 1250 && chauf_price($c, 'Fès', 'd12') === 2500, 'coefficients 1,05');
ok(count($c['cities']) === 14, 'les 14 villes sont proposées');
ok(chauf_price($c, 'Taghazout', 'd5') === 750 && chauf_price($c, 'Meknès', 'd8') === 1250 && chauf_price($c, 'Errachidia', 'd12') === 2500, 'Taghazout comme Agadir, Meknès et Errachidia à 1,05');
ok(chauf_price($c, 'Tétouan', 'd2') === 450 && chauf_price($c, 'Chefchaouen', 'd5') === 850 && chauf_price($c, 'Mohammedia', 'd12') === 2650, 'Tétouan, Chefchaouen et Mohammedia à 1,1');
ok((bool)q('SELECT 1 FROM meta WHERE k=?', ['chauf_px_v2'])->fetch(), 'marqueur v2 posé');
/* la ville du point de prise en charge vient des coordonnées */
ok(chauf_city_of(33.6861, -7.3830) === 'Mohammedia' && chauf_city_of(33.7080, -7.3900) === 'Mohammedia', 'un point à Mohammedia compte comme Mohammedia');
ok(chauf_city_of(33.5850, -7.6330) === 'Casablanca' && chauf_city_of(33.6060, -7.5300) === 'Casablanca', 'Casablanca (centre, Aïn Sebaâ) reste Casablanca');
ok(city_of(33.6861, -7.3830) === 'Casablanca', 'transferts : Mohammedia garde le barème de Casablanca');
ok(chauf_city_of(35.5700, -5.3700) === 'Tétouan' && chauf_city_of(33.8950, -5.5500) === 'Meknès' && chauf_city_of(35.1700, -5.2650) === 'Chefchaouen', 'Tétouan, Meknès, Chefchaouen reconnues');
ok(chauf_city_of(31.9314, -4.4244) === 'Errachidia' && chauf_city_of(30.5450, -9.7090) === 'Taghazout' && chauf_city_of(30.4202, -9.5982) === 'Agadir', 'Errachidia, Taghazout reconnues ; Agadir reste Agadir');
ok((bool)q('SELECT 1 FROM meta WHERE k=?', ['chauf_px_v1'])->fetch(), 'marqueur posé');
ok($c['lead_h'] === 12 && $c['lead'] === 720, 'délai 12 h par défaut');
ok($c['km_extra'] == 5.0 && $c['cancel_days'] === 5, 'km en plus 5 MAD, annulation 5 jours');
doc_put('tarif', 'chauf', ['on' => true, 'km_extra' => '7,5', 'lead_h' => 24] + (doc_get('tarif', 'chauf') ?? []), 't');
$c2 = chauf_conf(); ok($c2['km_extra'] == 7.5 && $c2['lead'] === 1440, 'réglages admin pris en compte');
echo $fail ? "$fail échecs\n" : "OK\n"; exit($fail ? 1 : 0);
