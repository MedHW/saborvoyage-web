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
/** Config de Telegram: config.local.php (prioritaria) y, si falta algo, ~/sabor-private/config.php, el archivo privado fuera de public_html donde ya esta google_key:
    <?php return ['google_key' => '…', 'telegram_token' => '123456:ABC…', 'telegram_lang' => 'fr'];   (opcional: 'telegram_chat_id', o 'telegram' => [...] con las mismas claves que en config.local.php) */
function tg_cfg(): array {
    static $c = null; if ($c !== null && !defined('SV_TG_NOCACHE')) return $c;
    $a = cfg()['telegram'] ?? []; $a = is_array($a) ? $a : [];
    if (!empty(cfg()['telegram_off'])) return $c = [];   // entorno de pruebas: nunca el bot ni el grupo reales
    $p = [];
    foreach (private_dirs() as $d) if (is_file($d . '/config.php')) { $x = @include $d . '/config.php'; if (is_array($x)) { $p = $x; break; } }
    $pa = is_array($p['telegram'] ?? null) ? $p['telegram'] : [];
    foreach (['token' => 'bot_token', 'chat_id' => 'chat_id', 'lang' => 'lang'] as $flat => $k) if (isset($p['telegram_' . $flat]) && !isset($pa[$k])) $pa[$k] = $p['telegram_' . $flat];
    return $c = $a + $pa;
}
/** Jeton: solo de archivos del servidor (nunca de una pagina del admin). */
function tg_token(): string { return trim((string)(tg_cfg()['bot_token'] ?? ''), " \t\n\r'\""); }
function tg_chat(): string { $c = trim((string)(tg_cfg()['chat_id'] ?? '')); return $c !== '' ? $c : trim((string)(nt_meta_get('tg_chat') ?? '')); }
function tg_ready(): bool { return tg_token() !== '' && (tg_chat() !== '' || array_filter((array)(tg_cfg()['chats'] ?? [])) !== []); }
/** Idioma de los avisos: ingles por defecto ('telegram_lang' / 'lang' => 'en'|'fr'|'es'). */
function tg_lang(): string { $l = (string)(tg_cfg()['lang'] ?? 'en'); return in_array($l, ['fr', 'es'], true) ? $l : 'en'; }
const TG_EN = ['Test Sabor Voyage' => 'Sabor Voyage test', 'Les avis de paiement arriveront ici.' => 'Payment alerts will arrive here.', 'Remboursement enregistré' => 'Refund recorded', 'Paiement reçu' => 'Payment received', 'historique' => 'history',
    'Remboursé' => 'Refunded', 'Total' => 'Total', 'Payé' => 'Paid', 'Paiement complet' => 'Paid in full', 'Paiement partiel (acompte) · reste sur place' => 'Partial payment (deposit) · balance due on site',
    'Arrivée' => 'Arrival', 'départ avant 11h' => 'check-out before 11am', 'Trajet' => 'Transfer', 'Départ' => 'Departure', 'Retour' => 'Return', 'Passagers' => 'Passengers', 'vol' => 'flight', 'Logement' => 'Accommodation', 'Séjour' => 'Stay', 'nuits' => 'nights', 'voyageurs' => 'guests', 'pers.' => 'ppl', 'prise en charge' => 'pickup'];
/** Traduce un texto escrito en frances (con su version en espanol); en ingles usa TG_EN. */
function tg_tr(string $fr, string $es): string { $l = tg_lang(); return $l === 'fr' ? $fr : ($l === 'es' ? $es : (TG_EN[$fr] ?? $fr)); }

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
/* Destinos: 'tot' (todas las reservas) + uno por tipo. Un solo grupo con «Thèmes» (foros) y un tema por destino, que el propio bot crea;
   o, si se prefiere, un chat distinto por destino en config.local.php: 'telegram' => ['chats' => ['tot' => '-100…', 'trf' => '-100…:7', 'acc' => …, 'exc' => …]] («chat» o «chat:tema»). */
