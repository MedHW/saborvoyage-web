<?php
declare(strict_types=1);
/* Navigation de l'administration : groupes (barre noire), sections du groupe (rangée blanche), onglets de la section.
   Ordinateur : deux rangées en haut. Téléphone : barre du bas pour les groupes, pastilles pour les sections. Dans l'application (cadre) : groupes et pastilles, sans barre du bas.
   Une entrée n'apparaît que si le compte y a droit, avec EXACTEMENT les contrôles du serveur (sup_allows + rcp_page) ; une section ou un groupe vide disparaît.
   Le menu ne donne aucun droit : chaque page vérifie le sien. */

const N3_ICO = [
    'jour' => '<path d="M3 11l9-8 9 8M5 10v10h5v-6h4v6h5V10"/>', 'ventes' => '<path d="M3 7h18v3a2 2 0 000 4v3H3v-3a2 2 0 000-4z"/><path d="M14 7v2M14 11v2M14 15v2"/>',
    'offre' => '<path d="M3 12V4h8l10 10-8 8L3 12z"/><circle cx="7.5" cy="8.5" r="1.4"/>', 'terrain' => '<path d="M5 16l1.5-5h11L19 16M3 16h18v3H3zM7 19v2M17 19v2M7.5 13.5h.01M16.5 13.5h.01"/>',
    'argent' => '<rect x="3" y="6" width="18" height="14" rx="2.5"/><path d="M3 10h18M16 15h2"/>', 'croissance' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    'now' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7v5.200l3.400 2"/>', 'res' => '<path d="M5 6h14v14H5zM5 10h14M9 3v4M15 3v4"/>', 'prix' => '<path d="M3 12V4h8l10 10-8 8L3 12z"/><circle cx="7.5" cy="8.5" r="1.4"/>',
    'reglages' => '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>', 'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
    's' => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.500 4.500"/>', 'bell' => '<path d="M6 16v-5a6 6 0 0112 0v5l1.500 2h-15zM10 21h4"/>', 'x' => '<path d="M6 6l12 12M18 6L6 18"/>',
];
function n3_i(string $k, int $s = 20): string { return '<svg viewBox="0 0 24 24" width="' . $s . '" height="' . $s . '" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . (N3_ICO[$k] ?? '') . '</svg>'; }

/** Arbre du menu pour CE compte : [id, nom, [[section, [[href, onglet, pastille], …]], …]]. Rien d'interdit n'y figure. */
function n3_tree(array $u): array {
    $role = (string)($u['role'] ?? ''); $own = $role === 'owner'; $rcp = $role === 'reception';
    $can = fn(string $p) => ($role === 'gestion' || sup_allows($u, sup_section_of($p))) && rcp_page($u, $p) && gst_page($u, $p);   // gestion : liste blanche de gst_page(), la même que la barrière du serveur
    $n = function (string $p, callable $f) use ($can) { if (!$can($p)) return 0; try { return (int)$f(); } catch (Throwable $e) { return 0; } };
    $t = fn(string $href, string $label, int $badge = 0, bool $ok = true) => $ok && $can($href) ? [$href, $label, $badge] : null;
    /* Direction et gestion : les mêmes boutons (choix de Mohamed, 30-déc ; « Sur mesure » est entré dans Réservations › Externes). Le reste, propre à la direction, est rangé dans « Bureau ». */
    if (function_exists('day_role') && day_role($u)) $tree = [
        ['now', 'Aujourd\'hui', [
            ['Aujourd\'hui', [$t('/aujourdhui', 'Aujourd\'hui')]],
            ['Calendrier', [$t('/calendriers', 'Calendrier')]],
            ['Guesser', [$t('/guesser', 'Guesser', 0, $role === 'gestion')]],
        ]],
        ['res', 'Réservations', [
            ['Réservations', [$t('/reservations', 'Réservations', $n('/reservations', 'nav_todo'))]],
            ['Modifications', [$t('/modifications', 'Modifications', $n('/modifications', fn() => function_exists('dgm_pending_count') ? dgm_pending_count() : 0), function_exists('dgm_page'))]],
            ['Externes', [$t('/reservations-externes', 'Externes', 0, function_exists('dcr_page')), $t('/sur-mesure', 'Liens de paiement', 0, function_exists('quo_page') && function_exists('quo_role') && quo_role($u))]],
            ['Clients', [$t('/clients', 'Fiches'), $t('/avis-clients', 'Avis', $n('/avis-clients', fn() => function_exists('cv_counts') ? cv_counts()['hold'] : 0))]],
            ['Essais', [$t('/essais', 'Essais', 0, $own && essai_env())]],
        ]],
        ['prix', 'Prix', [
            ['Prix', [$t('/prix', 'Prix')]],
            ['Appartements', [$t('/appartements', 'Appartements', 0, function_exists('clean_route'))]],
            ['Véhicules', [$t('/vehicules', 'Véhicules', 0, $own || $role === 'gestion')]],
            ['Contenu', [$t('/contenu', 'Contenu du site', 0, $role === 'gestion'), $t('/chauffeur', 'Chauffeur privé', 0, $role === 'gestion'), $t('/location', 'Location de voitures', 0, $role === 'gestion')]],   // Coordination : logements, excursions et leurs prix (1-janv.)
        ]],
        ['argent', 'Argent', [
            ['Encaissements', [$t('/encaissements', 'À encaisser'), $t('/encaissements/payzone', 'Payzone'), $t('/encaissements/hors-payzone', 'Hors Payzone'), $t('/encaissements/externes', 'Externes')]],
            ['Factures', [$t('/bureaucratie', 'Factures')]],
            ['Chauffeurs', [$t('/gains', 'Argent des chauffeurs')]],
        ]],
        ['reglages', 'Bureau', $role === 'gestion' ? [] : [
            ['Vue d\'ensemble', [$t('/accueil', 'Vue d\'ensemble'), $t('/notifications', 'Notifications', 0, $own), $t('/suivi', 'Services', $n('/suivi', fn() => function_exists('task_counts') ? task_counts()['sent'] : 0), function_exists('suivi_route')), $t('/taches', 'Tâches'), $t('/a-venir', 'Mises à jour en attente')]],
            ['Équipe', [$t('/users', 'Équipe', 0, $own)]],
            ['Partenaires', [$t('/partenaires', 'Partenaires', 0, function_exists('pd_route'))]],
            ['Le site', [$t('/contenu', 'Contenu du site'), $t('/chauffeur', 'Chauffeur privé'), $t('/location', 'Location de voitures')]],
            ['Vendre plus', [$t('/offres-flash', 'Offres flash'), $t('/promos', 'Codes promo'), $t('/ads', 'Publicité'), $t('/ambassadeurs', 'Ambassadeurs')]],
            ['Résultats', [$t('/stats', 'Ventes et visites'), $t('/guesser', 'Guesser', 0, $own)]],
            ['Réglages', [$t('/synchronisation', 'Calendriers'), $t('/moyens-paiement', 'Paiements'), $t('/telegram', 'Telegram'), $t('/trash', 'Corbeille'), $t('/trash/versions', 'Versions'), $t('/log', 'Activité', 0, $own)]],
        ]],
    ];
    else $tree = [
        ['jour', 'Jour', [
            ['Accueil', [$t('/', 'Accueil')]],
            ['Calendrier', [$t('/calendriers', 'Calendrier')]],
            ['Notifications', [$t('/notifications', 'Notifications', 0, $own)]],
            ['À faire', [$t('/taches', 'Tâches'), $t('/a-venir', 'Mises à jour en attente')]],
        ]],
        ['ventes', 'Ventes', [
            ['Réservations', [$t('/reservations', 'Toutes', $rcp ? 0 : $n('/reservations', 'nav_todo')),
                $t('/modifications', 'Modifications', $n('/modifications', fn() => function_exists('dgm_pending_count') ? dgm_pending_count() : 0), function_exists('dgm_page')),
                $t('/reservations-externes', 'Externes', 0, function_exists('dcr_page')), $t('/sur-mesure', 'Liens de paiement', 0, function_exists('quo_page') && function_exists('quo_role') && quo_role($u)), $t('/essais', 'Essais', 0, $own && essai_env())]],
            ['Clients', [$t('/clients', 'Fiches'), $t('/avis-clients', 'Avis', $n('/avis-clients', fn() => function_exists('cv_counts') ? cv_counts()['hold'] : 0))]],
        ]],
        ['offre', 'Offre', [
            [$rcp ? 'Logements' : 'Contenu du site', [$t('/contenu', $rcp ? 'Logements' : 'Contenu du site')]],
            ['Chauffeur privé', [$t('/chauffeur', 'Chauffeur privé')]],
            ['Location de voitures', [$t('/location', 'Location de voitures')]],
            ['Promotions', [$t('/offres-flash', 'Offres flash', 0, $own || $role === 'manager'), $t('/promos', 'Codes promo')]],
        ]],
        ['terrain', 'Terrain', [
            ['Services', [$t('/suivi', 'Services', $n('/suivi', fn() => function_exists('task_counts') ? task_counts()['sent'] : 0), function_exists('suivi_route'))]],
            ['Appartements', [$t('/appartements', 'Appartements', 0, function_exists('clean_route'))]],
            ['Partenaires', [$t('/partenaires', 'Partenaires', 0, function_exists('pd_route'))]],
            ['Véhicules', [$t('/vehicules', 'Véhicules', 0, $own)]],
            ['Trajets et alertes', [$rcp ? ['/trajets', 'Trajets et alertes', 0] : null]],
        ]],
        ['argent', 'Argent', [
            ['Encaissements', [$t('/encaissements', 'À encaisser'), $t('/encaissements/payzone', 'Payzone'), $t('/encaissements/hors-payzone', 'Hors Payzone'), $t('/encaissements/externes', 'Externes')]],
            ['Chauffeurs', [$t('/gains', 'Argent des chauffeurs')]],
            ['Factures', [$t('/bureaucratie', 'Factures et bureaucratie')]],
        ]],
        ['croissance', 'Croissance', [
            ['Statistiques', [$t('/stats', 'Ventes et visites'), $t('/guesser', 'Guesser', 0, $own)]],
            ['Publicité', [$t('/ads', 'Publicité')]],
            ['Ambassadeurs', [$t('/ambassadeurs', 'Ambassadeurs')]],
        ]],
        ['reglages', 'Réglages', [
            ['Équipe', [$t('/users', 'Équipe', 0, $own)]],
            ['Connexions', [$t('/synchronisation', 'Calendriers'), $t('/moyens-paiement', 'Paiements'), $t('/telegram', 'Telegram')]],
            ['Historique', [$t('/trash', 'Corbeille'), $t('/trash/versions', 'Versions'), $t('/log', 'Activité', 0, $own)]],
        ]],
    ];
    $out = [];
    foreach ($tree as [$id, $name, $secs]) {
        $keep = [];
        foreach ($secs as [$sn, $tabs]) if ($tabs = array_values(array_filter($tabs))) $keep[] = [$sn, $tabs];
        if ($keep) $out[] = [$id, $name, $keep];
    }
    return $out;
}
/** Où l'on est : [groupe, section, onglet] d'après l'adresse (le chemin le plus long gagne), ou null hors menu. */
function n3_here(array $tree, string $path): ?array {
    $best = null; $len = -1;
    foreach ($tree as $g => [, , $secs]) foreach ($secs as $s => [, $tabs]) foreach ($tabs as $k => [$href])
        if (($path === $href || ($path === '/' && $href === '/aujourdhui') || ($href !== '/' && str_starts_with($path, $href . '/'))) && strlen($href) > $len) { $best = [$g, $s, $k]; $len = strlen($href); }
    return $best;
}
/** Personne connectée : prénom (jamais l'identifiant) et photo cerclée de sa couleur ; ouvre compte, langue et déconnexion. */
function n3_who(array $u): string {
    $ok = function_exists('tc_first'); $n = $ok ? tc_first($u) : ''; $p = $ok ? photo_url((string)($u['photo'] ?? '')) : '';
    return '<details class="n3-w"><summary aria-label="Mon compte">' . ($n !== '' ? '<span class="notranslate">' . h($n) . '</span>' : '')
      . '<i style="--c:' . h($ok ? tc_color_of($u) : '#3b3e45') . '">' . h(mb_strtoupper(mb_substr($n !== '' ? $n : (string)$u['username'], 0, 1))) . ($p ? '<img src="' . h($p) . '" alt="" width="32" height="32">' : '') . '</i></summary>'
      . '<div class="n3-pop"><a href="/account">Mon compte</a>' . (($u['role'] ?? '') === 'owner' ? '<form method="post" action="/voir-comme" style="margin:0"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><button style="all:unset;cursor:pointer;display:block;padding:10px 14px;width:100%;box-sizing:border-box">Voir comme Gestion</button></form>' : '') . '<div class="adm-langs"></div><a href="/logout">Se déconnecter</a></div></details>';
}
function topbar(array $u, string $cur = ''): string {
    $vw = vw_active($u) ? '<div class="vw-bar" role="status" style="position:sticky;top:0;z-index:99;background:#9a2d12;color:#fff;padding:8px 14px;display:flex;gap:12px;align-items:center;justify-content:space-between;font-size:14px"><span><b>Vue Gestion</b> · lecture seule, rien ne s\'enregistre</span><form method="post" action="/voir-comme/fin" style="margin:0"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><button style="all:unset;cursor:pointer;font-weight:700;text-decoration:underline">Quitter</button></form></div>' : '';
    $path = '/' . trim((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/');
    $tree = n3_tree($u); $at = $cur === '' && $path !== '/' ? null : n3_here($tree, $path);
    $nb = fn(int $n) => $n ? '<em>' . ($n > 99 ? '99+' : $n) . '</em>' : '';
    $sum = fn(array $tabs) => array_sum(array_column($tabs, 2));
    $gs = $bot = $menu = ''; $nbot = 0; $five = ($tree[0][0] ?? '') === 'now';
    $long = ['/reservations' => 'Réservations', '/reservations-externes' => 'Réservations externes', '/clients' => 'Clients', '/avis-clients' => 'Avis clients', '/synchronisation' => 'Synchronisation', '/moyens-paiement' => 'Moyens de paiement'];   // hors de sa section, l'onglet porte son nom complet
    foreach ($tree as $g => [$id, $name, $secs]) {
        $on = $at && $at[0] === $g; $href = $secs[0][1][0][0]; $dot = array_sum(array_map(fn($s) => $sum($s[1]), $secs));
        $gs .= '<a href="' . $href . '"' . ($on ? ' class="on"' : '') . '>' . $name . ($dot && !$on ? '<b class="n3-dot" aria-hidden="true"></b>' : '') . '</a>';
        if ($nbot < ($five || count($tree) <= 5 ? 5 : 4)) { $bot .= '<a href="' . $href . '"' . ($on ? ' class="on"' : '') . '>' . n3_i($id, 22) . '<span>' . $name . '</span>' . $nb($dot) . '</a>'; $nbot++; }
        $menu .= '<section><h2>' . $name . '</h2>';
        foreach ($secs as [$sn, $tabs]) foreach ($tabs as [$h2, $tn, $b]) $menu .= '<a href="' . $h2 . '"' . ($path === $h2 ? ' class="on"' : '') . '><span>' . ($long[$h2] ?? $tn) . '</span>' . $nb($b) . '</a>';
        $menu .= '</section>';
    }
    $sec = $tab = '';
    if ($at) {
        $secs = $tree[$at[0]][2];
        if (count($secs) > 1) foreach ($secs as $s => [$sn, $tabs]) $sec .= '<a href="' . $tabs[0][0] . '"' . ($s === $at[1] ? ' class="on" aria-current="page"' : '') . '>' . $sn . $nb($sum($tabs)) . '</a>';
        if (count($tabs = $secs[$at[1]][1]) > 1) foreach ($tabs as $k => [$href, $tn, $b]) $tab .= '<a href="' . $href . '"' . ($k === $at[2] ? ' class="on" aria-current="page"' : '') . '>' . $tn . $nb($b) . '</a>';
    }
    $own = ($u['role'] ?? '') === 'owner'; $new = $own && function_exists('paynote_unseen') ? paynote_unseen($u) : 0;
    return '<script>if(self!==top)document.body.classList.add("emb")</script>'
      . $vw . '<header class="n3"><div class="n3-b"><a class="n3-logo" href="/"><img src="/assets/logo-v2.png" alt="Sabor Voyage" width="62" height="32"></a>'
      . '<button type="button" class="n3-mb' . ($five && ($u['role'] ?? '') !== 'gestion' ? ' up' : '') . '" data-n3menu aria-label="Menu">' . n3_i('menu') . '</button>'
      . '<nav class="n3-g" aria-label="Groupes">' . $gs . '</nav><div class="n3-u">' . (($u['role'] ?? '') === 'gestion' ? '' : '<button type="button" class="n3-ib" data-n3find aria-label="Rechercher">' . n3_i('s') . '</button>')
      . ($own ? '<a class="n3-ib" id="n3-bell" href="/notifications" aria-label="Notifications">' . n3_i('bell') . $nb($new) . '</a>' : '') . n3_who($u) . '</div></div>'
      . ($sec !== '' ? '<nav class="n3-s" aria-label="Sections">' . $sec . '</nav>' : '') . '</header>'
      . ($tab !== '' ? '<nav class="n3-t" aria-label="Onglets"><div>' . $tab . '</div></nav>' : '')
      . '<nav class="n3-bot' . ($five ? ' five' : '') . '" aria-label="Raccourcis">' . $bot . ($five ? '' : '<button type="button" data-n3menu>' . n3_i('menu', 22) . '<span>Menu</span></button>') . '</nav>'
      . '<dialog class="n3-menu" id="n3-menu" aria-label="Menu"><header><b>Menu</b><button type="button" class="n3-ib" data-n3close aria-label="Fermer">' . n3_i('x') . '</button></header><div class="n3-mc">' . $menu
      . '<section><h2>Compte</h2><a href="/account"><span>Mon compte</span></a>' . (($u['role'] ?? '') === 'owner' ? '<form method="post" action="/voir-comme" style="margin:0"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><button style="all:unset;cursor:pointer;display:block;padding:12px 0;width:100%">Voir comme Gestion</button></form>' : '') . '<a href="/logout"><span>Se déconnecter</span></a><div class="adm-langs"></div></section></div></dialog>'
      . '<dialog class="n3-find" id="n3-find" aria-label="Rechercher"><form action="/recherche" role="search"><input type="search" name="q" placeholder="Client, référence, page…" aria-label="Rechercher dans l\'administration" autocomplete="off"></form><div class="n3-fl"></div></dialog>'
      . '<script src="/assets/nav.js?v=' . av('nav.js') . '"' . ($own ? ' data-own="1"' : '') . '></script>';
}
