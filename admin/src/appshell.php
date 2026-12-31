<?php
declare(strict_types=1);
/* Las pantallas de la app instalada, para que se actualice sola.
   La app lleva una copia de las pantallas dentro del paquete y pregunta aquí si hay una más nueva: la baja en un zip, la comprueba y la usa
   la próxima vez que se abre (calendar/assets/app-up.js). Solo viajan archivos que la web ya sirve a cualquiera: ni datos, ni sesión, ni código PHP.
   native/build-www.js monta el mismo contenido con los mismos archivos de src/appshell; native/play.test.mjs comprueba que ambos coinciden. */

const APPSHELL_SETTLE = 60;   // segundos sin cambios en los archivos: a mitad de una publicación no se ofrece una mezcla de versión vieja y nueva

function appshell_conf(): array { static $c = null; return $c ??= json_decode((string)file_get_contents(__DIR__ . '/appshell/files.json'), true, 8, JSON_THROW_ON_ERROR); }

/** Ruta de un archivo: calendar/assets o, si no está ahí, admin/assets. */
function appshell_src(string $f): string {
    foreach (['/calendar/assets/', '/admin/assets/'] as $d) { $p = dirname(__DIR__, 2) . $d . $f; if (file_exists($p)) return $p; }
    throw new RuntimeException("appshell: falta $f");
}

/** [nombre dentro del zip => ruta en el disco], en orden alfabético. */
function appshell_files(): array {
    $c = appshell_conf(); $out = [];
    foreach ([...$c['css'], ...$c['js'], ...$c['extra']] as $f) {
        $p = appshell_src($f);
        if (is_file($p)) { $out["assets/$f"] = $p; continue; }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($p, FilesystemIterator::SKIP_DOTS)) as $x) if ($x->isFile()) $out["assets/$f/" . str_replace('\\', '/', substr($x->getPathname(), strlen($p) + 1))] = $x->getPathname();
    }
    ksort($out, SORT_STRING); return $out;
}

/** Dirección del servidor con el que hablará la app; null si se pregunta desde un nombre que no es el nuestro. */
function appshell_base(): ?string {
    $h = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    if (preg_match('/^calendar(-essai)?\.saborvoyage\.com$/', $h)) return "https://$h";
    return preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $h) ? "http://$h" : null;
}

/** Plantilla completa salvo el identificador, que depende de ella. */
function appshell_html(string $base, bool $essai): string {
    $c = appshell_conf(); $d = __DIR__ . '/appshell/';
    return strtr(trim((string)file_get_contents($d . 'index.html')), [
        '{{CSS}}' => implode('', array_map(fn($f) => "<link rel=\"stylesheet\" href=\"assets/$f\">", $c['css'])),
        '{{JS}}' => implode('', array_map(fn($f) => "<script src=\"assets/$f\"></script>", $c['js'])),
        '{{BADGE}}' => $essai ? trim((string)file_get_contents($d . 'essai.html')) : '', '{{BASE}}' => $base]);
}

/** ['id', 'at' (hora del último cambio), 'html', 'files'] de lo que hay publicado ahora mismo. */
function appshell_now(string $base, bool $essai): array {
    $files = appshell_files(); $html = appshell_html($base, $essai); $sum = hash('sha256', $html) . "\n"; $at = 0;
    foreach ($files as $n => $p) { $sum .= $n . "\0" . hash_file('sha256', $p) . "\n"; $at = max($at, (int)filemtime($p)); }
    foreach (glob(__DIR__ . '/appshell/*') ?: [] as $p) $at = max($at, (int)filemtime($p));
    $id = substr(hash('sha256', $sum), 0, 16);
    return ['id' => $id, 'at' => $at, 'html' => str_replace('{{ID}}', $id, $html), 'files' => $files];
}

/** Zip siempre idéntico para el mismo contenido (sin fechas), así su huella no cambia entre dos peticiones. */
function appshell_zip(array $now): string {
    $body = ''; $dir = ''; $n = 0;
    $add = function (string $name, string $data) use (&$body, &$dir, &$n): void {
        $z = (string)gzdeflate($data, 6); $m = pack('vvvvvVVVvv', 20, 0x0800, 8, 0, 0x21, crc32($data), strlen($z), strlen($data), strlen($name), 0);
        $dir .= "PK\x01\x02" . pack('v', 20) . $m . pack('vvvVV', 0, 0, 0, 0, strlen($body)) . $name;
        $body .= "PK\x03\x04" . $m . $name . $z; $n++;
    };
    $add('index.html', $now['html']);
    foreach ($now['files'] as $name => $p) $add($name, (string)file_get_contents($p));
    return $body . $dir . "PK\x05\x06" . pack('vvvvVVv', 0, 0, $n, $n, strlen($dir), strlen($body), 0);
}

/** El zip de la versión actual; se guarda en admin/storage (cerrado al público) para no rehacerlo en cada descarga. */
function appshell_zip_cached(array $now): string {
    $d = dirname(__DIR__) . '/storage/appshell'; $f = "$d/{$now['id']}.zip";
    if (is_file($f)) return (string)file_get_contents($f);
    $z = appshell_zip($now);
    if (is_dir($d) || @mkdir($d, 0755, true)) {
        $t = $f . '.' . bin2hex(random_bytes(4)); if (@file_put_contents($t, $z) === strlen($z)) @rename($t, $f);
        foreach (glob("$d/*") ?: [] as $old) if (filemtime($old) < time() - 30 * 86400) @unlink($old);
    }
    return $z;
}

