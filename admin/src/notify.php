<?php
declare(strict_types=1);
/* Avisos por Telegram (pago confirmado, reembolso) y calendarios iCal de reservas (estancias y trayectos).
   Config (servidor, config.local.php):  'telegram' => ['bot_token' => '123:ABC', 'chat_id' => '-100...' (opcional: se detecta desde el admin), 'lang' => 'fr'|'es']
   Regla: un fallo de Telegram NUNCA afecta al pago, a la factura ni a la respuesta a la pasarela (todo va en try/catch y con timeout corto).
   Calendarios: /cal/sejours.ics y /cal/transferts.ics con ?t=<token> secreto (derivado del secreto de la app + una «generacion» que se puede cambiar).
   El iCal publico por apartamento (/ical/<res>-<apto>.ics, para Airbnb/Booking) NO se toca ni lleva datos de clientes. */

/* ---------- meta (clave/valor) ---------- */
function nt_meta_table(): void {
    static $ok = false; if ($ok) return; $ok = true;
    $t = is_mysql() ? 'MEDIUMTEXT' : 'TEXT';
    db()->exec("CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v $t NOT NULL)" . (is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : ''));
}
function nt_meta_get(string $k): ?string { nt_meta_table(); $r = q('SELECT v FROM meta WHERE k=?', [$k])->fetch(); return $r ? (string)$r['v'] : null; }
function nt_meta_set(string $k, string $v): void {
    nt_meta_table();
    if (q('UPDATE meta SET v=? WHERE k=?', [$v, $k])->rowCount() < 1) { try { q('INSERT INTO meta (k,v) VALUES (?,?)', [$k, $v]); } catch (Throwable $e) { q('UPDATE meta SET v=? WHERE k=?', [$v, $k]); } }
}
/** Reserva el derecho a avisar una sola vez (la clave primaria impide el duplicado aunque dos peticiones coincidan). */
function nt_claim(string $k): bool { nt_meta_table(); try { q('INSERT INTO meta (k,v) VALUES (?,?)', [$k, gmdate('Y-m-d H:i:s')]); return true; } catch (Throwable $e) { return false; } }
function nt_release(string $k): void { try { q('DELETE FROM meta WHERE k=?', [$k]); } catch (Throwable $e) {} }

/* ---------- Telegram ---------- */
function tg_cfg(): array { $c = cfg()['telegram'] ?? []; return is_array($c) ? $c : []; }
function tg_token(): string { return trim((string)(tg_cfg()['bot_token'] ?? '')); }
function tg_chat(): string { $c = trim((string)(tg_cfg()['chat_id'] ?? '')); return $c !== '' ? $c : trim((string)(nt_meta_get('tg_chat') ?? '')); }
function tg_ready(): bool { return tg_token() !== '' && tg_chat() !== ''; }
function tg_lang(): string { return (tg_cfg()['lang'] ?? 'fr') === 'es' ? 'es' : 'fr'; }

