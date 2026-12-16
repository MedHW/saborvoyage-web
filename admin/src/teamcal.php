<?php
declare(strict_types=1);
/* Calendrier d'équipe (calendar.saborvoyage.com).
   Comptes propres à ce calendrier (table cal_users), gérés par le propriétaire dans Admin > Équipe : identifiant, mot de passe,
   calendriers visibles (trajets / excursions / logements) et niveau (modifier = peut attribuer, lecture = consulte).
   Les événements viennent des réservations PAYÉES et réelles (jamais TEST, annulées, remboursées ou en attente).
   « Qui s'en occupe » se range dans cal_assign (une ligne par trajet / excursion / séjour). */

const TC_CALS = ['tr' => 'Trajets', 'ex' => 'Excursions', 'ac' => 'Logements'];
/** Couleurs distinctes attribuées aux chauffeurs (une par personne, fixe tant qu'on ne la change pas). */
const TC_PALETTE = ['#A8512D', '#2F5D7C', '#3E6B4E', '#6B4A7A', '#C08A12', '#1F7A7A', '#B03A5B', '#4B5FA8', '#7A8A2F', '#5C6B73', '#9C2F2F'];
const TC_LEVELS = ['edit' => 'Peut attribuer un chauffeur', 'view' => 'Lecture seule'];

function ensure_tc_schema(): void {
    static $done = false; if ($done) return; $done = true;
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $p = db();
    $p->exec("CREATE TABLE IF NOT EXISTS cal_users (id $ai, username VARCHAR(40) NOT NULL UNIQUE, name VARCHAR(80) NOT NULL DEFAULT '', pass_hash VARCHAR(255) NOT NULL, cals VARCHAR(20) NOT NULL DEFAULT 'tr,ex,ac', level VARCHAR(8) NOT NULL DEFAULT 'edit', active TINYINT NOT NULL DEFAULT 1, created_at VARCHAR(19) NOT NULL, last_login VARCHAR(19) NULL)$eng");
    try { $p->query('SELECT photo FROM cal_users LIMIT 1'); } catch (Throwable $e) { try { $p->exec("ALTER TABLE cal_users ADD COLUMN photo VARCHAR(40) NOT NULL DEFAULT ''"); } catch (Throwable $e2) {} }
    try { $p->query('SELECT tasks FROM cal_users LIMIT 1'); } catch (Throwable $e) { try { $p->exec('ALTER TABLE cal_users ADD COLUMN tasks TINYINT NOT NULL DEFAULT 0'); } catch (Throwable $e2) {} }
    try { $p->query('SELECT photo FROM users LIMIT 1'); } catch (Throwable $e) { try { $p->exec("ALTER TABLE users ADD COLUMN photo VARCHAR(40) NOT NULL DEFAULT ''"); } catch (Throwable $e2) {} }
    $p->exec("CREATE TABLE IF NOT EXISTS cal_colors (who VARCHAR(80) NOT NULL PRIMARY KEY, color VARCHAR(7) NOT NULL)$eng");
    $p->exec("CREATE TABLE IF NOT EXISTS cal_tasks (id VARCHAR(16) NOT NULL PRIMARY KEY, txt VARCHAR(300) NOT NULL, term VARCHAR(8) NOT NULL DEFAULT 'short', state VARCHAR(8) NOT NULL DEFAULT 'todo', by_name VARCHAR(80) NOT NULL DEFAULT '', at_ts INT NOT NULL DEFAULT 0, up_ts INT NOT NULL DEFAULT 0)$eng");
    $p->exec("CREATE TABLE IF NOT EXISTS cal_assign (ev VARCHAR(64) NOT NULL PRIMARY KEY, who VARCHAR(80) NOT NULL, by_user VARCHAR(40) NOT NULL DEFAULT '', updated_at VARCHAR(19) NOT NULL)$eng");
}

/** Liste propre de calendriers : seulement tr/ex/ac, dans l'ordre fixe. */
function tc_cals_clean($v): string {
    $a = is_array($v) ? $v : explode(',', (string)$v);
    return implode(',', array_values(array_filter(array_keys(TC_CALS), fn($k) => in_array($k, $a, true))));
}
function tc_user_cals(array $u): array { return array_values(array_filter(explode(',', (string)$u['cals']), fn($k) => isset(TC_CALS[$k]))); }
function tc_can_tasks(array $u): bool { return !empty($u['tasks']); }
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
    foreach (q('SELECT who FROM cal_colors ORDER BY who LIMIT 200')->fetchAll() as $r) $n[] = (string)$r['who'];
    return array_values(array_unique($n));
}
/** Couleur de chaque nom : fixe, distincte tant qu'il reste des teintes libres. Les nouveaux noms reçoivent la première teinte inutilisée. */
function tc_colors(array $names): array {
    ensure_tc_schema();
    $have = []; foreach (q('SELECT who,color FROM cal_colors')->fetchAll() as $r) $have[$r['who']] = $r['color'];
    foreach ($names as $n) {
        if ($n === '' || isset($have[$n])) continue;
        $used = array_count_values(array_values($have)); $pick = TC_PALETTE[0]; $min = PHP_INT_MAX;
        foreach (TC_PALETTE as $c) { $k = $used[$c] ?? 0; if ($k < $min) { $min = $k; $pick = $c; } }
        try { q('INSERT INTO cal_colors (who,color) VALUES (?,?)', [$n, $pick]); $have[$n] = $pick; } catch (Throwable $e) { $have[$n] = $pick; }
    }
    $o = []; foreach ($names as $n) if ($n !== '') $o[$n] = $have[$n] ?? TC_PALETTE[0];
    return $o;
}
/** Photos de profil des personnes qui ont un compte calendrier (nom affiché → fichier). */
function tc_photos(): array {
    ensure_tc_schema(); $o = [];
    foreach (q("SELECT username,name,photo FROM cal_users WHERE active=1 AND photo<>''")->fetchAll() as $u) $o[tc_label($u)] = $u['photo'];
    return $o;
}
/** Enregistre une photo de profil : carré 320 px, JPEG recodé (aucune métadonnée). Retourne [nom|null, erreur]. */
function photo_save(?array $f): array {
    if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || ($f['size'] ?? 0) > 8_000_000) return [null, 'Fichier invalide (8 Mo maximum).'];
    $info = @getimagesize($f['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) return [null, 'Format accepté : JPG, PNG ou WebP.'];
    if ($info[0] * $info[1] > 40_000_000) return [null, 'Image trop grande.'];
    $im = @imagecreatefromstring((string)file_get_contents($f['tmp_name']));
    if (!$im) return [null, 'Image illisible.'];
    $w = imagesx($im); $h = imagesy($im); $side = min($w, $h);
    $out = imagecreatetruecolor(320, 320); imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $im, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), 320, 320, $side, $side);
    $dir = dirname(__DIR__) . '/uploads'; if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $name = 'ph-' . bin2hex(random_bytes(8));
    if (!imagejpeg($out, "$dir/$name.jpg", 86)) return [null, 'Enregistrement impossible.'];
    return [$name, ''];
}
function photo_url(string $photo, string $base = '/uploads/'): string { return preg_match('/^ph-[a-f0-9]{16}$/', $photo) ? $base . $photo . '.jpg' : ''; }

