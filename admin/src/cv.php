<?php
declare(strict_types=1);
require_once __DIR__ . '/langx.php';
/* Opiniones de los clientes (tabla cv_rev).
   - Tras el servicio, el Cron horario envía el correo del gato con un enlace de UN SOLO USO ligado a la reserva (sitio/avis/<código>).
   - El código va solo en el correo; en la base solo se guarda su huella (sha256). Se gasta al publicar (UPDATE atómico) y caduca a los 60 días.
   - El cliente deja una nota de 1 a 10 y, si quiere, un comentario. El nombre sale de la reserva (nombre e inicial); el cliente elige cómo mostrarlo.
   - Se publica solo, salvo que un filtro vea enlaces, correos, teléfonos o insultos: entonces queda retenido hasta que la dirección lo apruebe.
   - La dirección (propietario y gestor) puede ocultar, volver a mostrar y responder. Nada se borra. El público nunca recibe la referencia de reserva ni el apellido.
   - Envío apagado de serie: no sale ningún correo hasta que la dirección lo active (cv_on = fecha de activación; solo servicios desde ese día). */

const CV_MAX_TEXT = 600;
const CV_VALID_DAYS = 60;
const CV_SEND_FROM_HOUR = 10;   // hora de Marruecos
const CV_LATE_DAYS = 10;        // pasado este plazo ya no se envía (nunca una ráfaga de correos antiguos)
const CV_KIND_LABELS = ['acc' => 'Logements', 'exc' => 'Excursions et attractions', 'transfer' => 'Transferts', 'chauf' => 'Chauffeur privé', 'rent' => 'Location de voitures'];

function cv_schema(): void {
    static $done = false; if ($done) return; $done = true;
    $exists = true; try { db()->query('SELECT 1 FROM cv_rev LIMIT 1'); } catch (Throwable $e) { $exists = false; }
    if ($exists) {   // la tabla ya existe: solo se añade la columna de etiquetas si falta
        try { db()->query('SELECT tags FROM cv_rev LIMIT 1'); } catch (Throwable $e2) { try { db()->exec("ALTER TABLE cv_rev ADD COLUMN tags VARCHAR(40) NOT NULL DEFAULT ''"); } catch (Throwable $e3) {} }
        return;
    }
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $tx = is_mysql() ? 'TEXT' : 'TEXT';
    db()->exec("CREATE TABLE IF NOT EXISTS cv_rev (id $ai, booking_ref VARCHAR(16) NOT NULL, kind VARCHAR(10) NOT NULL DEFAULT '', item_id VARCHAR(64) NOT NULL DEFAULT '', tok VARCHAR(64) NOT NULL,
        lang VARCHAR(5) NOT NULL DEFAULT 'fr', svc_date VARCHAR(10) NOT NULL DEFAULT '', sent_at VARCHAR(19) NOT NULL DEFAULT '', exp_at VARCHAR(19) NOT NULL DEFAULT '',
        state VARCHAR(8) NOT NULL DEFAULT 'sent', score TINYINT NULL, txt $tx NULL, shown VARCHAR(60) NOT NULL DEFAULT '', flag VARCHAR(20) NOT NULL DEFAULT '', tags VARCHAR(40) NOT NULL DEFAULT '',
        reply $tx NULL, reply_at VARCHAR(19) NOT NULL DEFAULT '', mod_by VARCHAR(60) NOT NULL DEFAULT '', mod_at VARCHAR(19) NOT NULL DEFAULT '', done_at VARCHAR(19) NOT NULL DEFAULT ''){$eng}");
    db()->exec('CREATE UNIQUE INDEX cv_u_ref ON cv_rev (booking_ref)');
    db()->exec('CREATE UNIQUE INDEX cv_u_tok ON cv_rev (tok)');
    db()->exec('CREATE INDEX cv_i_item ON cv_rev (item_id, state)');
}

/** Etiquetas rápidas: solo cosas positivas. código => texto francés (la web y la página las traducen). */
const CV_TAGS = ['pt' => 'Ponctuel', 'am' => 'Accueil aimable', 'pr' => 'Propreté', 'cf' => 'Confort', 'or' => 'Bien organisé', 'qp' => 'Bon rapport qualité-prix'];
const CV_TAG_MIN = 7;   // las etiquetas se ofrecen (y se aceptan) solo con una nota de 7 o más
function cv_tags_clean($in, int $score): string {
    if ($score < CV_TAG_MIN || !is_array($in)) return '';
    $o = []; foreach ($in as $t) if (is_string($t) && isset(CV_TAGS[$t]) && !in_array($t, $o, true)) $o[] = $t;
    return implode(',', array_slice($o, 0, 4));
}

