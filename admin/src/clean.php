<?php
declare(strict_types=1);
/* Ménage et état des appartements (tâche H).
   · Rang « clean » : ne voit QUE ses ménages (appartement, horaires, contrôles, problèmes). Aucun montant, aucun client, aucune autre page. Tout est vérifié ici, côté serveur.
   · Étapes imposées dans l'ordre : départ des clients → arrivée → ménage → contrôles → problèmes → prêt. Rien ne s'efface (annulé = « void »).
   · État d'un appartement : inactif (problème bloquant ouvert) > occupé > à nettoyer > prêt. Calculé, jamais saisi.
   · Contrôles, problèmes et équipements : modifiables par la direction (page Appartements > Réglages) ; ce fichier ne contient que les valeurs de départ. */

const CL_LANGS = ['fr', 'en', 'es', 'ar'];
const CL_STAGES = ['out', 'start', 'clean', 'checks', 'issues'];   // étape attendue ; après « issues » le ménage est terminé
const CL_OUT_TIME = '11:00';

/** Valeurs de départ (réglables). Chaque libellé : [fr, en, es, ar]. */
function cl_defaults(): array {
    return [
        'checks' => [
            ['k' => 'products', 'l' => ['Produits d\'entretien', 'Cleaning products', 'Productos de limpieza', 'مواد التنظيف']],
            ['k' => 'linen', 'l' => ['Linge de lit propre', 'Clean bed linen', 'Ropa de cama limpia', 'ملاءات نظيفة']],
            ['k' => 'towels', 'l' => ['Serviettes', 'Towels', 'Toallas', 'المناشف']],
            ['k' => 'basics', 'l' => ['Savon et papier', 'Soap and paper', 'Jabón y papel', 'الصابون والورق']],
            ['k' => 'trash', 'l' => ['Poubelles vidées', 'Bins emptied', 'Basuras vaciadas', 'تفريغ القمامة']],
        ],
        'problems' => [
            ['k' => 'leak', 'block' => 1, 'l' => ['Fuite d\'eau', 'Water leak', 'Fuga de agua', 'تسرب مياه']],
            ['k' => 'equip', 'block' => 0, 'l' => ['Équipement en panne', 'Broken equipment', 'Equipo averiado', 'جهاز معطل']],
            ['k' => 'damage', 'block' => 0, 'l' => ['Dégât ou casse', 'Damage or breakage', 'Daños o roturas', 'ضرر أو كسر']],
            ['k' => 'pest', 'block' => 1, 'l' => ['Nuisibles', 'Pests', 'Plagas', 'حشرات']],
            ['k' => 'access', 'block' => 1, 'l' => ['Clé ou accès', 'Key or access', 'Llave o acceso', 'المفتاح أو الدخول']],
        ],
        'equipment' => [
            ['k' => 'ac', 'l' => ['Climatisation', 'Air conditioning', 'Aire acondicionado', 'مكيف']],
            ['k' => 'tv', 'l' => ['Télévision', 'Television', 'Televisión', 'تلفاز']],
            ['k' => 'wifi', 'l' => ['Wi-Fi', 'Wi-Fi', 'Wi-Fi', 'واي فاي']],
            ['k' => 'wash', 'l' => ['Lave-linge', 'Washing machine', 'Lavadora', 'غسالة']],
            ['k' => 'dish', 'l' => ['Lave-vaisselle', 'Dishwasher', 'Lavavajillas', 'غسالة صحون']],
            ['k' => 'micro', 'l' => ['Micro-ondes', 'Microwave', 'Microondas', 'ميكروويف']],
            ['k' => 'kettle', 'l' => ['Bouilloire', 'Kettle', 'Hervidor', 'غلاية']],
            ['k' => 'iron', 'l' => ['Fer à repasser', 'Iron', 'Plancha', 'مكواة']],
            ['k' => 'pool', 'l' => ['Piscine', 'Pool', 'Piscina', 'مسبح']],
            ['k' => 'terrace', 'l' => ['Terrasse', 'Terrace', 'Terraza', 'تراس']],
            ['k' => 'bath', 'l' => ['Baignoire', 'Bathtub', 'Bañera', 'حوض استحمام']],
            ['k' => 'parking', 'l' => ['Parking', 'Parking', 'Aparcamiento', 'موقف سيارات']],
            ['k' => 'cot', 'l' => ['Lit bébé', 'Baby cot', 'Cuna', 'سرير أطفال']],
        ],
    ];
}
/** Réglages : valeurs de départ, remplacées par ce que la direction a enregistré (liste complète, jamais fusionnée élément par élément). */
function cl_cfg(): array {
    $d = cl_defaults(); $s = json_decode((string)nt_meta_get('cl_cfg'), true);
    if (is_array($s)) foreach (['checks', 'problems', 'equipment'] as $k) if (isset($s[$k]) && is_array($s[$k]) && $s[$k]) $d[$k] = cl_clean_list($s[$k], $k === 'problems');
    return $d;
}
function cl_clean_list(array $rows, bool $prob): array {
    $o = []; $seen = [];
    foreach ($rows as $r) {
        if (!is_array($r)) continue;
        $k = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($r['k'] ?? ''))); $k = substr($k, 0, 20);
        $l = array_values((array)($r['l'] ?? []));
        $fr = trim((string)($l[0] ?? ''));
        if ($k === '' || $fr === '' || isset($seen[$k]) || $k === 'other') continue;
        $seen[$k] = 1;
        $lab = []; foreach (CL_LANGS as $i => $_) $lab[] = mb_substr(trim((string)($l[$i] ?? '')) !== '' ? trim((string)$l[$i]) : $fr, 0, 60);
        $o[] = ['k' => $k, 'l' => $lab] + ($prob ? ['block' => empty($r['block']) ? 0 : 1] : []);
    }
    return $o;
}
/** Le sixième choix, toujours « Autre » : n'est pas réglable. */
function cl_other(): array { return ['k' => 'other', 'block' => 0, 'l' => ['Autre', 'Other', 'Otro', 'أخرى']]; }

