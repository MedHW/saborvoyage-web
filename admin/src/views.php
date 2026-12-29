<?php
require_once __DIR__ . '/support.php';
/* version por fecha del archivo: el navegador (y el CDN) recargan el CSS/JS en cuanto cambia */
function av(string $f): string { return (string)(@filemtime(__DIR__ . '/../assets/' . $f) ?: 1); }
/** Qui peut afficher l'administration dans un cadre : elle-même et l'application des équipes (calendar.*), jamais un tiers. */
function frame_anc(): string { try { return trim("'self' " . tc_base() . ' ' . app_native_origin()); } catch (Throwable $e) { return "'self'"; } }
/** Adresse interne de l'application Android installée (native/capacitor.config.json : server.hostname). Elle n'existe sur aucun serveur : seul le paquet installé
 *  s'affiche sous ce nom, dans le même domaine que l'administration, ce qui permet d'y ouvrir l'onglet Admin sans sortir de l'application.
 *  Ce droit d'affichage ne donne aucun accès : l'administration demande toujours sa propre session. */
function app_native_origin(?string $cal = null): string {
    return preg_match('#^https://calendar(?:-essai)?\.([a-z0-9-]+(?:\.[a-z0-9-]+)+)$#', $cal ?? tc_base(), $m) ? 'https://app.' . $m[1] : '';
}
function page(string $title, string $body, string $class = '', string $formAction = ''): never {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    $map = !empty($GLOBALS['sv_csp_map']);   // page avec carte de trajet (route.js) : fond OpenFreeMap et tracé OSRM, rien d'autre
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: " . ($map ? 'blob: https://tiles.openfreemap.org ' : '') . "https://saborvoyage.com https://www.saborvoyage.com; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; connect-src 'self'" . ($map ? ' https://tiles.openfreemap.org https://router.project-osrm.org; worker-src blob:; child-src blob:' : '') . "; frame-ancestors " . frame_anc() . "; form-action 'self' " . $formAction . "; base-uri 'none'");
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<meta name="robots" content="noindex,nofollow"><title>' . h($title) . ' · Sabor Voyage</title>'
       . '<link rel="icon" href="/assets/logo-v2.png"><link rel="stylesheet" href="/assets/base.css?v=' . av('base.css') . '"><link rel="stylesheet" href="/assets/panel.css?v=' . av('panel.css') . '"><link rel="stylesheet" href="/assets/resa.css?v=' . av('resa.css') . '"><link rel="stylesheet" href="/assets/promo.css?v=' . av('promo.css') . '">' . ui_css() . '</head>'
       . '<body class="' . h(ui_body($class)) . '">' . $body . adm_js() . '</body></html>';
    exit;
}
function field(string $label, string $name, string $type = 'text', string $extra = '', string $val = ''): string {
    return '<label class="sv-f"><span>' . $label . '</span><input name="' . $name . '" type="' . $type . '" value="' . h($val) . '" ' . $extra . '></label>';
}
function login_page(string $err = '', string $user = ''): never {
    page('Connexion', '<div class="sv-login"><form class="sv-card" method="post" action="/login">'
      . '<img src="/assets/logo-v2.png" alt="Sabor Voyage" width="170" height="88"><h1>Espace administrateur</h1>'
      . '<input type="hidden" name="csrf" value="' . h(csrf()) . '">'
      . field('Utilisateur', 'username', 'text', 'autocomplete="username" autocapitalize="none" required autofocus', $user)
      . field('Mot de passe', 'password', 'password', 'autocomplete="current-password" required')
      . '<label class="sv-chk"><input type="checkbox" name="remember" value="1" checked> Rester connecté 30 jours sur cet appareil</label>'
      . ($err ? '<p class="sv-err">' . h($err) . '</p>' : '') . '<button class="sv-btn">Continuer</button>'
      . '<button type="button" class="sv-btn ghost" id="pk-login" hidden>Se connecter avec l\'empreinte / Face ID</button><p class="sv-err" id="pk-err" hidden></p></form></div>'
      . '<script src="/assets/passkey.js?v=' . av('passkey.js') . '"></script><script>(function(){var b=document.getElementById("pk-login");if(!b||!window.SVPK||!SVPK.supported)return;b.hidden=false;b.onclick=function(){b.disabled=true;SVPK.login().then(function(){location.href="/"}).catch(function(e){b.disabled=false;var m=document.getElementById("pk-err");if(e&&e.name==="NotAllowedError")return;m.textContent=(e&&e.message)||"Échec";m.hidden=false})}})()</script>');
}
function totp_page(array $u, string $err = ''): never {
    $enrol = !$u['totp_ok'];
    $uri = 'otpauth://totp/' . rawurlencode('Sabor Voyage:' . $u['username']) . '?secret=' . $u['totp_secret'] . '&issuer=' . rawurlencode('Sabor Voyage');
    $sec = trim(chunk_split($u['totp_secret'], 4, ' '));
    $intro = $enrol
      ? '<p>Première connexion : ajoutez ce compte dans <b>Google Authenticator</b> (ou Microsoft Authenticator, Authy) avec « Saisir une clé de configuration », puis entrez le code à 6 chiffres.</p><p class="key"><small>Clé</small><code>' . h($sec) . '</code></p><p class="key"><a href="' . h($uri) . '">Ouvrir dans l\'application</a></p>'
      : '<p>Entrez le code à 6 chiffres de votre application d\'authentification.</p>';
    page('Vérification', '<div class="sv-login"><form class="sv-card" method="post" action="/login/2fa"><h1>Vérification en 2 étapes</h1>' . $intro
      . '<input type="hidden" name="csrf" value="' . h(csrf()) . '">'
      . field('Code', 'code', 'text', 'inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]*" maxlength="8" required autofocus')
      . ($err ? '<p class="sv-err">' . h($err) . '</p>' : '') . '<button class="sv-btn">Valider</button><a class="sv-back" href="/logout">Annuler</a></form></div>');
}
/* Apparence de l'administration : menu latéral (chargé depuis assets/ui.css). */
function ui_variant(): string { return 'a'; }
function adm_js(): string { return '<script src="/assets/pwtoggle.js?v=' . av('pwtoggle.js') . '"></script><script src="/assets/adm-i18n.js?v=' . av('adm-i18n.js') . '"></script><script src="/assets/adm-dict.js?v=' . av('adm-dict.js') . '"></script>'; }
function ui_css(): string { return '<style>@media(prefers-reduced-motion:no-preference){@view-transition{navigation:auto}}</style><link rel="stylesheet" href="/assets/ui.css?v=' . av('ui.css') . '">' . (essai_env() ? essai_theme() : ''); }
/** Admin de pruebas (admin-essai): mismo amarillo y misma banda que la app SV ESSAI (#F2B705, texto #1C1B18, «ESSAI · MODE TEST»), fondo apenas más cálido.
 *  Solo se emite en el entorno de pruebas: el admin real no cambia en nada. */
