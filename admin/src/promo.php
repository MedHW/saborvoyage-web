<?php
declare(strict_types=1);
/* Codigos promocionales de UN SOLO USO.

   Reglas de fiabilidad (todo se decide en el servidor; el navegador solo muestra):
   - codigos aleatorios de 60 bits (random_bytes), unicos en la base (UNIQUE), imposibles de adivinar a mano;
   - por defecto vale para cualquiera que lo tenga (UNA vez); opcionalmente la campana lo ata al e-mail del destinatario;
   - al reservar, el codigo se «retiene» con un UPDATE condicional (atomico): dos reservas a la vez no pueden retener el mismo;
   - solo se CONSUME cuando el pago se confirma (booking_apply_result); si el pago falla o caduca, vuelve a estar libre;
   - un codigo canjeado nunca vuelve a estar libre, ni siquiera si la reserva se anula o reembolsa;
   - limite de intentos fallidos por IP (y global) contra fuerza bruta;
   - todo queda en el registro de actividad. */

const PROMO_ALPHA = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';   // 31 simbolos: mayusculas y cifras sin 0, O, 1, I ni L (no se confunden al dictar o teclear)
const PROMO_SCOPES = ['transfer' => 'Transferts', 'acc' => 'Logements', 'exc' => 'Excursions'];
const PROMO_MIN_PAY_C = 1000;                              // el cliente paga siempre al menos 10 MAD

/* ---------- Esquema ---------- */
function promo_ensure(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try { db()->query('SELECT promo_c FROM bookings LIMIT 1'); db()->query('SELECT 1 FROM promo_codes LIMIT 1'); promo_bind_col(); return; } catch (Throwable $e) {}
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $txt = is_mysql() ? 'MEDIUMTEXT' : 'TEXT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $p = db();
    try {
        $p->exec("CREATE TABLE IF NOT EXISTS promo_lists (id $ai, name VARCHAR(80) NOT NULL, kind VARCHAR(8) NOT NULL DEFAULT 'manual', rule $txt, created_at VARCHAR(19) NOT NULL)$eng");
        $p->exec("CREATE TABLE IF NOT EXISTS promo_members (id $ai, list_id INT NOT NULL, name VARCHAR(120) NOT NULL DEFAULT '', email VARCHAR(160) NOT NULL, lang VARCHAR(2) NOT NULL DEFAULT 'fr', created_at VARCHAR(19) NOT NULL, UNIQUE (list_id, email))$eng");
        $p->exec("CREATE TABLE IF NOT EXISTS promo_campaigns (id $ai, name VARCHAR(100) NOT NULL, list_id INT NOT NULL DEFAULT 0, type VARCHAR(5) NOT NULL, value INT NOT NULL, scope VARCHAR(40) NOT NULL,
          expires_on VARCHAR(10) NOT NULL DEFAULT '', active TINYINT NOT NULL DEFAULT 1, bind TINYINT NOT NULL DEFAULT 0, created_at VARCHAR(19) NOT NULL, created_by VARCHAR(40) NOT NULL DEFAULT '')$eng");
        $p->exec("CREATE TABLE IF NOT EXISTS promo_codes (id $ai, campaign_id INT NOT NULL, code VARCHAR(16) NOT NULL UNIQUE, email VARCHAR(160) NOT NULL DEFAULT '', name VARCHAR(120) NOT NULL DEFAULT '', lang VARCHAR(2) NOT NULL DEFAULT 'fr',
          status VARCHAR(10) NOT NULL DEFAULT 'issued', held_ref VARCHAR(20) NOT NULL DEFAULT '', held_until VARCHAR(19) NULL, redeemed_ref VARCHAR(20) NOT NULL DEFAULT '', redeemed_at VARCHAR(19) NULL,
          emailed_at VARCHAR(19) NULL, created_at VARCHAR(19) NOT NULL)$eng");
        $p->exec("CREATE TABLE IF NOT EXISTS promo_tries (id $ai, ts VARCHAR(19) NOT NULL, ip VARCHAR(45) NOT NULL)$eng");
    } catch (Throwable $e) {}
    foreach (['CREATE INDEX idx_promo_codes_c ON promo_codes (campaign_id)', 'CREATE INDEX idx_promo_codes_held ON promo_codes (held_ref)', 'CREATE INDEX idx_promo_tries_ts ON promo_tries (ts, ip)'] as $ix) { try { $p->exec($ix); } catch (Throwable $e) {} }
    try { $p->query('SELECT promo_c FROM bookings LIMIT 1'); } catch (Throwable $e) {
        try { $p->exec("ALTER TABLE bookings ADD COLUMN promo_code VARCHAR(16) NOT NULL DEFAULT ''"); } catch (Throwable $e2) {}
        try { $p->exec('ALTER TABLE bookings ADD COLUMN promo_c INT NOT NULL DEFAULT 0'); } catch (Throwable $e2) {}
    }
}