/** Llamada a la API de Telegram con tiempos cortos (nunca bloquea un cobro). Devuelve el JSON o lanza. El token no sale en los errores. */
function tg_call(string $method, array $p = [], int $timeout = 5): array {
    $tok = tg_token(); if ($tok === '') throw new RuntimeException('Telegram non configuré.');
    $base = rtrim((string)(tg_cfg()['api_base'] ?? 'https://api.telegram.org'), '/');
    $url = $base . '/bot' . $tok . '/' . $method;
    $body = json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2]);
        $r = curl_exec($ch); $err = curl_error($ch); curl_close($ch);
        if ($r === false) throw new RuntimeException('Réseau : ' . str_replace($tok, '***', $err));
    } else {
        $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\n", 'content' => $body, 'timeout' => $timeout, 'ignore_errors' => true]]);
        $r = @file_get_contents($url, false, $ctx);
        if ($r === false) throw new RuntimeException('Réseau indisponible');
    }
    $j = json_decode((string)$r, true);
    if (!is_array($j)) throw new RuntimeException('Réponse Telegram illisible.');
    if (empty($j['ok'])) throw new RuntimeException('Telegram : ' . mb_substr(str_replace($tok, '***', (string)($j['description'] ?? 'refusé')), 0, 160));
    return $j;
}
function tg_send(string $html): void {
    tg_call('sendMessage', ['chat_id' => tg_chat(), 'text' => $html, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true]);
}
function tg_h(string $s): string { return htmlspecialchars($s, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/** Texto del aviso. $kind: 'pay' | 'refund' | 'test'. */
function tg_text(string $kind, array $b = []): string {
    $es = tg_lang() === 'es';
    $T = fn($fr, $esx) => $es ? $esx : $fr;
    if ($kind === 'test') return '✅ <b>' . $T('Test Sabor Voyages', 'Prueba Sabor Voyages') . '</b>' . "\n" . $T('Les avis de paiement arriveront dans cette discussion.', 'Los avisos de pago llegarán a este chat.');
    $dt = fn(?string $utc) => $utc ? (new DateTime($utc . ' UTC'))->setTimezone(new DateTimeZone('Africa/Casablanca'))->format('d/m/Y H:i') : '—';
    $d = $b['d'] ?? [];
    $when = $b['starts_on'] ?? '';
    if ($b['kind'] === 'transfer' && !empty($d['time'])) $when = fdate((string)$b['starts_on']) . ' ' . $d['time'];
    elseif ($b['kind'] === 'acc') $when = fdate((string)$b['starts_on']) . ' → ' . fdate((string)$b['ends_on']);
    else $when = fdate((string)$b['starts_on']);
    $concept = $b['ref'] . ' · ' . $b['item_label'] . ($when !== '' ? ' (' . $when . ')' : '');
    if ($kind === 'refund') {
        return '↩️ <b>' . $T('Remboursement enregistré', 'Reembolso registrado') . '</b>' . "\n"
            . $T('Client', 'Cliente') . ' : ' . tg_h((string)$b['customer_name']) . "\n"
            . 'Date : ' . $dt(gmdate('Y-m-d H:i:s')) . "\n"
            . $T('Concept', 'Concepto') . ' : ' . tg_h($concept) . "\n"
            . $T('Montant', 'Importe') . ' : <b>' . tg_h(money((int)$b['paid_c'], (string)$b['currency'])) . '</b>';
    }
    $bal = (int)$b['total_c'] - (int)$b['paid_c'];
    return '💰 <b>' . $T('Paiement reçu', 'Pago recibido') . '</b>' . "\n"
        . $T('Client', 'Cliente') . ' : ' . tg_h((string)$b['customer_name']) . "\n"
        . 'Date : ' . $dt($b['paid_at'] ?? null) . "\n"
        . $T('Concept', 'Concepto') . ' : ' . tg_h($concept) . "\n"
        . $T('Montant', 'Importe') . ' : <b>' . tg_h(money((int)$b['paid_c'], (string)$b['currency'])) . '</b>'
        . ($bal > 0 ? "\n" . $T('Reste à payer sur place', 'Pendiente de pago en destino') . ' : ' . tg_h(money($bal, (string)$b['currency'])) : '');
}

/** Avisa de un cobro o reembolso real. Sin config, reserva TEST o aviso ya enviado: no hace nada. Nunca lanza. */
function tg_notify_booking(string $kind, array $b): void {
    try {
        if (!tg_ready() || b_test($b)) return;
        $key = ($kind === 'refund' ? 'tgr:' : 'tgp:') . $b['ref'];
        if (!nt_claim($key)) return;
        try { tg_send(tg_text($kind, $b)); }
        catch (Throwable $e) { nt_release($key); audit('telegram_erreur', null, 'booking', (string)$b['ref'], mb_substr($e->getMessage(), 0, 200)); }
    } catch (Throwable $e) { error_log('tg_notify_booking: ' . $e->getMessage()); }
}

/** Busca el chat al que el usuario ha escrito al bot (getUpdates) y lo guarda. Devuelve [ok, mensaje]. */
function tg_detect_chat(): array {
    if (tg_token() === '') return [false, 'Ajoutez d\'abord le jeton du bot dans config.local.php.'];
    try {
        $j = tg_call('getUpdates', ['limit' => 100, 'timeout' => 0]);
        $id = ''; $name = '';
        foreach (array_reverse($j['result'] ?? []) as $u) {
            $m = $u['message'] ?? $u['channel_post'] ?? $u['my_chat_member'] ?? null;
            if (is_array($m) && isset($m['chat']['id'])) { $id = (string)$m['chat']['id']; $name = (string)($m['chat']['title'] ?? $m['chat']['first_name'] ?? $m['chat']['username'] ?? ''); break; }
        }
        if ($id === '') return [false, 'Aucun message trouvé. Ouvrez le bot dans Telegram, écrivez-lui « /start » (ou ajoutez-le au groupe et écrivez un message), puis recliquez.'];
        nt_meta_set('tg_chat', $id);
        return [true, 'Discussion détectée' . ($name !== '' ? ' : ' . $name : '') . '. Envoyez maintenant le message de test.'];
    } catch (Throwable $e) { return [false, $e->getMessage()]; }
}

/* ---------- Calendarios de reservas ---------- */
function cal_gen(): string { return (string)(nt_meta_get('cal_gen') ?? '0'); }
function cal_token(string $feed): string { return ical_token('feed|' . $feed . '|' . cal_gen()); }
const CAL_FEEDS = ['sejours' => 'Séjours (logements)', 'transferts' => 'Trajets (transferts)'];
function cal_url(string $feed): string { return admin_base() . '/cal/' . $feed . '.ics?t=' . cal_token($feed); }

/** Duracion estimada de un trayecto en minutos: ciudad ~30 km/h, carretera ~65 km/h, +15 min de margen, multiplo de 5, minimo 30. */
function transfer_minutes(float $km): int {
    $min = $km <= 30 ? $km / 30 * 60 : $km / 65 * 60;
    return max(30, (int)(ceil(($min + 15) / 5) * 5));
}

/** Eventos de reservas confirmadas (paid, reales). Cancelada/reembolsada/pendiente/TEST nunca aparecen: el evento desaparece del feed. */
function cal_events(string $feed): array {
    ensure_booking_schema();
    $since = ics_add_days(today_ma(), -30);
    $kind = $feed === 'sejours' ? 'acc' : 'transfer';
    $rows = q("SELECT * FROM bookings WHERE kind=? AND status='paid' AND " . SV_SQL_REAL . " AND ends_on>=? ORDER BY starts_on, id LIMIT 2000", [$kind, $since])->fetchAll();
    $out = [];
    foreach ($rows as $b) {
        $b['d'] = json_decode((string)$b['details'], true) ?: [];
        $d = $b['d']; $mod = (string)$b['updated_at']; $name = (string)$b['customer_name'];
        if ($kind === 'acc') {
            $n = (int)($d['guests'] ?? 0);
            $out[] = ['uid' => $b['ref'] . '@sejour.saborvoyage.com', 'ref' => $b['ref'], 'allday' => true, 'a' => $b['starts_on'], 'b' => $b['ends_on'], 'mod' => $mod,
                'sum' => '🏠 ' . $b['item_label'] . ' · ' . $name . ($n ? " ($n pers.)" : ''), 'loc' => (string)$b['item_label'],
                'desc' => ['Réservation ' . $b['ref'], 'Client : ' . $name, 'Tél. : ' . $b['phone'], 'Nuits : ' . ($d['nights'] ?? nights_between($b['starts_on'], $b['ends_on'])), ($n ? "Voyageurs : $n" : ''), 'Payé en ligne : ' . money((int)$b['paid_c'], $b['currency']),
                    ((int)$b['total_c'] > (int)$b['paid_c'] ? 'Reste sur place : ' . money((int)$b['total_c'] - (int)$b['paid_c'], $b['currency']) : '')]];
            continue;
        }
        $km = (float)($d['km'] ?? 0); $mins = transfer_minutes($km);
        $legs = [['out', (string)($d['date'] ?? $b['starts_on']), (string)($d['time'] ?? ''), $d['from'] ?? [], $d['to'] ?? []]];
        if (($d['trip'] ?? '') === 'ret') $legs[] = ['back', (string)($d['rdate'] ?? ''), (string)($d['rtime'] ?? ''), $d['to'] ?? [], $d['from'] ?? []];
        foreach ($legs as [$tag, $date, $time, $f, $t]) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $time)) continue;
            $out[] = ['uid' => $b['ref'] . '-' . $tag . '@transfert.saborvoyage.com', 'ref' => $b['ref'], 'allday' => false, 'a' => "$date $time", 'min' => $mins, 'mod' => $mod,
                'sum' => '🚐 ' . $time . ' · ' . ($f['name'] ?? '?') . ' → ' . ($t['name'] ?? '?') . ' · ' . $name . ($tag === 'back' ? ' (retour)' : ''), 'loc' => (string)($f['name'] ?? ''),
                'desc' => ['Réservation ' . $b['ref'] . ($tag === 'back' ? ' (retour)' : ''), 'Client : ' . $name, 'Tél. : ' . $b['phone'], 'Passagers : ' . ($d['passengers'] ?? '?'), 'Véhicule : ' . ($d['vehicle_label'] ?? ''),
                    !empty($d['flight']) ? 'Vol : ' . $d['flight'] : '', !empty($d['child_seats']) ? 'Sièges enfant : ' . $d['child_seats'] : '', 'Départ : ' . ($f['name'] ?? ''), 'Arrivée : ' . ($t['name'] ?? ''),
                    $km > 0 ? 'Distance estimée : ' . round($km) . ' km · durée estimée ' . intdiv($mins, 60) . ' h ' . sprintf('%02d', $mins % 60) : '', !empty($d['map']) ? 'Itinéraire : ' . $d['map'] : '']];
        }
    }
    usort($out, fn($x, $y) => [$x['a'], $x['uid']] <=> [$y['a'], $y['uid']]);
    return $out;
}
function ics_fold(string $l): string {
    $o = ''; while (strlen($l) > 74) { $cut = 74; while ($cut > 0 && (ord($l[$cut]) & 0xC0) === 0x80) $cut--; $o .= substr($l, 0, $cut) . "\r\n "; $l = substr($l, $cut); }
    return $o . $l;
}
function cal_ics(string $feed): string {
    $z = fn($d) => str_replace('-', '', $d);
    /* hora local de Marruecos con TZID (el calendario del cliente aplica el horario correcto, incluido Ramadan); el servidor no convierte nada */
    $loc = fn(string $local, int $addMin = 0) => (new DateTime($local . ':00', new DateTimeZone('UTC')))->modify(($addMin >= 0 ? '+' : '') . $addMin . ' minutes')->format('Ymd\THis');
    $o = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Sabor Voyages//Reservations//FR', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:Sabor Voyages · ' . ($feed === 'sejours' ? 'Séjours' : 'Trajets'),
        'X-WR-TIMEZONE:' . ICAL_TZ, 'REFRESH-INTERVAL;VALUE=DURATION:PT1H', 'X-PUBLISHED-TTL:PT1H'];
    foreach (cal_events($feed) as $e) {
        $mt = strtotime($e['mod'] . ' UTC') ?: 0;
        array_push($o, 'BEGIN:VEVENT', 'UID:' . $e['uid'], 'DTSTAMP:' . gmdate('Ymd\THis\Z', $mt), 'LAST-MODIFIED:' . gmdate('Ymd\THis\Z', $mt), 'SEQUENCE:' . intdiv($mt, 60));
        if ($e['allday']) array_push($o, 'DTSTART;VALUE=DATE:' . $z($e['a']), 'DTEND;VALUE=DATE:' . $z($e['b']), 'TRANSP:OPAQUE');
        else array_push($o, 'DTSTART;TZID=' . ICAL_TZ . ':' . $loc($e['a']), 'DTEND;TZID=' . ICAL_TZ . ':' . $loc($e['a'], (int)$e['min']), 'TRANSP:OPAQUE');
        array_push($o, 'SUMMARY:' . ics_esc($e['sum']), 'STATUS:CONFIRMED');
        if ($e['loc'] !== '') $o[] = 'LOCATION:' . ics_esc($e['loc']);
        $o[] = 'DESCRIPTION:' . ics_esc(implode("\n", array_filter($e['desc'], fn($x) => $x !== '')));
        $o[] = 'END:VEVENT';
    }
    $o[] = 'END:VCALENDAR';
    return implode("\r\n", array_map('ics_fold', $o)) . "\r\n";
}
/** Ruta publica /cal/<feed>.ics?t=<token>. Token erroneo = 404 (sin pistas). */
function cal_serve(string $feed): never {
    if (!isset(CAL_FEEDS[$feed]) || !hash_equals(cal_token($feed), (string)($_GET['t'] ?? ''))) { http_response_code(404); exit('Not found'); }
    header('Content-Type: text/calendar; charset=utf-8'); header('Content-Disposition: inline; filename="sabor-voyages-' . $feed . '.ics"');
    header('Cache-Control: private, no-store'); header('X-Robots-Tag: noindex, nofollow');
    echo cal_ics($feed); exit;
}

