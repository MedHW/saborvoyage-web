<?php
declare(strict_types=1);
/* Avisos Telegram + calendarios de reservas. Telegram se simula con un servidor PHP local (api_base).
   Uso: SV_DSN=... SV_USER=... SV_PASS=... php admin/tests/notify_test.php   (sin variables: SQLite temporal). Escribe admin/config.local.php solo si no existe y lo borra. */
$root = dirname(__DIR__);
$conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_notify_' . getmypid() . '.db';
$tmp = sys_get_temp_dir() . '/sv_tg_' . getmypid(); @mkdir($tmp);
$port = 8791; $log = "$tmp/log.txt"; $mode = "$tmp/mode.txt";
file_put_contents("$tmp/r.php", '<?php $b=file_get_contents("php://input"); file_put_contents(' . var_export($log, true) . ', $_SERVER["REQUEST_URI"]."\t".$b."\n", FILE_APPEND);
$m=@file_get_contents(' . var_export($mode, true) . ');
header("Content-Type: application/json");
if($m==="fail"){echo json_encode(["ok"=>false,"description"=>"Bad Request: chat not found"]);exit;}
if(strpos($_SERVER["REQUEST_URI"],"createForumTopic")!==false){$n=@(int)file_get_contents(' . var_export("$tmp/n.txt", true) . ')+10;file_put_contents(' . var_export("$tmp/n.txt", true) . ',$n);echo json_encode(["ok"=>true,"result"=>["message_thread_id"=>$n]]);exit;}
if(strpos($_SERVER["REQUEST_URI"],"getWebhookInfo")!==false){echo json_encode(["ok"=>true,"result"=>["url"=>$m==="groups"?"https://x.example/hook":"","pending_update_count"=>0]]);exit;}
if(strpos($_SERVER["REQUEST_URI"],"deleteWebhook")!==false){echo json_encode(["ok"=>true,"result"=>true]);exit;}
if(strpos($_SERVER["REQUEST_URI"],"getUpdates")!==false&&$m==="empty"){echo json_encode(["ok"=>true,"result"=>[]]);exit;}
if(strpos($_SERVER["REQUEST_URI"],"getUpdates")!==false&&$m==="groups"){echo json_encode(["ok"=>true,"result"=>[["my_chat_member"=>["chat"=>["id"=>-100777,"type"=>"supergroup","title"=>"Sabor"]]],["message"=>["chat"=>["id"=>424242,"type"=>"private","first_name"=>"Moha"]]]]]);exit;}
if(strpos($_SERVER["REQUEST_URI"],"getMe")!==false){echo json_encode(["ok"=>true,"result"=>["username"=>"sv_bot"]]);exit;}
if(strpos($_SERVER["REQUEST_URI"],"getUpdates")!==false){echo json_encode(["ok"=>true,"result"=>[["message"=>["chat"=>["id"=>424242,"first_name"=>"Moha"]]]]]);exit;}
echo json_encode(["ok"=>true,"result"=>[]]);');
$srv = proc_open(['php', '-S', "127.0.0.1:$port", "$tmp/r.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
register_shutdown_function(function () use ($conf, $srv, $tmp) { @unlink($conf); proc_terminate($srv); array_map('unlink', glob("$tmp/*") ?: []); @rmdir($tmp); });
usleep(600000);
file_put_contents($conf, '<?php return ' . var_export([
    'dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret',
    'payments' => ['gateway' => 'payzone'], 'notify_email' => 'test@example.com', 'mail_from' => 'noreply@example.com',
    'telegram' => ['bot_token' => '111:SECRET-TOKEN', 'api_base' => "http://127.0.0.1:$port", 'lang' => 'fr'],
], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis', 'notify'] as $f) require "$root/src/$f.php";
ini_set('sendmail_path', '/bin/true');
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
$sent = function () use ($log): array { return is_file($log) ? array_values(array_filter(explode("\n", (string)file_get_contents($log)))) : []; };
$sends = fn() => count(array_filter($sent(), fn($l) => str_contains($l, 'sendMessage')));

create_schema(); ensure_booking_schema(); ensure_bureau_schema(); promo_ensure();
if (db()->query('SELECT COUNT(*) FROM bookings')->fetchColumn() > 0 && getenv('SV_RESET')) { db()->exec('DELETE FROM bookings'); db()->exec("DELETE FROM meta WHERE k LIKE 'tg%'"); }

$mk = function (string $kind, string $name, array $d, string $starts, string $ends, string $gw = 'payzone', int $c = 48000) {
    $ref = new_ref($kind);
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$ref, $kind, 'pending', 'full', 'MAD', $c, $c, 'MAD', $c, $name, 'c@example.com', '+212600000000', 'fr', 'x', 'u1', $kind === 'acc' ? 'Villa Targa · Suite' : 'Aéroport → Hôtel Café & Co', $starts, $ends, json_encode($d), $gw, '', '127.0.0.1', now_utc(), now_utc()]);
    return $ref;
};
$pay = fn(string $ref, int $c = 48000) => booking_apply_result(booking_get($ref), ['final' => true, 'ok' => true, 'code' => '000', 'amount_c' => $c, 'currency' => 'MAD', 'tx' => 'tx-' . $ref, 'raw' => ['merchantAccount' => 'PROD']]);
$tr = ['from' => ['name' => 'Aéroport RAK', 'city' => 'Marrakech'], 'to' => ['name' => 'Hôtel Palmeraie', 'city' => 'Marrakech'], 'date' => '2027-01-10', 'time' => '10:00', 'trip' => 'ret', 'rdate' => '2027-01-14', 'rtime' => '15:30', 'passengers' => 3, 'vehicle_label' => 'Van', 'flight' => 'AT123', 'km' => 8, 'child_seats' => 1];

/* 1. Sin configuracion de chat: no hace nada y el pago sigue */
$r1 = $mk('transfer', 'Léa <Martin> & Fils', $tr, '2027-01-10', '2027-01-14');
ok($pay($r1) === 'paid' && !tg_ready() && $sends() === 0, 'sin chat_id: pago confirmado, ningún aviso, sin error');
/* 2. Detectar chat + test */
[$g, $m] = tg_detect_chat(); ok($g && tg_chat() === '424242', 'detección del chat (' . $m . ')');
tg_send(tg_text('test')); ok($sends() === 1, 'mensaje de test enviado');
/* 2b. Detección robusta: webhook activo se retira, prefiere el grupo al chat privado, mensajes de tema, diagnóstico */
file_put_contents($mode, 'groups');
[$gg, $mm] = tg_detect_chat(); ok($gg && tg_chat() === '-100777' && str_contains(file_get_contents($log), 'deleteWebhook'), 'detección: grupo con tema gana al privado y se retira el webhook (' . $mm . ')');
file_put_contents($mode, 'empty'); nt_meta_set('tg_chat', '');
[$ge, $me] = tg_detect_chat(); ok(!$ge && str_contains($me, 'sv_bot') && str_contains($me, 'Webhook'), 'sin mensajes: diagnóstico con nombre del bot y webhook');
file_put_contents($mode, 'ok'); [$g, $m] = tg_detect_chat();
/* 3. Pago real: un aviso con nombre, fecha, concepto, importe; sin duplicado */
$r2 = $mk('transfer', 'Léa <Martin> & Fils', $tr, '2027-01-10', '2027-01-14');
$pay($r2); $pay($r2);
$last = ''; foreach ($sent() as $l) if (str_contains($l, 'sendMessage')) $last = $l;
$body = json_decode(substr($last, strpos($last, "\t") + 1), true);
ok($sends() === 2, 'un solo aviso aunque el aviso de pago se repita');
ok(str_contains($body['text'], 'Léa &lt;Martin&gt; &amp; Fils') && str_contains($body['text'], $r2) && str_contains($body['text'], '480,00 MAD') && str_contains($body['text'], '10/01/2027 10:00') && ($body['parse_mode'] ?? '') === 'HTML' && (string)$body['chat_id'] === '424242', 'contenido: nombre escapado, código, importe, fecha');
/* 4. TEST y sandbox no avisan */
$r3 = $mk('transfer', 'Test', $tr, '2027-01-10', '2027-01-14', 'sandbox'); $pay($r3);
$r4 = $mk('transfer', 'Test2', $tr, '2027-01-10', '2027-01-14'); q('UPDATE bookings SET is_test=1 WHERE ref=?', [$r4]); $pay($r4);
ok($sends() === 2, 'reservas TEST/sandbox no avisan');
/* 4b. Temas: Total + uno por tipo, cada aviso al suyo (y a Total), sin duplicados */
[$g, $m] = tg_make_topics(); ok($g && nt_meta_get('tg_th_tot') === '10' && nt_meta_get('tg_th_exc') === '40', 'temas creados: ' . $m);
[$g2, $m2] = tg_make_topics(); ok($g2 && str_contains($m2, 'existent') && substr_count(file_get_contents($log), 'createForumTopic') === 4, 'crear temas dos veces no duplica');
$before = $sends();
$re = $mk('transfer', 'Zoé', $tr, '2027-01-10', '2027-01-14', 'payzone', 48000); q('UPDATE bookings SET email=? WHERE ref=?', ['zoe@example.com', $re]); $pay($re); $pay($re);
$lines = array_values(array_filter($sent(), fn($l) => str_contains($l, 'sendMessage'))); $mine = array_slice($lines, $before);
$ths = array_map(fn($l) => json_decode(substr($l, strpos($l, "\t") + 1), true)['message_thread_id'] ?? null, $mine);
sort($ths); ok(count($mine) === 2 && $ths === [10, 20], 'trayecto: un aviso en Total (10) y otro en Trajets (20), sin duplicar');
$t0 = json_decode(substr($mine[0], strpos($mine[0], "\t") + 1), true)['text'];
ok(str_contains($t0, 'zoe@example.com') && str_contains($t0, '+212600000000') && str_contains($t0, 'Aéroport RAK → Hôtel Palmeraie') && str_contains($t0, 'Paiement complet'), 'contenido: correo, teléfono, trayecto, pago completo');
$rp = $mk('acc', 'Ana', ['nights' => 3, 'guests' => 2], '2027-02-01', '2027-02-04', 'payzone', 100000); q('UPDATE bookings SET due_c=30000, charge_c=30000 WHERE ref=?', [$rp]); $pay($rp, 30000);
$tp = tg_text('pay', booking_get($rp));
ok(str_contains($tp, '1 000,00 MAD') && str_contains($tp, '300,00 MAD') && str_contains($tp, '700,00 MAD') && str_contains($tp, 'partiel'), 'parcial: total, pagado y pendiente');
$sends0 = $sends();
$GLOBALS['x'] = 1;

/* 4d. Historico: solo reales pagados, una vez, sin duplicar los ya avisados */
$h1 = $mk('exc', 'Hist Un', ['people' => 2, 'hotel' => 'Riad X'], '2027-04-01', '2027-04-01', 'payzone', 20000);
q("UPDATE bookings SET status='paid', paid_c=due_c, paid_at=? WHERE ref=?", [now_utc(), $h1]);
$h2 = $mk('exc', 'Hist Test', [], '2027-04-02', '2027-04-02', 'payzone', 20000); q("UPDATE bookings SET status='paid', paid_c=due_c, paid_at=?, is_test=1 WHERE ref=?", [now_utc(), $h2]);
$pend = array_column(tg_history_pending(), 'ref');
ok(in_array($h1, $pend, true) && !in_array($h2, $pend, true) && !in_array($re, $pend, true), 'histórico: incluye el pagado real, excluye TEST y lo ya avisado');
$b0 = $sends(); $r = tg_history_send(50);
ok(!$r['err'] && $r['left'] === 0 && $sends() > $b0 && str_contains(file_get_contents($log), 'historique'), 'histórico enviado');
$b1 = $sends(); $r = tg_history_send(50);
ok($r['sent'] === 0 && $sends() === $b1 && !in_array($h1, array_column(tg_history_pending(), 'ref'), true), 'segundo envío del histórico: nada nuevo');
/* 4e. Detalle de cada envio de prueba y error exacto de Telegram */
$mid = tg_send('x', 'trf'); ok($mid > 0 || $mid === 0, 'tg_send devuelve el n.º de mensaje');
file_put_contents($mode, 'fail');
try { tg_send('x', 'acc'); ok(false, 'error de Telegram visible'); } catch (Throwable $e) { ok(str_contains($e->getMessage(), 'chat not found') && !str_contains($e->getMessage(), 'SECRET'), 'error exacto de Telegram, sin token'); }
file_put_contents($mode, 'ok');
/* 5. Fallo de Telegram: el pago no se rompe y se puede reintentar */
file_put_contents($mode, 'fail');
$r5 = $mk('acc', 'Ana Ruiz', ['nights' => 3, 'guests' => 2], '2027-02-01', '2027-02-04');
ok($pay($r5) === 'paid' && booking_get($r5)['status'] === 'paid', 'Telegram caído: la reserva queda pagada');
ok(!q('SELECT 1 FROM meta WHERE k=?', ['tgp:' . $r5])->fetch(), 'aviso fallido: se libera para poder reintentarlo');
file_put_contents($mode, 'ok');
/* 6. Reembolso */
q("UPDATE bookings SET status='refunded', refunded_c=paid_c WHERE ref=?", [$r2]);
tg_notify_booking('refund', booking_get($r2)); tg_notify_booking('refund', booking_get($r2));
ok($sends() >= $sends0 + 2 && str_contains(file_get_contents($log), 'Remboursement'), 'reembolso: avisos');
ok(!str_contains(tg_text('pay', booking_get($r2)), 'SECRET-TOKEN'), 'el token no aparece en los mensajes');
try { $_c = cfg(); tg_call('x', []); } catch (Throwable $e) { ok(!str_contains($e->getMessage(), 'SECRET-TOKEN'), 'errores sin token'); }

/* 7. Calendarios */
$r6 = $mk('acc', 'Cancelada', ['nights' => 2], '2027-03-01', '2027-03-03'); $pay($r6); q("UPDATE bookings SET status='cancelled' WHERE ref=?", [$r6]);
$st = cal_ics('sejours'); $trf = cal_ics('transferts');
ok(str_contains($st, 'DTSTART;VALUE=DATE:20270201') && str_contains($st, 'DTEND;VALUE=DATE:20270204') && str_contains($st, $r5), 'séjours: la reserva pagada, fechas de entrada/salida');
ok(!str_contains($st, $r6) && !str_contains($st . $trf, $r4) && !str_contains($st . $trf, $r3) && !str_contains($trf, $r2), 'cancelada, TEST y reembolsada excluidas');
ok(str_contains($trf, 'DTSTART;TZID=Africa/Casablanca:20270110T100000') && str_contains($trf, 'DTEND;TZID=Africa/Casablanca:20270110T103500'), 'trayecto ida: 10:00 hora de Marruecos, 8 km → 35 min');
ok(str_contains($trf, 'DTSTART;TZID=Africa/Casablanca:20270114T153000') && str_contains($trf, $r1 . '-back@') && str_contains($trf, $r1 . '-out@'), 'trayecto de vuelta como segundo evento');
ok(transfer_minutes(8) === 35 && transfer_minutes(230) === 230 && transfer_minutes(60) === 75, 'duración estimada por km');
ok(max(array_map('strlen', explode("\r\n", $trf))) <= 76, 'líneas plegadas a 75');
$old = $trf; q("UPDATE bookings SET status='cancelled' WHERE ref=?", [$r1]);
ok(!str_contains(cal_ics('transferts'), $r1), 'al cancelar, el evento desaparece del calendario');
/* 8. Token */
ok(cal_token('sejours') !== cal_token('transferts') && strlen(cal_token('sejours')) === 24, 'token distinto por calendario');
$t0 = cal_token('sejours'); nt_meta_set('cal_gen', '1'); ok(cal_token('sejours') !== $t0, 'regenerar cambia el token');
ok(!str_contains(ical_export('x--u1'), 'Martin') && str_contains(ical_export('x--u1'), 'BEGIN:VCALENDAR'), 'iCal público existente intacto y sin datos de clientes');

echo $fail ? "\n$fail ÉCHEC(S)\n" : "\nTout est bon.\n";
exit($fail ? 1 : 0);
