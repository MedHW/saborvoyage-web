<?php
declare(strict_types=1);
/* Calendrier d'équipe (calendar.saborvoyage.com).
   Comptes propres à ce calendrier (table cal_users), gérés par le propriétaire dans Admin > Équipe : identifiant, mot de passe,
   calendriers visibles (trajets / excursions / logements) et niveau (modifier = peut attribuer, lecture = consulte).
   Les événements viennent des réservations PAYÉES et réelles (jamais TEST, annulées, remboursées ou en attente).
   « Qui s'en occupe » se range dans cal_assign (une ligne par trajet / excursion / séjour). */

const TC_CALS = ['tr' => 'Trajets', 'ex' => 'Excursions', 'ac' => 'Logements'];
/** Couleurs distinctes attribuées aux chauffeurs (une par personne, fixe tant qu'on ne la change pas). */
const TC_PALETTE = ['#A8512D', '#2F5D7C', '#3E6B4E', '#6B4A7A', '#C08A12', '#1F7A7A', '#B03A5B', '#4B5FA8', '#7A8A2F', '#5C6B73', '#9C2F2F', '#D96C9E', '#2E9BD6', '#2B2B2B', '#7BB661', '#E0832F'];
const TC_LEVELS = ['edit' => 'Peut attribuer un chauffeur', 'view' => 'Lecture seule'];
/** Rôles des comptes du calendrier. coord = répartiteur (voit les calendriers cochés, peut attribuer les chauffeurs) ; les trois autres ne voient QUE ce qui leur est confié. */
const TC_ROLES = ['boss' => 'Direction (application)', 'coord' => 'Coordination', 'driver' => 'Chauffeur', 'stays' => 'Gestionnaire de logements', 'tours' => 'Gestionnaire d\'excursions', 'clean' => 'Ménage'];
const TC_ROLE_CAL = ['driver' => 'tr', 'stays' => 'ac', 'tours' => 'ex'];
/** Un chauffeur voit aussi, dans son calendrier, les excursions qui lui sont attribuées. */
const TC_DRIVER_CALS = ['tr', 'ex', 'ac'];   // check-in et check-out compris : toujours et seulement ceux qui lui sont attribués