/* ---------- ajustes (tabla meta) ---------- */
function cv_since(): string { $v = (string)(nt_meta_get('cv_on') ?? ''); return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : ''; }
function cv_kinds(): array {
    $v = nt_meta_get('cv_kinds'); $k = $v === null ? ['acc', 'exc'] : array_values(array_filter(explode(',', $v)));
    return array_values(array_intersect($k, array_keys(CV_KIND_LABELS)));
}

/* ---------- nombre, filtro ---------- */
/** [nombre con inicial, solo nombre] a partir del nombre de la reserva. Nunca el apellido completo. */
function cv_names(string $full): array {
    $w = preg_split('/\s+/u', trim(preg_replace('/[^\p{L}\p{M}\'’\s-]/u', ' ', $full))) ?: [];
    $w = array_values(array_filter($w, fn($x) => $x !== ''));
    if (!$w) return ['', ''];
    $first = mb_substr($w[0], 0, 30);
    if (count($w) < 2) return [$first, $first];
    return [$first . ' ' . mb_strtoupper(mb_substr(end($w), 0, 1)) . '.', $first];
}
/** '' si el texto parece limpio; si no, el motivo por el que se retiene para revisión. */
function cv_flag(string $t): string {
    if (preg_match('~(https?:|www\.|\b[a-z0-9-]{2,}\.(?:com|net|org|ma|fr|es|de|info|me|io|co|ru|cn|ly|shop|xyz|link)\b)~iu', $t)) return 'lien';
    if (preg_match('/[^\s@]+@[^\s@]+\.[a-z]{2,}/iu', $t)) return 'email';
    if (preg_match('/(?:\+|00)?\d[\d\s().\-]{6,}\d/u', $t) && strlen(preg_replace('/\D/', '', $t)) >= 8) return 'tel';
    if (preg_match('/\b(?:connard|connasse|salope|encul[ée]|pute|putain|fdp|ntm|fuck\w*|shit\w*|bitch\w*|asshole|cunt|puta|cabr[óo]n|mierda|co[ñn]o|pendejo|scheisse|scheiße|arschloch|сука|блять|хуй)\b/iu', $t)) return 'insulte';
    return '';
}
function cv_clean_text(string $t): string {
    $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $t) ?? '';
    $t = trim(preg_replace("/[ \t]+/u", ' ', preg_replace("/\r\n?/", "\n", $t) ?? '') ?? '');
    $t = preg_replace("/\n{3,}/", "\n\n", $t) ?? '';
    return mb_substr($t, 0, CV_MAX_TEXT);
}

/* ---------- correo ---------- */
const CV_BTN = ['fr' => 'Donner mon avis', 'en' => 'Share my opinion', 'es' => 'Dar mi opinión', 'ar' => 'شاركنا رأيك', 'de' => 'Meine Meinung abgeben', 'ru' => 'Оставить отзыв', 'zh' => '留下评价', 'ja' => '感想を送る', 'ko' => '후기 남기기'];
/** Correo para una reserva: el idioma sale de la reserva (nunca de un parámetro manual). */
function cv_mail_for(array $b, string $url): array {
    $lang = site_lang($b['lang'] ?? '');
    return review_mail_build($lang, 'site', $url, (string)(preg_split('/\s+/u', trim((string)($b['customer_name'] ?? '')))[0] ?? ''), CV_BTN[$lang] ?? CV_BTN['fr']);
}
function cv_link(string $code): string { return public_base() . '/avis/' . $code; }

