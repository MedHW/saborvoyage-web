<?php
declare(strict_types=1);
/* Telegram × app: tema «Statut des trajets», enlace privado del chófer, botones Commencer/Terminer, /today, problemas y anulaciones.
   Usa un falso servidor de Telegram (tests/tg_stub.php). Uso: SV_DSN=... SV_USER=... SV_PASS=... php admin/tests/tgdrv_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$port = 18000 + getmypid() % 1000; $log = sys_get_temp_dir() . '/sv_tg_' . getmypid() . '.log'; @unlink($log); putenv('SV_TG_LOG=' . $log);
$srv = proc_open(['php', '-S', "127.0.0.1:$port", __DIR__ . '/tg_stub.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
register_shutdown_function(function () use ($conf, $srv, $log) { @unlink($conf); @proc_terminate($srv); @unlink($log); });
usleep(400000);
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_tgd_' . getmypid() . '.db';
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret', 'payments' => ['gateway' => 'payzone'],
    'telegram' => ['bot_token' => '123:abc', 'chat_id' => '-1001', 'lang' => 'en', 'api_base' => "http://127.0.0.1:$port"]], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify', 'teamcal', 'app', 'vehicle', 'tgdrv'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
function calls(string $method = ''): array { global $log; $o = []; foreach (is_file($log) ? file($log) : [] as $l) { $j = json_decode($l, true); if ($j && ($method === '' || $j['m'] === $method)) $o[] = $j; } return $o; }
function has(string $method, string $needle, $chat = null): bool { foreach (calls($method) as $c) { $b = $c['b'] ?? []; if (($chat === null || (string)($b['chat_id'] ?? '') === (string)$chat) && str_contains(json_encode($b, JSON_UNESCAPED_UNICODE), $needle)) return true; } return false; }

create_schema(); ensure_booking_schema(); db()->exec('DROP TABLE IF EXISTS cal_users'); ensure_tc_schema(); ensure_app_schema();
db()->exec('DELETE FROM bookings'); db()->exec('DELETE FROM cal_assign'); db()->exec('DELETE FROM app_svc'); db()->exec('DELETE FROM app_msg'); db()->exec('DELETE FROM meta');
nt_meta_set('tg_th_sta', '9'); nt_meta_set('tg_bot_user', 'SaborVoyageBot');
$now = app_now(); $day = $now->format('Y-m-d');
if ((int)$now->format('H') * 60 + (int)$now->format('i') < 130 || (int)$now->format('H') * 60 + (int)$now->format('i') > 1380) { echo "  (omitido: hora demasiado cerca de medianoche)\n"; exit(0); }
$hh = fn(int $m) => (clone $now)->modify(($m >= 0 ? '+' : '') . $m . ' minutes')->format('H:i');
$mk = function (string $name, int $min) use ($day, $hh) {
    $ref = new_ref('transfer'); $d = ['date' => $day, 'time' => $hh($min), 'from' => ['name' => 'Aéroport', 'lat' => 31.6, 'lng' => -8.03], 'to' => ['name' => 'Hôtel', 'lat' => 31.63, 'lng' => -8.0], 'trip' => 'one', 'passengers' => 2, 'km' => 8];
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at,paid_c) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$ref, 'transfer', 'paid', 'full', 'MAD', 48000, 48000, 'MAD', 48000, $name, 'c@example.com', '+212600000001', 'fr', 'x', 'u1', 'Aéroport → Hôtel', $day, $day, json_encode($d), 'payzone', '', '127.0.0.1', now_utc(), now_utc(), 48000]);
    return $ref;
};
$r1 = $mk('Jean', 40); $r2 = $mk('Marie', 300);
db()->exec("INSERT INTO cal_users (username,name,pass_hash,cals,level,created_at,role) VALUES ('hamza','Hamza','" . pw_hash('motdepasse123') . "','tr','view','" . gmdate('Y-m-d H:i:s') . "','driver')");
$hz = q("SELECT * FROM cal_users WHERE username='hamza'")->fetch();
foreach ([$r1, $r2] as $r) q('INSERT INTO cal_assign (ev,who,by_user,updated_at) VALUES (?,?,?,?)', [$r . '-out', 'Hamza', 'x', gmdate('Y-m-d H:i:s')]);

/* --- vincular --- */
$code = tgd_code($hz); ok(str_starts_with(tgd_link($hz), 'https://t.me/SaborVoyageBot?start=' . $hz['id'] . '-'), 'enlace t.me con código por persona');
tgd_handle(['message' => ['chat' => ['id' => 555, 'type' => 'private'], 'text' => '/start ' . $hz['id'] . '-aaaaaaaaaaaa']]);
ok(q('SELECT tg_chat FROM cal_users WHERE id=?', [$hz['id']])->fetch()['tg_chat'] === '', 'código falso: no se vincula');
tgd_handle(['message' => ['chat' => ['id' => 555, 'type' => 'private'], 'text' => '/start ' . $code]]);
ok(q('SELECT tg_chat FROM cal_users WHERE id=?', [$hz['id']])->fetch()['tg_chat'] === '555' && has('sendMessage', 'linked', 555), '/start con el código lo vincula y confirma');
tgd_handle(['message' => ['chat' => ['id' => 777, 'type' => 'group'], 'text' => '/start ' . $code]]);
ok(q('SELECT tg_chat FROM cal_users WHERE id=?', [$hz['id']])->fetch()['tg_chat'] === '555', 'un grupo no puede vincular');

