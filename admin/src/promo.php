<?php
declare(strict_types=1);
/* Codigos promocionales: de UN SOLO USO (por defecto) o ILIMITADOS (colaboradores, con comision).

   Reglas de fiabilidad (todo se decide en el servidor; el navegador solo muestra):
   - codigos aleatorios de 60 bits (random_bytes), unicos en la base (UNIQUE), imposibles de adivinar a mano;
   - por defecto vale para cualquiera que lo tenga (UNA vez); opcionalmente la campana lo ata al e-mail del destinatario;
   - al reservar, el codigo se «retiene» con un UPDATE condicional (atomico): dos reservas a la vez no pueden retener el mismo;
   - solo se CONSUME cuando el pago se confirma (booking_apply_result); si el pago falla o caduca, vuelve a estar libre;
   - un codigo canjeado nunca vuelve a estar libre, ni siquiera si la reserva se anula o reembolsa;
   - limite de intentos fallidos por IP (y global) contra fuerza bruta;
   - campana «solo pago total» (full_only): el servidor rechaza el codigo si la reserva es con acompte;
   - campana ILIMITADA (unlimited): nunca se retiene ni se consume; cada reserva pagada queda atada al codigo (bookings.promo_code)
     y de ahi sale el informe por colaborador (importe y comision);
   - codigos PERSONALIZADOS (p. ej. SABOR20): 4-16 letras/cifras, unicos (UNIQUE) y normalizados a mayusculas;
   - todo queda en el registro de actividad. */

const PROMO_ALPHA = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';   // 31 simbolos: mayusculas y cifras sin 0, O, 1, I ni L (no se confunden al dictar o teclear)
const PROMO_SCOPES = ['transfer' => 'Transferts', 'acc' => 'Logements', 'exc' => 'Excursions', 'chauf' => 'Chauffeur privé', 'rent' => 'Location de voitures'];
const PROMO_MIN_PAY_C = 1000;
const PROMO_MIN_LEN = 4;                                   // largo minimo de un codigo (los aleatorios tienen 12; los personalizados, de 4 a 16)                              // el cliente paga siempre al menos 10 MAD

/* ---------- Esquema ---------- */
function promo_ensure(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try { db()->query('SELECT promo_c FROM bookings LIMIT 1'); db()->query('SELECT 1 FROM promo_codes LIMIT 1'); promo_bind_col(); promo_extra_cols(); return; } catch (Throwable $e) {}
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
    promo_extra_cols();
    try { $p->query('SELECT promo_c FROM bookings LIMIT 1'); } catch (Throwable $e) {
        try { $p->exec("ALTER TABLE bookings ADD COLUMN promo_code VARCHAR(16) NOT NULL DEFAULT ''"); } catch (Throwable $e2) {}
        try { $p->exec('ALTER TABLE bookings ADD COLUMN promo_c INT NOT NULL DEFAULT 0'); } catch (Throwable $e2) {}
    }
}

/** Columna «bind» de las campanas: 1 = el codigo solo vale con el e-mail del destinatario. Por defecto 0 (cualquiera con el codigo lo canjea UNA vez). */
function promo_bind_col(): void {
    try { db()->query('SELECT bind FROM promo_campaigns LIMIT 1'); } catch (Throwable $e) { try { db()->exec('ALTER TABLE promo_campaigns ADD COLUMN bind TINYINT NOT NULL DEFAULT 0'); } catch (Throwable $e2) {} }
}

/** Una sola vez : las campañas existentes valían para «tous les services» (3 servicios) ; al nacer el cuarto (Chauffeur privé) pasan a «tous». Las de 1 o 2 servicios no cambian. */
function promo_scope_migrate(): void {
    try {
        if (nt_meta_get('promo_scope4') === '1') return;
        foreach (q('SELECT id, scope FROM promo_campaigns')->fetchAll() as $r) {
            $k = array_values(array_filter(explode(',', (string)$r['scope'])));
            if (count($k) === 3 && !array_diff(['transfer', 'acc', 'exc'], $k)) q('UPDATE promo_campaigns SET scope=? WHERE id=?', [implode(',', array_merge($k, ['chauf'])), $r['id']]);
        }
        nt_meta_set('promo_scope4', '1');
    } catch (Throwable $e) {}
}

