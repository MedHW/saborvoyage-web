<?php
declare(strict_types=1);
/* Recordatorio de la vispera + reenvio por WhatsApp.
   Uso: SV_DSN=... SV_USER=... SV_PASS=... php admin/tests/reminder_test.php   (sin variables: SQLite temporal). Escribe admin/config.local.php solo si no existe y lo borra. */
$sm = sys_get_temp_dir() . '/sv_sm_' . getmypid();
if (!getenv('SV_REM_CHILD')) {   // sendmail_path solo se puede fijar al arrancar PHP: se relanza con un falso sendmail que guarda los correos
    file_put_contents($sm, "#!/bin/sh\ncat >> $sm.log\n"); chmod($sm, 0755);
    passthru('SV_REM_CHILD=' . escapeshellarg($sm) . ' ' . escapeshellarg(PHP_BINARY) . ' -d sendmail_path=' . escapeshellarg($sm) . ' ' . escapeshellarg(__FILE__), $rc); @unlink($sm); @unlink($sm . '.log'); exit($rc);
}
$sm = (string)getenv('SV_REM_CHILD');
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_rem_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret',
    'payments' => ['gateway' => 'payzone'], 'notify_email' => 'test@example.com', 'mail_from' => 'noreply@example.com'], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis', 'notify', 'reminder'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0; function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
define('SM', $sm);
$mails = fn() => is_file(SM . '.log') ? substr_count((string)file_get_contents(SM . '.log'), "\nSubject:") + (str_starts_with((string)file_get_contents(SM . '.log'), 'Subject:') ? 1 : 0) : 0;
create_schema(); ensure_booking_schema(); ensure_bureau_schema(); promo_ensure();
if (getenv('SV_RESET')) { db()->exec('DELETE FROM bookings'); db()->exec("DELETE FROM meta WHERE k LIKE 'rm:%'"); }
$tom = rem_tomorrow(); $day2 = (new DateTime($tom))->modify('+3 day')->format('Y-m-d'); $old = '2020-01-01 10:00:00';
$mk = function (string $kind, array $d, string $s, string $e, string $lang = 'fr', string $gw = 'payzone', int $paid = 48000) use ($old) {
    $ref = new_ref($kind);
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,paid_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at,paid_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$ref, $kind, 'paid', 'dep', 'MAD', 60000, $paid, $paid, 'MAD', $paid, 'Léa Martin', 'lea@example.com', '+212 600 000 000', $lang, 'x', 'u1', $kind === 'acc' ? 'Villa Targa · Suite' : 'Aéroport → Hôtel Palmeraie', $s, $e, json_encode($d), $gw, '', '127.0.0.1', $old, $old, $old]);
    return $ref;
};
$tr = fn($date, $rdate) => ['tkind' => 'air', 'from' => ['name' => 'Aéroport RAK', 'city' => 'Marrakech'], 'to' => ['name' => 'Hôtel Palmeraie', 'city' => 'Marrakech'], 'date' => $date, 'time' => '10:00', 'trip' => $rdate ? 'ret' : 'one', 'rdate' => $rdate, 'rtime' => '15:30', 'passengers' => 3, 'vehicle_label' => 'Minivan', 'child_seats' => 0, 'flight' => 'AT123'];
$a1 = $mk('transfer', $tr($tom, $day2), $tom, $day2);          // ida mañana
$a2 = $mk('transfer', $tr($day2, $tom), $day2, $day2, 'es');   // regreso mañana
$a3 = $mk('acc', ['nights' => 3, 'arr' => '18:30'], $tom, $day2, 'en');
$a4 = $mk('transfer', $tr($tom, ''), $tom, $tom, 'fr', 'sandbox');
$a5 = $mk('transfer', $tr($tom, ''), $tom, $tom); q('UPDATE bookings SET is_test=1 WHERE ref=?', [$a5]);
$a6 = $mk('transfer', $tr($tom, ''), $tom, $tom); q('UPDATE bookings SET paid_at=? WHERE ref=?', [gmdate('Y-m-d H:i:s'), $a6]);
$a7 = $mk('acc', ['nights' => 1], $day2, $day2);
$a8 = $mk('exc', ['people' => 2, 'hotel' => 'Riad Yasmine'], $tom, $tom, 'ar');
$a9 = $mk('transfer', $tr($tom, ''), $tom, $tom); q("UPDATE bookings SET status='cancelled' WHERE ref=?", [$a9]);
$due = array_map(fn($x) => $x[0]['ref'] . ':' . $x[1], rem_due());
sort($due); $exp = [$a1 . ':o', $a2 . ':r', $a3 . ':o', $a8 . ':o']; sort($exp);
ok($due === $exp, 'selección: ida, regreso, alojamiento, excursión; sin TEST/sandbox/recién pagada/lejana/cancelada (' . implode(',', $due) . ')');
[$n, $ko, $l, $ran] = rem_run(true, true); ok($ran && count($l) === 4 && $n === 0, 'dry-run lista 4 y no envía');
[$n, $ko] = rem_run(true); ok($n === 4 && $ko === 0, 'envía 4 recordatorios');
[$n2] = rem_run(true); ok($n2 === 0, 'segunda pasada: no repite');
$log = (string)file_get_contents($sm . '.log');
ok($mails() >= 4 && str_contains($log, 'lea@example.com'), 'correos entregados al cliente (' . $mails() . ')');
foreach (['fr', 'en', 'es', 'ar'] as $lg) { $b = booking_get($lg === 'fr' ? $a1 : ($lg === 'es' ? $a2 : ($lg === 'en' ? $a3 : $a8))); $c = rem_content($b, ($lgs = rem_legs($b)) ? (string)reset($lgs) : 'o');
    ok($c['title'] === rem_texts($lg)['title'] && $c['rows'] !== [], "contenido $lg: título y filas"); }