function ensure_tc_schema(): void {
    static $done = false; if ($done) return; $done = true;
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $p = db();
    $p->exec("CREATE TABLE IF NOT EXISTS cal_users (id $ai, username VARCHAR(40) NOT NULL UNIQUE, name VARCHAR(80) NOT NULL DEFAULT '', pass_hash VARCHAR(255) NOT NULL, cals VARCHAR(20) NOT NULL DEFAULT 'tr,ex,ac', level VARCHAR(8) NOT NULL DEFAULT 'edit', active TINYINT NOT NULL DEFAULT 1, created_at VARCHAR(19) NOT NULL, last_login VARCHAR(19) NULL)$eng");
    try { $p->query('SELECT photo FROM cal_users LIMIT 1'); } catch (Throwable $e) { try { $p->exec("ALTER TABLE cal_users ADD COLUMN photo VARCHAR(40) NOT NULL DEFAULT ''"); } catch (Throwable $e2) {} }
    try { $p->query('SELECT removed_at FROM cal_users LIMIT 1'); } catch (Throwable $e) { try { $p->exec("ALTER TABLE cal_users ADD COLUMN removed_at VARCHAR(19) NOT NULL DEFAULT ''"); } catch (Throwable $e2) {} }
    try { $p->query('SELECT cico FROM cal_users LIMIT 1'); } catch (Throwable $e) { try { $p->exec('ALTER TABLE cal_users ADD COLUMN cico TINYINT NOT NULL DEFAULT 0'); } catch (Throwable $e2) {} }
    try { $p->query('SELECT gs FROM cal_users LIMIT 1'); } catch (Throwable $e) { try { $p->exec('ALTER TABLE cal_users ADD COLUMN gs TINYINT NOT NULL DEFAULT 0'); } catch (Throwable $e2) {} }
    try { $p->query('SELECT tasks FROM cal_users LIMIT 1'); } catch (Throwable $e) { try { $p->exec('ALTER TABLE cal_users ADD COLUMN tasks TINYINT NOT NULL DEFAULT 0'); } catch (Throwable $e2) {} }
    try { $p->query('SELECT photo FROM users LIMIT 1'); } catch (Throwable $e) { try { $p->exec("ALTER TABLE users ADD COLUMN photo VARCHAR(40) NOT NULL DEFAULT ''"); } catch (Throwable $e2) {} }
    try { $p->query('SELECT role FROM cal_users LIMIT 1'); } catch (Throwable $e) {
        try { $p->exec("ALTER TABLE cal_users ADD COLUMN role VARCHAR(8) NOT NULL DEFAULT 'coord'"); } catch (Throwable $e2) {}
        try { $p->exec("ALTER TABLE cal_users ADD COLUMN scope VARCHAR(1000) NOT NULL DEFAULT ''"); } catch (Throwable $e2) {}
    }
    try { $p->query('SELECT phone FROM cal_users LIMIT 1'); } catch (Throwable $e) {
        try { $p->exec("ALTER TABLE cal_users ADD COLUMN phone VARCHAR(30) NOT NULL DEFAULT ''"); } catch (Throwable $e2) {}
        try { $p->exec("ALTER TABLE cal_users ADD COLUMN email VARCHAR(120) NOT NULL DEFAULT ''"); } catch (Throwable $e2) {}
        try { $p->exec("ALTER TABLE cal_users ADD COLUMN alang VARCHAR(2) NOT NULL DEFAULT ''"); } catch (Throwable $e2) {}
    }
    try { $p->query('SELECT scope FROM users LIMIT 1'); } catch (Throwable $e) { try { $p->exec('ALTER TABLE users ADD COLUMN scope VARCHAR(200) NULL'); } catch (Throwable $e2) {} }
    $p->exec("CREATE TABLE IF NOT EXISTS cal_colors (who VARCHAR(80) NOT NULL PRIMARY KEY, color VARCHAR(7) NOT NULL)$eng");
    $p->exec("CREATE TABLE IF NOT EXISTS cal_tasks (id VARCHAR(16) NOT NULL PRIMARY KEY, txt VARCHAR(300) NOT NULL, term VARCHAR(8) NOT NULL DEFAULT 'short', state VARCHAR(8) NOT NULL DEFAULT 'todo', by_name VARCHAR(80) NOT NULL DEFAULT '', at_ts INT NOT NULL DEFAULT 0, up_ts INT NOT NULL DEFAULT 0)$eng");
    $p->exec("CREATE TABLE IF NOT EXISTS bk_log (id $ai, ref VARCHAR(16) NOT NULL, ev VARCHAR(64) NOT NULL DEFAULT '', field VARCHAR(8) NOT NULL, old_v VARCHAR(300) NOT NULL DEFAULT '', new_v VARCHAR(300) NOT NULL DEFAULT '', by_name VARCHAR(80) NOT NULL DEFAULT '', at_ts VARCHAR(19) NOT NULL)$eng");
    try { $p->exec('CREATE INDEX bk_log_ref ON bk_log (ref)'); } catch (Throwable $e) {}
    $p->exec("CREATE TABLE IF NOT EXISTS cal_assign (ev VARCHAR(64) NOT NULL PRIMARY KEY, who VARCHAR(80) NOT NULL, by_user VARCHAR(40) NOT NULL DEFAULT '', updated_at VARCHAR(19) NOT NULL)$eng");
}

