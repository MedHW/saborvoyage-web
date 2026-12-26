<?php
declare(strict_types=1);
/* Position Google Maps de los alojamientos: limpieza, lectura de enlaces, hosts permitidos y enlace en el bono.
   Uso: php admin/tests/geo_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_geo_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret'], true) . ';');
foreach (['lib', 'views', 'trash', 'geo', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema();
foreach (['docs', 'meta'] as $t) { try { db()->exec("DELETE FROM $t"); } catch (Throwable $e) {} }

/* enlaces de Google Maps */
$p = geo_parse('https://www.google.com/maps/place/Jardin/@31.6417,-8.0033,17z/data=!3m1!4m6!3m5!8m2!3d31.6420!4d-8.0030');
ok($p && abs($p['lat'] - 31.642) < 1e-9 && abs($p['lng'] + 8.003) < 1e-9, 'enlace largo : se prefiere el punto exacto (!3d!4d) al centro de la vista (@)');
ok(geo_parse('https://www.google.com/maps/@31.6417,-8.0033,17z')['lat'] === 31.6417, 'enlace con @lat,lng');
ok(geo_parse('https://maps.google.com/?q=31.63,-7.99')['lng'] === -7.99, 'enlace ?q=lat,lng');
ok(geo_parse('https://www.google.com/maps?q=48.85,2.35') === null, 'París no vale : solo Marruecos');
ok(geo_parse('rien') === null, 'texto sin posición : null');

/* posiciones dadas por la agencia : solo si la ficha no tiene, una sola vez */
doc_put('acc', 'majorelle', ['name' => 'Anas', 'units' => []], 't');
doc_put('acc', 'villa', ['name' => 'Villa', 'units' => [], 'geo' => ['lat' => 31.65, 'lng' => -8.06, 'url' => '']], 't');
doc_all();
$g = doc_get('acc', 'majorelle')['geo'] ?? null;
ok($g && abs($g['lat'] - 31.637111) < 1e-6 && abs($g['lng'] + 8.002804) < 1e-6 && str_starts_with($g['url'], 'https://www.google.com/maps/'), 'migración : Anas Majorelle recibe su posición y un enlace de Google Maps');
ok(doc_get('acc', 'villa')['geo']['lat'] === 31.65, 'migración : una posición ya puesta en el admin no se pisa');
ok(!q('SELECT 1 FROM meta WHERE k=?', ['geo_seed_cycas'])->fetch(), 'migración : ficha que aún no existe, se reintenta más tarde');
$d = doc_get('acc', 'majorelle'); unset($d['geo']); doc_put('acc', 'majorelle', $d, 't');
(function () { doc_all(); })();
ok(!isset(doc_get('acc', 'majorelle')['geo']), 'migración : si el admin borra la posición, no vuelve sola');
ok(max(array_map(fn($id) => strlen(geo_seed_key($id)), array_keys(GEO_SEED))) <= 40 && geo_seed_key('villa') === 'geo_seed_villa', 'migración : ninguna marca pasa de 40 caracteres (límite de meta.k en MariaDB)');
/* segunda pasada : la villa sembrada con el primer punto pasa al punto corregido ; una puesta a mano no */
$seed2 = function (array $geo) {
    foreach (['docs', 'meta'] as $t) db()->exec("DELETE FROM $t");
    doc_put('acc', 'villa', ['name' => 'Villa', 'units' => [], 'geo' => $geo], 't');
    q('INSERT INTO meta (k,v) VALUES (?,?)', ['geo_seed_villa', 'x']);
};
$seed2(['lat' => 31.676809, 'lng' => -8.054059, 'url' => '']);
geo_seed_again();
ok(abs(doc_get('acc', 'villa')['geo']['lat'] - 31.676872) < 1e-6, 'migración 2 : la villa sembrada pasa al punto corregido');
$seed2(['lat' => 31.65, 'lng' => -8.06, 'url' => '']);
geo_seed_again();
ok(doc_get('acc', 'villa')['geo']['lat'] === 31.65, 'migración 2 : una posición puesta a mano no se toca');
foreach (['docs', 'meta'] as $t) { try { db()->exec("DELETE FROM $t"); } catch (Throwable $e) {} }

/* limpieza del documento recibido */
ok(geo_clean(['lat' => '31.64', 'lng' => -8.0, 'url' => 'https://maps.app.goo.gl/abc'])['url'] === 'https://maps.app.goo.gl/abc', 'url de Google conservada');
ok(geo_clean(['lat' => 31.64, 'lng' => -8.0, 'url' => 'https://evil.example/x'])['url'] === '', 'url de otro sitio : descartada');
ok(geo_clean(['lat' => 31.64, 'lng' => -8.0, 'url' => 'javascript:alert(1)'])['url'] === '', 'javascript: descartado');
ok(geo_clean(['lat' => 48.8, 'lng' => 2.3]) === null, 'fuera de Marruecos : refusé');
ok(geo_clean(['lat' => 'x', 'lng' => 1]) === null && geo_clean('x') === null && geo_clean(null) === null, 'valores no numéricos : refusés');

