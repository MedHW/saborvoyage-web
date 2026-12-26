<?php
declare(strict_types=1);
/* Telegram × application des chauffeurs.
   1) Tema « Statut des trajets » del grupo: programa del día (07 h) y cada cambio (commencé, terminé, retraso, sin chófer, problema, anulación).
   2) Mensajes privados del bot a cada chófer (y a la dirección que se vincule): solo SUS servicios. El chófer pulsa «Start» una vez en el enlace
      de Admin > Équipe y queda vinculado (cal_users.tg_chat). Desde el propio chat puede pulsar «Commencer» / «Terminer» y escribir /today.
   Llegan por webhook (/tg/hook, firmado con X-Telegram-Bot-Api-Secret-Token). Nunca se envía nada al chat si el bot no está configurado. */

function tgd_t(string $en, string $fr, string $es): string { $l = tg_lang(); return $l === 'fr' ? $fr : ($l === 'es' ? $es : $en); }
function tgd_on(): bool { return tg_token() !== ''; }
function tgd_bot(): string {
    $b = nt_meta_get('tg_bot_user');
    if ($b === null || $b === '') { $b = (string)(tg_me()['username'] ?? ''); if ($b !== '') nt_meta_set('tg_bot_user', $b); }
    return $b;
}
function tgd_code(array $u): string { return (int)$u['id'] . '-' . substr(ical_token('tglink|' . (int)$u['id']), 0, 12); }
function tgd_link(array $u): string { $b = tgd_bot(); return $b !== '' ? 'https://t.me/' . $b . '?start=' . tgd_code($u) : ''; }

/** Tema propio «Statut des trajets»: se crea solo si falta, para no mezclar con los avisos de reservas y pagos. Solo si no se puede crear cae en «Trajets». */
function tgd_sta(string $html): void {
    try { if (!tg_ready()) return; tg_send($html, tg_ensure_topic('sta') ? 'sta' : 'trf'); } catch (Throwable $e) { error_log('tgd_sta: ' . $e->getMessage()); }
}
/** Mensaje privado a una persona vinculada. Devuelve true si Telegram lo aceptó. */
function tgd_private(array $u, string $html, ?array $kb = null): bool {
    $chat = trim((string)($u['tg_chat'] ?? '')); if ($chat === '' || !tgd_on()) return false;
    $p = ['chat_id' => $chat, 'text' => mb_substr($html, 0, 3500), 'parse_mode' => 'HTML', 'disable_web_page_preview' => true];
    if ($kb) $p['reply_markup'] = ['inline_keyboard' => $kb];
    try { tg_call('sendMessage', $p); return true; }
    catch (Throwable $e) { if (stripos($e->getMessage(), 'blocked') !== false || stripos($e->getMessage(), 'chat not found') !== false) q('UPDATE cal_users SET tg_chat=? WHERE id=?', ['', $u['id']]); return false; }
}
/** Le service se fait étape par étape dans l'application (photos, compteur) : Telegram y mène, il ne démarre ni ne termine rien. */
function tgd_kb_start(string $ev): array { return [[['text' => '▶ ' . tgd_t('Open the service', 'Ouvrir le service', 'Abrir el servicio'), 'url' => tc_base() . '/app?ev=' . rawurlencode($ev)]]]; }
function tgd_kb_finish(string $ev): array { return [[['text' => '✔ ' . tgd_t('Finish service', 'Terminer', 'Terminar'), 'callback_data' => 'fi:' . $ev]]]; }
/** Copia por Telegram de un aviso de la app. */
function tgd_mirror(int $uid, string $kind, string $title, string $body, string $ev): void {
    $u = q('SELECT * FROM cal_users WHERE id=? AND tg_chat<>?', [$uid, ''])->fetch();
    if (!$u) return;
    $ic = ['pre' => '⏰', 'late' => '⚠️', 'late2' => '🚨', 'nodrv' => '🚫', 'assign' => '🆕', 'unassign' => '↩️', 'msg' => '✉️', 'pwreq' => '🔑', 'day' => '📅', 'issue' => '❗', 'review' => '📋', 'approved' => '✅', 'returned' => '✏️', 'unpaid' => '💸', 'end' => '🏁', 'cancel' => '❌'][$kind] ?? '•';
    $kb = in_array($kind, ['pre', 'assign', 'returned', 'end'], true) && $ev !== '' && app_role($u) === 'driver' ? tgd_kb_start($ev) : null;
    tgd_private($u, $ic . ' <b>' . tg_h($title) . '</b>' . ($body !== '' ? "\n" . tg_h($body) : ''), $kb);
}
/** Cada cambio de estado, en el tema del grupo. */
function tgd_announce(string $state, array $s, string $by, string $how = ''): void {
    if (!tg_ready()) return;
    $who = trim((string)($s['who'] ?? '')); $line = tg_h(app_summary($s));
    $head = $state === 'doing' ? '▶️ <b>' . tgd_t('Started', 'Commencé', 'Comenzado') . '</b>' : '✅ <b>' . tgd_t('Finished', 'Terminé', 'Finalizado') . '</b>' . ($how === 'geo' ? ' (' . tgd_t('by location', 'par position', 'por ubicación') . ')' : '');
    tgd_sta($head . ' · ' . tg_h($who !== '' ? $who : $by) . "\n" . $line);
}
/** Programa del día en el tema (una sola vez, a partir de las 07 h). */
function tgd_day_program(string $day, array $services): void {
    if (!tg_ready() || !$services || !nt_claim('sta-day:' . $day)) return;
    $L = [];
    foreach ($services as $s) { if ($s['cal'] === 'ac') continue; $L[] = ($s['time'] !== '' ? $s['time'] : '--:--') . ' · <b>' . tg_h((string)($s['who'] ?: '—')) . '</b> · ' . tg_h(app_summary($s)); }
    if (!$L) return;
    tgd_sta('📅 <b>' . tgd_t('Today', 'Programme du jour', 'Programa de hoy') . ' · ' . tg_h($day) . '</b>' . "\n" . implode("\n", array_slice($L, 0, 40)));
}
function tgd_hook_url(): string { return admin_base() . '/tg/hook'; }
function tgd_hook_set(): array {
    try {
        tg_call('setWebhook', ['url' => tgd_hook_url(), 'secret_token' => ical_token('tg-hook'), 'allowed_updates' => ['message', 'callback_query'], 'drop_pending_updates' => true]);
        nt_meta_set('tg_hook', '1'); return [true, 'Messages privés activés : les chauffeurs peuvent relier leur Telegram.'];
    } catch (Throwable $e) { return [false, $e->getMessage()]; }
}
function tgd_hook_active(): bool { try { return (tg_call('getWebhookInfo')['result']['url'] ?? '') === tgd_hook_url(); } catch (Throwable $e) { return false; } }