/** Liste propre de calendriers : seulement tr/ex/ac, dans l'ordre fixe. */
function tc_cals_clean($v): string {
    $a = is_array($v) ? $v : explode(',', (string)$v);
    return implode(',', array_values(array_filter(array_keys(TC_CALS), fn($k) => in_array($k, $a, true))));
}
/** Usuario «poli» del entorno de pruebas (essai): una sola persona de prueba que cambia de rol. SOLO existe con essai_env(); en lo real todo esto responde «no». */
const POLI_USER = 'poli';
const POLI_ROLES = ['driver' => 'Chauffeur', 'stays' => 'Gestionnaire de logements', 'tours' => 'Gestionnaire d\'excursions', 'coord' => 'Coordination', 'boss' => 'Direction', 'clean' => 'Ménage'];
function poli_active(?array $u): bool { return $u !== null && function_exists('essai_env') && essai_env() && strtolower((string)($u['username'] ?? '')) === POLI_USER; }
function poli_set_role(array $u, string $role): bool {
    if (!poli_active($u) || !isset(POLI_ROLES[$role])) return false;
    q('UPDATE cal_users SET role=?, cals=?, level=?, tasks=?, scope=? WHERE id=?', [$role, in_array($role, ['driver', 'clean'], true) ? '' : 'tr,ex,ac', $role === 'boss' || $role === 'coord' ? 'edit' : 'view', $role === 'boss' ? 1 : 0, '', (int)$u['id']]);
    if ($role === 'clean' && function_exists('cl_demo_seed')) cl_demo_seed((int)$u['id']);   // simulacro: unas limpiezas de prueba para hoy
    return true;
}
function poli_create(string $pw): ?string {
    if (!essai_env()) return 'Réservé au site de test.';
    if ($e = pw_strong($pw)) return $e;
    ensure_tc_schema();
    if (q('SELECT 1 FROM cal_users WHERE username=?', [POLI_USER])->fetch()) { q('UPDATE cal_users SET pass_hash=?, active=1 WHERE username=?', [pw_hash($pw), POLI_USER]); return null; }
    q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at) VALUES (?,?,?,?,?,?,?,?,?)', [POLI_USER, 'Poli', pw_hash($pw), '', 'view', 0, 'driver', '', gmdate('Y-m-d H:i:s')]);
    try { q('UPDATE cal_users SET prof_done=1 WHERE username=?', [POLI_USER]); } catch (Throwable $e) {}
    return null;
}
function tc_role(array $u): string { return isset(TC_ROLES[$u['role'] ?? '']) ? (string)$u['role'] : 'coord'; }
function tc_user_cals(array $u): array {
    if (tc_role($u) === 'boss') return array_keys(TC_CALS);
    if (tc_role($u) === 'driver') return TC_DRIVER_CALS;
    if (isset(TC_ROLE_CAL[tc_role($u)])) return [TC_ROLE_CAL[tc_role($u)]];
    return array_values(array_filter(explode(',', (string)$u['cals']), fn($k) => isset(TC_CALS[$k])));
}
/** Éléments confiés à un gestionnaire (identifiants de logements ou d'excursions) ; '*' = tous. */
function tc_scope(array $u): array { return array_values(array_filter(array_map('trim', explode(',', (string)($u['scope'] ?? ''))), fn($x) => $x !== '')); }
function tc_can_tasks(array $u): bool { return !empty($u['tasks']); }
function tc_can_edit(array $u): bool { return in_array(tc_role($u), ['coord', 'boss'], true) && ($u['level'] ?? '') === 'edit'; }
function tc_label(array $u): string { return trim((string)$u['name']) !== '' ? trim((string)$u['name']) : (string)$u['username']; }

