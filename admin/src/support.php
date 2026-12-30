<?php
declare(strict_types=1);
/* Soutien technique : compte admin en lecture seule limité à certaines sections. Chargé par views.php (le menu en dépend). */
const SUP_SECTIONS = ['resa' => 'Réservations et clients', 'stats' => 'Statistiques', 'contenu' => 'Contenu du site', 'promos' => 'Codes promo', 'factures' => 'Factures', 'calendriers' => 'Calendrier et synchronisation', 'telegram' => 'Avis Telegram', 'paiement' => 'Moyens de paiement', 'trash' => 'Corbeille'];
/** Section d'une adresse. '' = toujours permise (compte, déconnexion). Tout ce qui n'est pas listé ici est réservé aux comptes sans restriction (voir sup_gate). */
function sup_section_of(string $path): string {
    static $map = ['/' => 'resa', '/reservations' => 'resa', '/clients' => 'resa', '/stats' => 'stats', '/contenu' => 'contenu', '/chauffeur' => 'contenu', '/location' => 'contenu', '/a-venir' => '#team', '/taches' => '#team', '/api/tasks' => '#team', '/suivi' => '#dir', '/prix' => '#dir', '/sur-mesure' => '#dir', '/aujourdhui' => '#dir', '/appartements' => '#dir', '/encaissements' => '#dir', '/notifications' => '#owner', '/ads' => '#dir', '/avis-clients' => '#dir', '/api' => 'contenu', '/promos' => 'promos', '/modifications' => 'resa', '/reservations-externes' => 'resa', '/ambassadeurs' => 'promos', '/bureaucratie' => 'factures',
        '/calendriers' => 'calendriers', '/synchronisation' => 'calendriers', '/telegram' => 'telegram', '/moyens-paiement' => 'paiement', '/trash' => 'trash', '/account' => '', '/logout' => '', '/recherche' => '', '/users' => '#owner', '/log' => '#owner'];
    if ($path === '/') return 'resa';
    foreach ($map as $k => $sec) if ($k !== '/' && ($path === $k || str_starts_with($path, $k . '/') || str_starts_with($path, $k . '.'))) return $sec;
    return '#owner';
}
/** Sections visibles pour ce compte ; null = tout (propriétaire, gestionnaire, ou ancien compte lecture seule sans choix). */
function sup_scope(array $u): ?array {
    if (($u['role'] ?? '') !== 'viewer') return null;
    $sc = $u['scope'] ?? null;
    if ($sc === null || $sc === '') return null;
    return array_values(array_filter(array_map('trim', explode(',', (string)$sc)), fn($x) => isset(SUP_SECTIONS[$x])));
}
function sup_allows(array $u, string $section): bool {
    if ($section === '') return true;
    if ($section === '#owner') return ($u['role'] ?? '') === 'owner';
    if ($section === '#dir') return in_array($u['role'] ?? '', ['owner', 'manager', 'gestion'], true);   // dossiers des services : manifestes, montants, pourboires
    $sc = sup_scope($u);   // '#team' : travail interne, jamais pour un compte limité à des sections
    return $sc === null || in_array($section, $sc, true);
}
/** Clé du jeton de connexion directe dans `meta` : la colonne k est un VARCHAR(40), la clé doit y tenir EXACTEMENT (sinon MySQL la tronque et le jeton n'est jamais retrouvé). */
function sso_key(string $prefix, string $t): string { return $prefix . substr(hash('sha256', $t), 0, 32); }
/** Accès application d'une réceptionniste (« <utilisateur>.app ») : mot de passe géré par le propriétaire. */
function rcp_locked_cal(array $c): bool {
    $un = (string)($c['username'] ?? ''); if (!str_ends_with($un, '.app')) return false;
    $r = q('SELECT role FROM users WHERE username=?', [substr($un, 0, -4)])->fetch();
    return $r && $r['role'] !== 'owner';   // si le propriétaire change ensuite son rôle, l'accès application ne devient pas « direction » pour autant
}
/** L'accès application d'une réceptionniste suit son compte : désactivé dans l'administration, il l'est partout, tout de suite. */
function rcp_pair_off(array $c): bool {
    $un = (string)($c['username'] ?? ''); if (!str_ends_with($un, '.app')) return false;
    $r = q('SELECT role, active FROM users WHERE username=?', [substr($un, 0, -4)])->fetch();
    return $r && (!(int)$r['active'] || !in_array($r['role'], ['reception', 'owner'], true));
}
/** Accueil de la réception : trois grandes entrées. */
function rcp_home(array $u): never {
    $c = fn($href, $t, $d) => '<a class="sv-tm-role-card" href="' . $href . '"><b>' . h($t) . '</b><span>' . h($d) . '</span></a>';
    shell($u, 'home', 'Accueil', '<h1>Bonjour ' . h(trim((string)$u['name']) !== '' ? (string)$u['name'] : (string)$u['username']) . '</h1><div class="sv-tm-roles">'
        . $c('/trajets', 'Trajets et alertes', 'Calendrier des trajets, attribuer les chauffeurs, voir les retards et les prochains départs.')
        . $c('/contenu', 'Logements', 'Ajouter ou modifier un logement : textes, prix, photos, calendriers.') . '</div>');
}
/** Entrée dans l'application (calendrier, attribution, alertes, position des chauffeurs) sans second mot de passe : accès <utilisateur>.app lié à ce compte. */
function rcp_trajets(array $u): never {
    ensure_app_schema();
    $au = q("SELECT * FROM cal_users WHERE username=? AND active=1 AND role='boss'", [$u['username'] . '.app'])->fetch();
    if (!$au) shell($u, '', 'Trajets', '<h1>Trajets et alertes</h1><p>Aucun accès application n\'est lié à ce compte. Demandez au propriétaire de la recréer dans Équipe.</p>');
    $t = bin2hex(random_bytes(24));
    nt_meta_set(sso_key('sso:', $t), $au['id'] . '|' . (time() + 60));
    header('Location: ' . tc_base() . '/app/sso?t=' . $t, true, 302); exit;
}
/** Réception : compte limité aux logements (contenu > Logements, Calendriers, Prix) ; tout le reste est fermé par le serveur. */
/** Options que le propriétaire peut allumer pour une réceptionniste (éteintes par défaut) : lecture seule. */
const RCP_FEATURES = ['resa' => 'Réservations et clients (lecture seule)', 'stats' => 'Statistiques (lecture seule)'];
function rcp_features(array $u): array {
    return array_values(array_filter(array_map('trim', explode(',', (string)($u['scope'] ?? ''))), fn($x) => isset(RCP_FEATURES[$x])));
}
function rcp_feature_ok(array $u, string $path, string $method = 'GET'): bool {
    $f = rcp_features($u); if ($method !== 'GET') return false;
    if (in_array('resa', $f, true) && (preg_match('#^/reservations/SV-[A-Z0-9]{7}(/contrat\.pdf)?$#', $path) || in_array($path, ['/reservations', '/clients'], true))) return true;
    if (in_array('stats', $f, true) && in_array($path, ['/stats', '/stats/data'], true)) return true;
    return false;
}
function rcp_page(array $u, string $path): bool {
    if (($u['role'] ?? '') !== 'reception') return true;
    return in_array($path, ['/', '/contenu', '/account', '/logout', '/trajets', '/reservations-externes', '/recherche'], true) || rcp_feature_ok($u, $path);
}
function rcp_api_ok(string $path, string $method): bool {
    if (preg_match('#^/api/doc/(acc|cal|px)/(?!x-)[a-z0-9_-]{1,64}$#i', $path, $m)) return !($method === 'DELETE' && strtolower($m[1]) === 'acc');
    if ($path === '/api/lieux') return $method === 'GET';
    return (bool)preg_match('#^/api/(ical/(sync|block|unblock|import)|upload|media/delete|geo/resolve)$#', $path);
}
function rcp_gate(array $u, string $path, string $method): void {
    if (($u['role'] ?? '') !== 'reception') return;
    if ($path === '/') rcp_home($u);
    if (str_starts_with($path, '/passkey/')) return;
    if ($path === '/trajets') rcp_trajets($u);
    if (str_starts_with($path, '/api/')) { if (rcp_api_ok($path, $method)) return; json_out(['error' => 'forbidden'], 403); }
    if (rcp_page($u, $path) && ($path === '/' || !preg_match('#^/(reservations(?!-externes)|clients|stats)#', $path) || rcp_feature_ok($u, $path, $method))) return;
    http_response_code(403);
    shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Votre compte n\'a pas accès à cette section.</p>');
}
/** Barrière serveur : un compte de soutien ne lit rien hors de ses sections (pages, exports CSV, API, recherche). */
function sup_gate(array $u, string $path): void {
    if (sup_scope($u) === null) return;
    $sec = sup_section_of($path);
    if (sup_allows($u, $sec)) return;
    if ($path === '/') { foreach (['/reservations' => 'resa', '/stats' => 'stats', '/contenu' => 'contenu', '/promos' => 'promos', '/bureaucratie' => 'factures', '/calendriers' => 'calendriers', '/telegram' => 'telegram', '/moyens-paiement' => 'paiement', '/trash' => 'trash'] as $h => $k) if (sup_allows($u, $k)) { header('Location: ' . $h, true, 302); exit; } header('Location: /account', true, 302); exit; }
    if (str_starts_with($path, '/api/')) json_out(['error' => 'forbidden'], 403);
    http_response_code(403);
    shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Votre compte n\'a pas accès à cette section.</p>');
}


