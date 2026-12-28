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

/** Où commence un transfert : aéroport, gare ou ville (d'après les coordonnées et le nom du point de départ). */
function gs_place(array $f): string {
    if (isset($f['lat'], $f['lng']) && near_airport((float)$f['lat'], (float)$f['lng'])) return 'air';
    return preg_match('/\b(gare|station|oncf)\b/i', (string)($f['name'] ?? '')) ? 'rail' : 'city';
}
/** Réservations réelles et payées par jour de service ; pour les transferts, aussi par heure et par lieu de prise en charge. */
function gs_own(string $a, string $b): array {
    ensure_booking_schema();
    $o = [];
    foreach (q("SELECT starts_on,kind,details FROM bookings WHERE status='paid' AND starts_on>=? AND starts_on<=? AND " . sql_real(), [$a, $b])->fetchAll() as $r) {
        $d = (string)$r['starts_on']; $o[$d]['n'] = ($o[$d]['n'] ?? 0) + 1;
        if ($r['kind'] !== 'transfer') continue;
        $x = json_decode((string)$r['details'], true) ?: [];
        if (!preg_match('/^(\d{1,2}):/', (string)($x['time'] ?? ''), $m) || (int)$m[1] > 23) continue;
        $k = gs_place((array)($x['from'] ?? [])); $o[$d]['h'][$k][(int)$m[1]] = ($o[$d]['h'][$k][(int)$m[1]] ?? 0) + 1;
    }
    return $o;
}

/** Notes brutes puis rang 1..10 (le 1 = jour le plus calme de la fenêtre, le 10 = le plus chargé). 'why' : ce qui pousse la note, avec son nom. */
function gs_days(string $from, int $n = 365): array {
    $rules = array_map(fn($r) => is_array($r) ? ['from' => ''] + $r : $r, sg_rules());   // les vacances comptent ici dès maintenant, même si la hausse de prix ne démarre que plus tard
    $rules = array_values(array_filter($rules, fn($r) => is_array($r) && ($r['k'] ?? '') !== 'ete'));   // l'été est déjà dans le profil de saison
    $ev = gs_events(); $own = gs_own($from, ics_add_days($from, $n));
    $raw = []; $why = [];
    for ($i = 0, $d = $from; $i < $n; $i++, $d = ics_add_days($d, 1)) {
        $x = GS_SEASON[(int)substr($d, 5, 2) - 1] + (((int)date('N', strtotime($d))) >= 5 ? .6 : 0); $w = [];
        if ($s = px_surge($rules, $d)) { $x += min(2.5, $s['pct'] / 30 * 1.5); $w[] = ['k' => 'vac', 'n' => (string)$s['n']]; }
        foreach ($ev as $e) if ($d >= $e['d1'] && $d <= $e['d2']) { $x += (int)$e['boost']; $w[] = ['k' => 'ev', 'n' => (string)$e['title']]; }
        if (!empty($own[$d]['n'])) { $x += min(2, $own[$d]['n'] * .25); $w[] = ['k' => 'own', 'n' => (string)$own[$d]['n']]; }
        $raw[$d] = $x; $why[$d] = $w;
    }
    $s = array_values($raw); sort($s); $c = count($s); $out = [];
    foreach ($raw as $d => $x) {
        $lo = 0; foreach ($s as $k => $v) if ($v < $x) $lo = $k + 1;   // rang du premier égal
        $out[] = ['d' => $d, 's' => max(1, min(10, (int)ceil(($c > 1 ? $lo / ($c - 1) : .5) * 9 + 1 - 1e-9))), 'w' => $why[$d]];
    }
    return $out;
}

/** Courbes d'exemple, UNIQUEMENT dans l'environnement d'essai et quand demain n'a aucun transfert : pour voir l'écran rempli. Toujours marquées « Exemple ». */
function gs_demo_hours(): array {
    $g = fn(float $h, float $c, float $w, float $a) => $a * exp(-(($h - $c) ** 2) / (2 * $w * $w));
    $o = ['air' => [], 'rail' => [], 'city' => []];
    for ($h = 0; $h < 24; $h++) {
        $o['air'][] = (int)round($g($h, 9, 1.6, 6) + $g($h, 14, 1.4, 9) + $g($h, 17.5, 1.3, 7) + $g($h, 22, 1.5, 10));
        $o['rail'][] = (int)round($g($h, 8.5, 1.2, 4) + $g($h, 13, 1.5, 3) + $g($h, 19, 1.4, 5));
        $o['city'][] = (int)round($g($h, 11, 2, 5) + $g($h, 16.5, 2.4, 6) + $g($h, 21, 1.5, 4));
    }
    return $o;
}

function gs_data(): array {
    $today = app_now()->format('Y-m-d'); $tom = ics_add_days($today, 1);
    $own = gs_own($tom, $tom)[$tom] ?? []; $hours = [];
    foreach (['air', 'rail', 'city'] as $k) $hours[$k] = array_map(fn($h) => (int)($own['h'][$k][$h] ?? 0), range(0, 23));
    $demo = essai_env() && !array_sum(array_map('array_sum', $hours));
    return ['today' => $today, 'tomorrow' => $tom, 'days' => gs_days($today), 'hours' => $demo ? gs_demo_hours() : $hours, 'demo' => $demo, 'events' => gs_events(),
            'sources' => [['k' => 'vac', 'on' => true], ['k' => 'own', 'on' => true], ['k' => 'ev', 'on' => true], ['k' => 'season', 'on' => true, 'est' => true],
                          ['k' => 'flights', 'on' => false], ['k' => 'rail', 'on' => false], ['k' => 'weather', 'on' => false], ['k' => 'traffic', 'on' => false]]];
}

