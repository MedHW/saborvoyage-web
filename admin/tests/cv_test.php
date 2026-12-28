<?php
declare(strict_types=1);
/* Opiniones de clientes (cv.php): envío único, enlace de un solo uso, filtro, moderación y permisos.
   Uso: SV_DSN=... SV_USER=... SV_PASS=... php admin/tests/cv_test.php   (sin variables: SQLite temporal). Escribe admin/config.local.php solo si no existe y lo borra. */
$sm = sys_get_temp_dir() . '/sv_sm_' . getmypid();
if (!getenv('SV_REM_CHILD')) {   // sendmail_path solo se puede fijar al arrancar PHP: se relanza con un falso sendmail que guarda los correos
    file_put_contents($sm, "#!/bin/sh\ncat >> $sm.log\n"); chmod($sm, 0755);
    passthru('SV_REM_CHILD=' . escapeshellarg($sm) . ' ' . escapeshellarg(PHP_BINARY) . ' -d sendmail_path=' . escapeshellarg($sm) . ' ' . escapeshellarg(__FILE__), $rc); @unlink($sm); @unlink($sm . '.log'); exit($rc);
}
$sm = (string)getenv('SV_REM_CHILD');
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_cv_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret',
    'payments' => ['gateway' => 'payzone'], 'notify_email' => 'test@example.com', 'mail_from' => 'noreply@example.com'], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis', 'notify', 'reminder', 'review_mail', 'cv'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0; function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
define('SM', $sm);
$mails = fn() => is_file(SM . '.log') ? substr_count((string)file_get_contents(SM . '.log'), "\nSubject:") + (str_starts_with((string)file_get_contents(SM . '.log'), 'Subject:') ? 1 : 0) : 0;
create_schema(); ensure_booking_schema(); ensure_bureau_schema(); promo_ensure();
if (getenv('SV_RESET')) { db()->exec('DELETE FROM bookings'); try { db()->exec('DELETE FROM cv_rev'); } catch (Throwable $e) {} db()->exec("DELETE FROM meta WHERE k LIKE 'cv_%'"); }