/* ---------- Paginas del admin ---------- */
function nt_flash(string $err, string $ok): string { return ($err ? '<p class="sv-err">' . h($err) . '</p>' : '') . ($ok ? '<p class="sv-ok">' . h($ok) . '</p>' : ''); }

function telegram_page(array $u): never {
    $err = ''; $ok = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée : rechargez la page.';
        elseif (!can_edit($u)) $err = 'Votre rôle est en lecture seule.';
        elseif (($_POST['do'] ?? '') === 'detect') { [$good, $m] = tg_detect_chat(); $good ? $ok = $m : $err = $m; audit('telegram_detect', $u, 'telegram', '', $good ? 'ok' : 'échec'); }
        elseif (($_POST['do'] ?? '') === 'test') {
            if (!tg_ready()) $err = 'Telegram n\'est pas prêt : jeton du bot et discussion requis.';
            else { try { tg_send(tg_text('test')); $ok = 'Message de test envoyé. Regardez Telegram.'; audit('telegram_test', $u, 'telegram', '', 'ok'); } catch (Throwable $e) { $err = 'Envoi impossible : ' . $e->getMessage(); audit('telegram_test', $u, 'telegram', '', 'échec'); } }
        }
    }
    $tok = tg_token(); $chat = tg_chat();
    $st = fn(bool $x, string $a, string $b) => '<span class="bd ' . ($x ? 'bd-paid' : 'bd-pending') . '">' . h($x ? $a : $b) . '</span>';
    $btn = fn($do, $t, $cls) => can_edit($u) ? '<form method="post" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="' . $do . '"><button class="sv-btn ' . $cls . '">' . h($t) . '</button></form> ' : '';
    $steps = '<ol><li>Dans Telegram, cherchez <b>@BotFather</b> et écrivez-lui <code>/newbot</code>. Choisissez un nom, puis un identifiant finissant par « bot ».</li>'
      . '<li>BotFather répond avec un <b>jeton</b> (du type <code>123456:ABC…</code>). Gardez-le secret : il se met dans <code>config.local.php</code> sur le serveur, jamais ici.</li>'
      . '<li>Ouvrez votre nouveau bot et écrivez-lui <code>/start</code> (ou ajoutez-le à un groupe et écrivez un message).</li>'
      . '<li>Revenez ici : <b>Détecter la discussion</b>, puis <b>Envoyer un message de test</b>.</li></ol>'
      . '<p class="hint">Ajout dans <code>config.local.php</code> : <code>\'telegram\' =&gt; [\'bot_token\' =&gt; \'VOTRE_JETON\'],</code> (facultatif : <code>\'chat_id\'</code>, <code>\'lang\' =&gt; \'es\'</code> pour recevoir les avis en espagnol).</p>';
    $inner = '<h1>Avis Telegram</h1>' . nt_flash($err, $ok)
      . '<p class="hint">Un message part à chaque paiement réellement encaissé (nom, date, concept, montant en MAD) et à chaque remboursement enregistré. Les réservations TEST et les paiements refusés n\'envoient rien. Si Telegram est en panne, le paiement et la facture ne sont pas touchés.</p>'
      . '<p>' . $st($tok !== '', 'Jeton du bot configuré', 'Jeton du bot manquant') . ' ' . $st($chat !== '', 'Discussion connue', 'Discussion non détectée') . ' ' . $st(tg_ready(), 'Avis actifs', 'Avis inactifs') . '</p>'
      . '<p>' . $btn('detect', 'Détecter la discussion', 'ghost') . $btn('test', 'Envoyer un message de test', '') . '</p>'
      . '<h2>Mise en place</h2>' . $steps;
    shell($u, 'tg', 'Avis Telegram', $inner);
}

