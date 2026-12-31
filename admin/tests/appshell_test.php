<?php
declare(strict_types=1);
/* Pantallas de la app instalada: el servidor y el paquete montan lo mismo, solo viajan archivos públicos y a medio publicar no se ofrece nada.
   Uso: php admin/tests/appshell_test.php   (necesita node para comparar con native/build-www.js) */
$root = dirname(__DIR__, 2);
function essai_env(): bool { return false; }
require "$root/admin/src/appshell.php";
$n = $fail = 0;
function ok(bool $c, string $w): void { global $fail, $n; $n++; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }

/* Mismo contenido que el paquete, en la versión real y en la de pruebas */
foreach ([['https://calendar.saborvoyage.com', false, 'SV_ESSAI=0'], ['https://calendar-essai.saborvoyage.com', true, 'SV_ESSAI=1 SV_BASE=https://calendar-essai.saborvoyage.com']] as [$base, $es, $env]) {
    exec("$env node " . escapeshellarg("$root/native/build-www.js") . ' 2>&1', $o, $rc); ok($rc === 0, "build-www.js termina ($base)");
    $now = appshell_now($base, $es); $f = tempnam(sys_get_temp_dir(), 'aps'); file_put_contents($f, appshell_zip($now));
    $z = new ZipArchive(); ok($z->open($f, ZipArchive::CHECKCONS) === true, 'zip correcto');
    $www = "$root/native/www/"; $bad = []; $names = [];
    for ($i = 0; $i < $z->numFiles; $i++) { $nm = $z->getNameIndex($i); $names[] = $nm; if (!is_file($www . $nm) || $z->getFromIndex($i) !== file_get_contents($www . $nm)) $bad[] = $nm; }
    $disk = 0; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($www, FilesystemIterator::SKIP_DOTS)) as $x) $disk += $x->isFile() ? 1 : 0;
    ok(!$bad && $disk === count($names), 'mismos archivos y mismo contenido que el paquete (' . count($names) . ($bad ? ': ' . implode(' ', $bad) : '') . ')');
    ok(!array_filter($names, fn($x) => !preg_match('#^(index\.html|assets/[\w./ -]+\.(js|css|png|woff2|pbf|json|txt|md))$#', $x) || str_contains($x, '..')), 'solo pantallas, estilos, imágenes y letras');
    $h = $now['html']; ok(substr_count($h, "SV_BASE=\"$base\"") === 1 && str_contains($h, "SV_ID=\"{$now['id']}\"") && !str_contains($h, '{{') && str_contains($h, 'ESSAI · MODE TEST') === $es, 'habla con su servidor y la banda amarilla solo sale en pruebas');
    ok(appshell_zip($now) === file_get_contents($f), 'el zip es siempre idéntico'); $ids[] = $now['id']; unlink($f);
}
ok($ids[0] !== $ids[1], 'la app real y la de pruebas no comparten versión');

/* Nombre del servidor */
foreach (['calendar.saborvoyage.com' => 'https://calendar.saborvoyage.com', 'calendar-essai.saborvoyage.com' => 'https://calendar-essai.saborvoyage.com', 'malo.example' => null, 'calendar.saborvoyage.com.malo.example' => null, 'calendar.saborvoyage.com"' => null, '' => null] as $h => $w) { $_SERVER['HTTP_HOST'] = (string)$h; ok(appshell_base() === $w, "nombre «{$h}» → " . ($w ?? 'nada')); }

/* Un complemento nuevo de Android exige un paquete nuevo: si cambia la lista, hay que subir «min» en files.json al número de ese paquete */
$dep = array_keys(json_decode((string)file_get_contents("$root/native/package.json"), true)['dependencies']); sort($dep);
$pl = appshell_conf()['native']['plugins']; sort($pl);
ok($dep === $pl, 'complementos de Android iguales en native/package.json y files.json (si no: subir también native.min)');

/* Dirección de repuesto: si existe native/adresse.json, tiene que llevar nuestra firma y direcciones https; si no, los teléfonos la rechazarían */
$js = (string)file_get_contents("$root/calendar/assets/app-up.js"); $pub = preg_match("/const PUB = '([A-Za-z0-9+\/=]+)'/", $js, $m) ? openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split($m[1], 64, "\n") . "-----END PUBLIC KEY-----\n") : false;
ok($pub !== false && openssl_pkey_get_details($pub)['bits'] >= 4096, 'dirección de repuesto · clave pública válida en app-up.js');
if (is_file($f = "$root/native/adresse.json")) { $d = json_decode((string)file_get_contents($f), true) ?: []; $p = json_decode($d['p'] ?? '', true) ?: [];
    ok(openssl_verify($d['p'] ?? '', base64_decode($d['s'] ?? ''), $pub, OPENSSL_ALGO_SHA256) === 1 && ($p['n'] ?? 0) > 0 && !array_filter($p['map'] ?? [0], fn($x) => !preg_match('#^https://[a-z0-9.-]+$#', $x['base'] ?? '')), 'dirección de repuesto · firmada y con direcciones https'); }
echo $fail ? "\n$fail fallo(s) de $n.\n" : "Todo correcto ($n comprobaciones).\n"; exit($fail ? 1 : 0);