function essai_theme(): string {
    return '<style id="essai-theme">'
      . 'html body.ui{--paper:#F8F1D8;--surface:#FFFCEF;--line:#E2D8AE;--line2:#F0E7C6;padding-top:22px}'
      . 'html body.ui::before{content:"ESSAI \00B7  MODE TEST";position:fixed;z-index:2147483000;left:0;right:0;top:0;height:22px;line-height:22px;text-align:center;font:700 12px/22px system-ui,sans-serif;letter-spacing:.14em;color:#1C1B18;background:#F2B705;pointer-events:none}'
      . 'html .sv-top{background:#F2B705;color:#1C1B18}'
      . 'html .sv-top .brand,html .sv-top .nv a,html .sv-top .nv a:hover,html .sv-top .nv a.on{color:#1C1B18}'
      . 'html .sv-top .brand img{filter:brightness(0);opacity:1}'
      . 'html .sv-top .nv a{color:#2B2410}html .sv-top .nv .gl{color:#5C4A00}html .sv-top .nv a.out{color:#3B2F08}'
      . 'html .sv-top .nv a .ni{opacity:.8}html .sv-top .nv a.on .ni{opacity:1;color:#1C1B18}html .sv-top .nv a:hover{background:rgba(28,27,24,.08)}'
      . 'html .ui-a .nv .g a.on,html .nv .g a.on{background:rgba(28,27,24,.14);border-left-color:#1C1B18;color:#1C1B18;font-weight:700}'
      . 'html .ui-a .sv-top .brand{border-bottom-color:rgba(28,27,24,.22)}html .ui-a .nv .g a.out{border-top-color:rgba(28,27,24,.22)}'
      . 'html .sv-top .nv-s input,html .nv-s input{background:rgba(255,255,255,.6) !important;border-color:rgba(28,27,24,.3) !important;color:#1C1B18 !important}html .nv-s input::placeholder{color:#5C4A00 !important}html .nv-s kbd{color:#5C4A00;border-color:rgba(28,27,24,.35)}'
      . 'html .sv-top .nv-t{border-color:rgba(28,27,24,.45) !important;color:#1C1B18 !important}html .adm-lang{opacity:.8}html .adm-lang button{color:#3B2F08}html .adm-lang button[aria-pressed=true]{color:#1C1B18}'
      . '@media(min-width:900px){html .ui-a .sv-top{top:22px}}'
      . '@media(max-width:899px){html .sv-top{top:22px}html .nv{top:70px;background:#F2B705}html .nv .g a{border-bottom-color:rgba(28,27,24,.2)}'
      . 'html .ui-a .tabbar{background:#F2B705;border-top-color:rgba(28,27,24,.3)}html .tabbar a,html .tabbar button{color:#3B2F08}html .tabbar a.on{color:#1C1B18}html .tabbar a.on::before{background:#1C1B18}}'
      . '</style>';
}
function ui_body(string $extra = ''): string { return trim(($extra === '' ? 'sv-bare ' : '') . $extra . ' ui ui-' . ui_variant()); }
/** Pastille du menu : réservations à regarder (paiement à vérifier ou solde à encaisser). */
function nav_todo(): int {
    try { return (int)q('SELECT COUNT(*) c FROM bookings WHERE ' . SV_SQL_REAL . ' AND (' . RS_CHECK_SQL . ' OR ' . RS_BAL_SQL . ')')->fetch()['c']; } catch (Throwable $e) { return 0; }
}
/** Personne connectée, en haut à droite : prénom (jamais l'identifiant) et photo cerclée de sa couleur. */
function who_chip(array $u, string $cls): string {
    if (!function_exists('tc_first')) return '';   // page rendue sans le module de l'équipe
    $n = tc_first($u); $p = photo_url((string)($u['photo'] ?? ''));
    return '<a class="sv-who ' . $cls . '" href="/account" aria-label="Mon compte' . ($n !== '' ? ' : ' . h($n) : '') . '">' . ($n !== '' ? '<span>' . h($n) . '</span>' : '')
      . '<i style="--c:' . h(tc_color_of($u)) . '">' . h(mb_strtoupper(mb_substr($n !== '' ? $n : (string)$u['username'], 0, 1))) . ($p ? '<img src="' . h($p) . '" alt="" width="30" height="30">' : '') . '</i></a>';
}
function topbar(array $u, string $cur = ''): string {
    $ic = [
        'home' => '<path d="M3 11l9-8 9 8M5 10v10h5v-6h4v6h5V10"/>', 'resa' => '<path d="M4 6h16M4 12h16M4 18h10"/>', 'stats' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'panel' => '<path d="M4 4h16v16H4zM4 10h16M10 10v10"/>', 'more' => '<path d="M5 12h.01M12 12h.01M19 12h.01"/>',
    ];
    $svg = fn($k) => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $ic[$k] . '</svg>';
    $todo = sup_allows($u, 'resa') && $u['role'] !== 'reception' ? nav_todo() : 0;
    $ni = [   // icônes de ligne du menu (24×24, trait 1.6)
        'home' => '<path d="M3 11l9-8 9 8M5 10v10h5v-6h4v6h5V10"/>', 'resa' => '<path d="M3 7h18v3a2 2 0 000 4v3H3v-3a2 2 0 000-4z"/><path d="M14 7v2M14 11v2M14 15v2"/>',
        'dgm' => '<path d="M4 7h11l-3-3M20 17H9l3 3"/>', 'dcr' => '<path d="M12 5v14M5 12h14"/><rect x="3" y="3" width="18" height="18" rx="2"/>',
        'clients' => '<circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M16 4.6a3.2 3.2 0 010 6.3M21 20c0-2.7-1.6-5-4-5.8"/>',
        'cal' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4M7 14h2M11 14h2M15 14h2M7 17h2M11 17h2"/>',
        'panel' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M8 13h8M8 16h5"/>', 'chauf' => '<path d="M5 16l1.5-5h11L19 16M3 16h18v3H3zM7 19v2M17 19v2M7.5 13.5h.01M16.5 13.5h.01"/>',
        'rent' => '<path d="M4.3 19.6H3.2a1 1 0 0 1-1-1v-2.3c0-.7.5-1.3 1.2-1.5l3.2-.8 2.1-2.4a2 2 0 0 1 1.5-.7h4.2a2 2 0 0 1 1.5.7l2.3 2.5 2.3.6a1.7 1.7 0 0 1 1.3 1.7v2.2a1 1 0 0 1-1 1h-1.1M8.7 19.6h6.6M6.6 14h11.4M12 10.9V14"/><circle cx="6.5" cy="19.6" r="2.1"/><circle cx="17.5" cy="19.6" r="2.1"/><circle cx="7.6" cy="4.6" r="2.5"/><path d="M10.1 4.6h8.3v2.6M15.3 4.6v2"/>',
        'gains' => '<rect x="3" y="6" width="18" height="14" rx="2.5"/><path d="M3 10h18M16 15h2"/>',
        'promos' => '<path d="M3 12V4h8l10 10-8 8L3 12z"/><circle cx="7.5" cy="8.5" r="1.4"/>', 'amb' => '<path d="M12 3l2.6 5.4 5.9.8-4.3 4.1 1 5.8L12 16.3 6.8 19.1l1-5.8L3.5 9.2l5.9-.8z"/>',
        'stats' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>', 'bureau' => '<path d="M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h6"/>',
        'pm' => '<rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="M2.5 10h19M6 15h4"/>', 'pend' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'trash' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 14h10l1-14M10 11v6M14 11v6"/>',
        'users' => '<circle cx="12" cy="8" r="3.5"/><path d="M5 21c0-3.9 3.1-7 7-7s7 3.1 7 7"/>', 'tasks' => '<path d="M4 6l2 2 3-3M4 13l2 2 3-3M12 7h8M12 14h8M12 20h8"/>', 'suivi' => '<path d="M7 3h7l5 5v13H7zM14 3v5h5M10 14l2 2 4-4"/>',
        'tg' => '<path d="M21 4L3 11l6 2 2 6 3-4 5 4z"/><path d="M9 13l12-9"/>', 'log' => '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
        'trajets' => '<circle cx="6" cy="18" r="2.5"/><circle cx="18" cy="6" r="2.5"/><path d="M8.5 18H15a3 3 0 000-6H9a3 3 0 010-6h6.5"/>', 'account' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="10" r="3"/><path d="M6.2 18.4c1.2-2 3.3-3.4 5.8-3.4s4.6 1.4 5.8 3.4"/>',
        'cars' => '<path d="M5 16l1.5-5h11L19 16M3 16h18v3H3zM7 19v2M17 19v2M7.5 13.5h.01M16.5 13.5h.01"/>',
        'flash' => '<path d="M13 2 4 14h6l-1 8 9-12h-6z"/>',
        'avis' => '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.300 1 6.100L12 17l-5.4 2.900 1-6.100L3.200 9.500l6.100-.9z"/>',
        'ads' => '<path d="M4 10v4h3l7 4V6l-7 4zM17.5 9.5a3.5 3.5 0 010 5M19.5 7a7 7 0 010 10"/>',
        'sync' => '<path d="M20 7H8a4 4 0 00-4 4M20 7l-3-3M20 7l-3 3M4 17h12a4 4 0 004-4M4 17l3 3M4 17l3-3"/>',
        'apt' => '<path d="M4 21V8l8-5 8 5v13M9 21v-6h6v6"/>', 'guesser' => '<path d="M3 17l5-6 4 3 5-8 4 5M3 21h18"/>', 'out' => '<path d="M15 4h4v16h-4M10 8l-4 4 4 4M6 12h11"/>', 'essai' => '<path d="M9 3h6M10 3v6l-5 9a2 2 0 002 3h10a2 2 0 002-3l-5-9V3M8 15h8"/>',
    ];
    $nsv = fn($k) => '<svg class="ni" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($ni[$k] ?? '') . '</svg>';
    $l = fn($href, $t, $k, $extra = '') => !sup_allows($u, sup_section_of($href)) || !rcp_page($u, $href) ? '' : '<a href="' . $href . '"' . ($cur === $k ? ' class="on" aria-current="page"' : '') . '>' . $nsv($k) . '<span>' . $t . '</span>' . $extra . '</a>';
    $badge = $todo ? '<i class="nb" title="À regarder">' . $todo . '</i>' : '';
    $rcp = $u['role'] === 'reception';
    /* Sections du menu. Une entrée n'apparaît que si le compte y a droit (contrôle serveur : sup_allows / rcp_page), et un groupe vide disparaît.
       Modifications (DGM) et Réservations externes (DCR) s'affichent dès que leur page existe (dgm_page / dcr_page). */
    $grp = fn(string $label, string $items) => $items === '' ? '' : '<div class="g">' . ($label !== '' ? '<span class="gl">' . $label . '</span>' : '') . $items . '</div>';
    $rk = fn($href, $t, $k) => '<a href="' . $href . '"' . ($cur === $k ? ' class="on" aria-current="page"' : '') . '>' . $nsv($k) . '<span>' . $t . '</span></a>';
    $nav = $grp('', $l('/', 'Accueil', 'home'))
      . $grp('Réservations', $l('/calendriers', 'Calendrier', 'cal') . $l('/reservations', 'Réservations', 'resa', $badge)
          . (function_exists('dgm_page') ? $l('/modifications', 'Modifications', 'dgm', function_exists('dgm_pending_count') && sup_allows($u, sup_section_of('/modifications')) && rcp_page($u, '/modifications') && ($dn = dgm_pending_count()) ? '<i class="nb" title="En attente">' . $dn . '</i>' : '') : '')
          . (function_exists('dcr_page') ? $l('/reservations-externes', 'Réservations externes', 'dcr') : '')
          . (($u['role'] ?? '') === 'owner' && essai_env() ? $l('/essais', 'Réservations d\'essai', 'essai') : '')
          . $l('/clients', 'Clients', 'clients') . ($rcp ? $rk('/trajets', 'Trajets et alertes', 'trajets') : ''))
      . $grp($rcp ? '' : 'Site et offre', $l('/contenu', $rcp ? 'Logements' : 'Contenu du site', 'panel') . $l('/chauffeur', 'Chauffeur privé', 'chauf') . $l('/location', 'Location de voitures', 'rent') . $l('/promos', 'Codes promo', 'promos') . $l('/ambassadeurs', 'Ambassadeurs', 'amb') . $l('/avis-clients', 'Avis clients', 'avis', function_exists('cv_counts') && sup_allows($u, '#dir') && ($hn = cv_counts()['hold']) ? '<i class="nb" title="À vérifier">' . $hn . '</i>' : '') . $l('/gains', 'Argent des chauffeurs', 'gains'))
      . $grp('Gestion', ($u['role'] === 'owner' ? $l('/vehicules', 'Véhicules', 'cars') : '') . $l('/stats', 'Statistiques', 'stats') . $l('/ads', 'Publicité', 'ads') . (in_array($u['role'], ['owner', 'manager'], true) ? $l('/offres-flash', 'Offres flash', 'flash') : '') . ($u['role'] === 'owner' ? $l('/guesser', 'Guesser', 'guesser') : '') . $l('/bureaucratie', 'Factures et bureaucratie', 'bureau') . $l('/synchronisation', 'Synchronisation', 'sync') . $l('/moyens-paiement', 'Moyens de paiement', 'pm') . $l('/a-venir', 'Mises à jour en attente', 'pend') . $l('/trash', 'Corbeille', 'trash'))
      . $grp('Équipe', ($u['role'] === 'owner' ? $l('/users', 'Équipe', 'users') : '') . (function_exists('clean_route') ? $l('/appartements', 'Appartements', 'apt') : '') . (function_exists('suivi_route') ? $l('/suivi', 'Suivi des services', 'suivi', sup_allows($u, '#dir') && function_exists('task_counts') && ($sn = task_counts()['sent']) ? '<i class="nb" title="À valider">' . $sn . '</i>' : '') : ''). $l('/taches', 'Tâches', 'tasks') . $l('/telegram', 'Avis Telegram', 'tg') . ($u['role'] === 'owner' ? $l('/log', 'Activité', 'log') : ''))
      . '<div class="g">' . $l('/account', 'Mon compte', 'account') . '<a class="out" href="/logout">' . $nsv('out') . '<span>Se déconnecter</span></a><button type="button" class="sb-t">‹ Réduire le menu</button></div>';
    $tab = fn($href, $t, $k, $ik, $extra = '') => !sup_allows($u, sup_section_of($href)) || !rcp_page($u, $href) ? '' : '<a href="' . $href . '"' . ($cur === $k ? ' class="on"' : '') . '>' . $svg($ik) . '<span>' . $t . '</span>' . $extra . '</a>';
    return '<header class="sv-top"><a class="brand" href="/"><img src="/assets/logo-v2.png" alt="Sabor Voyage" width="62" height="32"><span>Administration</span></a>'
      . '<button class="nv-t" type="button" aria-expanded="false" aria-controls="nv">Menu</button>' . who_chip($u, 'm')
      . '<nav id="nv" class="nv" aria-label="Navigation principale">'
      . '<form class="nv-s" action="/recherche" role="search"><input type="search" name="q" placeholder="Rechercher…" aria-label="Rechercher dans l\'administration" autocomplete="off"><kbd>/</kbd></form>'
      . $nav
      . '</nav></header>' . who_chip($u, 'd')
      . '<nav class="tabbar" aria-label="Raccourcis">' . $tab('/', 'Accueil', 'home', 'home') . $tab('/reservations', 'Réservations', 'resa', 'resa', $badge) . $tab('/stats', 'Stats', 'stats', 'stats') . $tab('/contenu', 'Contenu', 'panel', 'panel') . '<button type="button" class="nv-t2">' . $svg('more') . '<span>Plus</span></button></nav>'
      . '<script>(function(){var b=document.body,E=self!==top;if(E)b.classList.add("emb");try{if(!E&&localStorage.getItem("sb")==="min")b.classList.add("sb-min")}catch(e){}var f=document.createElement("button");f.type="button";f.className="sb-fab";f.setAttribute("aria-label","Menu");f.innerHTML="<svg viewBox=\"0 0 24 24\" width=\"22\" height=\"22\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\"><path d=\"M4 7h16M4 12h16M4 17h16\"/></svg>";var sc=document.createElement("div");sc.className="sb-scrim";b.appendChild(f);b.appendChild(sc);f.onclick=function(){if(b.classList.contains("sb-min")){b.classList.remove("sb-min");b.classList.remove("sb-show");try{localStorage.setItem("sb","open")}catch(e){}}else b.classList.toggle("sb-show")};sc.onclick=function(){b.classList.remove("sb-show")};var c=document.querySelector(".sb-t");if(c)c.onclick=function(){b.classList.add("sb-min");b.classList.remove("sb-show");try{localStorage.setItem("sb","min")}catch(e){}};})();["pagereveal","pageswap"].forEach(function(n){addEventListener(n,function(e){var t=e.viewTransition;if(t){[t.ready,t.finished,t.updateCallbackDone].forEach(function(q){q&&q.catch(function(){})})}})});(function(){var m=document.querySelector(".sv-top"),k="sb-y";try{m.scrollTop=+sessionStorage.getItem(k)||0}catch(e){}var a=m.querySelector(".nv a.on");if(a&&m.scrollHeight>m.clientHeight){var r=a.getBoundingClientRect(),h=m.getBoundingClientRect();if(r.top<h.top+8||r.bottom>h.bottom-8)m.scrollTop+=r.top-h.top-h.height/2}addEventListener("pagehide",function(){try{sessionStorage.setItem(k,m.scrollTop)}catch(e){}})})();(function(){var b=document.body,t=document.querySelector(".nv-t"),t2=document.querySelector(".nv-t2");function o(v){b.classList.toggle("nv-open",v);document.documentElement.style.overflow=v?"hidden":"";t.setAttribute("aria-expanded",v)}t.onclick=function(){o(!b.classList.contains("nv-open"))};t2.onclick=t.onclick;document.addEventListener("keydown",function(e){if(e.key==="Escape")o(false);var a=document.activeElement,f=a&&/^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName);if(e.key==="/"&&!f&&!a.isContentEditable){e.preventDefault();var s=document.querySelector(".nv-s input");if(s){o(true);s.focus()}}})})()</script>';
}
function shell(array $u, string $cur, string $title, string $inner): never {
    page($title, topbar($u, $cur) . '<main class="pn">' . $inner . '</main>' . ($cur === 'home' || $title === 'Réservations' ? '<script src="/assets/live.js?v=' . av('live.js') . '"></script>' : ''), 'pn-page');
}
function panel_page(array $u): never {
    if (function_exists('cal_ext_tag_once')) cal_ext_tag_once();
    $data = doc_all();
    $rcp = $u['role'] === 'reception';
    if ($rcp) $data = array_intersect_key($data, array_flip(['acc', 'cal', 'px'])) + array_fill_keys(KINDS, []);   // la réception ne reçoit ni les tarifs, ni les réglages
    if ($rcp) $data['sg'] = ['rules' => sg_public((array)(doc_all()['sg']['rules'] ?? []))];   // la réception voit les prix majorés, pas le motif des hausses
    if ($rcp && is_array($data['px'] ?? null)) $data['px'] = array_filter($data['px'], fn($k) => !str_starts_with((string)$k, 'x-'), ARRAY_FILTER_USE_KEY) ?: new stdClass();   // ni les prix des attractions
    $tk = [];
    foreach ($data['acc'] as $r) foreach ($r['units'] ?? [] as $un) { $k = $r['id'] . '--' . ($un['id'] ?? ''); $tk[$k] = ical_token($k); }
    $boot = json_encode(['ical' => $tk, 'cron' => !can_edit($u) || $rcp ? '' : admin_base() . '/ical/sync?t=' . ical_token('cron'), 'avis' => !can_edit($u) || $rcp ? ['u' => '', 't' => ''] : ['u' => admin_base() . '/api/avis/import', 't' => avis_token()], 'SV' => $data, 'role' => $u['role'], 'user' => $u['username'], 'csrf' => csrf(), 'media' => rtrim(cfg()['media_url'] ?? '/uploads/', '/') . '/', 'img' => cfg()['public_url'] ?? 'https://saborvoyage.com/'],
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    $pub = h(rtrim(cfg()['public_url'] ?? 'https://saborvoyage.com/', '/'));
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob: $pub https://tiles.openfreemap.org; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; connect-src 'self' https://tiles.openfreemap.org; worker-src blob:; child-src blob:; frame-ancestors " . frame_anc() . "; form-action 'self'; base-uri 'none'");
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Administration · Sabor Voyage</title>'
       . '<link rel="icon" href="/assets/logo-v2.png"><link rel="stylesheet" href="/assets/base.css?v=' . av('base.css') . '"><link rel="stylesheet" href="/assets/panel.css?v=' . av('panel.css') . '">' . ui_css() . '</head><body class="' . ui_body('adm-on') . '">'
       . topbar($u, 'panel') . '<div id="adm"></div>'
       . '<script>window.SVBOOT=' . $boot . ';</script>'
       . '<script src="/assets/pwtoggle.js?v=' . av('pwtoggle.js') . '"></script><script src="/assets/px.js?v=' . av('px.js') . '"></script><script src="/assets/kit.js?v=' . av('kit.js') . '"></script><script src="/assets/store-api.js?v=' . av('store-api.js') . '"></script><script src="/assets/loc.js?v=' . av('loc.js') . '"></script><script src="/assets/legal.js?v=' . av('legal.js') . '"></script><script src="/assets/texts.js?v=' . av('texts.js') . '"></script><script src="/assets/prices.js?v=' . av('prices.js') . '"></script><script src="/assets/dispo.js?v=' . av('dispo.js') . '"></script><script src="/assets/bk-import.js?v=' . av('bk-import.js') . '"></script><script src="/assets/reviews.js?v=' . av('reviews.js') . '"></script><script src="/assets/app.js?v=' . av('app.js') . '"></script>' . adm_js() . '</body></html>';
    exit;
}