function ensure_clean_schema(): void {
    static $done = false; if ($done) return; $done = true;
    ensure_app_schema();
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $p = db();
    $p->exec("CREATE TABLE IF NOT EXISTS cl_task (id $ai, apt VARCHAR(80) NOT NULL, day VARCHAR(10) NOT NULL, t_from VARCHAR(5) NOT NULL DEFAULT '', t_to VARCHAR(5) NOT NULL DEFAULT '', uid INT NOT NULL DEFAULT 0, state VARCHAR(6) NOT NULL DEFAULT 'todo', stage VARCHAR(8) NOT NULL DEFAULT 'out', out_at VARCHAR(19) NOT NULL DEFAULT '', start_at VARCHAR(19) NOT NULL DEFAULT '', clean_at VARCHAR(19) NOT NULL DEFAULT '', checks_at VARCHAR(19) NOT NULL DEFAULT '', end_at VARCHAR(19) NOT NULL DEFAULT '', checks TEXT NULL, by_user VARCHAR(60) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL)$eng");
    try { $p->exec('CREATE INDEX cl_task_day ON cl_task (day)'); } catch (Throwable $e) {}
    try { $p->exec('CREATE INDEX cl_task_uid ON cl_task (uid)'); } catch (Throwable $e) {}
    $p->exec("CREATE TABLE IF NOT EXISTS cl_issue (id $ai, task_id INT NOT NULL DEFAULT 0, apt VARCHAR(80) NOT NULL, kinds VARCHAR(200) NOT NULL, note VARCHAR(400) NOT NULL DEFAULT '', block TINYINT NOT NULL DEFAULT 0, by_user VARCHAR(60) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL, solved_at VARCHAR(19) NOT NULL DEFAULT '', solved_by VARCHAR(60) NOT NULL DEFAULT '')$eng");
    try { $p->exec('CREATE INDEX cl_issue_apt ON cl_issue (apt)'); } catch (Throwable $e) {}
    $p->exec("CREATE TABLE IF NOT EXISTS cl_apt (apt VARCHAR(80) NOT NULL PRIMARY KEY, eq TEXT NULL, access VARCHAR(300) NOT NULL DEFAULT '', note VARCHAR(400) NOT NULL DEFAULT '', updated_at VARCHAR(19) NOT NULL DEFAULT '', updated_by VARCHAR(60) NOT NULL DEFAULT '')$eng");
}
function cl_now(): string { return gmdate('Y-m-d H:i:s'); }
/** « 2026-12-29 10:05:00 » (UTC) → « 11:05 » heure du Maroc. */
function cl_hm(string $utc): string { if ($utc === '') return ''; try { return (new DateTime($utc, new DateTimeZone('UTC')))->setTimezone(app_tz())->format('H:i'); } catch (Throwable $e) { return ''; } }
function cl_user_ok(array $u): bool { return tc_role($u) === 'clean'; }
function cl_dir(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'manager', 'gestion'], true); }
function cl_time_ok($v): bool { return is_string($v) && (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v); }
function cl_day_ok($v): bool { return is_string($v) && (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4)); }

