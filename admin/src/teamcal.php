<?php
declare(strict_types=1);
/* Calendrier d'équipe (calendar.saborvoyage.com).
   Comptes propres à ce calendrier (table cal_users), gérés par le propriétaire dans Admin > Équipe : identifiant, mot de passe,
   calendriers visibles (trajets / excursions / logements) et niveau (modifier = peut attribuer, lecture = consulte).
   Les événements viennent des réservations PAYÉES et réelles (jamais TEST, annulées, remboursées ou en attente).
   « Qui s'en occupe » se range dans cal_assign (une ligne par trajet / excursion / séjour). */

const TC_CALS = ['tr' => 'Trajets', 'ex' => 'Excursions', 'ac' => 'Logements'];
const TC_LEVELS = ['edit' => 'Peut attribuer', 'view' => 'Lecture seule'];

function ensure_tc_schema(): void {
    static $done = false; if ($done) return; $done = true;
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $p = db();
    $p->exec("CREATE TABLE IF NOT EXISTS cal_users (id $ai, username VARCHAR(40) NOT NULL UNIQUE, name VARCHAR(80) NOT NULL DEFAULT '', pass_hash VARCHAR(255) NOT NULL, cals VARCHAR(20) NOT NULL DEFAULT 'tr,ex,ac', level VARCHAR(8) NOT NULL DEFAULT 'edit', active TINYINT NOT NULL DEFAULT 1, created_at VARCHAR(19) NOT NULL, last_login VARCHAR(19) NULL)$eng");
    $p->exec("CREATE TABLE IF NOT EXISTS cal_assign (ev VARCHAR(64) NOT NULL PRIMARY KEY, who VARCHAR(80) NOT NULL, by_user VARCHAR(40) NOT NULL DEFAULT '', updated_at VARCHAR(19) NOT NULL)$eng");
}

/** Liste propre de calendriers : seulement tr/ex/ac, dans l'ordre fixe. */
function tc_cals_clean($v): string {
    $a = is_array($v) ? $v : explode(',', (string)$v);
    return implode(',', array_values(array_filter(array_keys(TC_CALS), fn($k) => in_array($k, $a, true))));
}
function tc_user_cals(array $u): array { return array_values(array_filter(explode(',', (string)$u['cals']), fn($k) => isset(TC_CALS[$k]))); }
function tc_can_edit(array $u): bool { return ($u['level'] ?? '') === 'edit'; }
function tc_label(array $u): string { return trim((string)$u['name']) !== '' ? trim((string)$u['name']) : (string)$u['username']; }

function tc_me(): ?array {
    start_session();
    if (empty($_SESSION['tc_uid'])) return null;
    if (time() - ($_SESSION['tc_seen'] ?? 0) > 28800) { unset($_SESSION['tc_uid']); return null; }
    ensure_tc_schema();
    $u = q('SELECT * FROM cal_users WHERE id=? AND active=1', [$_SESSION['tc_uid']])->fetch();
    if (!$u) { unset($_SESSION['tc_uid']); return null; }
    $_SESSION['tc_seen'] = time();
    return $u;
}
/** Contrôle identifiant + mot de passe. Retourne [user|null, message d'erreur]. Limite les essais (comme l'admin). */
function tc_login(string $username, string $password): array {
    ensure_tc_schema();
    $un = mb_strtolower(trim($username)); $key = mb_substr('tc:' . $un, 0, 40);
    if (throttled($key)) return [null, 'Trop d\'essais. Patientez un quart d\'heure.'];
    $u = q('SELECT * FROM cal_users WHERE username=? AND active=1', [$un])->fetch();
    $ok = password_verify($password, $u['pass_hash'] ?? '$2y$10$usesomesillystringforsaltuQyMmd0hx0b6gX2n1b8e9o3yCnqXe');
    note_attempt($key, $u && $ok);
    if (!$u || !$ok) return [null, 'Identifiant ou mot de passe incorrect.'];
    q('UPDATE cal_users SET last_login=? WHERE id=?', [gmdate('Y-m-d H:i:s'), $u['id']]);
    return [$u, ''];
}