/* --- avisos privados + tema --- */
$t = app_tick(true);
ok(has('sendMessage', '/app?ev=' . $r1 . '-out', 555), 'aviso 1 h: mensaje privado con botón que abre el servicio en la app');
/* el programa del día solo sale a partir de las 07 h de Marruecos (app_tick) : antes de esa hora no debe salir, y esta prueba fallaba de madrugada */
$am = (int)app_now()->format('G') >= 7;
ok((has('sendMessage', 'Today', -1001) || has('sendMessage', '📅', -1001)) === $am, 'programa del día en el grupo ' . ($am ? 'a partir de las 07 h' : 'todavía no (antes de las 07 h)'));
ok(!has('sendMessage', $r2 . '-out', 555), 'el servicio lejano aún no avisa');
foreach (calls('sendMessage') as $c) if (($c['b']['chat_id'] ?? '') === '-1001') { ok(($c['b']['message_thread_id'] ?? 0) === 9, 'el grupo recibe en el tema «Statut des trajets»'); break; }

/* --- botones --- */
tgd_handle(['callback_query' => ['id' => 'c1', 'from' => ['id' => 999], 'data' => 'st:' . $r1 . '-out', 'message' => ['chat' => ['id' => 999], 'message_id' => 3]]]);
ok(app_find($r1 . '-out')['state'] === 'todo', 'un usuario sin vincular no puede pulsar');
tgd_handle(['callback_query' => ['id' => 'c2', 'from' => ['id' => 555], 'data' => 'st:' . $r1 . '-out', 'message' => ['chat' => ['id' => 555], 'message_id' => 3]]]);
ok(app_find($r1 . '-out')['state'] === 'todo' && has('answerCallbackQuery', 'application'), 'un botón antiguo «Commencer» ya no se salta las etapas: remite a la app');
app_set_state(app_find($r1 . '-out'), 'doing', 'hamza'); ok(has('sendMessage', 'Started', -1001), 'el tema anuncia «Started»');
tgd_handle(['callback_query' => ['id' => 'c3', 'from' => ['id' => 555], 'data' => 'fi:' . $r1 . '-out', 'message' => ['chat' => ['id' => 555], 'message_id' => 3]]]);
ok(app_find($r1 . '-out')['state'] === 'doing', 'tampoco se termina desde Telegram sin cuentakilómetros');
app_set_state(app_find($r1 . '-out'), 'done', 'hamza'); ok(has('sendMessage', 'Finished', -1001), 'el tema anuncia «Finished»');
tgd_handle(['callback_query' => ['id' => 'c4', 'from' => ['id' => 555], 'data' => 'st:' . $r2 . '-out', 'message' => ['chat' => ['id' => 555], 'message_id' => 4]]]);
q('UPDATE cal_assign SET who=? WHERE ev=?', ['Otro', $r2 . '-out']);
tgd_handle(['callback_query' => ['id' => 'c5', 'from' => ['id' => 555], 'data' => 'fi:' . $r2 . '-out', 'message' => ['chat' => ['id' => 555], 'message_id' => 5]]]);
ok(app_find($r2 . '-out')['state'] !== 'done', 'no puede tocar un servicio de otro');
q('UPDATE cal_assign SET who=? WHERE ev=?', ['Hamza', $r2 . '-out']);
tgd_handle(['message' => ['chat' => ['id' => 555, 'type' => 'private'], 'text' => '/today']]);
ok(has('sendMessage', 'Marie', 555) || has('sendMessage', $hh(300), 555), '/today lista sus servicios');

/* --- problema, mensaje, anulación --- */
db()->exec("INSERT INTO cal_users (username,name,pass_hash,cals,level,created_at,role) VALUES ('boss1','Boss','" . pw_hash('motdepasse123') . "','tr,ex,ac','edit','" . gmdate('Y-m-d H:i:s') . "','boss')");
app_report($hz, app_find($r2 . '-out'), 'noshow', 'No contesta');
ok(has('sendMessage', 'Problem', -1001) && has('sendMessage', 'No contesta', -1001), 'problema → tema del grupo');
ok((int)q("SELECT COUNT(*) c FROM app_msg WHERE kind='issue'")->fetch()['c'] >= 1, 'problema → bandeja de la dirección');
$b2 = booking_get($r2); q("UPDATE bookings SET status='cancelled' WHERE ref=?", [$r2]); app_booking_closed($b2);
ok(has('sendMessage', 'ANNULÉ', 555) && has('sendMessage', 'Cancelled', -1001), 'anulación → chófer (privado) y tema del grupo');
ok(!q('SELECT 1 FROM cal_assign WHERE ev=?', [$r2 . '-out'])->fetch(), 'la asignación del servicio anulado se retira');
ok(app_find($r2 . '-out') === null, 'el servicio anulado desaparece de la app');
echo $fail ? "\n$fail FALLO(S)\n" : "\nTodo correcto.\n"; exit($fail ? 1 : 0);
