<?php
declare(strict_types=1);
/* Idioma de los correos al cliente = idioma de la web al reservar.
   Crea reservas reales con booking_create() en FR/EN/ES/AR (y sin idioma, o con uno invalido) para alojamiento, excursion, transfer y chofer,
   y comprueba que bono, factura/abono, recordatorio, WhatsApp y enlaces salen en ese idioma.
   Uso: php admin/tests/lang_test.php   (SQLite temporal; escribe admin/config.local.php solo si no existe y lo borra). */
$sm = sys_get_temp_dir() . '/sv_lg_' . getmypid();
if (!getenv('SV_LG_CHILD')) {
    file_put_contents($sm, "#!/bin/sh\ncat >> $sm.log\n"); chmod($sm, 0755);
    passthru('SV_LG_CHILD=' . escapeshellarg($sm) . ' ' . escapeshellarg(PHP_BINARY) . ' -d sendmail_path=' . escapeshellarg($sm) . ' ' . escapeshellarg(__FILE__), $rc); @unlink($sm); @unlink($sm . '.log'); exit($rc);
}
$sm = (string)getenv('SV_LG_CHILD');
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_lg_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret',
    'payments' => ['gateway' => 'sandbox', 'min_form_ms' => 0, 'ip_hourly' => 999, 'ip_pending_acc' => 999], 'notify_email' => 'test@example.com', 'mail_from' => 'noreply@example.com', 'public_url' => 'https://saborvoyage.test/'], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis', 'notify', 'reminder', 'review_mail'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0; function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema(); ensure_booking_schema(); ensure_bureau_schema(); promo_ensure();
$seed = json_decode((string)file_get_contents("$root/src/seed.json"), true);
foreach (['acc', 'exc', 'fleet', 'loc', 'tarif'] as $k) foreach ($seed[$k] ?? [] as $i => $d) { $id = $d['id']; unset($d['id']); $d['o'] = $i; doc_put($k, $id, $d, 'install'); }
doc_put('site', 'main', $seed['site'] ?? [], 'install'); mad_mark();
if (getenv('SV_RESET')) { db()->exec('DELETE FROM bookings'); }