function tc_me(): ?array {
    start_session();
    if (empty($_SESSION['tc_uid'])) return null;
    if (time() - ($_SESSION['tc_seen'] ?? 0) > 28800) { unset($_SESSION['tc_uid']); return null; }
    ensure_tc_schema();
    $u = q('SELECT * FROM cal_users WHERE id=? AND active=1', [$_SESSION['tc_uid']])->fetch();
    if ($u && ($u['role'] ?? '') === 'clean') { unset($_SESSION['tc_uid'], $_SESSION['tc_pv']); return null; }   // le rang Ménage n'a pas de calendrier web : seulement l'application
    if (!$u || rcp_pair_off($u) || !sess_pw_ok('tc_pv', $u)) { unset($_SESSION['tc_uid'], $_SESSION['tc_pv']); return null; }
    $_SESSION['tc_seen'] = time();
    return $u;
}
/** Contrôle identifiant + mot de passe. Retourne [user|null, message d'erreur]. Limite les essais (comme l'admin). */
function tc_login(string $username, string $password): array {
    ensure_tc_schema();
    $un = mb_strtolower(trim($username)); $key = mb_substr('tc:' . $un, 0, 40);
    if (throttled($key)) return [null, 'Trop d\'essais. Patientez un quart d\'heure.'];
    $u = q('SELECT * FROM cal_users WHERE username=? AND active=1', [$un])->fetch();
    if ($u && ($u['pass_hash'] === '' || rcp_pair_off($u))) $u = null; // fiche sans accès (chauffeur sans connexion)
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

/** Types de service et leur couleur (une par type ; le cadre jaune marque une réservation saisie à la main hors du site). */
const TC_KINDS = [
    'ville'  => ['Trajet en ville', '#2F6FB0'],
    'depart' => ['Départ vers l\'aéroport', '#2E8B57'],
    'arrive' => ['Arrivée à l\'aéroport', '#C0392B'],
    'chauf'  => ['Chauffeur privé', '#4A4A4A'],
    'exc'    => ['Excursion', '#7A4FA3'],
    'ci'     => ['Check-in', '#C9A27A'],
    'co'     => ['Check-out', '#6B4A2B'],
];
const TC_KIND_ORDER = ['ville', 'depart', 'arrive', 'chauf', 'exc', 'ci', 'co'];
/** Un lieu est-il un aéroport ? Type du catalogue («air») ou nom reconnaissable. */
function tc_is_airport($p): bool {
    $p = is_array($p) ? $p : []; if (in_array((string)($p['type'] ?? ''), ['air', 'airport'], true)) return true;
    return (bool)preg_match('/a[ée]ro(port|puerto)|airport|\((RAK|AGA|CMN|TNG|FEZ|OZZ|ESU|RBA|NDR)\)/iu', (string)($p['name'] ?? ''));
}
/** Code de couleur d'un service. $leg : 'out' | 'back' (transfert aller-retour) ; $co : sortie d'un logement. */
function tc_kind_code(string $bkKind, array $d, string $leg = 'out', bool $co = false): string {
    if ($bkKind === 'chauf') return 'chauf';
    if ($bkKind === 'exc') return 'exc';
    if ($bkKind === 'acc') return $co ? 'co' : 'ci';
    $f = $d['from'] ?? []; $t = $d['to'] ?? []; if ($leg === 'back') [$f, $t] = [$t, $f];
    return tc_is_airport($f) ? 'arrive' : (tc_is_airport($t) ? 'depart' : 'ville');
}
/** Nombre de personnes d'une réservation, quel que soit son type (0 si inconnu). */
function bk_pax(string $kind, array $d): int {
    return (int)($kind === 'transfer' ? ($d['passengers'] ?? 0) : ($kind === 'exc' ? ($d['people'] ?? 0) : ($kind === 'acc' ? ($d['guests'] ?? 0) : ($d['pax'] ?? 0))));
}
/** Notes de changement (adresse, jour, heure, autre) d'une réservation : l'historique que voient la direction et les chauffeurs concernés. */
const BK_LOG_FIELDS = ['addr' => 'Adresse', 'day' => 'Jour', 'time' => 'Heure', 'pax' => 'Personnes', 'note' => 'Note'];
function bk_log_add(string $ref, string $ev, string $field, string $old, string $new, string $by): void {
    ensure_tc_schema();
    if (!isset(BK_LOG_FIELDS[$field])) $field = 'note';
    q('INSERT INTO bk_log (ref,ev,field,old_v,new_v,by_name,at_ts) VALUES (?,?,?,?,?,?,?)', [$ref, mb_substr($ev, 0, 64), $field, mb_substr($old, 0, 300), mb_substr($new, 0, 300), mb_substr($by, 0, 80), gmdate('Y-m-d H:i:s')]);
    if (function_exists('app_rev_bump')) app_rev_bump();
}
/** [ref => [[field, old, new, by, at], …]] (plus récent en dernier, 12 par réservation). */
function bk_log_get(array $refs): array {
    $refs = array_values(array_unique(array_filter($refs))); if (!$refs) return [];
    ensure_tc_schema(); $o = [];
    foreach (array_chunk($refs, 400) as $ch) foreach (q('SELECT ref,ev,field,old_v,new_v,by_name,at_ts FROM bk_log WHERE ref IN (' . implode(',', array_fill(0, count($ch), '?')) . ') ORDER BY id', $ch)->fetchAll() as $r)
        $o[$r['ref']][] = ['ev' => $r['ev'], 'f' => $r['field'], 'old' => $r['old_v'], 'new' => $r['new_v'], 'by' => $r['by_name'], 'at' => $r['at_ts']];
    foreach ($o as $k => $v) $o[$k] = array_slice($v, -12);
    return $o;
}
/** Événements d'un calendrier entre deux dates (incluses), au format JSON consommé par assets/tc.js. */
function tc_events(string $cal, string $from, string $to, ?array $viewer = null): array {
    ensure_booking_schema(); ensure_tc_schema();
    $kind = ['tr' => 'transfer', 'ex' => 'exc', 'ac' => 'acc'][$cal] ?? '';
    if ($kind === '') return [];
    $rows = q("SELECT * FROM bookings WHERE kind IN (?,?) AND status='paid' AND (" . SV_SQL_REAL . " OR (is_test=1 AND details LIKE '%\"app_demo\":1%')) AND starts_on<=? AND ends_on>=? ORDER BY starts_on, id LIMIT 3000", [$kind, $kind === 'transfer' ? 'chauf' : $kind, $to, $from])->fetchAll();
    $out = [];
    foreach ($rows as $b) {
        $d = json_decode((string)$b['details'], true) ?: [];
        $rest = max(0, (int)$b['total_c'] - (int)$b['paid_c']);
        $base = ['ref' => (string)$b['ref'], 'client' => (string)$b['customer_name'], 'phone' => (string)$b['phone'], 'email' => (string)$b['email'], 'label' => (string)$b['item_label'],
            'total' => money((int)$b['total_c'], (string)$b['currency']), 'paid' => money((int)$b['paid_c'], (string)$b['currency']),
            'rest' => ($rest > 0 && empty($b['balance_paid_at'])) ? money($rest, (string)$b['currency']) : '', 'note' => (string)($b['note'] ?? ''),
            'ext' => !empty($d['ext']), 'src' => !empty($d['ext']) ? 'manual' : 'web', 'lang' => (string)($b['lang'] ?? '')];
        if ($b['kind'] === 'chauf') {
            /* chauffeur à l'heure : un seul événement, au point de prise en charge, pour la durée réservée */
            $p = $d['pick'] ?? [];
            if (!preg_match('/^\d{2}:\d{2}$/', (string)($d['time'] ?? ''))) continue;
            $out[] = $base + ['id' => (string)$b['ref'] . '-out', 'date' => (string)$b['starts_on'], 'time' => (string)$d['time'], 'min' => (int)(($d['hours'] ?? 2) * 60), 'from' => (string)($p['name'] ?? '?'), 'to' => 'Chauffeur privé · ' . chauf_dur_label((string)($d['dur'] ?? '')) . ' · ' . (int)($d['km_incl'] ?? 0) . ' km',
                'back' => false, 'pax' => bk_pax('chauf', $d), 'vehicle' => '', 'flight' => '', 'seats' => 0, 'km' => (int)($d['km_incl'] ?? 0), 'sign' => (string)($d['sign'] ?? ''), 'map' => (string)($d['map'] ?? ''), 'kc' => 'chauf'];
        } elseif ($kind === 'transfer') {
            $mins = tc_round15(transfer_minutes((float)($d['km'] ?? 0)));
            $legs = [['out', (string)($d['date'] ?? $b['starts_on']), (string)($d['time'] ?? ''), $d['from'] ?? [], $d['to'] ?? []]];
            if (($d['trip'] ?? '') === 'ret') $legs[] = ['back', (string)($d['rdate'] ?? ''), (string)($d['rtime'] ?? ''), $d['to'] ?? [], $d['from'] ?? []];
            foreach ($legs as [$tag, $date, $time, $f, $t]) {
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $time) || $date < $from || $date > $to) continue;
                $out[] = $base + ['id' => $b['ref'] . '-' . $tag, 'date' => $date, 'time' => $time, 'min' => $mins, 'from' => (string)($f['name'] ?? '?'), 'to' => (string)($t['name'] ?? '?'),
                    'back' => $tag === 'back', 'kc' => tc_kind_code('transfer', $d, $tag), 'pax' => (int)($d['passengers'] ?? 0), 'vehicle' => (string)($d['vehicle_label'] ?? ''), 'flight' => (string)($d['flight'] ?? ''),
                    'seats' => (int)($d['child_seats'] ?? 0), 'km' => (int)round((float)($d['km'] ?? 0)),
                    'flat' => isset($f['lat']) ? (float)$f['lat'] : null, 'flng' => isset($f['lng']) ? (float)$f['lng'] : null, 'tlat' => isset($t['lat']) ? (float)$t['lat'] : null, 'tlng' => isset($t['lng']) ? (float)$t['lng'] : null,
                    'map' => (isset($f['lat'], $f['lng'], $t['lat'], $t['lng'])) ? 'https://www.google.com/maps/dir/?api=1&origin=' . $f['lat'] . ',' . $f['lng'] . '&destination=' . $t['lat'] . ',' . $t['lng'] : ''];
            }
        } elseif ($kind === 'exc') {
            $out[] = $base + ['id' => (string)$b['ref'], 'date' => (string)$b['starts_on'], 'item' => (string)$b['item_id'], 'pax' => (int)($d['people'] ?? 0), 'hotel' => (string)($d['hotel'] ?? ''), 'slot' => (string)($d['slot_label'] ?? ''), 'mode' => (string)($d['mode'] ?? ''), 'kc' => 'exc'];
        } else {
            $out[] = $base + ['id' => (string)$b['ref'], 'date' => (string)$b['starts_on'], 'end' => (string)$b['ends_on'], 'item' => (string)$b['item_id'], 'row' => $b['item_id'] . '--' . $b['unit_id'], 'arr' => (string)($d['arr'] ?? ''), 'pax' => (int)($d['guests'] ?? 0),
                'nights' => (int)($d['nights'] ?? nights_between((string)$b['starts_on'], (string)$b['ends_on'])), 'kc' => 'ci', 'out' => (string)($d['checkout'] ?? '11:00')];
        }
    }
    $ids = array_column($out, 'id'); $as = tc_assignments($cal === 'ac' ? array_merge($ids, array_map(fn($i) => $i . '-co', $ids)) : $ids); $lg = bk_log_get(array_column($out, 'ref'));
    foreach ($out as &$e) { $e['who'] = $as[$e['id']] ?? ''; if ($cal === 'ac') $e['who_co'] = $as[$e['id'] . '-co'] ?? $e['who']; $e['log'] = $lg[$e['ref']] ?? []; }
    unset($e);
    if (!$viewer) return $out;
    $out = tc_filter($viewer, $out, $cal);
    if (tc_sees_money($viewer)) return $out;
    $hide = array_flip(tc_role($viewer) === 'driver' ? array_diff(TC_PRIVATE, ['rest']) : TC_PRIVATE);   // le chauffeur ne reçoit que ses trajets : il voit ce qu'il doit encaisser, rien d'autre
    return array_map(fn($e) => array_diff_key($e, $hide), $out);
}
/** Montants et e-mails des clients : réservés à la direction. Ni réception, ni coordination, ni gestionnaires : le serveur ne les envoie pas. */
const TC_PRIVATE = ['total', 'paid', 'rest', 'email'];
function tc_sees_money(array $u): bool { return tc_role($u) === 'boss' && !rcp_locked_cal($u); }
/** Restriction côté serveur : un chauffeur ne reçoit QUE ses trajets, un gestionnaire QUE ses logements ou excursions. Les autres rôles voient tout ce que leur donne leur accès. */
function tc_filter(array $u, array $events, string $cal): array {
    $r = tc_role($u);
    if ($r === 'driver') { $me = tc_label($u); return array_values(array_filter($events, fn($e) => in_array($cal, TC_DRIVER_CALS, true) && ($e['who'] ?? '') === $me)); }
    if ($r === 'stays' || $r === 'tours') {
        if ($cal !== TC_ROLE_CAL[$r]) return [];
        $sc = tc_scope($u); if (in_array('*', $sc, true)) return $events;
        return array_values(array_filter($events, fn($e) => in_array((string)($e['item'] ?? ''), $sc, true)));
    }
    return $events;
}
/** Une ligne par appartement (même vide) pour le calendrier des logements. */
function tc_rows(?array $viewer = null): array {
    $o = [];
    if ($viewer && tc_role($viewer) === 'driver') return $o;   // l'occupation des logements ne regarde pas les chauffeurs
    foreach (doc_all()['acc'] as $r) foreach ($r['units'] ?? [] as $u) if (!$viewer || tc_role($viewer) !== 'stays' || in_array('*', tc_scope($viewer), true) || in_array((string)$r['id'], tc_scope($viewer), true)) $o[] = ['key' => $r['id'] . '--' . ($u['id'] ?? ''), 'label' => (string)$r['name'], 'unit' => (string)($u['n'] ?? '')];
    return $o;
}
/** Noms proposés dans « Qui s'en occupe » : les comptes du calendrier + les noms déjà utilisés. */
function tc_people(): array { return array_column(tc_drivers(), 'name'); }
/** Liste que voit la personne qui attribue : chauffeurs actifs (fiche avec photo, nom, couleur) puis anciens noms déjà utilisés dans des attributions. */
function tc_drivers(): array {
    ensure_tc_schema();
    $o = []; $seen = [];
    foreach (q("SELECT * FROM cal_users WHERE active=1 AND role='driver' ORDER BY name, username")->fetchAll() as $u) { $n = tc_label($u); $o[] = ['name' => $n, 'photo' => (string)$u['photo'], 'legacy' => false]; $seen[$n] = 1; }
    foreach (q('SELECT DISTINCT who FROM cal_assign ORDER BY who LIMIT 100')->fetchAll() as $r) if ($r['who'] !== '' && !isset($seen[$r['who']])) { $o[] = ['name' => (string)$r['who'], 'photo' => '', 'legacy' => true]; $seen[$r['who']] = 1; }
    $col = tc_colors(array_column($o, 'name'));
    foreach ($o as &$d) $d['color'] = $col[$d['name']];
    return $o;
}
/** Change la couleur d'une personne. Une couleur déjà prise par quelqu'un d'autre est refusée. Retourne [ok, erreur]. */
function tc_color_set(string $who, string $color): array {
    $color = strtoupper($color);
    if (!in_array($color, TC_PALETTE, true)) return [false, 'Couleur inconnue.'];
    tc_colors([$who]);
    $by = q('SELECT who FROM cal_colors WHERE color=? AND who<>? LIMIT 1', [$color, $who])->fetch();
    if ($by) return [false, 'Cette couleur est déjà prise par ' . $by['who'] . '.'];
    q('UPDATE cal_colors SET color=? WHERE who=?', [$color, $who]); if (function_exists('app_rev_bump')) app_rev_bump();
    return [true, ''];
}
/** Couleur de chaque nom : fixe et unique tant qu'il reste des teintes libres (16). Un nouveau nom reçoit la première teinte inutilisée. */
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
/** Prénom affiché en haut à droite (jamais l'identifiant) : premier mot du nom ; vide si le compte n'a pas de nom. */
function tc_first(array $u): string { return (string)(preg_split('/\s+/u', trim((string)($u['name'] ?? '')))[0] ?? ''); }
/** Couleur d'une personne, en lecture seule : la sienne si elle en a une (chauffeurs), sinon une teinte fixe tirée de son nom. */
function tc_color_of(array $u): string {
    ensure_tc_schema(); $n = tc_label($u);
    $c = (string)(q('SELECT color FROM cal_colors WHERE who=?', [$n])->fetch()['color'] ?? '');
    return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? $c : TC_PALETTE[crc32($n) % count(TC_PALETTE)];
}
/** Photos de profil des personnes qui ont un compte calendrier (nom affiché → fichier). */
function tc_photos(): array {
    ensure_tc_schema(); $o = [];
    foreach (q("SELECT username,name,photo FROM cal_users WHERE active=1 AND photo<>'' AND role='driver'")->fetchAll() as $u) $o[tc_label($u)] = $u['photo'];
    return $o;
}
/** Enregistre une photo de profil : carré 320 px, JPEG recodé (aucune métadonnée). Retourne [nom|null, erreur]. */
function photo_save(?array $f): array {
    if (essai_env()) return [null, 'Envoi de photos désactivé dans l\'environnement d\'essai.'];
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
    if (!preg_match('/^(SV-[A-Z0-9]{7})(-out|-back|-co)?$/', $ev, $m)) return [false, 'Événement inconnu.'];
    $b = booking_get($m[1]);
    if ($b && b_test($b) && strpos((string)$b['details'], '"app_demo":1') === false) return [false, 'Réservation de TEST : aucun chauffeur à attribuer.'];
    if (!$b || $b['status'] !== 'paid') return [false, 'Réservation introuvable.'];   // la réservation TEST de démonstration de l'application reste attribuable
    if (!tc_can_edit($u)) return [false, 'Lecture seule : vous ne pouvez pas attribuer.'];
    $co = ($m[2] ?? '') === '-co'; if ($co && $b['kind'] !== 'acc') return [false, 'Événement inconnu.'];
    if (function_exists('task_get') && ($tk = task_get($ev)) && $tk['status'] !== 'run') return [false, 'Service déjà réalisé : le chauffeur ne change plus.'];
    $who = trim(preg_replace('/\s+/u', ' ', strip_tags($who)));
    $who = mb_substr($who, 0, 60);
    $cur = (string)(q('SELECT who FROM cal_assign WHERE ev=?', [$ev])->fetch()['who'] ?? '');
    $okp = tc_people(); if ($b['kind'] === 'acc') $okp = array_merge($okp, array_map(fn($r) => trim((string)$r['name']) !== '' ? trim((string)$r['name']) : (string)$r['username'], q("SELECT name,username FROM cal_users WHERE active=1 AND role='stays'")->fetchAll()));   // check-in / check-out : aussi le gestionnaire de logements
    if ($who !== '' && $who !== $cur && !in_array($who, $okp, true)) return [false, 'Choisissez un chauffeur de la liste.'];
    if ($cur !== '' && $cur !== $who && function_exists('app_driver_user')) {   // le service n'est plus à lui : ses anciens avis (client, adresse) disparaissent
        try { ensure_app_schema(); if ($od = app_driver_user($cur)) q('DELETE FROM app_msg WHERE user_id=? AND ev=?', [$od['id'], $ev]); } catch (Throwable $e) {}
    }
    if ($who === '' && !$co) q('DELETE FROM cal_assign WHERE ev=?', [$ev]);   // un check-out sans ligne suit le check-in : vide, il garde donc la sienne
    elseif (q('SELECT 1 FROM cal_assign WHERE ev=?', [$ev])->fetch()) q('UPDATE cal_assign SET who=?, by_user=?, updated_at=? WHERE ev=?', [$who, $u['username'], gmdate('Y-m-d H:i:s'), $ev]);
    else q('INSERT INTO cal_assign (ev,who,by_user,updated_at) VALUES (?,?,?,?)', [$ev, $who, $u['username'], gmdate('Y-m-d H:i:s')]);
    audit('cal_attribution', ['id' => null, 'username' => 'cal:' . $u['username']], 'booking', (string)$b['ref'], ($who === '' ? 'Attribution retirée' : 'Attribué à ' . $who) . ' (' . $ev . ')');
    if ($who !== $cur && function_exists('app_rev_bump')) app_rev_bump();
    return [true, $who];
}