/* ---------- Tâches (onglet « Tâches » du calendrier, réservé aux personnes cochées dans l'admin) ---------- */
const TK_TERMS = ['short', 'medium', 'long'];
const TK_STATES = ['todo', 'doing', 'done'];
/** Premier appel : reprend les tâches de l'ancien tasks.saborvoyage.com (ou les tâches de départ). Une ligne « _boot » garde la trace pour ne pas recommencer. */
function tc_tasks_boot(): void {
    static $done = false; if ($done) return; $done = true;
    ensure_tc_schema();
    if (q("SELECT 1 FROM cal_tasks WHERE id='_boot'")->fetch()) return;
    $root = dirname(__DIR__, 2);
    foreach ([$root . '/tasks/data/tasks.json', __DIR__ . '/tasks_seed.json'] as $f) {
        $d = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
        if (is_array($d) && !empty($d['tasks'])) {
            foreach ($d['tasks'] as $t) {
                if (!is_array($t) || !isset($t['id'], $t['text'])) continue;
                try { q('INSERT INTO cal_tasks (id,txt,term,state,by_name,at_ts,up_ts) VALUES (?,?,?,?,?,?,?)', [mb_substr((string)$t['id'], 0, 16), mb_substr((string)$t['text'], 0, 300),
                    in_array($t['term'] ?? '', TK_TERMS, true) ? $t['term'] : 'short', in_array($t['state'] ?? '', TK_STATES, true) ? $t['state'] : 'todo', mb_substr((string)($t['by'] ?? ''), 0, 80), (int)($t['at'] ?? 0), (int)($t['up'] ?? 0)]); } catch (Throwable $e) {}
            }
            break;
        }
    }
    try { q("INSERT INTO cal_tasks (id,txt,term,state,by_name,at_ts,up_ts) VALUES ('_boot','','short','todo','',0,0)"); } catch (Throwable $e) {}
}
function tc_tasks_list(): array {
    tc_tasks_boot();
    return array_map(fn($r) => ['id' => $r['id'], 'text' => $r['txt'], 'term' => $r['term'], 'state' => $r['state'], 'by' => $r['by_name'], 'at' => (int)$r['at_ts'], 'up' => (int)$r['up_ts']],
        q("SELECT * FROM cal_tasks WHERE id<>'_boot' ORDER BY at_ts DESC, id")->fetchAll());
}
/** add / upd / del. Retourne [ok, erreur]. */
function tc_tasks_do(array $u, string $act, array $in): array {
    tc_tasks_boot(); $now = time();
    if ($act === 'add') {
        $txt = trim((string)($in['text'] ?? '')); $term = (string)($in['term'] ?? '');
        if ($txt === '' || mb_strlen($txt) > 300 || !in_array($term, TK_TERMS, true)) return [false, 'invalid'];
        q('INSERT INTO cal_tasks (id,txt,term,state,by_name,at_ts,up_ts) VALUES (?,?,?,?,?,?,?)', [bin2hex(random_bytes(6)), $txt, $term, 'todo', mb_substr(tc_label($u), 0, 80), $now, $now]);
        return [true, ''];
    }
    $id = (string)($in['id'] ?? '');
    if (!preg_match('/^[a-z0-9]{1,16}$/i', $id) || $id === '_boot') return [false, 'missing'];
    $row = q('SELECT * FROM cal_tasks WHERE id=?', [$id])->fetch();
    if (!$row) return [false, 'missing'];
    if ($act === 'del') { q('DELETE FROM cal_tasks WHERE id=?', [$id]); return [true, '']; }
    $txt = $row['txt']; $term = $row['term']; $st = $row['state'];
    if (isset($in['text'])) { $txt = trim((string)$in['text']); if ($txt === '' || mb_strlen($txt) > 300) return [false, 'invalid']; }
    if (isset($in['term'])) { if (!in_array($in['term'], TK_TERMS, true)) return [false, 'invalid']; $term = $in['term']; }
    if (isset($in['state'])) { if (!in_array($in['state'], TK_STATES, true)) return [false, 'invalid']; $st = $in['state']; }
    q('UPDATE cal_tasks SET txt=?, term=?, state=?, up_ts=? WHERE id=?', [$txt, $term, $st, $now, $id]);
    return [true, ''];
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