/* ---------- Gestion (30-déc, Khadija et Yassine) : même logique que la réception, fermé par défaut ----------
   Ils ouvrent seulement : réservations (lecture, note interne, attribuer un chauffeur), ce qui reste à payer, factures (voir, télécharger),
   véhicules (lecture), appartements (état, problèmes), calendrier (attribuer), Guesser. Tout le reste est refusé par le serveur : comptes, argent encaissé,
   remboursements, avoirs, exports, statistiques, publicité, promos, contenu, recherche globale. */
function gst_page(array $u, string $path, string $method = 'GET'): bool {
    if (($u['role'] ?? '') !== 'gestion') return true;
    static $get = ['/', '/aujourdhui', '/reservations', '/encaissements', '/encaissements/payzone', '/encaissements/hors-payzone', '/bureaucratie', '/bureaucratie/factures', '/vehicules', '/appartements', '/appartements/fiche',
        '/guesser', '/guesser/data', '/prix', '/calendriers', '/calendriers/cal.json', '/calendriers/occ.json', '/calendriers/ver.json', '/calendriers/next.json', '/account', '/logout'];
    if ($method === 'GET') return in_array($path, $get, true) || (bool)preg_match('#^/reservations/SV-[A-Z0-9]{7}$#', $path) || (bool)preg_match('#^/bureaucratie/facture/(?:TEST-)?[A-Z]+-\d{4}-\d{3,9}(?:\.pdf)?$#', $path);
    if ($method !== 'POST') return false;
    $do = (string)($_POST['do'] ?? '');
    if (preg_match('#^/reservations/SV-[A-Z0-9]{7}$#', $path)) return $do === 'note';
    if (preg_match('#^/reservations/SV-[A-Z0-9]{7}/chauffeur$#', $path)) return true;
    if ($path === '/prix') return in_array($do, ['price', 'pause', 'resume'], true);
    if ($path === '/calendriers/assign' || $path === '/guesser/event' || $path === '/account') return true;
    if ($path === '/appartements/fiche') return in_array($do, ['solve', 'task', 'block', 'mark_ready', 'mark_clean', 'issue'], true);
    if ($path === '/appartements/tache') return in_array($do, ['assign', 'void'], true);
    return false;
}
function gst_home(array $u): never {
    $c = fn($href, $t, $d) => '<a class="sv-tm-role-card" href="' . $href . '"><b>' . h($t) . '</b><span>' . h($d) . '</span></a>';
    shell($u, 'home', 'Accueil', '<h1>Bonjour ' . h(trim((string)$u['name']) !== '' ? (string)$u['name'] : (string)$u['username']) . '</h1><div class="sv-tm-roles">'
        . $c('/aujourdhui', 'Aujourd\'hui', 'Tous les services du jour : à venir, en cours, terminés, et le chauffeur de chacun.')
        . $c('/reservations', 'Réservations', 'Les nouvelles réservations, ce qui reste à payer, le chauffeur à attribuer.')
        . $c('/encaissements', 'À encaisser', 'Ce que chaque client doit encore payer.')
        . $c('/bureaucratie/factures', 'Factures', 'Voir et télécharger les factures.')
        . $c('/calendriers', 'Calendrier', 'Les services du jour et les chauffeurs.')
        . $c('/appartements', 'Appartements', 'Propre, prêt, à nettoyer, problèmes.')
        . $c('/vehicules', 'Véhicules', 'L\'état de chaque voiture.')
        . $c('/prix', 'Prix et pauses', 'Ajuster un prix dans la fourchette permise, mettre une excursion en pause.')
        . $c('/guesser', 'Guesser', 'L\'affluence touristique, jour par jour.') . '</div>');
}
function gst_gate(array $u, string $path, string $method): void {
    if (($u['role'] ?? '') !== 'gestion') return;
    if (str_starts_with($path, '/passkey/')) return;
    if ($path === '/' && $method === 'GET') gst_home($u);
    if ($path === '/aujourdhui' && $method === 'GET') gst_today($u);
    if (gst_page($u, $path, $method)) return;
    if (str_starts_with($path, '/api/') || str_ends_with($path, '.json') || $method !== 'GET') json_out(['error' => 'forbidden'], 403);
    http_response_code(403);
    shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Votre compte n\'a pas accès à cette section.</p>');
}