/** UNE SEULE porte pour attribuer ou changer de chauffeur (calendrier, application, fiche de réservation, réservation externe) :
    tc_assign + avis au nouveau chauffeur et à l'ancien (comme dans l'application) + mise à jour de l'appli. Retourne [ok, nom|message]. */
function svc_assign(array $u, string $ev, string $who): array {
    if (!preg_match('/^(SV-[A-Z0-9]{7})(-out|-back|-co)?$/', $ev, $m)) return [false, 'Événement inconnu.'];
    $old = (string)(q('SELECT who FROM cal_assign WHERE ev=?', [$ev])->fetch()['who'] ?? '');
    if ($who !== '' && third_map([$ev])) return [false, 'Service géré par un tiers : remettez-le d\'abord à faire.'];
    [$ok, $r] = tc_assign($u, $ev, $who);
    if (!$ok || $r === $old || !function_exists('app_services')) return [$ok, $r];
    $b = booking_get($m[1]); $d = json_decode((string)($b['details'] ?? ''), true) ?: [];
    $day = ($m[2] ?? '') === '-back' ? (string)($d['rdate'] ?? $b['starts_on']) : (($m[2] ?? '') === '-co' ? (string)$b['ends_on'] : (string)$b['starts_on']);
    $x = array_values(array_filter(app_services($day), fn($z) => $z['id'] === $ev))[0] ?? null;
    if ($x) after_reply(function () use ($x, $r, $old, $ev, $u) {
        if ($r !== '' && ($dr = app_driver_user($r))) app_notify((int)$dr['id'], 'assign', app_t('assign', app_lang_of($dr), ($x['time'] !== '' ? $x['time'] . ' ' : '') . ($x['from'] ?? $x['label'] ?? '')), app_summary($x), $ev, 'asg:' . $ev . ':' . $dr['id'] . ':' . time(), tc_label($u));
        if ($old !== '' && ($dr = app_driver_user($old))) app_notify((int)$dr['id'], 'unassign', app_t('unassign', app_lang_of($dr), app_summary($x)), '', $ev, 'uas:' . $ev . ':' . $dr['id'] . ':' . time(), tc_label($u));
    });
    if (function_exists('app_rev_bump')) app_rev_bump();
    return [true, $r];
}
/** Services d'un chauffeur le même jour à moins de 3 h de celui-ci (hors le service lui-même) : pour prévenir d'un doublon avant d'attribuer. */
function svc_busy(string $who, string $ev, string $day, string $time): array {
    if ($who === '' || !function_exists('app_services')) return [];
    $t = preg_match('/^(\d{2}):(\d{2})$/', $time, $m) ? (int)$m[1] * 60 + (int)$m[2] : null; $o = [];
    foreach (app_services($day, $who) as $x) {
        if ($x['id'] === $ev || ($x['state'] ?? '') === 'done') continue;
        $xt = preg_match('/^(\d{2}):(\d{2})$/', (string)($x['time'] ?? ''), $n) ? (int)$n[1] * 60 + (int)$n[2] : null;
        if ($t === null || $xt === null || abs($xt - $t) < 180) $o[] = ['time' => (string)($x['time'] ?? ''), 'label' => (string)($x['from'] ?? $x['label'] ?? '')];
    }
    return $o;
}

/** URL publique du calendrier (réglable : 'calendar_url' dans config.local.php ; sinon admin.* devient calendar.*). */
function tc_base(): string {
    $c = cfg()['calendar_url'] ?? '';
    if ($c) return rtrim($c, '/');
    $b = admin_base();
    return preg_replace(['#//admin-essai\.#', '#//admin\.#'], ['//calendar-essai.', '//calendar.'], $b, 1);
}