/* ---------- envío automático (Cron) ---------- */
function cv_due_time(array $b): ?int {   // instante (UTC) a partir del cual toca enviar
    $day = in_array($b['kind'], ['acc', 'rent'], true) ? (string)$b['ends_on'] : (string)$b['starts_on'];
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) return null;
    $d = new DateTime($day . ' ' . sprintf('%02d:00:00', CV_SEND_FROM_HOUR), new DateTimeZone('Africa/Casablanca'));
    if ($b['kind'] !== 'acc') $d->modify('+1 day');
    return $d->getTimestamp();
}
/** Crea la fila y envía. Devuelve true si salió el correo; si falla, la fila se retira para reintentar en la hora siguiente. */
function cv_send_one(array $b): bool {
    $code = bin2hex(random_bytes(16)); $now = now_utc();
    try {
        q('INSERT INTO cv_rev (booking_ref,kind,item_id,tok,lang,svc_date,sent_at,exp_at,state) VALUES (?,?,?,?,?,?,?,?,?)',
          [$b['ref'], $b['kind'], (string)$b['item_id'], hash('sha256', $code), site_lang($b['lang'] ?? ''), in_array($b['kind'], ['acc', 'rent'], true) ? (string)$b['ends_on'] : (string)$b['starts_on'], $now, gmdate('Y-m-d H:i:s', time() + CV_VALID_DAYS * 86400), 'sent']);
    } catch (Throwable $e) { return false; }   // ya existe: nunca dos veces
    [$subj, $html, $text] = cv_mail_for($b, cv_link($code));
    $ok = mailer_send($b['email'], $subj, $text, $html, ['replyTo' => (string)(bureau_get('fiscal')['email'] ?? '') ?: manager_mail()]);
    if (!$ok) { q('DELETE FROM cv_rev WHERE booking_ref=?', [$b['ref']]); audit('email_erreur', null, 'booking', $b['ref'], 'Avis : ' . mail_error()); return false; }
    audit('avis_demande', null, 'booking', $b['ref'], 'E-mail de demande d\'avis envoyé');
    return true;
}
/** Pasada del Cron. [enviados, fallidos, lista, activo]. $dry solo cuenta. */
function cv_run(bool $dry = false, ?int $nowTs = null): array {
    cv_schema(); $since = cv_since(); $nowTs = $nowTs ?? time();
    if ($since === '') return [0, 0, [], false];
    $kinds = cv_kinds(); if (!$kinds) return [0, 0, [], true];
    $in = implode(',', array_fill(0, count($kinds), '?'));
    $lo = gmdate('Y-m-d', $nowTs - (CV_LATE_DAYS + 3) * 86400); $sent = 0; $ko = 0; $list = [];
    $rs = q("SELECT ref FROM bookings WHERE status='paid' AND is_test=0 AND gateway<>'sandbox' AND kind IN ($in) AND (CASE WHEN kind IN ('acc','rent') THEN ends_on ELSE starts_on END)>=? AND (CASE WHEN kind IN ('acc','rent') THEN ends_on ELSE starts_on END)>=? ORDER BY id",
            array_merge($kinds, [max($since, $lo), $since]))->fetchAll();
    foreach ($rs as $r) {
        $b = booking_get($r['ref']); if (!$b || !filter_var($b['email'], FILTER_VALIDATE_EMAIL)) continue;
        $due = cv_due_time($b); if ($due === null || $nowTs < $due || $nowTs > $due + CV_LATE_DAYS * 86400) continue;
        if (q('SELECT 1 FROM cv_rev WHERE booking_ref=?', [$b['ref']])->fetch()) continue;
        if ($dry) { $list[] = $b['ref']; continue; }
        if (cv_send_one($b)) { $sent++; $list[] = $b['ref']; } else $ko++;
    }
    if (!$dry) nt_meta_set('cv_last', gmdate('Y-m-d H:i:s') . '|' . $sent . '|' . $ko);
    return [$sent, $ko, $list, true];
}