function gs_route(array $u, string $path, string $method): never {
    if (!gs_allowed($u)) { http_response_code(403); header('Content-Type: text/plain; charset=utf-8'); echo 'forbidden'; exit; }
    gs_ensure();
    if ($path === '/guesser/data') json_out(gs_data());
    if ($path === '/guesser/event' && $method === 'POST') {
        if (!pr_csrf_ok()) pr_redirect('/guesser#evenements', null, 'Session expirée : rechargez la page.');
        if (($_POST['do'] ?? '') === 'del') { q('DELETE FROM gs_events WHERE id=?', [(int)($_POST['id'] ?? 0)]); audit('guesser_event_del', $u, 'guesser', (string)(int)($_POST['id'] ?? 0)); pr_redirect('/guesser#evenements', 'Événement supprimé.'); }
        $ok = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4));
        $a = $_POST['d1'] ?? ''; $b = ($_POST['d2'] ?? '') ?: $a; $t = mb_substr(trim(strip_tags((string)($_POST['title'] ?? ''))), 0, 80); $bo = max(1, min(4, (int)($_POST['boost'] ?? 2)));
        if (!$ok($a) || !$ok($b) || $b < $a || $t === '') pr_redirect('/guesser#evenements', null, 'Dates ou titre invalides.');
        q('INSERT INTO gs_events (d1,d2,title,boost,created_by,created_at) VALUES (?,?,?,?,?,?)', [$a, $b, $t, $bo, $u['username'], gmdate('Y-m-d H:i:s')]);
        audit('guesser_event_add', $u, 'guesser', '', "$t $a→$b +$bo");
        pr_redirect('/guesser#evenements', 'Événement ajouté.');
    }
    if ($path !== '/guesser') { http_response_code(404); shell($u, 'guesser', 'Introuvable', '<h1>Page introuvable</h1>'); }
    gs_page($u);
}

function gs_page(array $u): never {
    $f = rs_flash_take(); $ev = ''; $fd = fn(string $d) => substr($d, 8, 2) . '/' . substr($d, 5, 2) . '/' . substr($d, 0, 4);
    foreach (gs_events() as $e) $ev .= '<li><div><b>' . h($e['title']) . '</b><span>' . h($fd($e['d1']) . ($e['d2'] !== $e['d1'] ? ' → ' . $fd($e['d2']) : '')) . ' · poids ' . (int)$e['boost'] . '</span></div>'
        . '<form method="post" action="/guesser/event"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="del"><input type="hidden" name="id" value="' . (int)$e['id'] . '"><button class="gs-x" aria-label="Supprimer">Supprimer</button></form></li>';
    $inner = '<link rel="stylesheet" href="/assets/guesser.css?v=' . av('guesser.css') . '"><div class="gs" id="gs">'
      . ($f['ok'] ? '<p class="gs-msg">' . h($f['ok']) . '</p>' : '') . ($f['err'] ? '<p class="gs-msg err">' . h($f['err']) . '</p>' : '')
      . '<section data-v="home"><header class="gs-top"><h1>Guesser</h1><span>Marrakech</span></header><div id="gs-hero" class="gs-lit"></div><nav id="gs-tiles" class="gs-tiles"></nav></section>'
      . '<section data-v="demain" hidden><a class="gs-back" href="#">Guesser</a><div id="gs-dm" class="gs-lit"></div></section>'
      . '<section data-v="calendrier" hidden><a class="gs-back" href="#">Guesser</a><div class="gs-lit"><h2>Calendrier</h2><div id="gs-day" class="gs-day"></div><div id="gs-y" class="gs-y"></div></div></section>'
      . '<section data-v="evenements" hidden><a class="gs-back" href="#">Guesser</a><div class="gs-lit"><h2>Événements</h2><p class="gs-sub">Marathon, festival, congrès, grève : ce que vous ajoutez ici pousse la note de ces jours.</p>'
      . '<ul class="gs-ev">' . ($ev ?: '<li class="none">Aucun événement pour le moment.</li>') . '</ul>'
      . '<form method="post" action="/guesser/event" class="gs-form"><input type="hidden" name="csrf" value="' . h(csrf()) . '">'
      . '<label><span>Titre</span><input name="title" maxlength="80" required placeholder="Marathon de Marrakech"></label>'
      . '<label><span>Du</span><input name="d1" type="date" required></label><label><span>Au</span><input name="d2" type="date"></label>'
      . '<label><span>Poids</span><select name="boost"><option value="1">Léger</option><option value="2" selected>Moyen</option><option value="3">Fort</option><option value="4">Très fort</option></select></label>'
      . '<button class="gs-btn">Ajouter</button></form></div></section>'
      . '<section data-v="sources" hidden><a class="gs-back" href="#">Guesser</a><div class="gs-lit"><h2>Sources</h2><p class="gs-sub">Ce qui entre dans la note aujourd\'hui, et ce qui reste à brancher. Plus la date est lointaine, plus la note est une estimation.</p><ul id="gs-src" class="gs-src"></ul></div></section>'
      . '</div><script src="/assets/guesser.js?v=' . av('guesser.js') . '"></script>';
    shell($u, 'guesser', 'Guesser', $inner);
}