/* ---------- Appartements ---------- */
/** Photo publique d'un appartement (mêmes images que le site). */
function cl_photo(string $id): string {
    if ($id === '') return '';
    if (preg_match('/^[ap]:([A-Za-z0-9_-]{1,80})$/', $id, $m)) return 'https://saborvoyage.com/_blob/' . $m[1];
    return preg_match('/^[A-Za-z0-9_-]{1,60}$/', $id) ? 'https://saborvoyage.com/img/' . $id . '.jpg' : '';
}
/** Tous les appartements du site : clé « logement--unité », titre, résidence, photo. */
function cl_apts(): array {
    $o = [];
    foreach (doc_all()['acc'] as $r) foreach ($r['units'] ?? [] as $u) {
        $k = $r['id'] . '--' . ($u['id'] ?? ''); if (!isset($u['id'])) continue;
        $ph = (string)(($u['ph'][0] ?? '') ?: ($r['cover'] ?? ''));
        $o[$k] = ['key' => $k, 'name' => (string)($u['n'] ?? ''), 'res' => (string)($r['name'] ?? $r['id']), 'loc' => (string)($u['loc'] ?? $r['loc'] ?? ''), 'ph' => cl_photo($ph), 'item' => (string)$r['id'], 'unit' => (string)$u['id']];
    }
    return $o;
}
function cl_apt_row(string $key): array {
    ensure_clean_schema();
    $r = q('SELECT * FROM cl_apt WHERE apt=?', [$key])->fetch();
    $eq = $r ? json_decode((string)$r['eq'], true) : [];
    return ['eq' => is_array($eq) ? array_values(array_filter($eq, 'is_string')) : [], 'access' => (string)($r['access'] ?? ''), 'note' => (string)($r['note'] ?? '')];
}
/** Séjours d'un appartement : [arrivée, départ] (réservations payées + calendriers iCal/manuels). Sans appel réseau. */
function cl_stays(string $key, string $from): array {
    [$item, $unit] = array_pad(explode('--', $key, 2), 2, '');
    $o = [];
    foreach ((doc_get('cal', $key)['blocks'] ?? []) as $b) if (!empty($b['a']) && !empty($b['b']) && $b['b'] >= $from) $o[] = [(string)$b['a'], (string)$b['b']];
    foreach (q("SELECT starts_on a, ends_on b FROM bookings WHERE kind='acc' AND item_id=? AND unit_id=? AND is_test=0 AND status='paid' AND ends_on>=?", [$item, $unit, $from])->fetchAll() as $r) $o[] = [(string)$r['a'], (string)$r['b']];
    usort($o, fn($x, $y) => strcmp($x[0], $y[0]));
    return $o;
}
function cl_open_issues(string $key): array {
    ensure_clean_schema();
    $o = [];
    foreach (q("SELECT * FROM cl_issue WHERE apt=? AND solved_at='' ORDER BY id", [$key])->fetchAll() as $r) $o[] = ['id' => (int)$r['id'], 'kinds' => array_values(array_filter(explode(',', (string)$r['kinds']))), 'note' => (string)$r['note'], 'block' => (int)$r['block'], 'at' => (string)$r['created_at'], 'by' => (string)$r['by_user']];
    return $o;
}
/** État calculé : inactive > occupied > clean (à nettoyer) > ready. */
function cl_state(string $key): array {
    ensure_clean_schema();
    $today = today_ma(); $hm = app_now()->format('H:i');
    $iss = cl_open_issues($key); $block = array_values(array_filter($iss, fn($i) => $i['block']));
    $stays = cl_stays($key, date('Y-m-d', strtotime($today . ' -30 days')));
    $cur = null; $next = null; $last = null;
    foreach ($stays as [$a, $b]) {
        if ($a <= $today && ($b > $today || ($b === $today && $hm < CL_OUT_TIME))) $cur = [$a, $b];
        elseif ($a > $today || ($a === $today && !$cur)) { if ($next === null || $a < $next) $next = $a; }
        if ($b <= $today && ($last === null || $b > $last)) $last = $b;
    }
    $st = 'ready';
    if ($cur) $st = 'occupied';
    elseif ($last !== null) {
        $done = q("SELECT 1 FROM cl_task WHERE apt=? AND state='done' AND day>=? LIMIT 1", [$key, $last])->fetch();
        if (!$done) $st = 'clean';
    }
    if (!$cur && q("SELECT 1 FROM cl_task WHERE apt=? AND day=? AND state IN ('todo','doing') LIMIT 1", [$key, $today])->fetch()) $st = 'clean';
    if ($block) $st = 'inactive';
    return ['state' => $st, 'until' => $cur ? $cur[1] : '', 'next' => $next ?? '', 'issues' => $iss];
}