/** Columna «bind» de las campanas: 1 = el codigo solo vale con el e-mail del destinatario. Por defecto 0 (cualquiera con el codigo lo canjea UNA vez). */
function promo_bind_col(): void {
    try { db()->query('SELECT bind FROM promo_campaigns LIMIT 1'); } catch (Throwable $e) { try { db()->exec('ALTER TABLE promo_campaigns ADD COLUMN bind TINYINT NOT NULL DEFAULT 0'); } catch (Throwable $e2) {} }
}

/* ---------- Codigos ---------- */
function promo_new_code(): string {
    $s = ''; for ($i = 0; $i < 12; $i++) $s .= PROMO_ALPHA[random_int(0, strlen(PROMO_ALPHA) - 1)];
    return $s;
}
function promo_show(string $c): string { return $c; }   // sin guiones: se muestra tal cual esta guardado
function promo_norm($v): string { return substr(preg_replace('/[^A-Z0-9]/', '', strtoupper((string)$v)), 0, 16); }

/** Genera un codigo para una campana (reintenta si la clave UNIQUE choca; es practicamente imposible). */
function promo_issue(int $campaign, string $email, string $name, string $lang): string {
    for ($i = 0; $i < 8; $i++) {
        $code = promo_new_code();
        try {
            q('INSERT INTO promo_codes (campaign_id,code,email,name,lang,status,created_at) VALUES (?,?,?,?,?,?,?)', [$campaign, $code, mb_strtolower($email), $name, $lang, 'issued', now_utc()]);
            return $code;
        } catch (PDOException $e) { if ($i === 7) throw $e; }
    }
    throw new RuntimeException('code');
}

