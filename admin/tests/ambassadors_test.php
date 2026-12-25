<?php
declare(strict_types=1);
/* Ambassadeurs : agrégats, commission, versements. SQLite temporaire. Uso: php admin/tests/ambassadors_test.php */
$cap = sys_get_temp_dir() . '/sv_amb_mail.txt';
if (getenv('SV_AMB_CAP') === false) { @unlink($cap); passthru('SV_AMB_CAP=1 ' . escapeshellarg(PHP_BINARY) . ' -d ' . escapeshellarg('sendmail_path=/bin/sh -c ' . escapeshellarg('cat >> ' . $cap) . ' --') . ' ' . escapeshellarg(__FILE__), $rc); @unlink($cap); exit($rc); }
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : config.local.php existe.\n"); exit(2); }
$dbf = sys_get_temp_dir() . '/sv_amb_' . getmypid() . '.db';
file_put_contents($conf, '<?php return ' . var_export(['dsn' => 'sqlite:' . $dbf, 'user' => null, 'pass' => null, 'secret' => 't', 'payments' => ['gateway' => 'sandbox']], true) . ';');
register_shutdown_function(function () use ($conf, $dbf) { @unlink($conf); @unlink($dbf); });
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis', 'promo_views', 'resa_views', 'ambassadors', 'notify'] as $f) require_once "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0; function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema(); ensure_booking_schema(); promo_ensure(); amb_ensure();
q("INSERT INTO promo_campaigns (name,list_id,type,value,scope,active,unlimited,partner,comm_bp,created_at) VALUES ('Zed camp',0,'pct',10,'transfer,acc,exc,chauf',1,1,'Zed',1000,'2026-12-01')");
q("INSERT INTO promo_campaigns (name,list_id,type,value,scope,active,unlimited,partner,comm_bp,created_at) VALUES ('Ana camp',0,'pct',10,'transfer,acc,exc,chauf',1,1,'Ana',2000,'2026-12-01')");
q("INSERT INTO promo_campaigns (name,list_id,type,value,scope,active,unlimited,partner,comm_bp,created_at) VALUES ('Normale',0,'pct',10,'transfer',1,0,'',0,'2026-12-01')");
q("INSERT INTO promo_codes (campaign_id,code,created_at) VALUES (1,'ZEDCODE2345','x'),(2,'ANACODE2345','x'),(3,'NORMAL23456','x')");
$n = 0;
function bk(string $kind, string $code, int $total, int $paid, int $promo, string $email, int $ref = 0, string $status = 'paid', int $test = 0, ?string $bal = null): void {
    global $n; $n++;
    q("INSERT INTO bookings (ref,kind,status,pay_mode,total_c,due_c,paid_c,refunded_c,customer_name,email,phone,gateway,is_test,created_at,updated_at,paid_at,balance_paid_at,promo_code,promo_c,details,note,item_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
      ['SV-T' . $n, $kind, $status, 'full', $total, $paid, $paid, $ref, 'N', $email, '', 'payzone', $test, '2026-12-01', '2026-12-01', '2026-12-02 10:00:00', $bal, $code, $promo, '{}', '', '']);
}
bk('transfer', 'ANACODE2345', 100000, 100000, 10000, 'a@x.com');
bk('acc', 'ANACODE2345', 100000, 30000, 0, 'b@x.com');                  // acompte 30 %
bk('exc', 'ANACODE2345', 50000, 25000, 0, 'b@x.com', 0, 'paid', 0, '2026-12-03 10:00:00'); // solde encaissé sur place
bk('transfer', 'ANACODE2345', 99900, 99900, 0, 't@x.com', 0, 'paid', 1);   // test: ignorado
bk('transfer', 'ANACODE2345', 99900, 99900, 0, 'p@x.com', 0, 'pending');   // no pagada
bk('chauf', 'ZEDCODE2345', 40000, 40000, 0, 'z@x.com', 10000);              // reembolso parcial
bk('transfer', 'NORMAL23456', 40000, 40000, 0, 'n@x.com');                  // codigo no ilimitado
[$rows, $T] = amb_report();
ok(count($rows) === 2 && $rows[0]['name'] === 'Ana' && $rows[1]['name'] === 'Zed', 'solo 2 ambassadeurs, orden alfabético');
$a = $rows[0];
ok($a['n'] === 3 && $a['n_clients'] === 2, 'Ana: 3 reservas, 2 clientes');
ok($a['by']['transfer'] === 1 && $a['by']['acc'] === 1 && $a['by']['exc'] === 1 && $a['by']['att'] === 0, 'desglose por servicio');
ok($a['paid_c'] === 100000 + 30000 + 50000, 'pagado real (acompte + solde en sitio)');
ok($a['rest_c'] === 70000, 'falta por pagar solo del acompte pendiente');
ok($a['saved_c'] === 10000, 'ahorro del cliente');
ok($a['comm_c'] === 36000, 'comisión 20 % de lo cobrado');
ok($a['keep_c'] === 144000, 'queda para Sabor Voyage');
$z = $rows[1]; ok($z['paid_c'] === 30000 && $z['comm_c'] === 3000 && $z['by']['chauf'] === 1, 'Zed: reembolso descontado');
ok($T['owed_c'] === 39000, 'total a pagar');
q("INSERT INTO amb_payouts (partner,amount_c,paid_on,created_at) VALUES ('Ana',10000,'2026-12-10','x')");
[$rows] = amb_report(); ok($rows[0]['given_c'] === 10000 && $rows[0]['owed_c'] === 26000, 'versado y pendiente');
ok(amb_week('2026-12-19') === '2026-S51', 'semana ISO');