/** Correos nuevos desde la ultima llamada: [asunto, html, texto] de cada uno. */
function new_mails(): array {
    global $sm; $f = $sm . '.log'; $raw = is_file($f) ? (string)file_get_contents($f) : ''; @unlink($f); if ($raw === '') return [];
    $out = [];
    foreach (preg_split('/^Subject: /m', $raw, -1, PREG_SPLIT_NO_EMPTY) as $m) {
        if (!preg_match('/^=\?UTF-8\?B\?([^?]+)\?=/', $m, $s)) continue;
        $html = $text = '';
        preg_match_all('/Content-Type: text\/(plain|html); charset=UTF-8\r?\nContent-Transfer-Encoding: base64\r?\n\r?\n([A-Za-z0-9+\/=\r\n]+)/', $m, $parts, PREG_SET_ORDER);
        foreach ($parts as $p) { $v = base64_decode(preg_replace('/\s+/', '', $p[2])); if ($p[1] === 'html') $html = $v; else $text = $v; }
        $out[] = [base64_decode($s[1]), $html, $text];
    }
    return $out;
}
$off = random_int(100, 3000);   // fechas lejanas y distintas en cada pasada: la BD compartida de CI puede tener bloqueos de otras pruebas
$day = fn(int $n) => gmdate('Y-m-d', time() + 86400 * ($n + $off));
$cat = doc_all();
$acc = $cat['acc'][0]; $unit = null; foreach ($acc['units'] as $u) if ((float)($u['p'] ?? 0) > 0) { $unit = $u; break; }
$exc = null; foreach ($cat['exc'] as $e) if ((float)($e['p'] ?? 0) > 0 && empty($e['soldout'])) { $exc = $e; break; }
ok($acc && $unit && $exc, 'catálogo semilla con alojamiento y excursión');
$in = fn(array $x) => $x + ['accepted' => true, 'el' => 99999, 'website' => '', 'pay' => 'full', 'method' => 'card', 'customer' => ['name' => 'Léa Martin', 'email' => 'lea@example.com', 'phone' => '+33 6 12 34 56 78']];
$mkIn = [
    'acc' => fn() => $in(['kind' => 'acc', 'item' => $acc['id'], 'unit' => $unit['id'], 'a' => $day(40), 'b' => $day(43), 'arr' => '17:30']),
    'exc' => fn() => $in(['kind' => 'exc', 'item' => $exc['id'], 'd' => $day(30), 'n' => 2, 'hotel' => 'Riad Test']),
];
// alojamiento y excursión pasan por el servidor entero; la prueba exige que lang llegue a la BD y a los correos
$LG = SITE_LANGS;   // fr, en, es, ar + de, ru, zh, ja, ko (28-dic-2026)
$title = fn(string $l, string $k) => mail_texts($l)[$k];
$refs = [];
foreach ($LG as $lg) foreach ($mkIn as $kind => $f) {
    $p = $f(); $p['lang'] = $lg; if ($kind === 'acc') { $n = array_search($lg, $LG); $p['a'] = $day(40 + 10 * $n); $p['b'] = $day(43 + 10 * $n); }
    try { $r = booking_create($p); } catch (Throwable $e) { ok(false, "crear $kind/$lg: " . $e->getMessage()); continue; }
    $b = booking_get($r['ref']); $refs[$kind][$lg] = $b['ref'];
    ok($b['lang'] === $lg, "$kind: idioma guardado = $lg");
}
// fallback: sin idioma, idioma invalido, y Referer de /en/
$p = $mkIn['exc'](); unset($p['lang']); $b = booking_get(booking_create($p)['ref']); ok($b['lang'] === 'fr', 'sin idioma → fr');
$p = $mkIn['exc'](); $p['lang'] = 'zz'; $b = booking_get(booking_create($p)['ref']); ok($b['lang'] === 'fr', 'idioma invalido → fr');
$p = $mkIn['exc'](); $p['lang'] = ["x"]; $b = booking_get(booking_create($p)['ref']); ok($b['lang'] === 'fr', 'idioma como array → fr');
$_SERVER['HTTP_REFERER'] = 'https://saborvoyage.com/es/excursions'; $p = $mkIn['exc'](); unset($p['lang']); $b = booking_get(booking_create($p)['ref']); ok($b['lang'] === 'es', 'sin idioma pero venía de /es/ → es');
$_SERVER['HTTP_REFERER'] = 'https://saborvoyage.com/ar/'; $p = $mkIn['exc'](); unset($p['lang']); $b = booking_get(booking_create($p)['ref']); ok($b['lang'] === 'ar', 'sin idioma pero venía de /ar/ → ar');
$_SERVER['HTTP_REFERER'] = 'https://saborvoyage.com/es/excursions'; $p = $mkIn['exc'](); $p['lang'] = 'en'; $b = booking_get(booking_create($p)['ref']); ok($b['lang'] === 'en', 'el idioma enviado manda sobre el Referer');
unset($_SERVER['HTTP_REFERER']);
ok(booking_lang(['lang' => 'EN']) === 'en' && booking_lang([]) === 'fr', 'booking_lang: mayúsculas y vacío');
// transfer y chofer: el servidor los guarda con el mismo booking_lang (una sola ruta de código); se comprueba que el JS lo envía
foreach (['transfer.js', 'chauf.js', 'kit.js'] as $js) ok(preg_match('/lang:window\.I18N\?I18N\.L:\'fr\'/', (string)file_get_contents("$root/../$js")) === 1, "$js envía lang de la web");
ok(substr_count((string)file_get_contents($root . '/src/booking.php'), 'booking_lang($in)') === 1, 'una sola ruta de código guarda el idioma (todos los servicios)');