/* ---------- Fuerza bruta ---------- */
function promo_throttled(): bool {
    $since = gmdate('Y-m-d H:i:s', time() - 900);
    if ((int)q('SELECT COUNT(*) c FROM promo_tries WHERE ts>? AND ip=?', [$since, client_ip()])->fetch()['c'] >= 8) return true;
    return (int)q('SELECT COUNT(*) c FROM promo_tries WHERE ts>?', [gmdate('Y-m-d H:i:s', time() - 3600)])->fetch()['c'] >= 300;
}
function promo_fail(string $why = ''): never {
    q('INSERT INTO promo_tries (ts,ip) VALUES (?,?)', [now_utc(), client_ip()]);
    q('DELETE FROM promo_tries WHERE ts<?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
    // mismo mensaje para «no existe», «ya usado», «caducado», «no es para ti»: no se da pista a quien prueba
    throw new BookingError('Ce code n\'est pas valable ou a déjà été utilisé.', 422, ['code' => 'promo']);
}

/* ---------- Validacion y calculo ---------- */
/** Condicion SQL «el codigo esta libre»: emitido, o retenido por una reserva que ya no esta pendiente o cuya retencion caduco. */
function promo_free_sql(string $ref = ''): array {
    return ["(c.status='issued' OR (c.status='held' AND (c.held_until<? OR c.held_ref=? OR c.held_ref IN (SELECT ref FROM bookings WHERE status<>'pending'))))", [now_utc(), $ref]];
}
function promo_find(string $code, string $ref = ''): ?array {
    if (strlen($code) < 8) return null;
    [$free, $fp] = promo_free_sql($ref);
    $r = q("SELECT c.*, k.type, k.value, k.scope, k.expires_on, k.active, k.bind, k.name camp FROM promo_codes c JOIN promo_campaigns k ON k.id=c.campaign_id WHERE c.code=? AND $free", array_merge([$code], $fp))->fetch();
    return $r ?: null;
}
function promo_discount_c(array $row, int $totalC): int {
    $d = $row['type'] === 'pct' ? intdiv($totalC * (int)$row['value'] + 50, 100) : min((int)$row['value'], $totalC);
    return max(0, min($d, $totalC - PROMO_MIN_PAY_C));
}
/** Valida un codigo para una reserva. Devuelve [fila, descuento en centimos] o lanza BookingError generico. */
function promo_validate(string $code, string $kind, string $email, int $totalC, string $ref = ''): array {
    promo_ensure();
    if (promo_throttled()) throw new BookingError('Trop d\'essais. Réessayez dans quelques minutes.', 429, ['code' => 'promo']);
    $r = promo_find($code, $ref);
    if (!$r || !(int)$r['active'] || ($r['expires_on'] !== '' && $r['expires_on'] < today_ma()) || !in_array($kind, explode(',', $r['scope']), true)) promo_fail();
    if ((int)$r['bind'] && $r['email'] !== '' && mb_strtolower(trim($email)) !== $r['email']) promo_fail();
    $d = promo_discount_c($r, $totalC);
    if ($d <= 0) throw new BookingError('Ce code ne s\'applique pas à une réservation aussi basse.', 422, ['code' => 'promo']);
    return [$r, $d];
}
/** Retiene el codigo para una reserva de forma atomica: solo UNA peticion puede ganar. */
function promo_reserve(array $row, string $ref): void {
    $hold = gmdate('Y-m-d H:i:s', time() + 60 * ((int)pay_cfg()['expire_minutes'] + 15));
    [$free, $fp] = promo_free_sql($ref);
    $n = q("UPDATE promo_codes AS c SET status='held', held_ref=?, held_until=? WHERE c.id=? AND $free", array_merge([$ref, $hold, $row['id']], $fp))->rowCount();
    if ($n !== 1) promo_fail();
}
function promo_release(string $ref): void {
    try { promo_ensure(); q("UPDATE promo_codes SET status='issued', held_ref='', held_until=NULL WHERE held_ref=? AND status='held'", [$ref]); } catch (Throwable $e) {}
}
/** Pago confirmado: el codigo retenido por esta reserva pasa a CANJEADO (para siempre). */
function promo_redeem(array $b): void {
    if (empty($b['promo_code'])) return;
    $ref = $b['ref'];
    $n = q("UPDATE promo_codes SET status='redeemed', redeemed_ref=?, redeemed_at=?, held_until=NULL WHERE code=? AND status IN ('issued','held') AND (held_ref=? OR status='issued' OR held_until<?)", [$ref, now_utc(), $b['promo_code'], $ref, now_utc()])->rowCount();
    if ($n) { audit('promo_utilise', null, 'promo', promo_show($b['promo_code']), 'Réservation ' . $ref . ' · remise ' . money((int)$b['promo_c'])); return; }
    $cur = q('SELECT status, redeemed_ref FROM promo_codes WHERE code=?', [$b['promo_code']])->fetch();
    if ($cur && $cur['status'] === 'redeemed' && $cur['redeemed_ref'] === $ref) return;
    // el cliente ya habia pagado el precio rebajado: se acepta, pero se avisa al equipo
    q('UPDATE bookings SET note=?, updated_at=? WHERE id=?', [trim((string)$b['note'] . "\nCODE PROMO DÉJÀ UTILISÉ : " . promo_show($b['promo_code']) . ' était déjà pris par une autre réservation.'), now_utc(), $b['id']]);
    audit('promo_anomalie', null, 'promo', promo_show($b['promo_code']), 'Paiement reçu sur ' . $ref . ' mais le code était déjà utilisé ailleurs.');
    try { notify_manager($b, 'ANOMALIE code promo', 'Le code ' . promo_show($b['promo_code']) . ' a été utilisé deux fois (' . $ref . '). Vérifiez dans l\'administration.'); } catch (Throwable $e) {}
}

/* ---------- Listas ---------- */
function promo_rule(array $l): array {
    return (json_decode((string)$l['rule'], true) ?: []) + ['min_n' => 1, 'min_mad' => 0, 'kind' => ''];
}
/** Miembros de una lista: manual = los anadidos; automatica = clientes con reservas pagadas segun la regla. */
function promo_members(array $l): array {
    if ($l['kind'] === 'manual') return q('SELECT id, name, email, lang FROM promo_members WHERE list_id=? ORDER BY name, email', [$l['id']])->fetchAll();
    $r = promo_rule($l); $w = "status='paid' AND gateway<>'sandbox'"; $p = [];
    if (isset(B_KIND[$r['kind']])) { $w .= ' AND kind=?'; $p[] = $r['kind']; }
    $rows = q("SELECT LOWER(email) email, MAX(customer_name) name, MAX(lang) lang, COUNT(*) n, SUM(paid_c) s FROM bookings WHERE $w GROUP BY LOWER(email) HAVING COUNT(*)>=" . max(1, (int)$r['min_n']) . " AND SUM(paid_c)>=" . ((int)$r['min_mad'] * 100) . " ORDER BY SUM(paid_c) DESC", $p)->fetchAll();
    foreach ($rows as &$x) { $x['id'] = 0; $x['lang'] = in_array($x['lang'], ['fr', 'en', 'es'], true) ? $x['lang'] : 'fr'; } unset($x);
    return $rows;
}
function promo_ok_email(string $e): bool { return strlen($e) <= 160 && filter_var($e, FILTER_VALIDATE_EMAIL) !== false; }

/** Crea un codigo por cada miembro de la lista que aun no tenga uno en esta campana. */
function promo_generate_list(array $camp, array $list): int {
    $have = array_column(q('SELECT email FROM promo_codes WHERE campaign_id=?', [$camp['id']])->fetchAll(), 'email', 'email');
    $n = 0;
    foreach (promo_members($list) as $m) {
        $e = mb_strtolower(trim($m['email']));
        if (!promo_ok_email($e) || isset($have[$e])) continue;
        promo_issue((int)$camp['id'], $e, (string)$m['name'], (string)$m['lang']); $have[$e] = $e; $n++;
    }
    return $n;
}

/* ---------- Correo ---------- */
function promo_mail_texts(string $l): array {
    static $T = [
        'fr' => ['subject' => 'Votre code promotionnel Sabor Voyages', 'title' => 'Un code pour vous', 'hello' => 'Bonjour', 'intro' => 'Voici votre code personnel : %s de remise sur %s.',
                 'code' => 'Votre code', 'until' => 'Valable jusqu\'au', 'once' => 'Il ne peut servir qu\'une seule fois. Saisissez-le à l\'étape de paiement.', 'btn' => 'Réserver', 'for' => 'Pour', 'all' => 'tous nos services',
                 'scope' => ['transfer' => 'vos transferts', 'acc' => 'les logements', 'exc' => 'les excursions'], 'and' => ' et ', 'fixed' => '%s MAD'],
        'en' => ['subject' => 'Your Sabor Voyages promo code', 'title' => 'A code for you', 'hello' => 'Hello', 'intro' => 'Here is your personal code: %s off %s.',
                 'code' => 'Your code', 'until' => 'Valid until', 'once' => 'It can be used only once. Enter it at the payment step.', 'btn' => 'Book now', 'for' => 'For', 'all' => 'all our services',
                 'scope' => ['transfer' => 'transfers', 'acc' => 'stays', 'exc' => 'excursions'], 'and' => ' and ', 'fixed' => '%s MAD'],
        'es' => ['subject' => 'Tu código promocional de Sabor Voyages', 'title' => 'Un código para ti', 'hello' => 'Hola', 'intro' => 'Este es tu código personal: %s de descuento en %s.',
                 'code' => 'Tu código', 'until' => 'Válido hasta el', 'once' => 'Solo se puede usar una vez. Introdúcelo en el paso de pago.', 'btn' => 'Reservar', 'for' => 'Para', 'all' => 'todos nuestros servicios',
                 'scope' => ['transfer' => 'traslados', 'acc' => 'alojamientos', 'exc' => 'excursiones'], 'and' => ' y ', 'fixed' => '%s MAD'],
    ];
    return $T[$l] ?? $T['fr'];
}
function promo_offer_text(array $camp): string {
    return $camp['type'] === 'pct' ? ((int)$camp['value'] . ' %') : rtrim(rtrim(number_format((int)$camp['value'] / 100, 2, ',', ' '), '0'), ',') . ' MAD';
}
function promo_send(array $code, array $camp): bool {
    $lang = in_array($code['lang'], ['fr', 'en', 'es'], true) ? $code['lang'] : 'fr'; $T = promo_mail_texts($lang);
    if ($code['email'] === '') return false;
    $sc = array_values(array_filter(explode(',', $camp['scope']))); $scTxt = count($sc) >= 3 ? $T['all'] : implode($T['and'], array_map(fn($k) => $T['scope'][$k] ?? $k, $sc));
    $off = $camp['type'] === 'pct' ? promo_offer_text($camp) : sprintf($T['fixed'], rtrim(rtrim(number_format((int)$camp['value'] / 100, 2, ',', ''), '0'), ','));
    $intro = sprintf($T['intro'], $off, $scTxt);
    $rows = [[$T['code'], promo_show($code['code'])]];
    if ($camp['expires_on'] !== '') $rows[] = [$T['until'], rs_d($camp['expires_on'])];
    $pre = $lang === 'fr' ? '' : '/' . $lang;
    $url = public_base() . $pre . '/';
    $hello = $T['hello'] . ($code['name'] !== '' ? ' ' . $code['name'] : '') . ',';
    $inner = '<p style="margin:0 0 10px">' . h($hello) . '</p><p style="margin:0">' . h($intro) . '</p>' . mail_table($rows)
      . '<p style="margin:0 0 14px;color:#6F655C;font-size:14px">' . h($T['once']) . '</p><p style="margin:16px 0 6px">' . mail_button($url, $T['btn']) . '</p>';
    $text = $hello . "\n\n" . $intro . "\n\n" . $T['code'] . ' : ' . promo_show($code['code']) . "\n" . ($camp['expires_on'] !== '' ? $T['until'] . ' ' . rs_d($camp['expires_on']) . "\n" : '') . "\n" . $T['once'] . "\n" . $url . "\n";
    $ok = mailer_send($code['email'], $T['subject'], $text, mail_layout($T['title'], $inner, $lang), ['replyTo' => bureau_get('fiscal')['email'] ?: manager_mail()]);
    if ($ok) q('UPDATE promo_codes SET emailed_at=? WHERE id=?', [now_utc(), $code['id']]);
    return $ok;
}

/* ---------- API publica: comprobar un codigo (solo informa; el canje real se decide al reservar) ---------- */
function promo_api_check(array $in): array {
    promo_ensure();
    $code = promo_norm($in['code'] ?? ''); $kind = (string)($in['kind'] ?? ''); $email = s_clean($in['email'] ?? '', 160);
    if (!isset(B_KIND[$kind])) throw new BookingError('Type de réservation inconnu.');
    if (strlen($code) < 8) promo_fail();
    if (promo_throttled()) throw new BookingError('Trop d\'essais. Réessayez dans quelques minutes.', 429, ['code' => 'promo']);
    $r = promo_find($code);
    if (!$r || !(int)$r['active'] || ($r['expires_on'] !== '' && $r['expires_on'] < today_ma()) || !in_array($kind, explode(',', $r['scope']), true)) promo_fail();
    if ((int)$r['bind'] && $r['email'] !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strtolower($email) !== $r['email'])) promo_fail();
    return ['ok' => true, 'code' => promo_show($code), 'type' => $r['type'], 'value' => (int)$r['value'], 'scope' => explode(',', $r['scope']), 'min_pay' => PROMO_MIN_PAY_C / 100];
}
