<?php
declare(strict_types=1);
/* Soutien technique : compte admin en lecture seule limité à certaines sections. Chargé par views.php (le menu en dépend). */
const SUP_SECTIONS = ['resa' => 'Réservations et clients', 'stats' => 'Statistiques', 'contenu' => 'Contenu du site', 'promos' => 'Codes promo', 'factures' => 'Factures', 'calendriers' => 'Calendrier et synchronisation', 'telegram' => 'Avis Telegram', 'paiement' => 'Moyens de paiement', 'trash' => 'Corbeille'];
/** Section d'une adresse. '' = toujours permise (compte, déconnexion). Tout ce qui n'est pas listé ici est réservé aux comptes sans restriction (voir sup_gate). */
function sup_section_of(string $path): string {
    static $map = ['/' => 'resa', '/reservations' => 'resa', '/clients' => 'resa', '/stats' => 'stats', '/contenu' => 'contenu', '/chauffeur' => 'contenu', '/location' => 'contenu', '/a-venir' => '#team', '/taches' => '#team', '/api/tasks' => '#team', '/suivi' => '#dir', '/prix' => '#dir', '/trajets-perso' => '#dir', '/sur-mesure' => '#dir', '/aujourdhui' => '#dir', '/accueil' => '#dir', '/appartements' => '#dir', '/partenaires' => '#dir', '/encaissements' => '#dir', '/notifications' => '#owner', '/ads' => '#dir', '/avis-clients' => '#dir', '/api' => 'contenu', '/promos' => 'promos', '/modifications' => 'resa', '/reservations-externes' => 'resa', '/ambassadeurs' => 'promos', '/bureaucratie' => 'factures',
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
    return $r && !in_array($r['role'], ['owner', 'gestion'], true);   // Gestion a son propre accès jumeau (twin_cal) : jamais l'onglet Admin ni le lien de la réception ; si le propriétaire change ensuite son rôle, l'accès application ne devient pas « direction » pour autant
}
/** L'accès application d'une réceptionniste suit son compte : désactivé dans l'administration, il l'est partout, tout de suite. */
function rcp_pair_off(array $c): bool {
    $un = (string)($c['username'] ?? ''); if (!str_ends_with($un, '.app')) return false;
    $r = q('SELECT role, active FROM users WHERE username=?', [substr($un, 0, -4)])->fetch();
    return $r && (!(int)$r['active'] || !in_array($r['role'], ['reception', 'gestion', 'owner'], true));
}
/** Comptes qui existent des deux côtés (administration web + application) avec le même identifiant et la même clé : « <utilisateur> » et « <utilisateur>.app ». Chauffeurs, ménage, etc. : application seulement. */
const TWIN_ROLES = ['reception', 'gestion', 'owner'];   // owner : un propriétaire créé par un autre propriétaire (31-déc) ; les deux propriétaires d'origine gardent leur lien propre (APP_OWNER_ADMIN)
/** Compte web (table users) lié à cet accès de l'application, si c'est un jumeau ; sinon null. */
function twin_web(array $c): ?array {
    $un = (string)($c['username'] ?? ''); if (!str_ends_with($un, '.app')) return null;
    $r = q('SELECT * FROM users WHERE username=?', [substr($un, 0, -4)])->fetch();
    return $r && in_array($r['role'], TWIN_ROLES, true) ? $r : null;
}
/** Accès application jumeau d'un compte web, ou null. */
function twin_app(array $u): ?array {
    if (!in_array($u['role'] ?? '', TWIN_ROLES, true)) return null;
    $c = q('SELECT * FROM cal_users WHERE username=?', [$u['username'] . '.app'])->fetch(); return $c ?: null;
}
/** Droits de l'accès application d'un propriétaire créé dans Équipe : direction complète (importes compris, comme son administration) ; pas d'onglet Admin dans l'app (il est réservé aux deux propriétaires d'origine). */
const TWIN_OWNER_APP = ['cals' => 'tr,ex,ac', 'level' => 'edit', 'tasks' => 1, 'cico' => 0, 'gs' => 0];
/** Droits de départ de l'accès application d'une personne « Gestion » : exactement ce que Gestion ouvre sur le web (calendriers trajets, excursions, logements ; attribuer les chauffeurs ; Guesser).
 *  Confirmer check-in/out et tâches : ouverts (décision de Mohamed, 31-déc). Argent, Admin : fermés (à demander à Mohamed avant d'ouvrir). */
const TWIN_GESTION_APP = ['cals' => 'tr,ex,ac', 'level' => 'edit', 'tasks' => 1, 'cico' => 1, 'gs' => 1];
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
/* ---------- Prix modifiables par rôle (1-janv., Mohamed) : un interrupteur par service, réglé par un propriétaire dans Équipe › Qui voit quoi ----------
   Éteint = la personne garde la fiche (textes, photos) mais le serveur remet les anciens prix, refuse une fiche neuve de ce service et ferme ses tarifs.
   Propriétaire et direction : tout, toujours. Aujourd'hui seul le rôle Coordination (« gestion ») se règle. */
const PXR_SVC = ['exc' => 'Excursions', 'att' => 'Attractions', 'acc' => 'Appartements', 'trf' => 'Transferts', 'chauf' => 'Chauffeur privé', 'rent' => 'Location de voitures'];
const PXR_DEFAULT = ['gestion' => ['exc', 'att', 'acc']];   // « de momento » : excursions, attractions et appartements
const PXR_EXC_FIELDS = ['p', 'g', 'pe', 'pn', 'promo', 'nocode'];
function pxr_list(string $role): array {
    if (!isset(PXR_DEFAULT[$role])) return [];
    $r = q('SELECT v FROM meta WHERE k=?', ['pxr_' . $role])->fetch(); $j = $r ? json_decode((string)$r['v'], true) : null;
    return array_values(array_intersect(array_keys(PXR_SVC), is_array($j) ? $j : PXR_DEFAULT[$role]));
}
function pxr_can(array $u, string $svc): bool {
    $role = (string)($u['role'] ?? '');
    if (!isset(PXR_DEFAULT[$role])) return true;   // les autres rôles gardent leurs propres barrières
    return in_array($svc, pxr_list($role), true);
}
function pxr_exc_svc(?array $d): string { return ($d['t'] ?? '') === 'att' ? 'att' : 'exc'; }
/** Service dont dépend le calendrier de prix `px` : « x-<id>--u » / « x-<id>-g--u » = excursion ou attraction ; sinon un appartement. */
function pxr_px_svc(string $id): string {
    if (!str_starts_with($id, 'x-')) return 'acc';
    $e = (string)preg_replace('/--u$/', '', substr($id, 2)); $x = doc_get('exc', $e) ?? doc_get('exc', (string)preg_replace('/-g$/', '', $e));
    return pxr_exc_svc($x);
}
/** Document tel qu'il peut être enregistré par ce compte : prix d'origine remis si le service est éteint ; null = refusé. */
function pxr_guard(array $u, string $kind, string $id, array $d, ?array $old): ?array {
    if (!isset(PXR_DEFAULT[(string)($u['role'] ?? '')])) return $d;
    if ($kind === 'exc') {
        $need = array_unique([pxr_exc_svc($old ?? $d), pxr_exc_svc($d)]); $ok = true; foreach ($need as $sv) $ok = $ok && pxr_can($u, $sv);
        if ($ok) return $d;
        if ($old === null) return null;
        foreach (PXR_EXC_FIELDS as $f) { if (array_key_exists($f, $old)) $d[$f] = $old[$f]; else unset($d[$f]); }
        if (array_key_exists('t', $old)) $d['t'] = $old['t']; else unset($d['t']);
        return $d;
    }
    if ($kind === 'acc') {
        if (pxr_can($u, 'acc')) return $d;
        if ($old === null) return null;
        $op = []; foreach ((array)($old['units'] ?? []) as $un) if (is_array($un) && isset($un['id'])) $op[(string)$un['id']] = $un;
        foreach ((array)($d['units'] ?? []) as $i => $un) {
            if (!is_array($un) || !isset($un['id'], $op[(string)$un['id']])) return null;   // un appartement neuf porte un prix neuf
            $o = $op[(string)$un['id']]; if (array_key_exists('p', $o)) $d['units'][$i]['p'] = $o['p']; else unset($d['units'][$i]['p']);
        }
        return $d;
    }
    if ($kind === 'px') return pxr_can($u, pxr_px_svc($id)) ? $d : null;
    if ($kind === 'tarif' && $id === 'chauf') return pxr_can($u, 'chauf') ? $d : null;
    if (in_array($kind, ['fleet', 'loc', 'tarif'], true)) return pxr_can($u, 'trf') ? $d : null;
    return $d;
}
function gst_page(array $u, string $path, string $method = 'GET'): bool {
    if (($u['role'] ?? '') !== 'gestion') return true;
    static $get = ['/', '/aujourdhui', '/sur-mesure', '/reservations-externes', '/api/lieux', '/reservations', '/encaissements', '/encaissements/payzone', '/encaissements/hors-payzone', '/encaissements/externes', '/bureaucratie', '/bureaucratie/factures', '/vehicules', '/appartements', '/appartements/fiche',
        '/guesser', '/guesser/data', '/prix', '/trajets-perso', '/calendriers', '/calendriers/cal.json', '/calendriers/occ.json', '/calendriers/ver.json', '/calendriers/next.json', '/reservations/delegations.json', '/account', '/logout'];
    /* Contenu (1-janv., Mohamed) : Coordination ajoute et modifie logements, excursions et attractions, leurs prix, calendriers et photos. Jamais supprimer ; transferts, textes, réglages, offres flash et promos restent fermés. */
    if (preg_match('#^/api/doc/(acc|exc|cal|px)/[a-z0-9_-]{1,64}$#i', $path)) return in_array($method, ['GET', 'PUT'], true);   // les prix eux-mêmes : pxr_guard() à l'enregistrement
    if (preg_match('#^/api/doc/tarif/chauf$#i', $path)) return pxr_can($u, 'chauf') && in_array($method, ['GET', 'PUT'], true);
    if (preg_match('#^/api/doc/(fleet|loc|tarif)/[a-z0-9_-]{1,64}$#i', $path)) return pxr_can($u, 'trf') && in_array($method, ['GET', 'PUT'], true);   // transferts : seulement si le propriétaire a allumé l'interrupteur ; la courbe reste à la direction
    /* Modifications (1-janv., Mohamed) : demandes des clients — voir, confirmer, refuser. Saisie manuelle et annulation à la place du client : propriétaire (dgm_role_manual). */
    if ($path === '/modifications' || $path === '/modifications/calendrier' || $path === '/modifications/cal.json') return $method === 'GET';
    if (preg_match('#^/modifications/SV-[A-Z0-9]{7}$#', $path)) return $method === 'GET' || ($method === 'POST' && in_array((string)($_POST['do'] ?? ''), ['approve', 'reject'], true));
    if ($path === '/chauffeur') return pxr_can($u, 'chauf') && in_array($method, ['GET', 'POST'], true);
    if ($path === '/location') return pxr_can($u, 'rent') && in_array($method, ['GET', 'POST'], true);
    if (preg_match('#^/api/(ical/(sync|block|unblock|import)|upload|media/delete|geo/resolve)$#', $path)) return $method === 'POST';
    if ($path === '/contenu' || $path === '/api/exc-places' || $path === '/api/i18n-dict.js') return $method === 'GET';   // le dictionnaire est celui du site public
    if ($method === 'GET') return in_array($path, $get, true) || (bool)preg_match('#^/reservations/SV-[A-Z0-9]{7}$#', $path) || (bool)preg_match('#^/bureaucratie/facture/(?:TEST-)?[A-Z]+-\d{4}-\d{3,9}(?:\.pdf)?$#', $path);
    if ($method !== 'POST') return false;
    $do = (string)($_POST['do'] ?? '');
    if (preg_match('#^/reservations/SV-[A-Z0-9]{7}$#', $path)) return $do === 'note';
    if (preg_match('#^/reservations/SV-[A-Z0-9]{7}/chauffeur$#', $path)) return true;
    if (preg_match('#^/reservations/SV-[A-Z0-9]{7}/tiers$#', $path)) return in_array($do, ['set', 'undo'], true);   // géré par un tiers : vérifié dans third_api()
    if ($path === '/sur-mesure') return true;   // ancienne adresse des liens : vérifié dans quo_page()
    if ($path === '/reservations-externes') return $do === 'close' || ($do === 'create' && ($_POST['pay'] ?? '') === 'lien');   // liens de paiement seulement, jamais une réservation réglée hors ligne
    if ($path === '/prix') return in_array($do, ['price', 'pause', 'resume'], true);
    if ($path === '/trajets-perso') return $do === 'price';   // Coordination : seulement les prix, et seulement si la direction a allumé l'interrupteur (vérifié dans trp_do)
    if ($path === '/calendriers/assign' || $path === '/guesser/event' || $path === '/account') return true;
    if ($path === '/appartements/fiche') return in_array($do, ['solve', 'task', 'block', 'mark_ready', 'mark_clean', 'issue'], true);
    if ($path === '/appartements/tache') return in_array($do, ['assign', 'void'], true);
    return false;
}

/** « Voir comme Gestion » : un propriétaire regarde l'administration telle que la voit Gestion, en lecture seule (aucune écriture, quoi qu'il arrive). */
function vw_active(array $u): bool { return ($u['view_real'] ?? '') === 'owner'; }
function vw_route(array $u, string $path, string $method): void {
    if ($path !== '/voir-comme' && $path !== '/voir-comme/fin') return;
    $back = function () { header('Location: /', true, 303); exit; };
    if ($method !== 'POST' || !csrf_ok((string)($_POST['csrf'] ?? ''))) { http_response_code(403); shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1>'); }
    if ($path === '/voir-comme/fin') { if (vw_active($u)) { unset($_SESSION['view_as']); audit('vue_gestion_fin', ['id' => $u['id'], 'username' => $u['username']]); } $back(); }
    if (($u['role'] ?? '') !== 'owner' || vw_active($u)) { http_response_code(403); shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Seul un propriétaire peut regarder comme Gestion.</p>'); }
    $_SESSION['view_as'] = 'gestion'; audit('vue_gestion', $u); $back();
}
/** Pendant la vue Gestion : rien ne s'écrit, sauf la sortie de ce mode. */
function vw_gate(array $u, string $path, string $method): void {
    if (!vw_active($u) || $method === 'GET' || $path === '/voir-comme/fin') return;
    if (str_starts_with($path, '/api/') || str_ends_with($path, '.json')) json_out(['error' => 'Vue Gestion : lecture seule.'], 403);
    http_response_code(403); shell($u, '', 'Lecture seule', '<h1>Lecture seule</h1><p>Vous regardez comme Gestion : rien ne s\'enregistre dans ce mode.</p>');
}
function gst_gate(array $u, string $path, string $method): void {
    if (($u['role'] ?? '') !== 'gestion') return;
    if (str_starts_with($path, '/passkey/')) return;
    if (gst_page($u, $path, $method)) return;
    if (str_starts_with($path, '/api/') || str_ends_with($path, '.json') || $method !== 'GET') json_out(['error' => 'forbidden'], 403);
    http_response_code(403);
    shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Votre compte n\'a pas accès à cette section.</p>');
}