$c1 = rem_content(booking_get($a1)); $flat = json_encode($c1['rows'], JSON_UNESCAPED_UNICODE);
ok(str_contains($flat, '10:00') && str_contains($flat, 'AT123') && str_contains($flat, '120,00') && !str_contains($flat, 'Payé en ligne') && !str_contains($flat, 'Total'), 'transfert: hora, vuelo y saldo (sin totales)');
$c2 = rem_content(booking_get($a2), 'r'); $f2 = json_encode($c2['rows'], JSON_UNESCAPED_UNICODE);
ok(str_contains($f2, '15:30') && str_contains($f2, 'Hôtel Palmeraie'), 'regreso: se recoge en el destino de la ida');
$c3 = rem_content(booking_get($a3)); ok(str_contains(json_encode($c3['rows']), '18h30'), 'alojamiento: hora de llegada');
$w = wa_confirm_text(booking_get($a3)); ok(str_contains($w, 'Booking confirmed') && str_contains($w, '18h30') && !str_contains($w, 'PDF'), 'WhatsApp confirmación en el idioma del cliente');
$lk = wa_link(booking_get($a3), $w); ok($lk && str_starts_with($lk, 'https://wa.me/212600000000?text=') && !str_contains($lk, ' '), 'enlace wa.me con prefijo internacional');
ok(wa_link(['phone' => '0612'], 'x') === null, 'teléfono incompleto: sin enlace');
$sent = rem_send(booking_get($a1), 'o', 'team@example.com');
preg_match_all('/^Subject: =\?UTF-8\?B\?([^?]+)\?=/m', (string)file_get_contents($sm . '.log'), $mm_); $subj = array_map('base64_decode', $mm_[1]);
ok($sent && str_starts_with((string)end($subj), '[TEST]') && str_contains((string)file_get_contents($sm . '.log'), 'team@example.com'), 'envío de prueba al equipo con [TEST]');
echo $fail ? "\n$fail ECHEC(S)\n" : "\nTout est bon.\n"; exit($fail ? 1 : 0);
