<?php
declare(strict_types=1);
/* Guesser : « Magic Score » de 1 à 10 par jour (afflux de touristes à Marrakech). Réservé à la direction (propriétaire).
   Phase 1, sans clé ni coût : saison historique (estimation), vacances et fêtes déjà chargées pour les prix (règles 'sg'),
   événements saisis à la main, et nos propres réservations payées (réelles, jamais les tests).
   Les vols, trains, météo et trafic viendront ensuite, par le serveur et avec des clés mises dans ~/sabor-private (jamais dans le navigateur ni le dépôt). */

const GS_SEASON = [5, 6, 7, 8, 7, 5, 6, 6, 7, 9, 6, 7];   // janvier..décembre : profil type, à affiner avec l'historique réel

function gs_allowed(array $u): bool { return ($u['role'] ?? '') === 'owner'; }

function gs_ensure(): void {
    static $done = false; if ($done) return; $done = true;
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    try { db()->exec("CREATE TABLE IF NOT EXISTS gs_events (id $ai, d1 VARCHAR(10) NOT NULL, d2 VARCHAR(10) NOT NULL, title VARCHAR(80) NOT NULL, boost TINYINT NOT NULL DEFAULT 2, created_by VARCHAR(40) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL)$eng"); } catch (Throwable $e) {}
}
function gs_events(): array { gs_ensure(); return q('SELECT id,d1,d2,title,boost FROM gs_events ORDER BY d1')->fetchAll(); }

/** Réservations réelles et payées par jour de service (transferts : aussi par heure). */
function gs_own(string $a, string $b): array {
    ensure_booking_schema();
    $o = [];
    foreach (q("SELECT starts_on,kind,details FROM bookings WHERE status='paid' AND starts_on>=? AND starts_on<=? AND " . sql_real(), [$a, $b])->fetchAll() as $r) {
        $d = (string)$r['starts_on']; $o[$d]['n'] = ($o[$d]['n'] ?? 0) + 1;
        if ($r['kind'] === 'transfer') { $t = (string)((json_decode((string)$r['details'], true) ?: [])['time'] ?? ''); if (preg_match('/^(\d{1,2}):/', $t, $m)) $o[$d]['h'][(int)$m[1]] = ($o[$d]['h'][(int)$m[1]] ?? 0) + 1; }
    }
    return $o;
}

/** Notes brutes puis rang 1..10 (le 1 = jour le plus calme de la fenêtre, le 10 = le plus chargé). */
function gs_days(string $from, int $n = 365): array {
    $rules = sg_rules(); $ev = gs_events(); $own = gs_own($from, ics_add_days($from, $n));
    $raw = []; $why = [];
    for ($i = 0, $d = $from; $i < $n; $i++, $d = ics_add_days($d, 1)) {
        $x = GS_SEASON[(int)substr($d, 5, 2) - 1] + (((int)date('N', strtotime($d))) >= 5 ? .6 : 0); $w = [];
        if ($s = px_surge($rules, $d)) { $x += min(2.5, $s['pct'] / 30 * 1.5); $w[] = 'vac'; }
        foreach ($ev as $e) if ($d >= $e['d1'] && $d <= $e['d2']) { $x += (int)$e['boost']; $w[] = 'ev'; }
        if (!empty($own[$d]['n'])) { $x += min(2, $own[$d]['n'] * .25); $w[] = 'own'; }
        $raw[$d] = $x; $why[$d] = $w;
    }
    $s = array_values($raw); sort($s); $c = count($s); $out = [];
    foreach ($raw as $d => $x) {
        $lo = 0; foreach ($s as $k => $v) if ($v < $x) $lo = $k + 1;   // rang du premier égal
        $out[] = ['d' => $d, 's' => max(1, min(10, (int)ceil(($c > 1 ? $lo / ($c - 1) : .5) * 9 + 1 - 1e-9))), 'w' => $why[$d], 'o' => $own[$d]['n'] ?? 0];
    }
    return $out;
}

function gs_data(): array {
    $today = gmdate('Y-m-d', time() + 3600); $tom = ics_add_days($today, 1);
    $days = gs_days($today); $own = gs_own($tom, $tom)[$tom] ?? [];
    return ['today' => $today, 'tomorrow' => $tom, 'days' => $days, 'hours' => array_map(fn($h) => (int)($own['h'][$h] ?? 0), range(0, 23)), 'events' => gs_events(),
            'sources' => ['season' => 'estimation', 'vac' => 'réel', 'ev' => 'manuel', 'own' => 'réel', 'flights' => 'non connecté', 'rail' => 'non connecté', 'weather' => 'non connecté', 'traffic' => 'non connecté']];
}

