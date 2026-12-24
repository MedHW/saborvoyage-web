<?php
declare(strict_types=1);
/* DGM (modificaciones y cancelaciones): plazos, historial, calendarios, correos. SQLite temporal. Uso: php admin/tests/dgm_test.php */
$cap = sys_get_temp_dir() . '/sv_dgm_mail.txt';
if (getenv('SV_DGM_CAP') === false) { @unlink($cap); passthru('SV_DGM_CAP=1 ' . escapeshellarg(PHP_BINARY) . ' -d ' . escapeshellarg('sendmail_path=/bin/sh -c ' . escapeshellarg('cat >> ' . $cap) . ' --') . ' ' . escapeshellarg(__FILE__), $rc); @unlink($cap); exit($rc); }
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : config.local.php existe.\n"); exit(2); }
$dbf = sys_get_temp_dir() . '/sv_dgm_' . getmypid() . '.db';
file_put_contents($conf, '<?php return ' . var_export(['dsn' => 'sqlite:' . $dbf, 'user' => null, 'pass' => null, 'secret' => 't', 'payments' => ['gateway' => 'payzone'], 'notify_email' => 'team@x.com'], true) . ';');
register_shutdown_function(function () use ($conf, $dbf) { @unlink($conf); @unlink($dbf); });
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis', 'promo_views', 'resa_views', 'ambassadors', 'notify', 'teamcal', 'app', 'dgm', 'dgm_views'] as $f) require_once "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0; function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema(); ensure_booking_schema(); ensure_app_schema(); ensure_tc_schema(); ensure_bureau_schema(); dgm_schema();
$cap = sys_get_temp_dir() . '/sv_dgm_mail.txt';
function mails(): string {   // correos capturados, con los cuerpos base64 ya decodificados
    global $cap; $t = is_file($cap) ? (string)file_get_contents($cap) : ''; $o = $t;
    if (preg_match_all('/Content-Transfer-Encoding: base64\r?\n\r?\n([A-Za-z0-9+\/=\r\n]+)/', $t, $m)) foreach ($m[1] as $x) $o .= "\n" . base64_decode($x);
    if (preg_match_all('/Subject: (=\?UTF-8\?B\?[^\r\n]+)/', $t, $m)) foreach ($m[1] as $x) $o .= "\n" . iconv_mime_decode('Subject: ' . $x, 0, 'UTF-8');
    return $o;
}
function plus(string $mod): string { return (new DateTime('now', new DateTimeZone('Africa/Casablanca')))->modify($mod)->format('Y-m-d'); }
function plush(string $mod): array { $t = (new DateTime('now', new DateTimeZone('Africa/Casablanca')))->modify($mod); return [$t->format('Y-m-d'), $t->format('H:i')]; }
$n = 0;
function mk(string $kind, array $d, string $a, string $z, int $total = 100000, int $paid = 100000, string $lang = 'fr', array $x = []): array {
    global $n; $n++; $ref = 'SV-DG' . str_pad((string)$n, 5, '0', STR_PAD_LEFT);
    q("INSERT INTO bookings (ref,kind,status,pay_mode,total_c,due_c,paid_c,customer_name,email,phone,lang,gateway,created_at,updated_at,paid_at,details,note,item_id,unit_id,item_label,starts_on,ends_on) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
      [$ref, $kind, 'paid', 'full', $total, $total, $paid, 'Ana Cliente', 'ana@x.com', '+34 600 111 222', $lang, 'payzone', '2026-12-01', '2026-12-01', '2026-12-01 10:00:00', json_encode($d), '', $x['item'] ?? '', $x['unit'] ?? '', 'Servicio ' . $n, $a, $z]);
    return booking_get($ref);
}
function tr(string $mod, string $lang = 'fr', int $total = 20000): array { [$d, $t] = plush($mod); return mk('transfer', ['date' => $d, 'time' => $t, 'trip' => 'one', 'from' => ['name' => 'A', 'city' => 'Marrakech'], 'to' => ['name' => 'B', 'city' => 'Marrakech'], 'flight' => '', 'passengers' => 2], $d, $d, $total, $total, $lang); }