/* ---- avis au collaborateur ---- */
function mails(): array { // [destinatario, asunto, cuerpos decodificados] de cada correo capturado
    global $cap; $o = [];
    foreach (preg_split('/^(?=To: )/m', (string)@file_get_contents($cap), -1, PREG_SPLIT_NO_EMPTY) as $r) {
        $body = quoted_printable_decode($r);
        if (preg_match_all('/base64\s*?\R(?:[\w-]+:.*\R)*\R([A-Za-z0-9+\/=\s]+)/', $r, $m)) foreach ($m[1] as $x) $body .= base64_decode(preg_replace('/\s+/', '', $x));
        preg_match('/^To: (.*)$/m', $r, $t); preg_match('/^Subject: (.*(?:\R[ \t].*)*)/m', $r, $su);
        $o[] = [trim($t[1] ?? ''), iconv_mime_decode($su[1] ?? '', 2, 'UTF-8'), $body];
    }
    return $o;
}
function b(string $ref): array { return booking_get($ref); }
ok(amb_clean_email(' Ana@Collab.test ') === 'ana@collab.test' && amb_clean_email('') === '' && amb_clean_email('nope') === null && amb_clean_email("a@x.fr\nBcc: b@x.fr") === null, 'validación del e-mail');
ok(amb_sync_email(2, 'Ana', 'ana@collab.test', true) === 'ana@collab.test', 'e-mail guardado');
q("INSERT INTO promo_campaigns (name,list_id,type,value,scope,active,unlimited,partner,comm_bp,created_at) VALUES ('Ana 2',0,'pct',5,'acc',1,1,'Ana',2000,'2026-12-01')");
ok(amb_sync_email(4, 'Ana', '', true) === 'ana@collab.test', 'una campaña nueva hereda el e-mail del mismo embajador');
amb_sync_email(4, 'Ana', '', false); ok(q("SELECT COUNT(*) c FROM promo_campaigns WHERE partner_email<>''")->fetch()['c'] == 0, 'borrarlo lo quita de todas sus campañas');
amb_sync_email(2, 'Ana', 'ana@collab.test', false);
q("UPDATE bookings SET customer_name='Jean Dupont', email='jean@client.test', phone='+33600000000', item_label='RAK → Riad Secret', starts_on='2026-12-30', ends_on='2026-12-30'");
ok(amb_notify(b('SV-T1')), 'aviso de reserva enviado');
$m = mails()[0] ?? ['', '', ''];
ok($m[0] === 'ana@collab.test' && str_contains($m[1], 'SV-T1'), 'destinatario y asunto');
ok(str_contains($m[2], 'Jean Dupont') && str_contains($m[2], 'mercredi 30 décembre 2026') && str_contains($m[2], '1 000,00 MAD'), 'cliente, fecha y precio pagado');
ok(!preg_match('/600000000|jean@client|Riad Secret/', $m[2]), 'sin teléfono, correo ni trayecto del cliente');
ok(!amb_notify(b('SV-T1')) && count(mails()) === 1, 'no se repite');
ok(!amb_notify(b('SV-T4')) && !amb_notify(b('SV-T5')) && !amb_notify(b('SV-T6')) && !amb_notify(b('SV-T7')), 'sin aviso: TEST, no pagada, sin e-mail, código normal');
ok(amb_notify(b('SV-T2')) && str_contains(mails()[1][2], '700,00 MAD'), 'acompte: indica lo que falta por pagar');
ok(amb_notify(b('SV-T3')) && str_contains(mails()[2][2], '500,00 MAD') && !str_contains(mails()[2][2], 'Reste'), 'saldo cobrado en destino: cuenta como pagado');
ok(!amb_notify(b('SV-T1'), 'mod', [['Téléphone', '+33600000000', '+33611111111'], ['E-mail', 'jean@client.test', 'j2@client.test']], 'M1') && count(mails()) === 3, 'cambio de teléfono o correo: no se envía nada');
ok(amb_notify(b('SV-T1'), 'mod', [['Date', 'mercredi 30 décembre 2026', 'samedi 2 janvier 2027'], ['Téléphone', '+33600000000', '+33611111111']], 'M2'), 'cambio de fecha: aviso');
$m = mails()[3]; ok(str_contains($m[2], 'samedi 2 janvier 2027') && !preg_match('/6(0{8}|1{8})/', $m[2]) && str_contains($m[1], 'modifiée'), 'solo la fecha, nunca el teléfono');
ok(!amb_notify(b('SV-T1'), 'mod', [['Date', 'x', 'y']], 'M2') && amb_notify(b('SV-T1'), 'mod', [['Heure', '10:00', '11:00']], 'M3'), 'una vez por modificación');
$pre = b('SV-T1'); q("UPDATE bookings SET status='cancelled' WHERE ref='SV-T1'");
ok(amb_notify($pre, 'mod', [['Statut', 'Confirmée', 'Annulée']], 'M4') && str_contains(mails()[5][1], 'annulée'), 'cancelación desde Modifications');
q("UPDATE bookings SET status='refunded', refunded_c=paid_c WHERE ref='SV-T1'");
ok(!amb_notify(b('SV-T1'), 'cancel') && count(mails()) === 6, 'reembolso posterior: no se avisa dos veces');
q("UPDATE bookings SET status='refunded', refunded_c=paid_c WHERE ref='SV-T2'");
ok(amb_notify(b('SV-T2'), 'cancel') && str_contains(mails()[6][2], 'Remboursé au client') && str_contains(mails()[6][2], '300,00 MAD'), 'reembolso directo: importe reembolsado');
ok((int)q("SELECT MAX(LENGTH(k)) c FROM meta WHERE k LIKE 'amb:%'")->fetch()['c'] <= 40, 'la clave cabe en meta.k (40)');
echo $fail ? "$fail fallos\n" : "OK\n"; exit($fail ? 1 : 0);