/* ---------- Ménages ---------- */
function cl_task_row(int $id): ?array { ensure_clean_schema(); $r = q('SELECT * FROM cl_task WHERE id=?', [$id])->fetch(); return $r ?: null; }
/** Contrôles d'un appartement : ceux de base + un par équipement présent. */
function cl_checks_for(string $key): array {
    $cfg = cl_cfg(); $a = cl_apt_row($key); $o = [];
    foreach ($cfg['checks'] as $c) $o[] = ['k' => 'c_' . $c['k'], 'l' => $c['l']];
    foreach ($cfg['equipment'] as $e) if (in_array($e['k'], $a['eq'], true)) $o[] = ['k' => 'e_' . $e['k'], 'l' => $e['l']];
    return $o;
}
function cl_problem_list(): array { $p = cl_cfg()['problems']; $p[] = cl_other(); return $p; }
/** Ce que voit la personne de ménage : jamais d'argent ni de client. */
function cl_task_view(array $t, array $apts, bool $detail = true): array {
    $a = $apts[$t['apt']] ?? ['name' => $t['apt'], 'res' => '', 'loc' => '', 'ph' => ''];
    $ar = cl_apt_row($t['apt']); $stays = cl_stays($t['apt'], $t['day']);
    $next = ''; foreach ($stays as [$x, $y]) if ($x >= $t['day'] && $y > $t['day']) { $next = $x; break; }
    $v = ['id' => (int)$t['id'], 'apt' => $t['apt'], 'name' => $a['name'], 'res' => $a['res'], 'loc' => $a['loc'], 'ph' => $a['ph'], 'day' => $t['day'], 'from' => $t['t_from'], 'to' => $t['t_to'],
        'state' => $t['state'], 'stage' => $t['state'] === 'done' ? 'done' : $t['stage'], 'next_in' => $next,
        'real' => ['out' => cl_hm((string)$t['out_at']), 'start' => cl_hm((string)$t['start_at']), 'clean' => cl_hm((string)$t['clean_at']), 'checks' => cl_hm((string)$t['checks_at']), 'end' => cl_hm((string)$t['end_at'])]];
    if ($detail) $v += ['checks' => cl_checks_for($t['apt']), 'done_checks' => json_decode((string)$t['checks'], true) ?: new stdClass(), 'access' => $t['day'] === today_ma() ? $ar['access'] : '', 'note' => $ar['note']];
    return $v;
}
/** Payload de la pesonne de ménage (remplace app_day_payload pour son rang). */
function clean_day_payload(array $u, string $day): array {
    ensure_clean_schema(); $apts = cl_apts();
    $rows = q("SELECT * FROM cl_task WHERE uid=? AND day=? AND state<>'void' ORDER BY t_from, id", [$u['id'], $day])->fetchAll();
    $cfg = cl_cfg();
    return ['role' => 'clean', 'cat' => 'clean', 'tabs' => app_tabs($u), 'day' => $day, 'today' => today_ma(), 'now' => gmdate('c'), 'services' => [],
        'me' => ['id' => (int)$u['id'], 'name' => tc_label($u), 'first' => tc_first($u), 'lang' => app_lang_of($u), 'phone' => '', 'wa' => '', 'email' => '', 'prof' => true, 'color' => tc_color_of($u), 'photo' => '', 'poli' => poli_active($u) ? ['role' => tc_role($u), 'opts' => POLI_ROLES] : null],
        'tasks' => array_map(fn($t) => cl_task_view($t, $apts), $rows), 'problems' => cl_problem_list(),
        'open' => (int)q("SELECT COUNT(*) c FROM cl_task WHERE uid=? AND state IN ('todo','doing') AND day<?", [$u['id'], today_ma()])->fetch()['c']];
}
/** Une étape faite par la personne de ménage. Retourne [vue|null, erreur]. Tout est vérifié ici : propriétaire de la tâche, ordre, contenu. */
function clean_act(array $u, int $id, string $act, array $in): array {
    ensure_clean_schema();
    if (!cl_user_ok($u)) return [null, 'forbidden'];
    $t = cl_task_row($id);
    if (!$t || (int)$t['uid'] !== (int)$u['id'] || $t['state'] === 'void') return [null, 'notmine'];
    if ($t['state'] === 'done') return [null, 'done'];
    if ($t['day'] > today_ma()) return [null, 'early'];   // pas avant le jour prévu
    if (!in_array($act, CL_STAGES, true) || $t['stage'] !== $act) return [null, 'order'];
    $now = cl_now(); $col = ['out' => 'out_at', 'start' => 'start_at', 'clean' => 'clean_at', 'checks' => 'checks_at', 'issues' => 'end_at'][$act];
    $next = CL_STAGES[array_search($act, CL_STAGES, true) + 1] ?? 'done';
    if ($act === 'checks') {
        $ans = is_array($in['checks'] ?? null) ? $in['checks'] : []; $keep = [];
        foreach (cl_checks_for($t['apt']) as $c) { if (!array_key_exists($c['k'], $ans)) return [null, 'checks']; $keep[$c['k']] = empty($ans[$c['k']]) ? 0 : 1; }
        q('UPDATE cl_task SET checks=? WHERE id=?', [json_encode($keep), $id]);
    }
    if ($act === 'issues') {
        $valid = array_column(cl_problem_list(), 'k'); $kinds = [];
        foreach ((array)($in['kinds'] ?? []) as $k) if (is_string($k) && in_array($k, $valid, true) && !in_array($k, $kinds, true)) $kinds[] = $k;
        $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 400);
        if (in_array('other', $kinds, true) && $note === '') return [null, 'note'];
        if ($kinds) {
            $blk = !empty($in['block']) ? 1 : 0;
            q('INSERT INTO cl_issue (task_id,apt,kinds,note,block,by_user,created_at) VALUES (?,?,?,?,?,?,?)', [$id, $t['apt'], implode(',', $kinds), $note, $blk, tc_label($u), $now]);
            audit('menage_probleme', ['id' => null, 'username' => 'cal:' . $u['username']], 'user', (string)$t['apt'], implode(',', $kinds));
        }
    }
    $n = q("UPDATE cl_task SET $col=?, stage=?, state=? WHERE id=? AND stage=?", [$now, $next, $act === 'issues' ? 'done' : 'doing', $id, $act])->rowCount();   // deux envois à la fois : un seul passe
    if (!$n) return [null, 'order'];
    app_rev_bump();
    return [cl_task_view(cl_task_row($id), cl_apts()), ''];
}
/** Direction : crée un ménage (appartement + jour + horaires + personne). */
function cl_task_create(array $by, string $apt, string $day, string $from, string $to, int $uid): string {
    ensure_clean_schema();
    if (!isset(cl_apts()[$apt])) return 'apt';
    if (!cl_day_ok($day) || !cl_time_ok($from) || !cl_time_ok($to) || $to <= $from) return 'time';
    if ($uid && !q("SELECT 1 FROM cal_users WHERE id=? AND role='clean' AND active=1", [$uid])->fetch()) return 'who';
    q('INSERT INTO cl_task (apt,day,t_from,t_to,uid,state,stage,by_user,created_at) VALUES (?,?,?,?,?,?,?,?,?)', [$apt, $day, $from, $to, $uid, 'todo', 'out', (string)($by['username'] ?? ''), cl_now()]);
    $nid = (int)db()->lastInsertId();
    audit('menage_cree', $by, 'cl_task', $apt, $day);
    if ($uid) cl_notify_assign($nid, $uid);
    app_rev_bump();
    return '';
}
/** Avise la personne de ménage (notification de la app y mensaje privado): solo apartamento, día y horas, nunca clientes. */
function cl_notify_assign(int $taskId, int $uid): void {
    $t = cl_task_row($taskId); $u = $uid ? q("SELECT * FROM cal_users WHERE id=? AND role='clean' AND active=1", [$uid])->fetch() : null;
    if (!$t || !$u) return;
    $a = cl_apts()[$t['apt']] ?? ['name' => $t['apt'], 'res' => ''];
    $l = app_lang_of($u); $when = $t['day'] . ' ' . $t['t_from'] . '–' . $t['t_to'];
    $ti = ['fr' => 'Nouveau ménage', 'en' => 'New cleaning', 'es' => 'Nueva limpieza', 'ar' => 'تنظيف جديد'][$l] ?? 'Nouveau ménage';
    app_notify((int)$u['id'], 'clean', $ti, trim($a['res'] . ' · ' . $a['name'] . ' · ' . $when, ' ·'), '', 'clean:' . $taskId . ':' . $uid, '');
}
/** Propose un ménage pour chaque départ des 7 jours à venir qui n'en a pas encore (sans personne assignée). */
function cl_plan(array $by, int $days = 7): int {
    ensure_clean_schema(); $today = today_ma(); $end = date('Y-m-d', strtotime($today . " +$days days")); $n = 0;
    foreach (array_keys(cl_apts()) as $k) foreach (cl_stays($k, $today) as [$a, $b]) {
        if ($b < $today || $b > $end) continue;
        if (q("SELECT 1 FROM cl_task WHERE apt=? AND day=? AND state<>'void'", [$k, $b])->fetch()) continue;
        if (!cl_task_create($by, $k, $b, '11:30', '14:30', 0)) $n++;
    }
    return $n;
}