/** Columnas anadidas despues: unlimited (usos ilimitados), full_only (solo pago total), partner (colaborador) y comm_bp (comision en centesimas de %: 1500 = 15 %). */
function promo_extra_cols(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    promo_scope_migrate();
    foreach (['unlimited TINYINT NOT NULL DEFAULT 0', 'full_only TINYINT NOT NULL DEFAULT 0', "partner VARCHAR(80) NOT NULL DEFAULT ''", 'comm_bp INT NOT NULL DEFAULT 0', "partner_email VARCHAR(160) NOT NULL DEFAULT ''", 'trashed_at VARCHAR(19) NULL'] as $def) {
        $col = strtok($def, ' ');
        try { db()->query("SELECT $col FROM promo_campaigns LIMIT 1"); } catch (Throwable $e) { try { db()->exec("ALTER TABLE promo_campaigns ADD COLUMN $def"); } catch (Throwable $e2) {} }
    }
    // Archivo de las campañas borradas del todo : solo lo que hace falta para que las reservas ya hechas
    // conserven su atribución (comisiones de embajadores y de chóferes). No sirve para canjear nada.
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS promo_arch (id INT NOT NULL PRIMARY KEY, name VARCHAR(100) NOT NULL, partner VARCHAR(80) NOT NULL DEFAULT '', partner_email VARCHAR(160) NOT NULL DEFAULT '', comm_bp INT NOT NULL DEFAULT 0, unlimited TINYINT NOT NULL DEFAULT 0, deleted_at VARCHAR(19) NOT NULL, deleted_by VARCHAR(40) NOT NULL DEFAULT '')$eng");
        db()->exec("CREATE TABLE IF NOT EXISTS promo_arch_codes (id $ai, campaign_id INT NOT NULL, code VARCHAR(16) NOT NULL UNIQUE)$eng");
    } catch (Throwable $e) {}
}

/** Campañas «con comisión» para los informes : las vivas (también las de la papelera) y las ya borradas del todo. Cada una con id, name, partner, partner_email, comm_bp. */
function promo_comm_camps(string $where = '1=1'): array {
    promo_ensure();
    $live = q("SELECT id, name, partner, partner_email, comm_bp, unlimited FROM promo_campaigns WHERE $where")->fetchAll();
    $arch = q("SELECT id, name, partner, partner_email, comm_bp, unlimited FROM promo_arch WHERE $where")->fetchAll();
    $all = array_merge($live, $arch); usort($all, fn($a, $b) => (int)$a['id'] <=> (int)$b['id']);
    return $all;
}
/** Fragmento SQL «codigo de la campaña ?» (vivo o archivado) : pide DOS veces el id de la campaña. */
const PROMO_CODES_OF_SQL = 'SELECT code FROM promo_codes WHERE campaign_id=? UNION SELECT code FROM promo_arch_codes WHERE campaign_id=?';
function promo_codes_of(int $campId): array {
    return array_column(q(PROMO_CODES_OF_SQL, [$campId, $campId])->fetchAll(), 'code');
}

/** Resumen de lo que se conserva y de lo que desaparece al borrar del todo una campaña. */
function promo_purge_summary(int $id): array {
    $codes = promo_codes_of($id);
    $s = ['codes' => count($codes), 'used' => (int)q("SELECT COUNT(*) c FROM promo_codes WHERE campaign_id=? AND status='redeemed'", [$id])->fetch()['c'], 'n' => 0, 'paid_c' => 0, 'disc_c' => 0, 'comm_c' => 0];
    $camp = q('SELECT comm_bp FROM promo_campaigns WHERE id=?', [$id])->fetch();
    foreach (q("SELECT b.total_c, b.paid_c, b.refunded_c, b.promo_c FROM bookings b WHERE b.status='paid' AND " . sql_real('b') . " AND b.promo_code IN (" . PROMO_CODES_OF_SQL . ")", [$id, $id])->fetchAll() as $b) {
        $s['n']++; $s['paid_c'] += max(0, (int)$b['total_c'] - (int)$b['refunded_c']); $s['disc_c'] += (int)$b['promo_c'];
        $s['comm_c'] += intdiv(max(0, (int)$b['total_c'] - (int)$b['refunded_c']) * (int)($camp['comm_bp'] ?? 0) + 5000, 10000);
    }
    $s['booked'] = (int)q('SELECT COUNT(*) c FROM bookings WHERE promo_code IN (' . PROMO_CODES_OF_SQL . ')', [$id, $id])->fetch()['c'];
    return $s;
}
/** Borrado definitivo : la campaña y sus códigos desaparecen ; los códigos usados por reservas se archivan (sin canje posible) para no tocar comisiones ni informes. */
function promo_purge(int $id, string $by): bool {
    promo_ensure();
    $c = q('SELECT * FROM promo_campaigns WHERE id=? AND trashed_at IS NOT NULL', [$id])->fetch();
    if (!$c) return false;
    $p = db(); $p->beginTransaction();
    try {
        q('INSERT INTO promo_arch (id,name,partner,partner_email,comm_bp,unlimited,deleted_at,deleted_by) VALUES (?,?,?,?,?,?,?,?)', [$id, $c['name'], $c['partner'], $c['partner_email'], (int)$c['comm_bp'], (int)$c['unlimited'], now_utc(), substr($by, 0, 40)]);
        // todo codigo que alguna reserva (pagada o no) haya llevado queda archivado : su atribucion no cambia
        q('INSERT INTO promo_arch_codes (campaign_id, code) SELECT campaign_id, code FROM promo_codes WHERE campaign_id=? AND code IN (SELECT promo_code FROM bookings WHERE promo_code<>\'\')', [$id]);
        q('DELETE FROM promo_codes WHERE campaign_id=?', [$id]);
        q('DELETE FROM promo_campaigns WHERE id=?', [$id]);
        $p->commit();
    } catch (Throwable $e) { if ($p->inTransaction()) $p->rollBack(); throw $e; }
    return true;
}