/** « Aujourd'hui » pour la gestion : tous les services du jour, à venir, en cours, terminés. Aucun montant ni contact : le nom du client, l'itinéraire, le chauffeur. */
function gst_today(array $u): never {
    ensure_tc_schema(); ensure_app_schema();
    $day = today_ma(); $cols = ['todo' => 'À venir', 'doing' => 'En cours', 'done' => 'Terminés']; $by = ['todo' => [], 'doing' => [], 'done' => []];
    foreach (app_services($day) as $s) $by[$s['state'] ?? 'todo'][] = $s;
    foreach ($by as &$l) usort($l, fn($a, $b) => strcmp((string)($a['time'] ?? ''), (string)($b['time'] ?? ''))); unset($l);
    $kind = ['acc' => 'Logement', 'exc' => 'Excursion', 'tr' => 'Trajet', 'transfer' => 'Trajet', 'chauf' => 'Chauffeur privé', 'rent' => 'Location'];
    $o = '<style>.gt{display:grid;gap:10px}.gt h2{margin:18px 0 6px;font-size:18px}.gt .c{border:1px solid var(--line,#e2d9cc);background:var(--surface,#fffaf0);border-radius:14px;padding:12px 14px;display:block;color:inherit;text-decoration:none}.gt .c b{display:block}.gt .c small{display:block;color:var(--mute,#6b6256)}.gt .c span{display:block;margin-top:4px}.gt .w{font-weight:600}.gt .n{color:#9a2d12}</style><h1>Aujourd\'hui</h1><p class="hint">' . h(date('d/m/Y', strtotime($day))) . ' · touchez un service pour attribuer le chauffeur.</p><div class="gt">';
    foreach ($cols as $st => $title) {
        $o .= '<h2>' . h($title) . ' (' . count($by[$st]) . ')</h2>';
        if (!$by[$st]) { $o .= '<p class="hint">Aucun.</p>'; continue; }
        foreach ($by[$st] as $s) {
            $ref = substr((string)($s['ref'] ?? $s['id'] ?? ''), 0, 10); $href = preg_match('/^SV-[A-Z0-9]{7}$/', $ref) ? '/reservations/' . $ref : '/calendriers';
            $who = trim((string)($s['who'] ?? '')); $route = trim((string)($s['from'] ?? '')) !== '' ? trim((string)$s['from']) . ' → ' . trim((string)($s['to'] ?? '')) : trim((string)($s['label'] ?? ''));
            $o .= '<a class="c" href="' . h($href) . '"><b>' . h(($s['time'] ?? '') !== '' ? $s['time'] . ' · ' : '') . h($kind[$s['type'] ?? ''] ?? 'Service') . ' · ' . h(trim((string)($s['client'] ?? ''))) . '</b><small>' . h($route) . (!empty($s['pax']) ? ' · ' . (int)$s['pax'] . ' pers.' : '') . '</small>'
                . '<span class="' . ($who === '' ? 'n' : 'w') . '">' . ($who === '' ? 'Chauffeur à attribuer' : h($who)) . '</span></a>';
        }
    }
    shell($u, 'today', 'Aujourd\'hui', $o . '</div>');
}
