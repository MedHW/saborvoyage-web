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
q("UPDATE promo_campaigns SET partner_email='ana@collab.test' WHERE id=2");
ok(amb_clean_email(' Ana@Collab.test ') === 'ana@collab.test' && amb_clean_email('') === '' && amb_clean_email('nope') === null, 'validación del e-mail');
q("UPDATE bookings SET customer_name='Jean Dupont', phone='+33600000000', starts_on='2026-12-30' WHERE ref='SV-T1'");
$b1 = q("SELECT * FROM bookings WHERE ref='SV-T1'")->fetch();
$sent = amb_notify($b1, 'pay'); $raw = (string)@file_get_contents($cap);
ok($sent, 'aviso de reserva enviado');
$dec = quoted_printable_decode($raw) . base64_decode(preg_replace('/\s+/', '', (string)(preg_match('/base64\R\R([\s\S]*?)(\R--|$)/', $raw, $m) ? $m[1] : '')) ?: '');
ok(str_contains($raw . $dec, 'SV-T1') && str_contains($raw . $dec, 'Jean Dupont') && str_contains($raw . $dec, '2026-12-30') && str_contains($raw . $dec, '1 000,00'), 'lleva cliente, referencia, fecha y precio pagado');
ok(!str_contains($raw . $dec, '+33600000000') && !str_contains($raw . $dec, 'a@x.com'), 'sin teléfono ni correo del cliente');
$len = strlen($raw); ok(!amb_notify($b1, 'pay') && strlen((string)file_get_contents($cap)) === $len, 'no se repite');
$bt = q("SELECT * FROM bookings WHERE ref='SV-T4'")->fetch(); ok(!amb_notify($bt, 'pay'), 'las reservas TEST no avisan');
$bp = q("SELECT * FROM bookings WHERE ref='SV-T5'")->fetch(); ok(!amb_notify($bp, 'pay'), 'las no pagadas no avisan');
$bz = q("SELECT * FROM bookings WHERE ref='SV-T6'")->fetch(); ok(!amb_notify($bz, 'pay'), 'sin e-mail del colaborador no se envía');
ok(amb_notify($b1, 'mod', [['Date', '2026-12-30', '2027-01-02']], 'SV-T1-M1') && ($raw2 = (string)file_get_contents($cap)) && str_contains(quoted_printable_decode($raw2) . implode('', array_map(fn($x) => (string)base64_decode(preg_replace('/\\s+/', '', $x)), preg_match_all('/base64\\R\\R([\\s\\S]*?)(?=\\R--|$)/', $raw2, $mm) ? $mm[1] : [])), 'Réservation modifiée'), 'aviso de modificación');
echo $fail ? "$fail fallos\n" : "OK\n"; exit($fail ? 1 : 0);