// correos: bono (pago confirmado), recordatorio, WhatsApp, enlaces
if (count($refs['acc'] ?? []) < 4 || count($refs['exc'] ?? []) < 4) { echo "\nReservas no creadas, no se puede seguir\n"; exit(1); }
$all = array_merge(array_values($refs['acc']), array_values($refs['exc']));
foreach ($all as $ref) { $b = booking_get($ref); q("UPDATE bookings SET status='paid', paid_c=total_c, paid_at=? WHERE ref=?", [gmdate('Y-m-d H:i:s', time() - 86400), $ref]); }
new_mails();
foreach (['acc', 'exc'] as $kind) foreach ($LG as $lg) {
    $b = booking_get($refs[$kind][$lg]); new_mails();
    $sent = send_voucher($b); $m = new_mails(); $m = $m[0] ?? ['', '', ''];
    ok($sent && $m[1] !== '', "$kind/$lg: bono enviado");
    ok(str_contains($m[1], '<html lang="' . $lg . '"') && str_contains($m[0], $title($lg, 'voucher_title') === '' ? '' : mail_fill_text($title($lg, 'voucher_title'), mail_vars_real($b, null))), "$kind/$lg: bono con html lang y asunto en $lg");
    ok(str_contains($m[2], $title($lg, 'hello')), "$kind/$lg: saludo en $lg");
    $pre = lang_prefix($lg); ok(str_contains($m[1], 'https://saborvoyage.test' . $pre . '/annulation'), "$kind/$lg: enlace de cancelación " . ($pre ?: '(FR sin prefijo)'));
    foreach (array_diff($LG, [$lg]) as $o) { $h = $title($o, 'hello'); if ($h !== $title($lg, 'hello')) ok(!str_contains($m[2], $h), "$kind/$lg: sin saludo de $o"); }
    // recordatorio
    $c = rem_content($b); ok($c['lang'] === $lg && $c['title'] === rem_texts($lg)['title'], "$kind/$lg: recordatorio en $lg");
    if (rem_send($b, 'o', 'team@example.com')) { $r = new_mails()[0] ?? ['', '', '']; ok(str_contains($r[1], '<html lang="' . $lg . '"'), "$kind/$lg: correo de recordatorio con html lang $lg"); } else ok(false, "$kind/$lg: recordatorio enviado");
    // WhatsApp
    $w = wa_confirm_text($b); $exp = ['fr' => 'Réservation confirmée', 'en' => 'Booking confirmed', 'es' => 'Reserva confirmada', 'ar' => '', 'de' => 'Buchung bestätigt', 'ru' => 'Бронирование подтверждено', 'zh' => '预订已确认', 'ja' => 'ご予約が確定しました', 'ko' => '예약이 확정되었습니다'][$lg];
    ok($exp === '' ? preg_match('/\p{Arabic}/u', $w) === 1 : str_contains($w, $exp), "$kind/$lg: texto WhatsApp en $lg");
}
// idiomas nuevos: ninguna tabla se queda sin una clave (si falta, saldría en francés a medias)
$keys = fn(array $a) => array_keys($a);
foreach (SITE_LANGS_X as $lg) {
    ok($keys(mail_texts($lg, true)) === $keys(mail_texts('en', true)), "$lg: textos del bono completos");
    ok($keys(rem_texts($lg)) === $keys(rem_texts('en')), "$lg: textos del recordatorio completos");
    ok($keys(langx('dgm')[$lg]) === $keys(langx('dgm')['de']) && dgm_t($lg, 'st_rejected') !== dgm_t('fr', 'st_rejected') && dgm_t($lg, 'cx_full_intro', ['amount' => '10 MAD']) !== '' && str_contains(dgm_t($lg, 'cx_full_intro', ['amount' => '10 MAD']), '10 MAD'), "$lg: textos de cambios y cancelaciones completos");
    ok(isset(langx('review')[$lg]['btn']['google']) && review_mail_build($lg, 'google', 'https://example.com/r', 'Ana')[0] === langx('review')[$lg]['subj'], "$lg: correo de reseña");
    ok(ldate('2026-12-19', $lg) !== ldate('2026-12-19', 'fr') && str_contains(ldatetime('2026-12-19', '15:15', $lg), '15:15'), "$lg: fecha larga");
    ok(doc_lang($lg) === 'en' && lang_prefix($lg) === '/' . $lg, "$lg: factura PDF en inglés y enlaces a /$lg/");
}
foreach (array_keys(langx('dgm')['de']) as $k) if (dgm_t('en', $k) === $k) ok(false, "clave dgm desconocida: $k");
ok(doc_lang('ar') === 'fr' && doc_lang('es') === 'es' && site_lang('xx') === 'fr' && site_lang(null) === 'fr', 'idiomas de siempre: sin cambios');
$_SERVER['HTTP_REFERER'] = 'https://saborvoyage.com/ja/excursions'; ok(booking_lang([]) === 'ja' && booking_lang(['lang' => 'zh-CN']) === 'zh', 'idioma por Referer /ja/ y zh-CN'); unset($_SERVER['HTTP_REFERER']);

// reserva antigua sin idioma (NULL / vacío / valor raro): todo en FR y sin errores
foreach ([null, '', 'xx'] as $i => $bad) {
    $ref = $refs['exc']['fr']; $b = booking_get($ref); $b['lang'] = $bad; new_mails();
    $ok1 = invoice_mail_customer($b, null, true); $m = new_mails()[0] ?? ['', '', ''];
    ok($ok1 && str_contains($m[1], '<html lang="fr"'), 'reserva antigua con lang ' . var_export($bad, true) . ': bono en FR');
    ok(rem_content($b)['lang'] === 'fr', 'reserva antigua: recordatorio en FR');
}
// factura: el idioma queda en la instantánea; AR cae a FR en el PDF (sin tipografía árabe) pero el correo sale en árabe
$b = booking_get($refs['acc']['en']); $row = invoice_issue($b, 'pay');
ok($row && invoice_snap($row)['lang'] === 'en', 'factura de reserva EN: instantánea en en');
$b = booking_get($refs['acc']['es']); $row = invoice_issue($b, 'pay'); ok($row && invoice_snap($row)['lang'] === 'es', 'factura de reserva ES: instantánea en es');
echo $fail ? "\n$fail ECHEC(S)\n" : "\nTout est bon.\n"; exit($fail ? 1 : 0);