/* ---------- Codigos ---------- */
function promo_new_code(): string {
    $s = ''; for ($i = 0; $i < 12; $i++) $s .= PROMO_ALPHA[random_int(0, strlen(PROMO_ALPHA) - 1)];
    return $s;
}
/** Valida un codigo personalizado (ya normalizado). Devuelve el mensaje de error, o '' si vale. $selfId: el codigo que se esta renombrando. */
function promo_custom_error(string $c, int $selfId = 0): string {
    if (strlen($c) < PROMO_MIN_LEN || strlen($c) > 16) return 'Le code doit faire entre ' . PROMO_MIN_LEN . ' et 16 caractères (lettres et chiffres, sans espaces).';
    $x = q('SELECT id FROM promo_codes WHERE code=?', [$c])->fetch();
    if ($x && (int)$x['id'] !== $selfId) return 'Ce code existe déjà. Choisissez-en un autre.';
    if (q('SELECT 1 FROM promo_arch_codes WHERE code=?', [$c])->fetch()) return 'Ce code a déjà servi dans une campagne supprimée. Choisissez-en un autre.';
    return '';
}
function promo_show(string $c): string { return $c; }   // sin guiones: se muestra tal cual esta guardado
function promo_norm($v): string { return substr(preg_replace('/[^A-Z0-9]/', '', strtoupper((string)$v)), 0, 16); }