const TG_DEST = ['tot' => 'Total', 'trf' => 'Trajets', 'acc' => 'Logements', 'exc' => 'Excursions', 'sta' => 'Statut des trajets'];
function tg_kind_dest(string $kind): string { return ['transfer' => 'trf', 'chauf' => 'trf', 'rent' => 'trf', 'acc' => 'acc', 'exc' => 'exc'][$kind] ?? 'tot'; }
/** [chat, tema|null] de un destino, o null si no hay chat. */
function tg_target(string $dest): ?array {
    $c = trim((string)((tg_cfg()['chats'] ?? [])[$dest] ?? ''));
    if ($c !== '') { $p = explode(':', $c, 2); return [$p[0], isset($p[1]) && ctype_digit($p[1]) ? (int)$p[1] : null]; }
    $chat = tg_chat(); if ($chat === '') return null;
    $th = nt_meta_get('tg_th_' . $dest);
    $ok = $th !== null && ctype_digit($th);
    if (!$ok && $dest !== 'tot') return null;   // sin tema propio, el aviso solo va a «Total» (no se duplica en el mismo chat)
    return [$chat, $ok ? (int)$th : null];
}
function tg_send(string $html, string $dest = 'tot'): int {
    $t = tg_target($dest); if (!$t) throw new RuntimeException('Aucune discussion pour « ' . (TG_DEST[$dest] ?? $dest) . ' ».');
    $p = ['chat_id' => $t[0], 'text' => $html, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true];
    if ($t[1]) $p['message_thread_id'] = $t[1];
    return (int)(tg_call('sendMessage', $p)['result']['message_id'] ?? 0);
}
/** Crea el tema de un destino si falta (una vez). Evita que los avisos de estado caigan en otro tema. true si existe. */
function tg_ensure_topic(string $dest): bool {
    if (tg_target($dest)) return true;
    $chat = tg_chat(); if ($chat === '' || tg_token() === '' || !isset(TG_DEST[$dest]) || $dest === 'tot') return false;
    try {
        $id = (int)(tg_call('createForumTopic', ['chat_id' => $chat, 'name' => TG_DEST[$dest]])['result']['message_thread_id'] ?? 0);
        if ($id < 1) return false;
        nt_meta_set('tg_th_' . $dest, (string)$id); return true;
    } catch (Throwable $e) { error_log('tg_ensure_topic: ' . $e->getMessage()); return false; }
}
function tg_h(string $s): string { return htmlspecialchars($s, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/** Crea (una vez) un tema por destino en el grupo con «Thèmes». Devuelve [ok, mensaje]. El bot debe ser administrador con permiso «Gérer les thèmes». */
function tg_make_topics(): array {
    $chat = tg_chat(); if (tg_token() === '' || $chat === '') return [false, 'Détectez d\'abord la discussion.'];
    $n = 0; $made = [];
    try {
        foreach (TG_DEST as $d => $name) {
            if (!empty((tg_cfg()['chats'] ?? [])[$d]) || nt_meta_get('tg_th_' . $d)) continue;
            $j = tg_call('createForumTopic', ['chat_id' => $chat, 'name' => $name]);
            $id = (int)($j['result']['message_thread_id'] ?? 0); if ($id < 1) throw new RuntimeException('Réponse inattendue de Telegram.');
            nt_meta_set('tg_th_' . $d, (string)$id); $n++; $made[] = $name;
        }
    } catch (Throwable $e) {
        return [false, 'Création des thèmes impossible : ' . $e->getMessage() . ' (activez les « Thèmes » dans le groupe et mettez le bot administrateur avec le droit « Gérer les thèmes »).'];
    }
    return [true, $n ? 'Thèmes créés : ' . implode(', ', $made) . '.' : 'Les thèmes existent déjà.'];
}

/** Concepto legible: trayecto / alojamiento / excursion. */
function tg_concept(array $b): array {
    $d = $b['d'] ?? []; $T = fn($fr, $esx) => tg_tr($fr, $esx); $L = [];
    if ($b['kind'] === 'transfer') {
        $L[] = $T('Trajet', 'Trayecto') . ' : ' . ($d['from']['name'] ?? '?') . ' → ' . ($d['to']['name'] ?? '?');
        $L[] = $T('Départ', 'Salida') . ' : ' . fdate((string)($d['date'] ?? $b['starts_on'])) . ' ' . ($d['time'] ?? '');
        if (($d['trip'] ?? '') === 'ret') $L[] = $T('Retour', 'Vuelta') . ' : ' . fdate((string)($d['rdate'] ?? '')) . ' ' . ($d['rtime'] ?? '');
        $L[] = $T('Passagers', 'Pasajeros') . ' : ' . ($d['passengers'] ?? '?') . (!empty($d['vehicle_label']) ? ' · ' . $d['vehicle_label'] : '') . (!empty($d['flight']) ? ' · ' . $T('vol', 'vuelo') . ' ' . $d['flight'] : '');
    } elseif ($b['kind'] === 'chauf') {
        $L[] = $T('Chauffeur privé', 'Conductor privado') . ' : ' . ($d['city'] ?? '?') . ' · ' . chauf_dur_label((string)($d['dur'] ?? ''), 'fr') . ' · ' . ($d['km_incl'] ?? '?') . ' km';
        $L[] = $T('Prise en charge', 'Recogida') . ' : ' . ($d['pick']['name'] ?? '?') . ' · ' . fdate((string)($d['date'] ?? $b['starts_on'])) . ' ' . ($d['time'] ?? '');
        if (!empty($d['pax'])) $L[] = $T('Passagers', 'Pasajeros') . ' : ' . (int)$d['pax'];
        if (!empty($d['sign'])) $L[] = $T('Pancarte', 'Cartel') . ' : ' . $d['sign'];
    } elseif ($b['kind'] === 'rent') {
        $L[] = $T('Location de voiture', 'Alquiler de coche') . ' : ' . $b['item_label'] . ' (' . ($d['models'] ?? '') . ' ' . $T('ou similaire, selon disponibilité', 'o similar, según disponibilidad') . ')';
        $L[] = $T('Livraison', 'Entrega') . ' : ' . ($d['pick']['name'] ?? '?') . ' · ' . fdate((string)($d['date'] ?? $b['starts_on'])) . ' ' . ($d['time'] ?? '') . (!empty($d['flight']) ? ' · ' . $T('vol', 'vuelo') . ' ' . $d['flight'] : '');
        $L[] = $T('Retour', 'Devolución') . ' : ' . fdate((string)($d['rdate'] ?? $b['ends_on'])) . ' ' . ($d['rtime'] ?? '') . ' · ' . (int)($d['days'] ?? 0) . ' ' . $T('jour(s)', 'día(s)');
        if (!empty($d['child_seats'])) $L[] = $T('Sièges bébé', 'Asientos de bebé') . ' : ' . (int)$d['child_seats'];
    } elseif ($b['kind'] === 'acc') {
        $L[] = $T('Logement', 'Alojamiento') . ' : ' . $b['item_label'];
        $L[] = $T('Séjour', 'Estancia') . ' : ' . fdate((string)$b['starts_on']) . ' → ' . fdate((string)$b['ends_on']) . ' (' . ($d['nights'] ?? nights_between((string)$b['starts_on'], (string)$b['ends_on'])) . ' ' . $T('nuits', 'noches') . (!empty($d['guests']) ? ', ' . $d['guests'] . ' ' . $T('voyageurs', 'viajeros') : '') . ')';
        $L[] = $T('Arrivée', 'Llegada') . ' : ' . str_replace(':', 'h', (string)($d['arr'] ?? '15:00')) . ' · ' . $T('départ avant 11h', 'salida antes de 11h');
    } else {
        $L[] = 'Excursion : ' . $b['item_label'];
        $L[] = 'Date : ' . fdate((string)$b['starts_on']) . (!empty($d['people']) ? ' · ' . $d['people'] . ' ' . $T('pers.', 'pers.') : '') . (!empty($d['slot_label']) ? ' · ' . $d['slot_label'] : '') . (!empty($d['hotel']) ? ' · ' . $T('prise en charge', 'recogida') . ' : ' . $d['hotel'] : '');
        if (!empty($d['place'])) $L[] = $T('Lieu', 'Lugar') . ' : ' . str_replace("\n", ', ', (string)$d['place']['meet']) . (!empty($d['place']['map']) ? ' · ' . $d['place']['map'] : '');
    }
    return $L;
}

/** Texto del aviso. $kind: 'pay' | 'refund' | 'test'. */
function tg_text(string $kind, array $b = [], bool $hist = false): string {
    $T = fn($fr, $esx) => tg_tr($fr, $esx);
    if ($kind === 'test') return '✅ <b>' . $T('Test Sabor Voyage', 'Prueba Sabor Voyage') . '</b>' . "\n" . $T('Les avis de paiement arriveront ici.', 'Los avisos de pago llegarán aquí.');
    $dt = fn(?string $utc) => $utc ? (new DateTime($utc . ' UTC'))->setTimezone(new DateTimeZone('Africa/Casablanca'))->format('d/m/Y H:i') : '—';
    $cur = (string)$b['currency']; $m = fn(int $c) => tg_h(money($c, $cur));
    $icon = ['transfer' => '🚐', 'chauf' => '🕴', 'rent' => '🚗', 'acc' => '🏠', 'exc' => '🧭'][$b['kind']] ?? '•';
    $hs = $hist ? ' · ' . $T('historique', 'histórico') : '';
    $head = $kind === 'refund' ? '↩️ <b>' . $T('Remboursement enregistré', 'Reembolso registrado') . $hs . '</b>' : '💰 <b>' . $T('Paiement reçu', 'Pago recibido') . $hs . '</b>';
    $who = [tg_h((string)$b['customer_name'])];
    $o = $head . '  ' . $icon . "\n━━━━━━━━━━━━━━\n"
       . '👤 ' . tg_h((string)$b['customer_name']) . "\n"
       . '✉️ ' . tg_h((string)$b['email']) . "\n"
       . '📞 ' . tg_h((string)$b['phone']) . "\n"
       . '📅 ' . $dt($kind === 'refund' ? gmdate('Y-m-d H:i:s') : ($b['paid_at'] ?? null)) . "\n"
       . '━━━━━━━━━━━━━━' . "\n"
       . '🔖 <b>' . tg_h((string)$b['ref']) . '</b>' . "\n";
    foreach (tg_concept($b) as $l) $o .= tg_h($l) . "\n";
    $o .= '━━━━━━━━━━━━━━' . "\n";
    if ($kind === 'refund') return $o . $T('Remboursé', 'Reembolsado') . ' : <b>' . $m((int)$b['paid_c']) . '</b>';
    $bal = (int)$b['total_c'] - (int)$b['paid_c'];
    $o .= $T('Total', 'Total') . ' : ' . $m((int)$b['total_c']) . "\n" . $T('Payé', 'Pagado') . ' : <b>' . $m((int)$b['paid_c']) . '</b>' . "\n";
    return $o . ($bal > 0 ? '⏳ ' . $T('Paiement partiel (acompte) · reste sur place', 'Pago parcial (señal) · pendiente en destino') . ' : <b>' . $m($bal) . '</b>' : '✅ ' . $T('Paiement complet', 'Pago completo'));
}

/** Avisa de un cobro o reembolso real al destino «Total» y al de su tipo. Sin config, reserva TEST o aviso ya enviado: no hace nada. Nunca lanza. */
function tg_notify_booking(string $kind, array $b, bool $hist = false): array {
    $res = ['sent' => 0, 'err' => false];
    try {
        if (!tg_ready()) return $res;
        if (b_test($b)) return $res;
        $text = tg_text($kind, $b, $hist);
        foreach (array_unique(['tot', tg_kind_dest((string)$b['kind'])]) as $dest) {
            if (!tg_target($dest)) continue;
            $key = ($kind === 'refund' ? 'tgr:' : 'tgp:') . $b['ref'] . ($dest === 'tot' ? '' : ':' . $dest);
            if (!nt_claim($key)) continue;
            try { tg_send($text, $dest); $res['sent']++; if ($hist) usleep(1200000); }   // Telegram limita ~20 mensajes/min por grupo
            catch (Throwable $e) { $res['err'] = true; nt_release($key); audit('telegram_erreur', null, 'booking', (string)$b['ref'], $dest . ' : ' . mb_substr($e->getMessage(), 0, 200)); }
        }
    } catch (Throwable $e) { error_log('tg_notify_booking: ' . $e->getMessage()); $res['err'] = true; }
    return $res;
}
/** Pagos reales ya cobrados cuyo aviso aun no salio (historico): [filas]. */
function tg_history_pending(): array {
    ensure_booking_schema(); nt_meta_table(); $o = [];
    foreach (q("SELECT * FROM bookings WHERE status='paid' AND paid_c>0 AND " . SV_SQL_REAL . " ORDER BY paid_at, id LIMIT 3000")->fetchAll() as $b) {
        $b['d'] = json_decode((string)$b['details'], true) ?: [];
        $miss = false; foreach (array_unique(['tot', tg_kind_dest((string)$b['kind'])]) as $d) if (tg_target($d) && !nt_meta_get('tgp:' . $b['ref'] . ($d === 'tot' ? '' : ':' . $d))) $miss = true;
        if ($miss) $o[] = $b;
    }
    return $o;
}
/** Envia un lote (max. $max reservas, de la mas antigua a la mas reciente). Mismas claves que los avisos en vivo: nunca hay duplicados. */
function tg_history_send(int $max = 12): array {
    @set_time_limit(120);
    $todo = tg_history_pending(); $n = 0; $err = false;
    foreach (array_slice($todo, 0, $max) as $b) { $r = tg_notify_booking('pay', $b, true); if ($r['err']) { $err = true; break; } $n++; }
    return ['sent' => $n, 'left' => count($todo) - $n, 'err' => $err];
}

/** Busca el chat al que el usuario ha escrito al bot (getUpdates) y lo guarda. Devuelve [ok, mensaje]. */
function tg_detect_chat(): array {
    if (tg_token() === '') return [false, 'Ajoutez d\'abord le jeton du bot dans sabor-private/config.php.'];
    try {
        /* un webhook actif empêche getUpdates : on le retire (les avis n'en ont pas besoin) */
        try { $wh = tg_call('getWebhookInfo')['result'] ?? []; if (!empty($wh['url'])) tg_call('deleteWebhook', ['drop_pending_updates' => false]); } catch (Throwable $e) {}
        $all = ['message', 'edited_message', 'channel_post', 'edited_channel_post', 'my_chat_member', 'chat_member', 'callback_query'];
        $j = tg_call('getUpdates', ['limit' => 100, 'timeout' => 0, 'allowed_updates' => $all]);
        $best = null; $seen = [];
        foreach (array_reverse($j['result'] ?? []) as $u) {
            foreach ($u as $k => $m) {
                if (!is_array($m)) continue;
                $c = $m['chat'] ?? ($m['message']['chat'] ?? null);
                if (!is_array($c) || !isset($c['id'])) continue;
                $seen[(string)$c['id']] = 1;
                $grp = in_array($c['type'] ?? '', ['group', 'supergroup', 'channel'], true);
                if ($best === null || ($grp && !$best['grp'])) $best = ['id' => (string)$c['id'], 'grp' => $grp, 'name' => (string)($c['title'] ?? $c['first_name'] ?? $c['username'] ?? '')];
                if ($best['grp']) break 2;   // la discusión de grupo más reciente gana sobre un chat privado
            }
        }
        if ($best === null) return [false, 'Aucun message trouvé (Telegram ne renvoie aucune mise à jour pour ce bot). ' . tg_diag_line() . ' Dans le groupe, écrivez « /start@' . (tg_me()['username'] ?? 'votre_bot') . ' » puis recliquez ; vérifiez aussi que le bot du groupe est bien celui de ce jeton.'];
        nt_meta_set('tg_chat', $best['id']);
        if (nt_meta_get('tg_hook') === '1') tgd_hook_set(); // la détection retire le webhook des messages privés : on le remet
        return [true, 'Discussion détectée' . ($best['name'] !== '' ? ' : ' . $best['name'] : '') . ($best['grp'] ? '' : ' (conversation privée, pas un groupe)') . '. Envoyez maintenant le message de test.'];
    } catch (Throwable $e) { return [false, $e->getMessage()]; }
}
function tg_me(): array { try { return tg_call('getMe')['result'] ?? []; } catch (Throwable $e) { return []; } }
/** Diagnóstico en una línea: bot del jeton, webhook, mensajes pendientes. */
function tg_diag_line(): string {
    if (tg_token() === '') return 'Jeton : manquant.';
    $o = [];
    try { $me = tg_call('getMe')['result'] ?? []; $o = ['Bot du jeton : @' . ($me['username'] ?? '?') . ' (lit tous les messages de groupe : ' . (!empty($me['can_read_all_group_messages']) ? 'oui' : 'non — OK si le bot est administrateur') . ')']; }
    catch (Throwable $e) { return 'Jeton refusé par Telegram : ' . $e->getMessage(); }
    try { $w = tg_call('getWebhookInfo')['result'] ?? []; $o[] = 'Webhook : ' . (!empty($w['url']) ? 'actif (retiré à la détection)' : 'aucun') . ' · mises à jour en attente : ' . (int)($w['pending_update_count'] ?? 0) . (!empty($w['last_error_message']) ? ' · dernière erreur : ' . mb_substr((string)$w['last_error_message'], 0, 80) : ''); } catch (Throwable $e) {}
    $o[] = 'Discussion enregistrée : ' . (tg_chat() !== '' ? tg_chat() : 'aucune');
    return implode(' · ', $o) . '.';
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
                'title' => (string)$b['item_label'], 'who' => $name, 'pax' => $n, 'nights' => (int)($d['nights'] ?? nights_between($b['starts_on'], $b['ends_on'])), 'arr' => str_replace(':', 'h', (string)($d['arr'] ?? '15:00')),
                'desc' => ['Réservation ' . $b['ref'], 'Client : ' . $name, 'Tél. : ' . $b['phone'], 'Nuits : ' . ($d['nights'] ?? nights_between($b['starts_on'], $b['ends_on'])), 'Arrivée : ' . str_replace(':', 'h', (string)($d['arr'] ?? '15:00')) . ' (départ avant 11h)', ($n ? "Voyageurs : $n" : ''), 'Payé en ligne : ' . money((int)$b['paid_c'], $b['currency']),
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
                'from' => (string)($f['name'] ?? '?'), 'to' => (string)($t['name'] ?? '?'), 'who' => $name, 'pax' => (int)($d['passengers'] ?? 0), 'back' => $tag === 'back',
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
    $o = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Sabor Voyage//Reservations//FR', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:Sabor Voyage · ' . ($feed === 'sejours' ? 'Séjours' : 'Trajets'),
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
    header('Content-Type: text/calendar; charset=utf-8'); header('Content-Disposition: inline; filename="sabor-voyage-' . $feed . '.ics"');
    header('Cache-Control: private, no-store'); header('X-Robots-Tag: noindex, nofollow');
    echo cal_ics($feed); exit;
}

/* ---------- Paginas del admin ---------- */
function nt_flash(string $err, string $ok): string { return ($err ? '<p class="sv-err">' . h($err) . '</p>' : '') . ($ok ? '<p class="sv-ok">' . h($ok) . '</p>' : ''); }

function telegram_page(array $u): never {
    $err = ''; $ok = ''; $testHtml = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée : rechargez la page.';
        elseif (!can_edit($u)) $err = 'Votre rôle est en lecture seule.';
        elseif (($_POST['do'] ?? '') === 'detect') { [$good, $m] = tg_detect_chat(); $good ? $ok = $m : $err = $m; audit('telegram_detect', $u, 'telegram', '', $good ? 'ok' : 'échec'); }
        elseif (($_POST['do'] ?? '') === 'diag') { $ok = tg_diag_line(); }
        elseif (($_POST['do'] ?? '') === 'hook') { [$good, $m] = tgd_hook_set(); $good ? $ok = $m : $err = $m; audit('telegram_hook', $u, 'telegram', '', $good ? 'ok' : 'échec'); }
        elseif (($_POST['do'] ?? '') === 'history') {
            if (!tg_ready()) $err = 'Telegram n\'est pas prêt.';
            else { $r = tg_history_send(); audit('telegram_historique', $u, 'telegram', '', $r['sent'] . ' envoyés, ' . $r['left'] . ' restants');
                   $r['err'] ? $err = 'Envoi interrompu par Telegram après ' . $r['sent'] . ' paiement(s) ; patientez une minute et recliquez.' : $ok = $r['sent'] . ' paiement(s) envoyé(s).' . ($r['left'] ? ' Il en reste ' . $r['left'] . ' : recliquez pour envoyer la suite.' : ' Tout l\'historique est envoyé.'); }
        }
        elseif (($_POST['do'] ?? '') === 'topics') { [$good, $m] = tg_make_topics(); $good ? $ok = $m : $err = $m; audit('telegram_themes', $u, 'telegram', '', $good ? 'ok' : 'échec'); }
        elseif (($_POST['do'] ?? '') === 'test') {
            /* un renglon por destino con la respuesta exacta de Telegram (chat, tema, n.º de mensaje o error) */
            $lines = []; $nok = 0; $nbad = 0;
            foreach (TG_DEST as $d => $name) {
                $t = tg_target($d);
                if (!$t) { $lines[] = [false, $name . ' : aucun thème enregistré (« Créer les thèmes » d\'abord).']; $nbad++; continue; }
                $where = 'chat ' . $t[0] . ($t[1] ? ', thème ' . $t[1] : ', sans thème');
                try { $mid = tg_send(tg_text('test') . ' (' . $name . ')', $d); $lines[] = [true, $name . ' : envoyé (' . $where . ', message n° ' . $mid . ').']; $nok++; }
                catch (Throwable $e) { $lines[] = [false, $name . ' : ÉCHEC (' . $where . ') — ' . $e->getMessage()]; $nbad++; }
            }
            $tr = ''; foreach ($lines as [$g, $t]) $tr .= '<li class="' . ($g ? 'sv-ok' : 'sv-err') . '">' . h($t) . '</li>';
            $testHtml = '<ul>' . $tr . '</ul>' . ($nok && !$nbad ? '<p class="hint">Si Telegram répond « envoyé » mais que rien n\'apparaît, vous regardez un autre groupe que le chat indiqué ci-dessus : relancez « Détecter la discussion » après avoir écrit dans le bon groupe.</p>' : '');
            audit('telegram_test', $u, 'telegram', '', $nbad ? 'échec' : 'ok');
        }
    }
    $tok = tg_token(); $chat = tg_chat();
    $st = fn(bool $x, string $a, string $b) => '<span class="bd ' . ($x ? 'bd-paid' : 'bd-pending') . '">' . h($x ? $a : $b) . '</span>';
    $btn = fn($do, $t, $cls) => can_edit($u) ? '<form method="post" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="' . $do . '"><button class="sv-btn ' . $cls . '">' . h($t) . '</button></form> ' : '';
    $th = []; $missing = false;
    foreach (TG_DEST as $d => $name) { $has = (bool)tg_target($d) && (!empty((tg_cfg()['chats'] ?? [])[$d]) || nt_meta_get('tg_th_' . $d) !== null); if (!$has) $missing = true; $th[] = $st($has, $name, $name . ' ✗'); }
    $ready = tg_ready() && !$missing;
    $hp = $ready && can_edit($u) ? count(tg_history_pending()) : 0;
    $inner = '<h1>Avis Telegram</h1>' . nt_flash($err, $ok) . $testHtml
      . '<p>' . $st($tok !== '', 'Bot connecté', 'Jeton manquant') . ' ' . $st($chat !== '', 'Groupe connu', 'Groupe non détecté') . ' ' . implode(' ', $th) . '</p>'
      . ($ready ? '<p>' . $btn('test', 'Envoyer un message de test', '') . '</p>'
                : '<p class="hint">Connexion incomplète : écrivez un message dans le groupe, puis lancez les deux étapes. Le jeton se met dans <code>sabor-private/config.php</code>.</p><p>' . $btn('detect', 'Détecter le groupe', 'ghost') . $btn('topics', 'Créer les thèmes', 'ghost') . $btn('diag', 'Diagnostic', 'ghost') . '</p>')
      . ($tok !== '' ? '<p>' . $st(tgd_hook_active(), 'Messages privés aux chauffeurs : actifs', 'Messages privés aux chauffeurs : à activer') . ' ' . (tgd_hook_active() ? '' : $btn('hook', 'Activer les messages privés', 'ghost')) . '</p>' : '')
      . ($hp ? '<p class="hint">' . $hp . ' paiement(s) déjà encaissé(s) pas encore annoncé(s).</p><p>' . $btn('history', 'Envoyer les paiements déjà encaissés', 'ghost') . '</p>' : '');
    shell($u, 'tg', 'Avis Telegram', $inner);
}

/** Liste « À venir » : une ligne par événement, regroupée par jour. $up = événements de cal_events() déjà filtrés. */
function cal_upcoming_html(array $up, int $max = 60): string {
    if (!$up) return '<p class="hint">Rien à venir pour le moment.</p>';
    $days = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche']; $months = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $today = today_ma(); $tomorrow = ics_add_days($today, 1);
    $o = ''; $cur = ''; $n = 0;
    foreach ($up as $e) {
        if ($n++ >= $max) break;
        $d = substr($e['a'], 0, 10);
        if ($d !== $cur) {
            if ($cur !== '') $o .= '</ul>';
            $cur = $d; $t = strtotime($d . ' 12:00:00 UTC');
            $lbl = ucfirst($days[(int)gmdate('N', $t) - 1]) . ' ' . (int)gmdate('j', $t) . ' ' . $months[(int)gmdate('n', $t)];
            $o .= '<h4 class="cl-day"><span>' . h($lbl) . '</span>' . ($d === $today ? '<em>aujourd\'hui</em>' : ($d === $tomorrow ? '<em>demain</em>' : '')) . '</h4><ul class="cl-list">';
        }
        $ref = '<a class="cl-ref" href="/reservations/' . h($e['ref']) . '">' . h($e['ref']) . '</a>';
        $pax = !empty($e['pax']) ? '<span>' . (int)$e['pax'] . ' pers.</span>' : '';
        if ($e['allday']) {
            $when = '<b>Séjour</b><small>' . h(substr(fdate($e['a']), 0, 5)) . ' → ' . h(substr(fdate($e['b']), 0, 5)) . '</small>';
            $main = '<span class="cl-title" dir="auto">' . h($e['title']) . '</span>';
            $meta = '<span dir="auto">' . h($e['who']) . '</span>' . $pax . '<span>' . (int)$e['nights'] . ' nuit' . ((int)$e['nights'] > 1 ? 's' : '') . '</span><span>arrivée ' . h($e['arr']) . '</span>';
        } else {
            $h = intdiv((int)$e['min'], 60); $m = (int)$e['min'] % 60;
            $when = '<b>' . h(substr($e['a'], 11, 5)) . '</b>' . ((int)$e['min'] > 0 ? '<small>≈ ' . ($h ? $h . ' h ' . sprintf('%02d', $m) : $m . ' min') . '</small>' : '');
            $main = '<span class="cl-route"><span dir="auto">' . h($e['from']) . '</span><i aria-hidden="true">→</i><span dir="auto">' . h($e['to']) . '</span></span>';
            $meta = '<span dir="auto">' . h($e['who']) . '</span>' . $pax . (!empty($e['back']) ? '<span class="cl-tag">retour</span>' : '');
        }
        $o .= '<li class="cl-row"><div class="cl-when">' . $when . '</div><div class="cl-main">' . $main . '<div class="cl-meta">' . $meta . '</div></div><div class="cl-end">' . $ref . '</div></li>';
    }
    $o .= '</ul>';
    if (count($up) > $max) $o .= '<p class="hint">Les ' . $max . ' prochains événements sont affichés sur ' . count($up) . '.</p>';
    return $o;
}

/** Synchronisation : tout ce qui échange des calendriers avec l'extérieur, au même endroit (anciennement la page « Calendriers »).
    Les liens d'abonnement /cal/*.ics et /ical/*.ics, et les adresses des tâches Cron, n'ont pas changé : seule la page qui les montre a bougé. */
function calendars_page(array $u): never {
    $err = ''; $ok = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée : rechargez la page.';
        elseif ($u['role'] !== 'owner') $err = 'Seul le propriétaire peut changer les liens.';
        elseif (($_POST['do'] ?? '') === 'regen') { nt_meta_set('cal_gen', (string)((int)cal_gen() + 1)); audit('calendriers_liens', $u, 'calendar', '', 'Liens régénérés'); $ok = 'Nouveaux liens générés. Les anciens ne fonctionnent plus : réabonnez vos calendriers.'; }
    }
    $own = $u['role'] === 'owner'; $age = function (?string $utc): string {
        if (!$utc) return 'jamais';
        $s = max(0, time() - (int)strtotime($utc . ' UTC'));
        return $s < 90 ? 'à l\'instant' : ($s < 5400 ? 'il y a ' . (int)round($s / 60) . ' min' : ($s < 129600 ? 'il y a ' . (int)round($s / 3600) . ' h' : 'il y a ' . (int)round($s / 86400) . ' j'));
    };
    /* 1 · Plateformes : une ligne par appartement et par lien */
    $rows = ''; $nNone = 0; $nLinked = 0; $nBad = 0; $last = '';
    foreach (doc_all()['acc'] ?? [] as $r) foreach ($r['units'] ?? [] as $un) {
        $key = $r['id'] . '--' . ($un['id'] ?? ''); $c = doc_get('cal', $key) ?? []; $cells = '';
        foreach (['airbnb' => 'Airbnb', 'booking' => 'Booking', 'autre' => 'Autre'] as $s => $lab) {
            $url = ical_clean_url((string)($c['urls'][$s] ?? '')); $sy = $c['sync'][$s] ?? [];
            if ($url === '') { $cells .= '<td class="sy-off">—</td>'; continue; }
            $nLinked++; $okk = !empty($sy['ok']); if (!$okk && !empty($sy['tried'])) $nBad++;
            if (!empty($sy['tried']) && $sy['tried'] > $last) $last = (string)$sy['tried'];
            $cells .= '<td class="' . ($okk ? 'sy-ok' : (empty($sy['tried']) ? 'sy-wait' : 'sy-ko')) . '"><b>' . ($okk ? '✓ ' . (int)($sy['n'] ?? 0) . ' période(s)' : (empty($sy['tried']) ? 'À lire' : '⚠ Erreur')) . '</b><small>' . h($okk ? $age($sy['at'] ?? null) : (string)($sy['err'] ?? '')) . '</small></td>';
        }
        if (!array_filter(['airbnb', 'booking', 'autre'], fn($x) => ical_clean_url((string)($c['urls'][$x] ?? '')) !== '')) { $nNone++; continue; }
        $rows .= '<tr><th scope="row">' . h((string)$r['name']) . '<small>' . h((string)($un['n'] ?? '')) . '</small></th>' . $cells . '</tr>';
    }
    $plat = '<section class="sy-sec"><div class="sy-h"><div><h2>Airbnb, Booking et autres plateformes</h2><p class="hint">Chaque appartement reçoit les dates occupées de ses plateformes et leur envoie les siennes, par lien iCal. Lecture automatique toutes les 15 minutes.</p></div>'
      . '<a class="sv-btn ghost" href="/contenu">Gérer les liens par appartement</a></div>'
      . ($rows !== '' || $nNone ? '<div class="sy-sum"><span><b>' . $nLinked . '</b> lien(s) reçu(s)</span><span class="' . ($nBad ? 'bad' : '') . '"><b>' . $nBad . '</b> en erreur</span><span>Dernière lecture : <b>' . h($last ? $age($last) : 'jamais') . '</b></span><span><b>' . $nNone . '</b> appartement(s) sans lien</span></div>' . ($rows !== '' ? '<div class="sy-tw"><table class="sy-t"><thead><tr><th></th><th>Airbnb</th><th>Booking</th><th>Autre</th></tr></thead><tbody>' . $rows . '</tbody></table></div>' : '<p class="hint">Aucun lien reçu pour le moment. Ajoutez-les dans « Gérer les liens par appartement ».</p>') : '<p class="hint">Aucun appartement pour le moment.</p>') . '</section>';
    /* 2 · Calendriers de l'équipe (sorties) */
    $feeds = '';
    foreach (CAL_FEEDS as $f => $label) {
        $url = cal_url($f); $wc = preg_replace('#^https?://#', 'webcal://', $url); $ev = cal_events($f);
        $up = array_filter($ev, fn($e) => substr($e['a'], 0, 10) >= today_ma());
        $feeds .= '<div class="sy-f"><div><b>' . h($label) . '</b><small>' . count($up) . ' à venir · ' . count($ev) . ' au total</small></div>'
          . (can_edit($u) ? '<label class="cl-link"><span>Lien d\'abonnement (secret)</span><input readonly value="' . h($url) . '" onclick="this.select()"></label><a class="sv-btn ghost" href="' . h($wc) . '">S\'abonner (Apple / Outlook)</a>' : '') . '</div>';
    }
    $out = '<section class="sy-sec"><h2>Abonner un agenda</h2><p class="hint">Deux agendas alimentés par les réservations <b>payées</b> : un pour les séjours, un pour les trajets. Les réservations TEST, annulées, remboursées ou en attente n\'y figurent pas ; si une réservation change, l\'événement suit. <b>Google Agenda</b> : « Autres agendas » → « + » → « À partir de l\'URL ». <b>Apple / Outlook</b> : « S\'abonner ». Les liens contiennent des noms et téléphones de clients : ne les partagez qu\'avec l\'équipe.</p>' . $feeds
      . ($own ? '<form method="post" onsubmit="return confirm(\'Les anciens liens cesseront de fonctionner. Continuer ?\')"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="regen"><button class="sv-btn ghost">Régénérer les liens</button> <small class="hint">si un lien a fuité</small></form>' : '') . '</section>';
    /* 3 · Tâches automatiques (Cron) */
    $cron = '';
    if ($own) {
        $rl = nt_meta_get('rem_last'); $rp = $rl ? explode('|', $rl) : [];
        $jobs = [
            ['Lecture des calendriers', 'toutes les 15 minutes', 'wget -q -O /dev/null "' . admin_base() . '/ical/sync?t=' . ical_token('cron') . '"', nt_meta_get('ical_last')],
            ['Rappel de la veille', 'toutes les heures', 'wget -q -O /dev/null "' . rem_cron_url() . '"', $rp ? substr($rp[0], 0, 19) : null],
            ['Application de l\'équipe', 'toutes les 5 minutes', 'wget -q -O /dev/null "' . (function_exists('tc_base') ? tc_base() : admin_base()) . '/cron/app?t=' . ical_token('cron-app') . '"', nt_meta_get('app_last')],
        ];
        foreach ($jobs as [$n, $when, $cmd, $at]) $cron .= '<div class="sy-j"><div><b>' . h($n) . '</b><small>' . h($when) . ' · dernière exécution : ' . h($age($at)) . '</small></div><label class="sv-f"><span>Commande</span><input readonly onclick="this.select()" value="' . h($cmd) . '"></label></div>';
        $cron = '<section class="sy-sec"><h2>Tâches automatiques</h2><p class="hint"><b>Hostinger › Avancé › Tâches Cron</b> : une tâche par ligne, avec la fréquence indiquée. Sans elles, rien ne se lit ni ne s\'envoie tant que personne n\'ouvre le site.</p>' . $cron . '</section>';
    }
    $css = '<style>.sy{max-width:980px}.sy h1{margin:0 0 4px}.sy-sec{margin:26px 0;padding-top:22px;border-top:1px solid var(--line,#DDE0E5)}.sy-sec h2{margin:0 0 6px;font-size:19px}.sy-h{display:flex;justify-content:space-between;gap:14px;align-items:flex-start;flex-wrap:wrap}.sy-sum{display:flex;gap:10px 26px;flex-wrap:wrap;margin:10px 0 12px;color:var(--mute,#565a63)}.sy-sum b{color:var(--ink,#0c0c0d)}.sy-sum .bad b{color:#B3261E}.sy-tw{overflow-x:auto;border:1px solid var(--line,#DDE0E5);border-radius:10px;background:#fff}.sy-t{width:100%;border-collapse:collapse;font-size:14px}.sy-t th,.sy-t td{padding:9px 12px;text-align:start;border-bottom:1px solid var(--line,#DDE0E5);vertical-align:top}.sy-t thead th{font-size:12px;color:var(--mute,#565a63);font-weight:600}.sy-t tbody tr:last-child>*{border-bottom:0}.sy-t th small,.sy-t td small,.sy-f small,.sy-j small{display:block;color:var(--mute,#565a63);font-weight:400;font-size:12.5px}.sy-ok b{color:#2E7D4F}.sy-ko b{color:#B3261E}.sy-wait b{color:#0c0c0d}.sy-off{color:#B3AD9F}.sy-f,.sy-j{display:grid;grid-template-columns:minmax(150px,1fr) minmax(0,2.2fr) auto;gap:10px 14px;align-items:end;padding:12px 0;border-bottom:1px solid var(--line,#DDE0E5)}.sy-j{grid-template-columns:minmax(170px,1fr) minmax(0,3fr)}.sy-f .cl-link,.sy-j .sv-f{margin:0}@media(max-width:720px){.sy-f,.sy-j{grid-template-columns:1fr}}</style>';
    $inner = $css . '<div class="sy"><h1>Synchronisation</h1><p class="hint">Les échanges de calendriers avec l\'extérieur : plateformes de réservation, agendas de l\'équipe et tâches automatiques. Le calendrier des réservations est dans <a href="/calendriers">Calendrier</a>.</p>' . nt_flash($err, $ok) . $plat . $out . $cron . '</div>';
    shell($u, 'sync', 'Synchronisation', $inner);
}