/* ---------- Événements ---------- */
function tc_round15(int $m): int { return max(15, (int)(ceil($m / 15) * 15)); }
function tc_assignments(array $uids): array {
    if (!$uids) return [];
    $o = [];
    foreach (array_chunk($uids, 400) as $ch) foreach (q('SELECT ev,who FROM cal_assign WHERE ev IN (' . implode(',', array_fill(0, count($ch), '?')) . ')', $ch)->fetchAll() as $r) $o[$r['ev']] = $r['who'];
    return $o;
}
/** Événements d'un calendrier entre deux dates (incluses), au format JSON consommé par assets/tc.js. */
function tc_events(string $cal, string $from, string $to): array {
    ensure_booking_schema(); ensure_tc_schema();
    $kind = ['tr' => 'transfer', 'ex' => 'exc', 'ac' => 'acc'][$cal] ?? '';
    if ($kind === '') return [];
    $rows = q("SELECT * FROM bookings WHERE kind=? AND status='paid' AND " . SV_SQL_REAL . ' AND starts_on<=? AND ends_on>=? ORDER BY starts_on, id LIMIT 3000', [$kind, $to, $from])->fetchAll();
    $out = [];
    foreach ($rows as $b) {
        $d = json_decode((string)$b['details'], true) ?: [];
        $rest = max(0, (int)$b['total_c'] - (int)$b['paid_c']);
        $base = ['ref' => (string)$b['ref'], 'client' => (string)$b['customer_name'], 'phone' => (string)$b['phone'], 'email' => (string)$b['email'], 'label' => (string)$b['item_label'],
            'total' => money((int)$b['total_c'], (string)$b['currency']), 'paid' => money((int)$b['paid_c'], (string)$b['currency']),
            'rest' => ($rest > 0 && empty($b['balance_paid_at'])) ? money($rest, (string)$b['currency']) : '', 'note' => (string)($b['note'] ?? '')];
        if ($kind === 'transfer') {
            $mins = tc_round15(transfer_minutes((float)($d['km'] ?? 0)));
            $legs = [['out', (string)($d['date'] ?? $b['starts_on']), (string)($d['time'] ?? ''), $d['from'] ?? [], $d['to'] ?? []]];
            if (($d['trip'] ?? '') === 'ret') $legs[] = ['back', (string)($d['rdate'] ?? ''), (string)($d['rtime'] ?? ''), $d['to'] ?? [], $d['from'] ?? []];
            foreach ($legs as [$tag, $date, $time, $f, $t]) {
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $time) || $date < $from || $date > $to) continue;
                $out[] = $base + ['id' => $b['ref'] . '-' . $tag, 'date' => $date, 'time' => $time, 'min' => $mins, 'from' => (string)($f['name'] ?? '?'), 'to' => (string)($t['name'] ?? '?'),
                    'back' => $tag === 'back', 'pax' => (int)($d['passengers'] ?? 0), 'vehicle' => (string)($d['vehicle_label'] ?? ''), 'flight' => (string)($d['flight'] ?? ''),
                    'seats' => (int)($d['child_seats'] ?? 0), 'km' => (int)round((float)($d['km'] ?? 0)),
                    'map' => (isset($f['lat'], $f['lng'], $t['lat'], $t['lng'])) ? 'https://www.google.com/maps/dir/?api=1&origin=' . $f['lat'] . ',' . $f['lng'] . '&destination=' . $t['lat'] . ',' . $t['lng'] : ''];
            }
        } elseif ($kind === 'exc') {
            $out[] = $base + ['id' => (string)$b['ref'], 'date' => (string)$b['starts_on'], 'item' => (string)$b['item_id'], 'pax' => (int)($d['people'] ?? 0), 'hotel' => (string)($d['hotel'] ?? '')];
        } else {
            $out[] = $base + ['id' => (string)$b['ref'], 'date' => (string)$b['starts_on'], 'end' => (string)$b['ends_on'], 'row' => $b['item_id'] . '--' . $b['unit_id'], 'pax' => (int)($d['guests'] ?? 0),
                'nights' => (int)($d['nights'] ?? nights_between((string)$b['starts_on'], (string)$b['ends_on']))];
        }
    }
    $as = tc_assignments(array_column($out, 'id'));
    foreach ($out as &$e) $e['who'] = $as[$e['id']] ?? '';
    return $out;
}
/** Une ligne par appartement (même vide) pour le calendrier des logements. */
function tc_rows(): array {
    $o = [];
    foreach (doc_all()['acc'] as $r) foreach ($r['units'] ?? [] as $u) $o[] = ['key' => $r['id'] . '--' . ($u['id'] ?? ''), 'label' => (string)$r['name'], 'unit' => (string)($u['n'] ?? '')];
    return $o;
}
/** Noms proposés dans « Qui s'en occupe » : les comptes du calendrier + les noms déjà utilisés. */
function tc_people(): array {
    ensure_tc_schema();
    $n = [];
    foreach (q('SELECT username,name FROM cal_users WHERE active=1 ORDER BY name, username')->fetchAll() as $u) $n[] = tc_label($u);
    foreach (q('SELECT DISTINCT who FROM cal_assign ORDER BY who LIMIT 100')->fetchAll() as $r) if ($r['who'] !== '') $n[] = (string)$r['who'];
    return array_values(array_unique($n));
}
/** Attribue (ou retire, who vide) un événement. L'identifiant doit correspondre à une réservation payée réelle. */
function tc_assign(array $u, string $ev, string $who): array {
    ensure_tc_schema(); ensure_booking_schema();
    if (!preg_match('/^(SV-[A-Z0-9]{7})(-out|-back)?$/', $ev, $m)) return [false, 'Événement inconnu.'];
    $b = booking_get($m[1]);
    if (!$b || $b['status'] !== 'paid' || b_test($b)) return [false, 'Réservation introuvable.'];
    $who = trim(preg_replace('/\s+/u', ' ', strip_tags($who)));
    $who = mb_substr($who, 0, 60);
    if ($who === '') q('DELETE FROM cal_assign WHERE ev=?', [$ev]);
    elseif (q('SELECT 1 FROM cal_assign WHERE ev=?', [$ev])->fetch()) q('UPDATE cal_assign SET who=?, by_user=?, updated_at=? WHERE ev=?', [$who, $u['username'], gmdate('Y-m-d H:i:s'), $ev]);
    else q('INSERT INTO cal_assign (ev,who,by_user,updated_at) VALUES (?,?,?,?)', [$ev, $who, $u['username'], gmdate('Y-m-d H:i:s')]);
    audit('cal_attribution', ['id' => null, 'username' => 'cal:' . $u['username']], 'booking', (string)$b['ref'], ($who === '' ? 'Attribution retirée' : 'Attribué à ' . $who) . ' (' . $ev . ')');
    return [true, $who];
}

/** URL publique du calendrier (réglable : 'calendar_url' dans config.local.php ; sinon admin.* devient calendar.*). */
function tc_base(): string {
    $c = cfg()['calendar_url'] ?? '';
    if ($c) return rtrim($c, '/');
    $b = admin_base();
    return preg_replace('#//admin\.#', '//calendar.', $b, 1);
}