/** Genera un codigo para una campana (reintenta si la clave UNIQUE choca; es practicamente imposible). */
function promo_issue(int $campaign, string $email, string $name, string $lang, string $custom = ''): string {
    for ($i = 0; $i < 8; $i++) {
        $code = $custom !== '' ? $custom : promo_new_code();
        try {
            q('INSERT INTO promo_codes (campaign_id,code,email,name,lang,status,created_at) VALUES (?,?,?,?,?,?,?)', [$campaign, $code, mb_strtolower($email), $name, $lang, 'issued', now_utc()]);
            return $code;
        } catch (PDOException $e) { if ($custom !== '') throw new BookingError('Ce code existe déjà.', 409); if ($i === 7) throw $e; }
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

/* ---------- Interruptor general: apaga TODOS los codigos (tambien los de embajadores). No borra ni cambia nada: al volver a encender, cada codigo queda como estaba. ---------- */
function promo_paused(): bool { try { return nt_meta_get('promo_off') === '1'; } catch (Throwable $e) { return false; } }
function promo_paused_fail(): never { throw new BookingError('Les codes promo sont suspendus pour le moment.', 422, ['code' => 'promo_off']); }

/* ---------- Validacion y calculo ---------- */
/** Condicion SQL «el codigo esta libre»: emitido, o retenido por una reserva que ya no esta pendiente o cuya retencion caduco. */
function promo_free_sql(string $ref = ''): array {
    // los codigos de una campana ILIMITADA nunca se retienen ni se consumen: valen mientras no se anulen
    return ["(c.status='issued' OR (c.status='held' AND (c.held_until<? OR c.held_ref=? OR c.held_ref IN (SELECT ref FROM bookings WHERE status<>'pending'))) OR (c.status<>'void' AND c.campaign_id IN (SELECT id FROM promo_campaigns WHERE unlimited=1)))", [now_utc(), $ref]];
}
function promo_find(string $code, string $ref = ''): ?array {
    if (strlen($code) < PROMO_MIN_LEN) return null;
    [$free, $fp] = promo_free_sql($ref);
    $r = q("SELECT c.*, k.type, k.value, k.scope, k.expires_on, k.active, k.bind, k.unlimited, k.full_only, k.partner, k.comm_bp, k.name camp FROM promo_codes c JOIN promo_campaigns k ON k.id=c.campaign_id WHERE c.code=? AND k.trashed_at IS NULL AND $free", array_merge([$code], $fp))->fetch();
    return $r ?: null;
}
function promo_discount_c(array $row, int $totalC): int {
    $d = $row['type'] === 'pct' ? intdiv($totalC * (int)$row['value'] + 50, 100) : min((int)$row['value'], $totalC);
    return max(0, min($d, $totalC - PROMO_MIN_PAY_C));
}
/** Valida un codigo para una reserva. Devuelve [fila, descuento en centimos] o lanza BookingError generico. */
/** Una «atraccion» es una ficha de excursiones con t=att. Ningun codigo promocional vale en ellas (decision de Mohamed, 25-dic). */
function promo_is_att(string $kind, string $itemId): bool {
    if (($kind !== 'exc' && $kind !== 'acc') || $itemId === '') return false;
    try {
        foreach (doc_all()[$kind] ?? [] as $x) if (($x['id'] ?? '') === $itemId) {
            if (array_key_exists('nocode', $x)) return !empty($x['nocode']);      // decision explicita de la ficha (interruptor «Exclure des codes promo»)
            return $kind === 'exc' && ($x['t'] ?? 'exc') === 'att';            // sin decision: las atracciones siguen excluidas
        }
    } catch (Throwable $e) {}
    return false;
}
function promo_att_fail(): never { throw new BookingError('Les codes promo ne s\'appliquent pas à cette fiche.', 422, ['code' => 'promo_att']); }
function promo_validate(string $code, string $kind, string $email, int $totalC, string $ref = '', string $mode = '', string $itemId = ''): array {
    promo_ensure();
    if (promo_paused()) promo_paused_fail();
    if (promo_is_att($kind, $itemId)) promo_att_fail();
    if (promo_throttled()) throw new BookingError('Trop d\'essais. Réessayez dans quelques minutes.', 429, ['code' => 'promo']);
    $r = promo_find($code, $ref);
    if (!$r || !(int)$r['active'] || ($r['expires_on'] !== '' && $r['expires_on'] < today_ma()) || !in_array($kind, explode(',', $r['scope']), true)) promo_fail();
    if ((int)$r['bind'] && $r['email'] !== '' && mb_strtolower(trim($email)) !== $r['email']) promo_fail();
    // «solo pago total»: el servidor decide, aunque el navegador ya lo avise
    if ((int)$r['full_only'] && $mode === 'dep') throw new BookingError('Ce code n\'est valable que si vous payez tout maintenant. Choisissez « Tout payer maintenant ».', 422, ['code' => 'promo_full']);
    $d = promo_discount_c($r, $totalC);
    if ($d <= 0) throw new BookingError('Ce code ne s\'applique pas à une réservation aussi basse.', 422, ['code' => 'promo']);
    return [$r, $d];
}
/** Retiene el codigo para una reserva de forma atomica: solo UNA peticion puede ganar. */
function promo_reserve(array $row, string $ref): void {
    if ((int)($row['unlimited'] ?? 0)) return;   // ilimitado: no hay nada que retener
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
    $u = q('SELECT k.unlimited FROM promo_codes c JOIN promo_campaigns k ON k.id=c.campaign_id WHERE c.code=?', [$b['promo_code']])->fetch();
    if ($u && (int)$u['unlimited']) { audit('promo_utilise', null, 'promo', promo_show($b['promo_code']), 'Réservation ' . $ref . ' · remise ' . money((int)$b['promo_c']) . ' (code illimité)'); return; }
    $n = q("UPDATE promo_codes SET status='redeemed', redeemed_ref=?, redeemed_at=?, held_until=NULL WHERE code=? AND status IN ('issued','held') AND (held_ref=? OR status='issued' OR held_until<?)", [$ref, now_utc(), $b['promo_code'], $ref, now_utc()])->rowCount();
    if ($n) { audit('promo_utilise', null, 'promo', promo_show($b['promo_code']), 'Réservation ' . $ref . ' · remise ' . money((int)$b['promo_c'])); return; }
    $cur = q('SELECT status, redeemed_ref FROM promo_codes WHERE code=?', [$b['promo_code']])->fetch();
    if ($cur && $cur['status'] === 'redeemed' && $cur['redeemed_ref'] === $ref) return;
    // el cliente ya habia pagado el precio rebajado: se acepta, pero se avisa al equipo
    q('UPDATE bookings SET note=?, updated_at=? WHERE id=?', [trim((string)$b['note'] . "\nCODE PROMO DÉJÀ UTILISÉ : " . promo_show($b['promo_code']) . ' était déjà pris par une autre réservation.'), now_utc(), $b['id']]);
    audit('promo_anomalie', null, 'promo', promo_show($b['promo_code']), 'Paiement reçu sur ' . $ref . ' mais le code était déjà utilisé ailleurs.');
    try { notify_manager($b, 'ANOMALIE code promo', 'Le code ' . promo_show($b['promo_code']) . ' a été utilisé deux fois (' . $ref . '). Vérifiez dans l\'administration.'); } catch (Throwable $e) {}
}

/* ---------- Informe por colaborador (atribucion) ---------- */
/** Reservas PAGADAS (reales, no de prueba) hechas con los codigos de una campana. Base de la comision = total de la reserva (ya con la rebaja)
    menos lo reembolsado; las reservas reembolsadas o anuladas del todo no cuentan. Comision en centesimas de % (comm_bp). */
function promo_report(int $campId, int $commBp): array {
    $rows = q("SELECT b.ref, b.customer_name, b.email, b.kind, b.item_label, b.total_c, b.promo_c, b.paid_c, b.refunded_c, b.paid_at, b.promo_code FROM bookings b
               WHERE b.status='paid' AND " . sql_real('b') . " AND b.promo_code IN (SELECT code FROM promo_codes WHERE campaign_id=?) ORDER BY b.paid_at DESC, b.id DESC", [$campId])->fetchAll();
    $t = ['n' => 0, 'clients' => 0, 'base_c' => 0, 'disc_c' => 0, 'comm_c' => 0]; $mails = [];
    foreach ($rows as &$r) {
        $r['base_c'] = max(0, (int)$r['total_c'] - (int)$r['refunded_c']);
        $r['comm_c'] = intdiv($r['base_c'] * $commBp + 5000, 10000);
        $t['n']++; $t['base_c'] += $r['base_c']; $t['disc_c'] += (int)$r['promo_c']; $t['comm_c'] += $r['comm_c']; $mails[mb_strtolower($r['email'])] = 1;
    } unset($r);
    $t['clients'] = count($mails);
    return [$rows, $t];
}
function promo_comm_text(int $bp): string { return rtrim(rtrim(number_format($bp / 100, 2, ',', ''), '0'), ',') . ' %'; }

/* ---------- Listas ---------- */
function promo_rule(array $l): array {
    return (json_decode((string)$l['rule'], true) ?: []) + ['min_n' => 1, 'min_mad' => 0, 'kind' => ''];
}
/** Miembros de una lista: manual = los anadidos; automatica = clientes con reservas pagadas segun la regla. */
function promo_members(array $l): array {
    if ($l['kind'] === 'manual') return q('SELECT id, name, email, lang FROM promo_members WHERE list_id=? ORDER BY name, email', [$l['id']])->fetchAll();
    $r = promo_rule($l); $w = "status='paid' AND " . SV_SQL_REAL; $p = [];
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
        'fr' => ['subject' => 'Votre code promotionnel Sabor Voyage', 'title' => 'Un code pour vous', 'hello' => 'Bonjour', 'intro' => 'Voici votre code personnel : %s de remise sur %s.',
                 'code' => 'Votre code', 'until' => 'Valable jusqu\'au', 'once' => 'Il ne peut servir qu\'une seule fois. Saisissez-le à l\'étape de paiement.', 'btn' => 'Réserver', 'for' => 'Pour', 'all' => 'tous nos services',
                 'scope' => ['transfer' => 'vos transferts', 'acc' => 'les logements', 'exc' => 'les excursions', 'chauf' => 'le chauffeur privé', 'rent' => 'la location de voitures'], 'and' => ' et ', 'fixed' => '%s MAD'],
        'en' => ['subject' => 'Your Sabor Voyage promo code', 'title' => 'A code for you', 'hello' => 'Hello', 'intro' => 'Here is your personal code: %s off %s.',
                 'code' => 'Your code', 'until' => 'Valid until', 'once' => 'It can be used only once. Enter it at the payment step.', 'btn' => 'Book now', 'for' => 'For', 'all' => 'all our services',
                 'scope' => ['transfer' => 'transfers', 'acc' => 'stays', 'exc' => 'excursions', 'chauf' => 'private driver', 'rent' => 'car rental'], 'and' => ' and ', 'fixed' => '%s MAD'],
        'es' => ['subject' => 'Tu código promocional de Sabor Voyage', 'title' => 'Un código para ti', 'hello' => 'Hola', 'intro' => 'Este es tu código personal: %s de descuento en %s.',
                 'code' => 'Tu código', 'until' => 'Válido hasta el', 'once' => 'Solo se puede usar una vez. Introdúcelo en el paso de pago.', 'btn' => 'Reservar', 'for' => 'Para', 'all' => 'todos nuestros servicios',
                 'scope' => ['transfer' => 'traslados', 'acc' => 'alojamientos', 'exc' => 'excursiones', 'chauf' => 'conductor privado', 'rent' => 'alquiler de coches'], 'and' => ' y ', 'fixed' => '%s MAD'],
    ];
    return $T[$l] ?? $T['fr'];
}
function promo_offer_text(array $camp): string {
    return $camp['type'] === 'pct' ? ((int)$camp['value'] . ' %') : rtrim(rtrim(number_format((int)$camp['value'] / 100, 2, ',', ' '), '0'), ',') . ' MAD';
}
function promo_send(array $code, array $camp): bool {
    $lang = in_array($code['lang'], ['fr', 'en', 'es'], true) ? $code['lang'] : 'fr'; $T = promo_mail_texts($lang);
    if ($code['email'] === '') return false;
    $sc = array_values(array_filter(explode(',', $camp['scope']))); $scTxt = count($sc) >= count(PROMO_SCOPES) ? $T['all'] : implode($T['and'], array_map(fn($k) => $T['scope'][$k] ?? $k, $sc));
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
    $code = promo_norm($in['code'] ?? ''); $kind = (string)($in['kind'] ?? ''); $email = s_clean($in['email'] ?? '', 160); $mode = ($in['pay'] ?? '') === 'dep' ? 'dep' : 'full';
    if (!isset(B_KIND[$kind])) throw new BookingError('Type de réservation inconnu.');
    if (strlen($code) < PROMO_MIN_LEN) promo_fail();
    if (promo_is_att($kind, (string)($in['item'] ?? ''))) promo_att_fail();
    if ($kind === 'acc' && !empty($in['unit']) && !empty($in['a']) && !empty($in['b'])) {   // offre flash non cumulable : le code est refusé dès la vérification
        try { $pp = price_booking(['kind' => 'acc', 'item' => (string)($in['item'] ?? ''), 'unit' => (string)$in['unit'], 'a' => (string)$in['a'], 'b' => (string)$in['b'], 'n' => (int)($in['n'] ?? 2)]);
              if (!empty($pp['details']['flash_nopromo']) && !essai_is_code($code)) throw new BookingError('Cette offre n\'est pas cumulable avec les codes promo.', 422, ['code' => 'promo_flash']);
        } catch (BookingError $e) { if (($e->extra['code'] ?? '') === 'promo_flash') throw $e; } catch (Throwable $e) {}
    }
    if (essai_is_code($code)) return essai_check_reply();   // código de ensayo del equipo (solo con el modo ensayo abierto)
    if (promo_paused()) promo_paused_fail();                 // interruptor general de /promos
    if (promo_throttled()) throw new BookingError('Trop d\'essais. Réessayez dans quelques minutes.', 429, ['code' => 'promo']);
    $r = promo_find($code);
    if (!$r || !(int)$r['active'] || ($r['expires_on'] !== '' && $r['expires_on'] < today_ma()) || !in_array($kind, explode(',', $r['scope']), true)) promo_fail();
    if ((int)$r['bind'] && $r['email'] !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strtolower($email) !== $r['email'])) promo_fail();
    return ['ok' => true, 'code' => promo_show($code), 'type' => $r['type'], 'value' => (int)$r['value'], 'full_only' => (int)$r['full_only'] === 1, 'scope' => explode(',', $r['scope']), 'min_pay' => PROMO_MIN_PAY_C / 100];
}