/* ---------- bilan mensuel a la dirección (Cron horario; una vez al mes) ---------- */
/** Palabras que más se repiten en los comentarios (en al menos 2 opiniones distintas). Recuento simple, sin interpretar. */
function cv_phrases(array $texts, int $max = 6): array {
    static $stop = null; $stop = $stop ?? array_flip(explode(' ', 'avec dans pour cette très tres nous vous mais plus tout tous bien sont était etait avons avez ainsi aussi comme encore notre votre leurs elle elles ceux cela donc alors chez entre sans sous depuis merci con para pero muy todo todos esta este estos fue fueron hemos había sido como también tambien nuestro with that this were have very from they their there which would about been after really just the and was for you our les des une aux sur par'));
    $c = [];
    foreach ($texts as $t) {
        $seen = [];
        foreach (preg_split('/[^\p{L}\p{M}]+/u', mb_strtolower($t), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $w) if (mb_strlen($w) >= 5 && !isset($stop[$w])) $seen[$w] = 1;
        foreach ($seen as $w => $_) $c[$w] = ($c[$w] ?? 0) + 1;
    }
    $c = array_filter($c, fn($n) => $n >= 2); arsort($c);
    return array_slice($c, 0, $max, true);
}
/** Cifras de un mes (YYYY-MM), solo opiniones publicadas. */
function cv_month_stats(string $ym): array {
    $r = q("SELECT COUNT(*) n, AVG(score) a FROM cv_rev WHERE state='pub' AND done_at>=? AND done_at<?", [$ym . '-01 00:00:00', gmdate('Y-m-d', strtotime($ym . '-01 +1 month')) . ' 00:00:00'])->fetch();
    return ['n' => (int)$r['n'], 'avg' => $r['a'] === null ? null : round((float)$r['a'], 1)];
}
/** El día 1 (desde las 9:00 de Marruecos) o el primer paso posterior: envía el bilan del mes anterior, una sola vez. */
function cv_monthly(bool $dry = false, ?int $nowTs = null): array {
    cv_schema(); if (cv_since() === '') return ['sent' => false, 'month' => '', 'n' => 0];
    $d = (new DateTime('@' . ($nowTs ?? time())))->setTimezone(new DateTimeZone('Africa/Casablanca'));
    if ((int)$d->format('G') < 9) return ['sent' => false, 'month' => '', 'n' => 0];
    $ym = (clone $d)->modify('first day of last month')->format('Y-m');
    if ((string)(nt_meta_get('cv_mrep') ?? '') >= $ym) return ['sent' => false, 'month' => $ym, 'n' => 0];
    $st = cv_month_stats($ym); $prev = cv_month_stats((new DateTime($ym . '-01'))->modify('-1 month')->format('Y-m'));
    if ($dry) return ['sent' => false, 'month' => $ym, 'n' => $st['n']];
    if ($st['n'] === 0) { nt_meta_set('cv_mrep', $ym); return ['sent' => false, 'month' => $ym, 'n' => 0]; }   // nada que contar: no se molesta a la dirección
    $lo = $ym . '-01 00:00:00'; $hi = gmdate('Y-m-d', strtotime($ym . '-01 +1 month')) . ' 00:00:00';
    $rows = q("SELECT c.kind, c.score, c.txt, c.tags, b.item_label FROM cv_rev c LEFT JOIN bookings b ON b.ref=c.booking_ref WHERE c.state='pub' AND c.done_at>=? AND c.done_at<?", [$lo, $hi])->fetchAll();
    $tc = []; $by = []; $low = 0; $txts = [];
    foreach ($rows as $x) {
        foreach (array_filter(explode(',', (string)$x['tags'])) as $t) if (isset(CV_TAGS[$t])) $tc[$t] = ($tc[$t] ?? 0) + 1;
        $by[$x['kind']][] = (int)$x['score']; if ((int)$x['score'] <= 6) $low++; if (trim((string)$x['txt']) !== '') $txts[] = (string)$x['txt'];
    }
    arsort($tc); $ph = cv_phrases($txts);
    $fm = fn($v) => $v === null ? '–' : number_format($v, 1, ',', '');
    $trend = $prev['avg'] === null ? 'pas de mois précédent à comparer' : ($st['avg'] > $prev['avg'] ? 'en hausse' : ($st['avg'] < $prev['avg'] ? 'en baisse' : 'stable')) . ' (' . $fm($prev['avg']) . ' le mois d\'avant, ' . $prev['n'] . ' avis)';
    $mois = ['01' => 'janvier', '02' => 'février', '03' => 'mars', '04' => 'avril', '05' => 'mai', '06' => 'juin', '07' => 'juillet', '08' => 'août', '09' => 'septembre', '10' => 'octobre', '11' => 'novembre', '12' => 'décembre'];
    $titre = 'Bilan des avis · ' . $mois[substr($ym, 5, 2)] . ' ' . substr($ym, 0, 4);
    $L = [$titre, '', $st['n'] . ' avis publiés · moyenne ' . $fm($st['avg']) . ' / 10 · tendance ' . $trend . '.'];
    foreach ($by as $k => $v) $L[] = (CV_KIND_LABELS[$k] ?? $k) . ' : ' . count($v) . ' avis, moyenne ' . $fm(round(array_sum($v) / count($v), 1)) . '.';
    if ($low) $L[] = $low . ' note(s) de 6 ou moins : ouvrez-les pour y répondre.';
    if ($tc) $L[] = 'Ce qui plaît le plus : ' . implode(', ', array_map(fn($t, $n) => CV_TAGS[$t] . ' (' . $n . ')', array_keys(array_slice($tc, 0, 4, true)), array_slice($tc, 0, 4, true))) . '.';
    if ($ph) $L[] = 'Mots qui reviennent dans les commentaires : ' . implode(', ', array_map(fn($w, $n) => $w . ' (' . $n . ')', array_keys($ph), $ph)) . '.';
    $L[] = ''; $L[] = 'Tous les avis : ' . admin_base() . '/avis-clients';
    $ok = false; $to = manager_mail();
    if ($to !== '') $ok = mailer_send($to, $titre, implode("\n", $L), '<div style="font:15px/1.6 sans-serif;max-width:560px"><h2 style="font-weight:600">' . h($titre) . '</h2>' . implode('', array_map(fn($l) => $l === '' ? '' : '<p>' . h($l) . '</p>', array_slice($L, 2, -2))) . '<p><a href="' . h(admin_base() . '/avis-clients') . '">Ouvrir les avis clients</a></p></div>');
    if ($ok) { nt_meta_set('cv_mrep', $ym); audit('avis_bilan', null, 'config', '', $ym . ' · ' . $st['n'] . ' avis'); }
    return ['sent' => $ok, 'month' => $ym, 'n' => $st['n']];
}

/* ---------- API pública (el navegador solo lee y envía; el servidor decide) ---------- */
function cv_row_by_code(string $code): ?array {
    if (!preg_match('/^[a-f0-9]{32}$/', $code)) return null;
    $r = q('SELECT * FROM cv_rev WHERE tok=?', [hash('sha256', $code)])->fetch();
    return $r ?: null;
}
/** Estado del enlace para la página: open | done | expired. Nunca devuelve la referencia ni el apellido. */
function cv_public_state(string $code): array {
    cv_schema(); $r = cv_row_by_code($code); if (!$r) return ['state' => 'invalid'];
    $b = booking_get($r['booking_ref']); $lang = site_lang($r['lang']);
    [$full, $first] = cv_names((string)($b['customer_name'] ?? ''));
    $base = ['lang' => $lang, 'first' => $first, 'full' => $full, 'label' => (string)($b['item_label'] ?? ''), 'date' => (string)$r['svc_date'], 'kind' => $r['kind']];
    if ($r['state'] !== 'sent') return ['state' => 'done'] + $base;
    if (strtotime($r['exp_at'] . ' UTC') < time()) return ['state' => 'expired'] + $base;
    return ['state' => 'open'] + $base;
}
/** Publica la opinión. Devuelve ['ok'=>true,'state'=>'pub'|'hold','g'=>url] o ['error'=>…, 'http'=>…]. */
function cv_submit(string $code, array $in): array {
    cv_schema(); $r = cv_row_by_code($code);
    if (!$r) return ['error' => 'invalid', 'http' => 404];
    if ($r['state'] !== 'sent') return ['error' => 'done', 'http' => 409];
    if (strtotime($r['exp_at'] . ' UTC') < time()) return ['error' => 'expired', 'http' => 410];
    $score = (int)($in['score'] ?? 0); if ($score < 1 || $score > 10) return ['error' => 'score', 'http' => 400];
    $txt = cv_clean_text((string)($in['text'] ?? ''));
    $b = booking_get($r['booking_ref']); [$full, $first] = cv_names((string)($b['customer_name'] ?? ''));
    $mode = in_array($in['name'] ?? '', ['a', 'b', 'c'], true) ? (string)$in['name'] : 'a';
    $shown = $mode === 'a' ? $full : ($mode === 'b' ? $first : '');   // '' = «client vérifié», traduit par la page
    $flag = $txt !== '' ? cv_flag($txt) : '';
    $state = $flag !== '' ? 'hold' : 'pub';
    $tags = cv_tags_clean($in['tags'] ?? [], $score);
    $n = q("UPDATE cv_rev SET state=?, score=?, txt=?, shown=?, flag=?, tags=?, done_at=? WHERE id=? AND state='sent'", [$state, $score, $txt, $shown, $flag, $tags, now_utc(), (int)$r['id']])->rowCount();
    if ($n !== 1) return ['error' => 'done', 'http' => 409];   // otra petición llegó antes: el enlace ya está gastado
    audit($state === 'pub' ? 'avis_publie' : 'avis_retenu', null, 'booking', $r['booking_ref'], 'Note ' . $score . '/10' . ($flag ? ' · retenu (' . $flag . ')' : ''));
    cv_alert($r, $b ?: [], $score, $txt, $tags, $state, $flag);
    $g = $state === 'pub' && $score >= 9 ? review_google_url() : '';
    return ['ok' => true, 'state' => $state, 'g' => $g];
}
/** Alerta inmediata a la dirección con CUALQUIER nota (Telegram + correo). Un fallo aquí nunca afecta al cliente. */
function cv_alert(array $r, array $b, int $score, string $txt, string $tags, string $state, string $flag): void {
    $low = $score <= 6; $what = (string)($b['item_label'] ?? '') ?: (CV_KIND_LABELS[$r['kind']] ?? '');
    $tl = $tags === '' ? '' : implode(', ', array_map(fn($c) => CV_TAGS[$c] ?? '', explode(',', $tags)));
    $head = ($low ? '⚠ ' : '★ ') . 'Nouvel avis · ' . $score . '/10 · ' . $what;
    $lines = [$head, $state === 'hold' ? 'Retenu avant publication (' . $flag . ') : à vérifier.' : 'Publié sur le site.'];
    if ($tl !== '') $lines[] = 'Points forts : ' . $tl;
    if ($txt !== '') $lines[] = '« ' . mb_substr($txt, 0, 300) . ' »';
    $lines[] = 'Réservation ' . $r['booking_ref'];
    try { if (function_exists('tg_ready') && tg_ready()) tg_send(implode("\n", array_map('h', $lines))); } catch (Throwable $e) {}
    try {
        $to = manager_mail();
        if ($to !== '') mailer_send($to, ($low ? '⚠ ' : '') . 'Avis client ' . $score . '/10 · ' . $what, implode("\n", $lines) . "\n\nAvis clients : " . admin_base() . '/avis-clients', '<p style="font:15px/1.5 sans-serif">' . implode('<br>', array_map('h', $lines)) . '</p><p><a href="' . h(admin_base() . '/avis-clients') . '">Ouvrir les avis clients</a></p>');
    } catch (Throwable $e) {}
}
/** Opiniones publicadas de un alojamiento o excursión, para el bloque de la ficha. Sin referencia, sin apellido. */
function cv_public_list(string $kind, string $item): array {
    cv_schema(); if (!in_array($kind, ['acc', 'exc'], true) || !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $item)) return ['n' => 0, 'avg' => null, 'dist' => new stdClass(), 'items' => []];
    $st = q("SELECT COUNT(*) n, AVG(score) a FROM cv_rev WHERE kind=? AND item_id=? AND state='pub'", [$kind, $item])->fetch();
    $dist = []; foreach (q("SELECT score s, COUNT(*) c FROM cv_rev WHERE kind=? AND item_id=? AND state='pub' GROUP BY score", [$kind, $item])->fetchAll() as $x) $dist[(int)$x['s']] = (int)$x['c'];
    $rows = q("SELECT shown, score, txt, tags, reply, done_at FROM cv_rev WHERE kind=? AND item_id=? AND state='pub' ORDER BY done_at DESC, id DESC LIMIT 40", [$kind, $item])->fetchAll();
    return ['n' => (int)$st['n'], 'avg' => $st['a'] === null ? null : round((float)$st['a'], 1), 'dist' => $dist ?: new stdClass(),
        'items' => array_map(fn($x) => ['n' => (string)$x['shown'], 's' => (int)$x['score'], 't' => (string)($x['txt'] ?? ''), 'g' => array_values(array_filter(explode(',', (string)$x['tags']), fn($c) => isset(CV_TAGS[$c]))), 'd' => substr((string)$x['done_at'], 0, 7), 'r' => (string)($x['reply'] ?? '')], $rows)];
}