/* ---------- API de la personne de ménage (routeur de l'application) ---------- */
/** Liste blanche : une personne de ménage n'atteint QUE ces adresses. Tout le reste de l'application lui répond 403 avant d'être lu. */
const CL_API_OK = ['day', 'sync', 'lang', 'logout', 'vapid', 'push', 'push/off', 'profile', 'clean/act', 'poli/role'];   // poli/role: solo responde en el entorno de pruebas y solo al usuario de prueba (el routeur lo comprueba)
function clean_api(array $au, string $api, string $method, array $in, callable $okDay): void {
    if (!in_array($api, CL_API_OK, true)) json_out(['error' => 'forbidden'], 403);
    if ($api === 'logout' || $api === 'lang' || $api === 'vapid' || $api === 'push' || $api === 'push/off' || $api === 'poli/role') return;   // gérés par le routeur commun (ne touchent que cette personne)
    if ($api === 'profile') json_out(['ok' => true]);
    if ($api === 'day') { $d = (string)($_GET['d'] ?? today_ma()); if (!$okDay($d)) json_out(['error' => 'date'], 400); json_out(clean_day_payload($au, $d)); }
    if ($api === 'sync') json_out(['v' => substr(md5(json_encode(q('SELECT id,state,stage,uid,day FROM cl_task WHERE uid=? ORDER BY id', [$au['id']])->fetchAll()) . (string)nt_meta_get('app_rev')), 0, 12), 'chat' => 0]);
    if ($api === 'clean/act' && $method === 'POST') {
        [$v, $e] = clean_act($au, (int)($in['id'] ?? 0), (string)($in['act'] ?? ''), $in);
        $v ? json_out(['ok' => true, 'task' => $v]) : json_out(['error' => $e], $e === 'forbidden' || $e === 'notmine' ? 403 : 409);
    }
    json_out(['error' => 'unknown'], 404);
}