cv_schema();
$tz = new DateTimeZone('Africa/Casablanca'); $today = (new DateTime('now', $tz))->format('Y-m-d');
$yday = (new DateTime('yesterday', $tz))->format('Y-m-d'); $old = '2020-01-01 10:00:00';
$mk = function (string $kind, string $s, string $e, string $lang = 'fr', string $name = 'Léa Martin', string $gw = 'payzone', string $mail = 'lea@example.com') use ($old) {
    $ref = new_ref($kind);
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,paid_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at,paid_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$ref, $kind, 'paid', 'dep', 'MAD', 60000, 48000, 48000, 'MAD', 48000, $name, $mail, '+212 600 000 000', $lang, $kind === 'acc' ? 'villa1' : 'exc1', 'u1', $kind === 'acc' ? 'Villa Targa · Suite' : 'Atardecer en Agafay', $s, $e, '{}', $gw, '', '127.0.0.1', $old, $old, $old]);
    return $ref;
};
$nowTs = time(); $late = $nowTs + 3 * 3600;   // cualquier momento del día; las fechas se eligen para que toque
/* hoy a las 12:00 de Marruecos, para que las 10:00 ya hayan pasado */
$noon = (new DateTime($today . ' 12:00:00', $tz))->getTimestamp();
$e1 = $mk('exc', $yday, $yday, 'es');                 // excursión de ayer -> hoy 10:00 toca
$a1 = $mk('acc', $yday, $today, 'en', 'Sam');         // salida hoy -> hoy 10:00 toca; un solo nombre
$e2 = $mk('exc', $yday, $yday, 'fr', 'Léa Martin', 'sandbox');
$e3 = $mk('exc', $yday, $yday); q('UPDATE bookings SET is_test=1 WHERE ref=?', [$e3]);
$e4 = $mk('exc', $yday, $yday); q("UPDATE bookings SET status='cancelled' WHERE ref=?", [$e4]);
$t1 = $mk('transfer', $yday, $yday);                  // transfer: fuera por defecto
$e5 = $mk('exc', '2020-02-01', '2020-02-01');         // antigua
$e6 = $mk('exc', $yday, $yday, 'fr', 'Léa Martin', 'payzone', 'no-es-correo');
ok(cv_run(false, $noon) === [0, 0, [], false], 'apagado de serie: no sale nada');
ok(cv_ok(['role' => 'owner']) && cv_ok(['role' => 'manager']) && !cv_ok(['role' => 'reception']) && !cv_ok(['role' => 'viewer']), 'solo dirección modera');
ok(!sup_allows(['role' => 'viewer', 'scope' => 'resa,stats'], '#dir') && !sup_allows(['role' => 'viewer', 'scope' => 'resa'], sup_section_of('/avis-clients')), 'cuenta de soutien: sin acceso');
ok(sup_section_of('/avis-clients') === '#dir' && !sup_allows(['role' => 'reception'], sup_section_of('/avis-clients')) && !rcp_page(['role' => 'reception'], '/avis-clients'), 'recepción: sin acceso a /avis-clients (permiso del servidor)');
ok(sup_allows(['role' => 'manager'], sup_section_of('/avis-clients')) && sup_allows(['role' => 'owner'], sup_section_of('/avis-clients')), 'dirección: acceso');
nt_meta_set('cv_on', $yday);
[$n, $ko, $l] = cv_run(true, $noon); sort($l); $exp = [$e1, $a1]; sort($exp);
ok($l === $exp && $n === 0, 'simulación: excursión y alojamiento; sin sandbox/TEST/cancelada/transfer/antigua/correo malo (' . implode(',', $l) . ')');
[$n, $ko] = cv_run(false, $noon - 3600 * 3); ok($n === 0, 'antes de las 10:00 no sale');
[$n, $ko, $l] = cv_run(false, $noon); ok($n === 2 && $ko === 0, 'envía 2 correos');
[$n2] = cv_run(false, $noon); ok($n2 === 0, 'segunda pasada: no repite');
$log = (string)file_get_contents($sm . '.log');
$dec = $log; if (preg_match_all('/Content-Transfer-Encoding: base64\r?\n\r?\n([A-Za-z0-9+\/=\r\n]+)/', $log, $b64)) foreach ($b64[1] as $x) $dec .= "\n" . base64_decode(preg_replace('/\s+/', '', $x));
$dec .= "\n" . quoted_printable_decode($log);
ok(substr_count($log, "\nSubject:") + (str_starts_with($log, 'Subject:') ? 1 : 0) >= 2 && str_contains($log, 'lea@example.com'), 'correos entregados');
ok(preg_match_all('~/avis/([a-f0-9]{32})~', $dec, $mm) >= 2, 'el correo lleva el enlace /avis/<código>');
$codes = array_unique($mm[1]); ok(count($codes) === 2, 'dos códigos distintos');
$cE = null; $cA = null;
foreach ($codes as $c) { $r = cv_row_by_code($c); if ($r['booking_ref'] === $e1) $cE = $c; if ($r['booking_ref'] === $a1) $cA = $c; }
ok($cE && $cA, 'cada código está ligado a su reserva');
ok(q('SELECT COUNT(*) c FROM cv_rev WHERE tok=?', [$cE])->fetch()['c'] == 0, 'el código no se guarda en claro (solo su huella)');
ok(str_contains($dec, 'Dar mi opinión') && str_contains($dec, 'Share my opinion') && str_contains($dec, 'Hola Léa') && str_contains($dec, 'Hello Sam'), 'cada correo en el idioma de su reserva (es y en)');
/* estado público */
$st = cv_public_state($cE); ok($st['state'] === 'open' && $st['lang'] === 'es' && $st['full'] === 'Léa M.' && $st['first'] === 'Léa' && !isset($st['ref']) && !str_contains(json_encode($st), 'SV-'), 'estado abierto, sin referencia ni apellido');
ok(cv_public_state('0123456789abcdef0123456789abcdef')['state'] === 'invalid' && cv_public_state('zz')['state'] === 'invalid', 'código desconocido: invalid');
$sa = cv_public_state($cA); ok($sa['full'] === 'Sam' && $sa['lang'] === 'en', 'un solo nombre: sin inicial');
/* publicar */
ok(cv_submit($cE, ['score' => 0])['error'] === 'score' && cv_submit($cE, ['score' => 11])['error'] === 'score', 'nota fuera de 1-10: rechazada');
ok(cv_row_by_code($cE)['state'] === 'sent', 'una nota inválida no gasta el enlace');
$r = cv_submit($cE, ['score' => 10, 'text' => "  Magnifique soirée.  \n\n\n\n\nMerci !", 'name' => 'a']);
ok(!empty($r['ok']) && $r['state'] === 'pub', 'comentario limpio: publicado al instante');
$r2 = cv_submit($cE, ['score' => 5, 'text' => 'otra']); ok($r2['error'] === 'done' && $r2['http'] === 409, 'segundo intento con el mismo enlace: rechazado (un solo uso)');
ok(cv_public_state($cE)['state'] === 'done', 'enlace gastado: estado done');
$pl = cv_public_list('exc', 'exc1'); $j = json_encode($pl);
ok($pl['n'] === 1 && $pl['avg'] === 10.0 && $pl['items'][0]['n'] === 'Léa M.' && !str_contains($j, 'SV-') && !str_contains($j, 'Martin') && !str_contains($j, 'example.com'), 'lista pública: nombre e inicial, sin apellido, referencia ni correo');
ok(!str_contains($pl['items'][0]['t'], "\n\n\n"), 'texto limpiado (saltos de línea recortados)');
/* nombre elegido y retenidos */
$rs = q('SELECT booking_ref FROM cv_rev WHERE booking_ref=?', [$a1])->fetch();
$r = cv_submit($cA, ['score' => 3, 'text' => 'Llámeme al +212 600 11 22 33 o visite www.ofertas.com', 'name' => 'c']);
ok(!empty($r['ok']) && $r['state'] === 'hold' && $r['g'] === '', 'teléfono/enlace: retenido, sin botón de Google');
$pl = cv_public_list('acc', 'villa1'); ok($pl['n'] === 0 && !$pl['items'], 'lo retenido no sale en la web');
foreach (['visite https://x.io', 'mail me a@b.com', 'cabrón', 'call 0612345678', 'Super séjour, 5 nuits'] as $i => $t) ok((cv_flag($t) === '') === ($i === 4), 'filtro: «' . $t . '»');
/* moderación */
$id = (int)q('SELECT id FROM cv_rev WHERE booking_ref=?', [$a1])->fetch()['id'];
$u = ['role' => 'owner', 'name' => 'Dir', 'username' => 'dir'];
cv_act($u, ['act' => 'show', 'id' => $id]); $pl = cv_public_list('acc', 'villa1'); ok($pl['n'] === 1 && $pl['items'][0]['n'] === '', 'aprobar: aparece, nombre vacío = «cliente verificado»');
cv_act($u, ['act' => 'reply', 'id' => $id, 'reply' => '<b>Merci</b> pour votre retour']); $pl = cv_public_list('acc', 'villa1'); ok($pl['items'][0]['r'] === 'Merci pour votre retour', 'respuesta sin HTML');
cv_act($u, ['act' => 'hide', 'id' => $id]); ok(cv_public_list('acc', 'villa1')['n'] === 0, 'ocultar: desaparece de la web al instante');
ok((string)q('SELECT mod_by FROM cv_rev WHERE id=?', [$id])->fetch()['mod_by'] === 'Dir' && q('SELECT COUNT(*) c FROM cv_rev')->fetch()['c'] == 2, 'queda quién lo hizo y nada se borra');
cv_act($u, ['act' => 'show', 'id' => $id]); ok(cv_public_list('acc', 'villa1')['n'] === 1, 'volver a mostrar');
/* Google tras 9 o 10 */
nt_meta_set('x', '1'); $b3 = $mk('exc', $yday, $yday); cv_send_one(booking_get($b3));
$c3 = (function () use ($b3) { return q('SELECT tok FROM cv_rev WHERE booking_ref=?', [$b3])->fetch()['tok']; })(); ok(strlen($c3) === 64, 'huella sha256 guardada');
/* caducidad */
$b4 = $mk('exc', $yday, $yday, 'fr', 'Ana Ruiz', 'payzone', 'ana@example.com'); cv_send_one(booking_get($b4));
q("UPDATE cv_rev SET exp_at='2020-01-01 00:00:00' WHERE booking_ref=?", [$b4]);
$tk4 = q('SELECT tok FROM cv_rev WHERE booking_ref=?', [$b4])->fetch()['tok'];
ok(cv_row_by_code('abc') === null, 'código mal formado');
/* idiomas del correo */
foreach (SITE_LANGS as $lg) { [$s_, $h_, $t_] = cv_mail_for(['lang' => $lg, 'customer_name' => 'Léa Martin'], 'https://saborvoyage.com/avis/' . str_repeat('a', 32));
    ok($s_ !== '' && str_contains($h_, CV_BTN[$lg]) && str_contains($t_, '/avis/') && !str_contains($h_, 'Google'), "correo $lg: botón propio"); }
ok(cv_mail_for(['lang' => 'xx', 'customer_name' => 'A'], 'https://x/avis/' . str_repeat('b', 32))[0] === REVIEW_T['fr']['subj'], 'idioma desconocido: FR');
echo $fail ? "\n$fail ECHEC(S)\n" : "\nTout est bon.\n"; exit($fail ? 1 : 0);