/* ---------- admin: /avis-clients (solo dirección) ---------- */
function cv_ok(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'manager'], true); }
function cv_counts(): array {
    cv_schema(); $o = ['hold' => 0, 'pub' => 0, 'off' => 0, 'sent' => 0];
    foreach (q('SELECT state, COUNT(*) c FROM cv_rev GROUP BY state')->fetchAll() as $r) if (isset($o[$r['state']])) $o[$r['state']] = (int)$r['c'];
    return $o;
}
function cv_act(array $u, array $p): string {
    $id = (int)($p['id'] ?? 0); $r = q('SELECT * FROM cv_rev WHERE id=?', [$id])->fetch(); $act = (string)($p['act'] ?? '');
    $who = mb_substr((string)($u['name'] ?: $u['username']), 0, 60); $now = now_utc();
    if ($act === 'settings') {
        $on = !empty($p['on']); $was = cv_since() !== '';
        if ($on && !$was) nt_meta_set('cv_on', (new DateTime('now', new DateTimeZone('Africa/Casablanca')))->format('Y-m-d'));
        if (!$on && $was) nt_meta_set('cv_on', '');
        nt_meta_set('cv_kinds', implode(',', array_values(array_intersect(array_keys(CV_KIND_LABELS), (array)($p['kinds'] ?? [])))));
        audit('avis_reglage', $u, 'config', '', ($on ? 'envoi activé' : 'envoi désactivé') . ' · ' . implode(',', cv_kinds())); return 'Réglages enregistrés.';
    }
    if (!$r || $r['state'] === 'sent') return 'Avis introuvable.';
    if ($act === 'hide' && $r['state'] !== 'off') { q("UPDATE cv_rev SET state='off', mod_by=?, mod_at=? WHERE id=?", [$who, $now, $id]); audit('avis_masque', $u, 'booking', $r['booking_ref']); return 'Avis masqué. Il n\'est plus visible sur le site.'; }
    if ($act === 'show' && $r['state'] !== 'pub') { q("UPDATE cv_rev SET state='pub', mod_by=?, mod_at=? WHERE id=?", [$who, $now, $id]); audit('avis_affiche', $u, 'booking', $r['booking_ref']); return 'Avis publié sur le site.'; }
    if ($act === 'reply') {
        $t = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)($p['reply'] ?? '')))), 0, 400);
        q('UPDATE cv_rev SET reply=?, reply_at=?, mod_by=?, mod_at=? WHERE id=?', [$t, $t === '' ? '' : $now, $who, $now, $id]); audit('avis_reponse', $u, 'booking', $r['booking_ref'], $t === '' ? 'réponse retirée' : 'réponse publiée'); return $t === '' ? 'Réponse retirée.' : 'Réponse publiée sous l\'avis.';
    }
    return '';
}
function cv_page(array $u, string $method): never {
    if (!cv_ok($u)) { http_response_code(403); shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Cette page est réservée à la direction.</p>'); }
    cv_schema(); $msg = '';
    if ($method === 'POST') {
        if (!csrf_ok((string)($_POST['csrf'] ?? '')) || !can_edit($u)) { http_response_code(403); exit('Forbidden'); }
        $msg = cv_act($u, $_POST);
    }
    $c = cv_counts(); $tab = isset($c[$_GET['s'] ?? '']) && ($_GET['s'] ?? '') !== 'sent' ? (string)$_GET['s'] : ($c['hold'] ? 'hold' : 'pub');
    $tabs = ''; foreach (['hold' => 'À vérifier', 'pub' => 'Publiés', 'off' => 'Masqués'] as $k => $l) $tabs .= '<a href="/avis-clients?s=' . $k . '"' . ($k === $tab ? ' class="on" aria-current="page"' : '') . '>' . $l . ($c[$k] ? ' <i>' . $c[$k] . '</i>' : '') . '</a>';
    $rows = q("SELECT c.*, b.item_label FROM cv_rev c LEFT JOIN bookings b ON b.ref=c.booking_ref WHERE c.state=? ORDER BY c.done_at DESC, c.id DESC LIMIT 200", [$tab])->fetchAll();
    $csrf = '<input type="hidden" name="csrf" value="' . h(csrf()) . '">';
    $list = '';
    foreach ($rows as $r) {
        $btns = ($r['state'] !== 'pub' ? '<button name="act" value="show" class="cv-b">' . ($r['state'] === 'hold' ? 'Approuver et publier' : 'Republier') . '</button>' : '')
              . ($r['state'] !== 'off' ? '<button name="act" value="hide" class="cv-b cv-d">Masquer</button>' : '');
        $list .= '<form method="post" action="/avis-clients?s=' . h($tab) . '" class="cv-r">' . $csrf . '<input type="hidden" name="id" value="' . (int)$r['id'] . '">'
          . '<div class="cv-s">' . (int)$r['score'] . '<small>/10</small></div><div class="cv-m"><p class="cv-t">' . ($r['txt'] !== null && $r['txt'] !== '' ? nl2br(h((string)$r['txt'])) : '<i>Note seule, sans commentaire</i>') . '</p>'
          . '<p class="cv-i">' . h($r['shown'] !== '' ? (string)$r['shown'] : 'Client vérifié') . ' · <a href="/reservations/' . h($r['booking_ref']) . '">' . h($r['booking_ref']) . '</a> · ' . h((string)$r['item_label']) . ' · ' . h(fdate(substr((string)$r['done_at'], 0, 10))) . '</p>'
          . (($r['tags'] ?? '') !== '' ? '<p class="cv-i">' . h(implode(' · ', array_map(fn($c) => CV_TAGS[$c] ?? '', explode(',', (string)$r['tags'])))) . '</p>' : '')
          . ($r['flag'] !== '' ? '<p class="cv-f">⚑ Retenu automatiquement : ' . h(['lien' => 'lien web', 'email' => 'adresse e-mail', 'tel' => 'numéro de téléphone', 'insulte' => 'mot grossier'][$r['flag']] ?? $r['flag']) . '</p>' : '')
          . ($r['mod_by'] !== '' ? '<p class="cv-i">Dernière action : ' . h($r['mod_by']) . ' · ' . h(fdate(substr((string)$r['mod_at'], 0, 10))) . '</p>' : '')
          . '<label class="cv-rp"><span>Réponse publique de Sabor Voyage</span><textarea name="reply" rows="2" maxlength="400" placeholder="Un merci, ou une réponse sereine à une note basse.">' . h((string)($r['reply'] ?? '')) . '</textarea></label></div>'
          . '<div class="cv-a">' . $btns . '<button name="act" value="reply" class="cv-b">Enregistrer la réponse</button></div></form>';
    }
    if ($list === '') $list = '<p class="cv-e">' . ['hold' => 'Rien à vérifier.', 'pub' => 'Aucun avis publié pour le moment.', 'off' => 'Aucun avis masqué.'][$tab] . '</p>';
    $since = cv_since(); $kinds = cv_kinds(); $last = nt_meta_get('cv_last'); $p = $last ? explode('|', $last) : [];
    $kb = ''; foreach (CV_KIND_LABELS as $k => $l) $kb .= '<label class="cv-k"><input type="checkbox" name="kinds[]" value="' . $k . '"' . (in_array($k, $kinds, true) ? ' checked' : '') . '> ' . h($l) . '</label>';
    $set = '<form method="post" action="/avis-clients" class="cv-set">' . $csrf . '<input type="hidden" name="act" value="settings"><h2>Demande d\'avis après le service</h2>'
      . '<p class="hint">Le lendemain du service à 10 h (heure du Maroc), le client reçoit l\'e-mail du chat avec un lien à usage unique (logement : le jour du départ). Il note de 1 à 10 et peut écrire un commentaire. Il est publié tout de suite sous le logement ou l\'excursion, et la direction est prévenue à chaque note (Telegram et e-mail), le 1er de chaque mois elle reçoit le bilan du mois précédent. Un avis attend votre accord si le filtre y voit un lien, un e-mail, un téléphone ou un mot grossier : il attend alors votre accord.</p>'
      . '<label class="cv-k"><input type="checkbox" name="on" value="1"' . ($since !== '' ? ' checked' : '') . '> <b>Envoi automatique</b>' . ($since !== '' ? ' · actif depuis le ' . h(fdate($since)) . ' (seuls les services à partir de cette date reçoivent la demande)' : ' · éteint : aucun e-mail ne part') . '</label>'
      . '<div class="cv-ks">' . $kb . '</div><button class="cv-b">Enregistrer</button>'
      . '<p class="hint">' . ($p ? 'Dernière exécution du Cron : ' . h(fdate(substr($p[0], 0, 10)) . ' ' . substr($p[0], 11, 5)) . ' UTC · ' . (int)$p[1] . ' envoyé(s)' . ((int)($p[2] ?? 0) ? ' · ' . (int)$p[2] . ' échec(s)' : '') . '. ' : '') . 'Il utilise la même tâche Cron horaire que le rappel de la veille (Administration › Calendrier). En attente de réponse : ' . (int)$c['sent'] . '.</p></form>';
    shell($u, 'avis', 'Avis clients', '<style>.cvp{max-width:860px}.cvp h1{margin:0 0 4px}.cv-set{border:1px solid #E6E0D3;border-radius:6px;background:#FFFEFB;padding:18px;margin:12px 0 20px}.cv-set h2{margin:0 0 6px;font-size:20px}.cv-ks{display:flex;gap:14px;flex-wrap:wrap;margin:10px 0}.cv-k{display:flex;gap:8px;align-items:center;font-size:14px;margin:6px 0}'
      . '.cv-t{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:14px}.cv-t a{padding:9px 15px;border:1px solid #E6E0D3;border-radius:6px;text-decoration:none;color:inherit;font-weight:600;background:#FFFEFB}.cv-t a.on{background:#1C1B18;border-color:#1C1B18;color:#fff}.cv-t i{font-style:normal;background:#A8512D;color:#fff;border-radius:9px;padding:1px 7px;font-size:12px;margin-inline-start:4px}'
      . '.cv-r{display:grid;grid-template-columns:64px 1fr auto;gap:14px;padding:16px;border:1px solid #E6E0D3;border-radius:6px;background:#FFFEFB;margin-bottom:10px}.cv-s{font-size:26px;font-weight:700}.cv-s small{font-size:12px;color:#6F6A5E}.cv-m p{margin:0 0 6px}.cv-i{font-size:12.5px;color:#6F6A5E}.cv-f{font-size:13px;color:#8a5a00;font-weight:600}'
      . '.cv-rp{display:block;margin-top:8px}.cv-rp span{display:block;font-size:12px;color:#6F6A5E;margin-bottom:3px}.cv-rp textarea{width:100%;border:1px solid #E6E0D3;border-radius:4px;padding:8px;font:inherit}.cv-a{display:flex;flex-direction:column;gap:6px}.cv-b{border:1px solid #E6E0D3;background:#fff;border-radius:4px;padding:8px 12px;font:600 13px inherit;cursor:pointer}.cv-d{color:#a22}.cv-e{padding:22px;color:#6F6A5E}.cv-msg{background:#e6f0e8;border:1px solid #b8d2bd;padding:10px 14px;border-radius:4px;margin-bottom:12px}@media(max-width:640px){.cv-r{grid-template-columns:1fr}}</style>'
      . '<div class="cvp"><h1>Avis clients</h1>' . ($msg !== '' ? '<p class="cv-msg" role="status">' . h($msg) . '</p>' : '') . $set . '<nav class="cv-t" aria-label="État">' . $tabs . '</nav>' . $list . '</div>');
}