function gs_route(array $u, string $path, string $method): never {
    if (!gs_allowed($u)) { http_response_code(403); header('Content-Type: text/plain; charset=utf-8'); echo 'forbidden'; exit; }
    gs_ensure();
    if ($path === '/guesser/data') json_out(gs_data());
    if ($path === '/guesser/event' && $method === 'POST') {
        if (!pr_csrf_ok()) pr_redirect('/guesser', null, 'Session expirée : rechargez la page.');
        if (($_POST['do'] ?? '') === 'del') { q('DELETE FROM gs_events WHERE id=?', [(int)($_POST['id'] ?? 0)]); audit('guesser_event_del', $u, 'guesser', (string)(int)($_POST['id'] ?? 0)); pr_redirect('/guesser#events', 'Événement supprimé.'); }
        $ok = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4));
        $a = $_POST['d1'] ?? ''; $b = ($_POST['d2'] ?? '') ?: $a; $t = mb_substr(trim(strip_tags((string)($_POST['title'] ?? ''))), 0, 80); $bo = max(1, min(4, (int)($_POST['boost'] ?? 2)));
        if (!$ok($a) || !$ok($b) || $b < $a || $t === '') pr_redirect('/guesser#events', null, 'Dates ou titre invalides.');
        q('INSERT INTO gs_events (d1,d2,title,boost,created_by,created_at) VALUES (?,?,?,?,?,?)', [$a, $b, $t, $bo, $u['username'], gmdate('Y-m-d H:i:s')]);
        audit('guesser_event_add', $u, 'guesser', '', "$t $a→$b +$bo");
        pr_redirect('/guesser#events', 'Événement ajouté.');
    }
    if ($path !== '/guesser') { http_response_code(404); shell($u, 'guesser', 'Introuvable', '<h1>Page introuvable</h1>'); }
    gs_page($u);
}

function gs_page(array $u): never {
    $d = gs_data(); $ev = '';
    foreach ($d['events'] as $e) $ev .= '<tr><td>' . h($e['d1'] . ($e['d2'] !== $e['d1'] ? ' → ' . $e['d2'] : '')) . '</td><td>' . h($e['title']) . '</td><td>+' . (int)$e['boost'] . '</td><td><form method="post" action="/guesser/event"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="del"><input type="hidden" name="id" value="' . (int)$e['id'] . '"><button class="sv-btn ghost">Supprimer</button></form></td></tr>';
    $inner = '<h1>Guesser</h1><p class="hint">Afflux de touristes attendu à Marrakech, de 1 (jour calme) à 10 (jour le plus chargé). Réservé à la direction.</p>'
      . '<div class="sv-card flat"><b>Sources</b> · saison : estimation · vacances et fêtes : réel · événements : saisis à la main · nos réservations payées : réel · vols, trains, météo, trafic : pas encore connectés. Les jours lointains restent des estimations.</div>'
      . '<div class="sv-card flat"><h2>Demain <span id="gs-tm"></span></h2><div id="gs-k"></div><svg id="gs-h" viewBox="0 0 720 200" style="width:100%"></svg><p class="hint">Barres : transferts réels déjà payés, par heure. Les courbes aéroport, gare et ville arriveront avec les vols et les trains.</p></div>'
      . '<div class="sv-card flat"><h2>L\'année</h2><div id="gs-y" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px"></div><p class="hint" id="gs-t">Touchez un jour.</p></div>'
      . '<div class="sv-card flat" id="events"><h2>Événements</h2><table class="sv-t"><tr><th>Dates</th><th>Titre</th><th>Poids</th><th></th></tr>' . ($ev ?: '<tr><td colspan="4">Aucun.</td></tr>') . '</table>'
      . '<form method="post" action="/guesser/event"><input type="hidden" name="csrf" value="' . h(csrf()) . '">' . field('Du', 'd1', 'date', 'required') . field('Au (facultatif)', 'd2', 'date') . field('Titre (marathon, festival…)', 'title', 'text', 'maxlength="80" required') . field('Poids de 1 à 4', 'boost', 'number', 'min="1" max="4" value="2"') . '<button class="sv-btn">Ajouter</button></form></div>'
      . '<script src="/assets/guesser.js?v=' . av('guesser.js') . '"></script>';
    shell($u, 'guesser', 'Guesser', $inner);
}