/* 1. Transfer >= 48 h: automatico */
$b = tr('+5 days', 'en'); $d2 = plus('+6 days');
$r = dgm_change($b, ['date' => $d2, 'time' => '10:30']);
$b1 = booking_get($b['ref']);
ok($r['tier'] === 'auto' && $b1['starts_on'] === $d2 && $b1['d']['time'] === '10:30', 'transfer ≥48 h: cambio automático aplicado');
ok(dgm_list($b['ref'])[0]['status'] === 'applied', 'item M1 aplicado');
ok(str_contains(mails(), 'Change confirmed') || str_contains(mails(), 'Subject: =?UTF-8?B?'), 'correo al cliente enviado');
ok(str_contains(mails(), COMPANY_MAIL_DEFAULT) && str_contains(mails(), 'Modification appliqu'), 'el equipo recibe el aviso');
/* 2. contacto: siempre */
$r = dgm_change($b1, ['phone' => '+212 661 000 111', 'email' => 'nuevo@x.com']);
$b2 = booking_get($b['ref']); ok($b2['email'] === 'nuevo@x.com' && $b2['phone'] === '+212 661 000 111' && $r['mod']['n'] === 2, 'contacto cambiado (M2)');
/* 3. 12-48 h: solicitud */
$b = tr('+24 hours'); [$nd] = plush('+4 days');
$r = dgm_change($b, ['date' => $nd]);
$bx = booking_get($b['ref']);
ok($r['tier'] === 'request' && $bx['starts_on'] !== $nd, 'transfer 12–48 h: solo solicitud, nada cambia aún');
try { dgm_change($bx, ['phone' => '+34 611 222 333']); ok(false, 'segunda solicitud con una pendiente'); } catch (BookingError $e) { ok($e->http === 409, 'no se acepta otra mientras hay una pendiente'); }
$m = q('SELECT * FROM mods WHERE ref=?', [$b['ref']])->fetch();
$u = ['username' => 'mohamed', 'role' => 'owner'];
$er = dgm_decide($m, true, $u, ''); $by = booking_get($b['ref']);
ok($er === '' && $by['starts_on'] === $nd && $by['ends_on'] === $nd, 'confirmar la solicitud la aplica');
ok(dgm_decide($m, true, $u, '') !== '', 'no se decide dos veces');
$b = tr('+24 hours'); dgm_change($b, ['date' => plus('+3 days')]); $m = q('SELECT * FROM mods WHERE ref=?', [$b['ref']])->fetch();
$er = dgm_decide($m, false, $u, 'Sin conductor'); $by = booking_get($b['ref']);
ok($er === '' && $by['starts_on'] === $b['starts_on'] && q('SELECT status FROM mods WHERE id=?', [$m['id']])->fetch()['status'] === 'rejected', 'rechazar deja la reserva igual');
/* 4. < 12 h: cerrado, pero el contacto sí */
$b = tr('+6 hours');
try { dgm_change($b, ['time' => '23:00']); ok(false, '<12 h debería estar cerrado'); } catch (BookingError $e) { ok(($e->extra['code'] ?? '') === 'closed', 'transfer <12 h: no se puede desde la web'); }
$r = dgm_change($b, ['phone' => '+34 699 888 777']); ok($r['tier'] === 'auto', '<12 h: el contacto sigue siendo editable');
/* 5. Cancelaciones */
$b = tr('+3 days'); $r = dgm_cancel($b);
ok($r['tier'] === 'cancel_full' && booking_get($b['ref'])['status'] === 'cancelled' && $r['mod']['refund_c'] === 20000, 'transfer ≥48 h: cancelación con reembolso íntegro');
ok(str_contains(mails(), '14'), 'correo de cancelación menciona 14 días');
$b = tr('+20 hours'); $r = dgm_cancel($b);
ok($r['tier'] === 'cancel_kept' && $r['mod']['kept_c'] === 20000 && $r['mod']['refund_c'] === 0, 'transfer <48 h: la agencia se queda con el pago');
ok(dgm_kept(booking_get($b['ref'])), 'dgm_kept marca la reserva como sin reembolso');
$b = mk('exc', ['people' => 2], plus('+4 days'), plus('+4 days')); ok(dgm_cancel_full($b), 'excursión a 4 días: íntegro (72 h)');
$b = mk('exc', ['people' => 2], plus('+2 days'), plus('+2 days')); ok(!dgm_cancel_full($b), 'excursión a 2 días: se conserva (72 h)');
$b = mk('exc', ['people' => 2], plus('+4 days'), plus('+4 days')); ok(dgm_policy($b)['change'] === 'request', 'excursión: cambio = solicitud');
$b = mk('exc', ['people' => 2], plus('+2 days'), plus('+2 days')); ok(dgm_policy($b)['change'] === 'closed', 'excursión <72 h: cambio cerrado');
$b = mk('acc', ['arr' => '15:00', 'nights' => 2], plus('+14 days'), plus('+16 days'), 100000, 30000); ok(dgm_cancel_full($b), 'alojamiento a 14 días: reembolso íntegro');
$b = mk('acc', ['arr' => '15:00', 'nights' => 2], plus('+13 days'), plus('+15 days'), 100000, 30000); ok(!dgm_cancel_full($b), 'alojamiento a 13 días: la agencia se queda lo pagado');
$b = mk('chauf', ['date' => plus('+6 days'), 'time' => '09:00'], plus('+6 days'), plus('+6 days')); ok(dgm_cancel_full($b), 'chófer a 6 días: íntegro (5 días sin cambios)');
$b = mk('chauf', ['date' => plus('+4 days'), 'time' => '09:00'], plus('+4 days'), plus('+4 days')); ok(!dgm_cancel_full($b), 'chófer a 4 días: se conserva');
/* 6. Alojamiento: fechas y calendario */
doc_put('acc', 'villa', ['id' => 'villa', 'name' => 'Villa', 'units' => [['id' => 'u1', 'n' => 'Apto', 'p' => 500]]], 'test');
$a1 = plus('+30 days'); $a2 = plus('+33 days');
$b = mk('acc', ['arr' => '15:00', 'nights' => 3], $a1, $a2, 150000, 150000, 'es', ['item' => 'villa', 'unit' => 'u1']);
block_calendar($b);
cal_update('villa--u1', function ($d) { $d['blocks'][] = ['a' => plus('+40 days'), 'b' => plus('+43 days'), 'src' => 'airbnb', 't' => 'x']; return $d; });
try { dgm_change($b, ['a' => plus('+41 days'), 'b' => plus('+44 days')]); ok(false, 'fechas ocupadas'); } catch (BookingError $e) { ok(($e->extra['code'] ?? '') === 'busy', 'alojamiento: fechas ocupadas se rechazan'); }
$n1 = plus('+31 days'); $n2 = plus('+34 days');   // solapa con sus propias fechas: debe poder
$r = dgm_change($b, ['a' => $n1, 'b' => $n2]);
ok($r['tier'] === 'request', 'alojamiento: cambio de fechas = solicitud (se puede solapar con las propias)');
$m = q('SELECT * FROM mods WHERE ref=?', [$b['ref']])->fetch();
ok(dgm_decide($m, true, $u, '') === '', 'admin aprueba el cambio de fechas');
$by = booking_get($b['ref']); $blk = doc_get('cal', 'villa--u1')['blocks'];
$mine = array_values(array_filter($blk, fn($k) => ($k['t'] ?? '') === $b['ref']));
ok($by['starts_on'] === $n1 && $by['ends_on'] === $n2 && count($mine) === 1 && $mine[0]['a'] === $n1, 'calendario del apartamento actualizado (una sola marca, fechas nuevas)');
$r = dgm_cancel(booking_get($b['ref']), 'client');
$blk = doc_get('cal', 'villa--u1')['blocks'];
ok(count(array_filter($blk, fn($k) => ($k['t'] ?? '') === $b['ref'])) === 0, 'cancelar libera el calendario');
/* 7. Historial / original */
$mods = dgm_list($b['ref']); $orig = dgm_original(booking_get($b['ref']), $mods);
ok($orig['a'] === $a1 && $orig['b'] === $a2, 'el historial reconstruye la reserva original');
/* 8. Manual (sin plazos) */
$b = tr('+3 hours'); $r = dgm_change($b, ['time' => '23:30'], 'mohamed', true, 'a petición', false);
ok($r['tier'] === 'manual' && booking_get($b['ref'])['d']['time'] === '23:30', 'manual del propietario: sin plazos');
/* 9. Enlace de gestión */
$b = tr('+5 days', 'es'); $st = dgm_client_state($b, 'es');
ok($st['change'] === 'auto' && $st['cancel'] === 'full' && count($st['fields']) >= 4, 'estado público: política y campos');
ok(str_contains(dgm_manage_url($b), '/es/gerer/' . $b['ref'] . '/' . book_k($b['ref'])), 'URL de gestión con idioma y firma');
/* 10. Rol */
ok(dgm_role_decide(['role' => 'manager']) && !dgm_role_decide(['role' => 'reception']) && !dgm_role_decide(['role' => 'viewer']), 'decidir: propietario y gestor');
ok(dgm_role_manual(['role' => 'owner']) && !dgm_role_manual(['role' => 'manager']), 'manual: solo propietario');
ok(!dgm_role_view(['role' => 'reception']), 'recepción no ve el DGM');
echo $fail ? "\n$fail FALLO(S)\n" : "\nTodo bien\n"; exit($fail ? 1 : 0);