/** GET /app/www.json y GET /app/www/<id>.zip. Públicos a propósito: la pantalla de entrada también tiene que poder actualizarse. */
function appshell_serve(string $path): never {
    header('X-Robots-Tag: noindex'); $base = appshell_base(); $now = $base ? appshell_now($base, essai_env()) : null;
    if ($path === '/app/www.json') {
        header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
        if (!$now || time() - $now['at'] < APPSHELL_SETTLE) { echo '{"id":null}'; exit; }
        echo json_encode(['id' => $now['id'], 'sha256' => hash('sha256', appshell_zip_cached($now)), 'at' => $now['at'], 'min' => (int)appshell_conf()['native']['min'], 'must' => (int)(appshell_conf()['native']['must'] ?? 0)]); exit;
    }
    if (!$now || $path !== "/app/www/{$now['id']}.zip") { http_response_code(404); header('Cache-Control: no-store'); exit('Not found'); }
    $z = appshell_zip_cached($now);
    header('Content-Type: application/zip'); header('Cache-Control: no-store'); header('Content-Length: ' . strlen($z)); echo $z; exit;
}

/* ---------- Versión obligatoria ----------
   Desde la 9.6, la propia app cierra el paso cuando su paquete es menor que «must» (files.json) y Google Play ya le ofrece la nueva (app-up.js).
   La 9.1 y la 9.2 no saben hacerlo: el servidor les entrega, en lugar del día, una sola tarjeta que pide actualizar. */

/** ¿Pide datos un paquete anterior a la 9.4? Aquellos se servían a sí mismos desde «https://localhost»; ni la web ni los nuevos lo hacen. */
function appshell_old(string $referer): bool { return str_starts_with($referer, 'https://localhost/') || $referer === 'https://localhost'; }

/** Chófer con trabajo entre manos: servicio empezado o devuelto, o uno sin terminar que empieza en menos de una hora o empezó hace menos de doce. */
function appshell_busy(array $u): bool {
    if (app_role($u) !== 'driver') return false;
    ensure_task_schema(); $who = tc_label($u);
    if (q("SELECT 1 FROM app_task WHERE who=? AND status IN ('run','back') LIMIT 1", [$who])->fetch()) return true;
    $now = app_now(); $a = (clone $now)->modify('-12 hours')->format('Y-m-d H:i'); $b = (clone $now)->modify('+60 minutes')->format('Y-m-d H:i');
    $sv = app_services_range(substr($a, 0, 10), substr($b, 0, 10), $who); $mk = app_task_marks($u, $sv);
    foreach ($sv as $s) {
        if (($s['state'] ?? '') === 'doing') return true;
        if (($s['state'] ?? '') === 'done' || in_array($mk[$s['id']]['status'] ?? '', ['sent', 'ok'], true)) continue;
        $t = ($s['day'] ?? '') . ' ' . (($s['time'] ?? '') ?: '00:00'); if ($t >= $a && $t <= $b) return true;
    }
    return false;
}

const APPSHELL_OLD_TXT = ['fr' => ['Mettez l’application à jour', 'Mettre à jour', 'Ouvrez Google Play, cherchez Sabor Voyage Team et touchez « Mettre à jour ».'], 'en' => ['Update the app', 'Update', 'Open Google Play, find Sabor Voyage Team and tap “Update”.'],
    'es' => ['Actualiza la aplicación', 'Actualizar', 'Abre Google Play, busca Sabor Voyage Team y pulsa «Actualizar».'], 'ar' => ['حدِّث التطبيق', 'تحديث', 'افتح Google Play وابحث عن Sabor Voyage Team ثم اضغط «تحديث».']];

/** ¿Hay que pedir la actualización en lugar de contestar? En pruebas no: esa app no está en Google Play. */
function appshell_old_stop(array $u): bool { return !essai_env() && (int)(appshell_conf()['native']['must'] ?? 0) > 0 && appshell_old((string)($_SERVER['HTTP_REFERER'] ?? '')) && !appshell_busy($u); }

/** El día de un paquete antiguo: el propio usuario y la tarjeta; ni servicios, ni nombres, ni importes, ni otras pestañas. */
function appshell_old_day(array $u, array $day): array {
    [$t, $b, $h] = APPSHELL_OLD_TXT[app_lang_of($u)];
    return ['role' => 'viewer', 'edit' => false, 'add' => false, 'cico' => false, 'me' => $day['me'], 'day' => $day['day'], 'today' => $day['today'], 'now' => $day['now'], 'open' => [], 'review' => null, 'drivers' => [], 'fleet' => false, 'vman' => false,
        'tabs' => ['day'], 'cat' => $day['cat'], 'scope' => [], 'colors' => ['↑' => '#B4532A'], 'kinds' => $day['kinds'], 'admin_url' => '', 'admin_sso' => false, 'unread' => 0, 'chat_unread' => 0, 'push' => $day['push'],
        'services' => [['id' => 'maj', 'type' => 'trf', 'kc' => 'ville', 'day' => $day['day'], 'time' => '', 'from' => $t, 'to' => 'Google Play', 'client' => $b, 'who' => '↑', 'note' => $h, 'state' => 'todo']]];
}