/* el resolutor solo toca Google, nunca IP ni otro dominio */
ok(geo_host_ok('maps.app.goo.gl') && geo_host_ok('www.google.com') && geo_host_ok('goo.gl'), 'hosts de Google autorizados');
ok(!geo_host_ok('evil.com') && !geo_host_ok('google.com.evil.com') && !geo_host_ok('127.0.0.1') && !geo_host_ok(''), 'otros hosts e IP : refusés');
ok(geo_resolve('http://127.0.0.1/x') === null && geo_resolve('https://evil.example/x') === null && geo_resolve('http://maps.app.goo.gl/x') === null, 'resolutor : http, IP y dominios ajenos refusés');

/* bono: la fila «Localisation» solo existe con posición, en cada idioma, y se muestra como enlace en el correo */
doc_put('acc', 'conpos', ['name' => 'Con posición', 'loc' => 'Marrakech', 'geo' => ['lat' => 31.6417, 'lng' => -8.0033, 'url' => ''], 'units' => [['id' => 'u1', 'n' => 'A', 'p' => 500, 'ph' => []]]], 't');
doc_put('acc', 'sinpos', ['name' => 'Sin posición', 'loc' => 'Marrakech', 'units' => [['id' => 'u1', 'n' => 'A', 'p' => 500, 'ph' => []]]], 't');
$b = fn(string $id) => ['ref' => 'SV-LTEST', 'kind' => 'acc', 'item_id' => $id, 'item_label' => 'X', 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-03', 'total_c' => 100000, 'paid_c' => 30000, 'd' => ['nights' => 2, 'arr' => '15:00']];
foreach (['fr' => 'Localisation', 'en' => 'Location', 'es' => 'Ubicación', 'ar' => 'الموقع'] as $l => $lab) {
    $row = null; foreach (voucher_lines($b('conpos'), $l) as $r) if ($r[0] === $lab) $row = $r;
    ok($row !== null && str_starts_with($row[2], 'https://www.google.com/maps/search/?api=1&query=31.6417,-8.0033'), "bono $l : fila de ubicación con enlace");
}
$none = array_filter(voucher_lines($b('sinpos'), 'fr'), fn($r) => $r[0] === 'Localisation');
ok(!$none, 'sin posición : ninguna fila de ubicación');
$tr = ['kind' => 'transfer', 'item_label' => 'T', 'starts_on' => '2027-03-01', 'total_c' => 1, 'paid_c' => 0, 'd' => ['from' => ['name' => 'a'], 'to' => ['name' => 'b'], 'trip' => 'one', 'vehicle_label' => 'v', 'passengers' => 1, 'child_seats' => 0, 'flight' => '']];
ok(!array_filter(voucher_lines($tr + ['ref' => 'SV-T'], 'fr'), fn($r) => isset($r[2])), 'un transfer no lleva enlace de ubicación');
$html = mail_table([['Localisation', 'Ouvrir dans Google Maps', 'https://www.google.com/maps/search/?api=1&query=31.6,-8.0'], ['X', '<b>y</b>']]);
ok(str_contains($html, '<a href="https://www.google.com/maps/search/?api=1&amp;query=31.6,-8.0"') && str_contains($html, '&lt;b&gt;y&lt;/b&gt;'), 'correo : enlace en la fila, resto escapado');
$bad = mail_table([['L', 't', 'javascript:alert(1)']]);
ok(!str_contains($bad, 'href='), 'correo : un enlace que no es https no se pinta como enlace');

/* posición por apartamento : la suya si la tiene, si no la de la residencia */
doc_put('acc', 'pres', ['name' => 'Pres', 'geo' => ['lat' => 31.6, 'lng' => -8.0, 'url' => ''], 'units' => [['id' => 'u1', 'n' => 'A', 'geo' => ['lat' => 31.61, 'lng' => -8.01, 'url' => '']], ['id' => 'u2', 'n' => 'B']]], 't');
ok(str_contains((string)acc_map_url(['kind' => 'acc', 'item_id' => 'pres', 'unit_id' => 'u1']), 'query=31.61,-8.01'), 'apartamento con posición propia : se usa la suya');
ok(str_contains((string)acc_map_url(['kind' => 'acc', 'item_id' => 'pres', 'unit_id' => 'u2']), 'query=31.6,-8'), 'apartamento sin posición : la de la residencia');

echo $fail ? "\n$fail échec(s)\n" : "\nTout est bon.\n"; exit($fail ? 1 : 0);