/** Simulacro (SOLO entorno de pruebas, con el usuario «poli»): si no le quedan tres limpiezas abiertas hoy, crea las que faltan con apartamentos reales del catálogo. */
function cl_demo_seed(int $uid): void {
    if (!function_exists('essai_env') || !essai_env()) return;
    ensure_clean_schema(); $today = today_ma(); $keys = array_keys(cl_apts());
    $open = (int)q("SELECT COUNT(*) c FROM cl_task WHERE uid=? AND day=? AND state IN ('todo','doing')", [$uid, $today])->fetch()['c'];
    $slots = [['09:00', '11:30'], ['12:00', '14:30'], ['15:00', '17:30']];
    for ($i = $open; $i < 3 && $keys; $i++) {
        $k = $keys[$i % count($keys)]; if (!q('SELECT 1 FROM cl_apt WHERE apt=?', [$k])->fetch()) q('INSERT INTO cl_apt (apt,eq,access,note,updated_at,updated_by) VALUES (?,?,?,?,?,?)', [$k, json_encode(['ac', 'wifi', 'tv']), 'Boîte à clé (essai)', '', cl_now(), 'demo']);
        cl_task_create(['username' => 'demo'], $k, $today, $slots[$i][0], $slots[$i][1], $uid);
    }
}