/* ---------- Entrada del webhook ---------- */
function tgd_user_by_chat(string $chat): ?array { $u = q('SELECT * FROM cal_users WHERE tg_chat=? AND active=1', [$chat])->fetch(); return $u && !rcp_pair_off($u) ? $u : null; }
function tgd_reply(string $chat, string $html, ?array $kb = null): void {
    $p = ['chat_id' => $chat, 'text' => $html, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true]; if ($kb) $p['reply_markup'] = ['inline_keyboard' => $kb];
    try { tg_call('sendMessage', $p); } catch (Throwable $e) {}
}
function tgd_today_for(array $u): array {   // [texto, teclado]
    $adm = app_role($u) === 'admin'; $sv = array_values(array_filter(app_only_mine($adm ? $u : null, app_services(today_ma(), $adm ? null : tc_label($u))), fn($s) => !$adm || $s['cal'] !== 'ac'));
    if (!$sv) return ['📅 ' . tgd_t('No services today.', 'Aucun service aujourd\'hui.', 'Ningún servicio hoy.'), null];
    $L = []; $kb = [];
    foreach ($sv as $s) {
        $st = $s['state'] === 'done' ? '✅' : ($s['state'] === 'doing' ? '▶️' : ($s['late'] ? '⚠️' : '⏳'));
        $L[] = $st . ' ' . tg_h(app_summary($s)) . ($adm && ($s['who'] ?? '') !== '' ? ' · <b>' . tg_h($s['who']) . '</b>' : '');
        if (!$adm && $s['state'] === 'todo') $kb[] = [['text' => '▶ ' . ($s['time'] ?: '--:--') . ' ' . mb_substr((string)($s['from'] ?? $s['label'] ?? ''), 0, 24), 'url' => tgd_kb_start($s['id'])[0][0]['url']]];
        if (!$adm && $s['state'] === 'doing') $kb[] = [['text' => '✔ ' . ($s['time'] ?: '--:--') . ' ' . tgd_t('Continue', 'Continuer', 'Continuar'), 'url' => tgd_kb_start($s['id'])[0][0]['url']]];
    }
    return ['📅 <b>' . tgd_t('Today', 'Aujourd\'hui', 'Hoy') . '</b>' . "\n" . implode("\n", $L), $kb ?: null];
}
function tgd_handle(array $upd): void {
    ensure_app_schema();
    if (isset($upd['callback_query'])) {
        $cb = $upd['callback_query']; $from = (string)($cb['from']['id'] ?? ''); $m = [];
        $u = $from !== '' ? tgd_user_by_chat($from) : null;
        $ans = fn(string $t) => (function () use ($cb, $t) { try { tg_call('answerCallbackQuery', ['callback_query_id' => $cb['id'], 'text' => mb_substr($t, 0, 190)]); } catch (Throwable $e) {} })();
        if (!$u || !preg_match('/^(st|fi):(SV-[A-Z0-9]{7}(?:-out|-back)?)$/', (string)($cb['data'] ?? ''), $m)) { $ans('⛔'); return; }
        $s = app_find($m[2]);
        if (!$s) { $ans(tgd_t('Service not found (cancelled?).', 'Service introuvable (annulé ?).', 'Servicio no encontrado (¿anulado?).')); return; }
        $err = app_action($m[1] === 'st' ? 'start' : 'finish', $u, $s, null);
        if ($err) { $ans($err); return; }
        $ans($m[1] === 'st' ? '▶ ' . tgd_t('Started', 'Commencé', 'Comenzado') : '✅ ' . tgd_t('Finished', 'Terminé', 'Finalizado'));
        $msg = $cb['message'] ?? null;
        if ($msg) try { tg_call('editMessageReplyMarkup', ['chat_id' => $msg['chat']['id'], 'message_id' => $msg['message_id'], 'reply_markup' => ['inline_keyboard' => $m[1] === 'st' ? tgd_kb_finish($m[2]) : []]]); } catch (Throwable $e) {}
        return;
    }
    $msg = $upd['message'] ?? null; if (!is_array($msg) || ($msg['chat']['type'] ?? '') !== 'private') return;
    $chat = (string)$msg['chat']['id']; $text = trim((string)($msg['text'] ?? ''));
    if (preg_match('/^\/start(?:@\w+)?\s+(\d+)-([a-f0-9]{12})$/i', $text, $m)) {
        $u = q('SELECT * FROM cal_users WHERE id=? AND active=1', [(int)$m[1]])->fetch();
        if (!$u || !hash_equals(substr(ical_token('tglink|' . (int)$u['id']), 0, 12), strtolower($m[2]))) { tgd_reply($chat, '⛔ ' . tgd_t('Invalid link. Ask for a new one.', 'Lien invalide. Demandez-en un nouveau.', 'Enlace no válido. Pide uno nuevo.')); return; }
        q('UPDATE cal_users SET tg_chat=? WHERE tg_chat=? AND id<>?', ['', $chat, $u['id']]);
        q('UPDATE cal_users SET tg_chat=? WHERE id=?', [$chat, $u['id']]);
        audit('telegram_lie', ['id' => null, 'username' => 'cal:' . $u['username']], 'user', 'cal:' . $u['username']);
        tgd_reply($chat, '✅ <b>' . tg_h(tc_label($u)) . '</b> : ' . tgd_t('linked. You will get your services here. Send /today to see them.', 'relié. Vous recevrez vos services ici. Envoyez /today pour les voir.', 'vinculado. Recibirás aquí tus servicios. Envía /today para verlos.'));
        return;
    }
    $u = tgd_user_by_chat($chat);
    if (!$u) { tgd_reply($chat, tgd_t('To link this chat, open the link sent by Sabor Voyage and tap Start.', 'Pour relier ce chat, ouvrez le lien envoyé par Sabor Voyage et appuyez sur Démarrer.', 'Para vincular este chat, abre el enlace de Sabor Voyage y pulsa Iniciar.')); return; }
    if (preg_match('/^\/(today|aujourdhui|hoy)(@\w+)?$/i', $text)) { [$t, $kb] = tgd_today_for($u); tgd_reply($chat, $t, $kb); return; }
    tgd_reply($chat, tgd_t('Send /today to see your services.', 'Envoyez /today pour voir vos services.', 'Envía /today para ver tus servicios.'));
}