function calendars_page(array $u): never {
    $err = ''; $ok = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée : rechargez la page.';
        elseif ($u['role'] !== 'owner') $err = 'Seul le propriétaire peut changer les liens.';
        elseif (($_POST['do'] ?? '') === 'regen') { nt_meta_set('cal_gen', (string)((int)cal_gen() + 1)); audit('calendriers_liens', $u, 'calendar', '', 'Liens régénérés'); $ok = 'Nouveaux liens générés. Les anciens ne fonctionnent plus : réabonnez vos calendriers.'; }
    }
    $blocks = '';
    foreach (CAL_FEEDS as $f => $label) {
        $url = cal_url($f); $wc = preg_replace('#^https?://#', 'webcal://', $url); $ev = cal_events($f);
        $rows = '';
        foreach (array_filter($ev, fn($e) => substr($e['a'], 0, 10) >= today_ma()) as $e) {
            $when = $e['allday'] ? fdate($e['a']) . ' → ' . fdate($e['b']) : fdate(substr($e['a'], 0, 10)) . ' ' . substr($e['a'], 11, 5) . ' · ~' . intdiv($e['min'], 60) . ' h ' . sprintf('%02d', $e['min'] % 60);
            $rows .= '<tr><td>' . h($when) . '</td><td>' . h($e['sum']) . '</td><td><a href="/reservations/' . h($e['ref']) . '">' . h($e['ref']) . '</a></td></tr>';
            if (substr_count($rows, '<tr>') >= 60) break;
        }
        $blocks .= '<section class="ed-sec"><h2>' . h($label) . '</h2><label class="sv-f"><span>Lien d\'abonnement (secret)</span><input readonly value="' . h($url) . '" onclick="this.select()"></label>'
          . '<p><a class="sv-btn ghost" href="' . h($wc) . '">S\'abonner (Apple / Outlook)</a></p>'
          . '<h3>À venir (' . count($ev) . ' événements au total)</h3>' . ($rows ? '<table class="sv-t"><thead><tr><th>Quand</th><th>Événement</th><th>Réservation</th></tr></thead><tbody>' . $rows . '</tbody></table>' : '<p class="hint">Rien à venir pour le moment.</p>') . '</section>';
    }
    $inner = '<h1>Calendriers</h1>' . nt_flash($err, $ok)
      . '<p class="hint">Deux calendriers alimentés par les réservations <b>payées</b> : un pour les séjours, un pour les trajets (heure de prise en charge et durée estimée d\'après la distance). Les réservations TEST, annulées, remboursées ou en attente n\'y figurent pas ; si une réservation change, l\'événement suit.</p>'
      . '<p class="hint"><b>Google Agenda</b> : « Autres agendas » → « + » → « À partir de l\'URL », collez le lien. Google se met à jour toutes les quelques heures. <b>Apple / Outlook</b> : bouton « S\'abonner ». Les liens contiennent des noms et téléphones de clients : ne les partagez qu\'avec l\'équipe.</p>'
      . $blocks
      . ($u['role'] === 'owner' ? '<form method="post" onsubmit="return confirm(\'Les anciens liens cesseront de fonctionner. Continuer ?\')"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="regen"><button class="sv-btn ghost">Régénérer les liens</button> <small class="hint">si un lien a fuité</small></form>' : '');
    shell($u, 'cal', 'Calendriers', $inner);
}
