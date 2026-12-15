<?php
/* version por fecha del archivo: el navegador (y el CDN) recargan el CSS/JS en cuanto cambia */
function av(string $f): string { return (string)(@filemtime(__DIR__ . '/../assets/' . $f) ?: 1); }
function page(string $title, string $body, string $class = '', string $formAction = ''): never {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https://saborvoyage.com https://www.saborvoyage.com; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; connect-src 'self'; frame-ancestors 'none'; form-action 'self' " . $formAction . "; base-uri 'none'");
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<meta name="robots" content="noindex,nofollow"><title>' . h($title) . ' · Sabor Voyages</title>'
       . '<link rel="icon" href="/assets/logo.png"><link rel="stylesheet" href="/assets/base.css?v=' . av('base.css') . '"><link rel="stylesheet" href="/assets/panel.css?v=' . av('panel.css') . '"><link rel="stylesheet" href="/assets/resa.css?v=' . av('resa.css') . '"><link rel="stylesheet" href="/assets/promo.css?v=' . av('promo.css') . '">' . ui_css() . '</head>'
       . '<body class="' . h(ui_body($class)) . '">' . $body . '</body></html>';
    exit;
}
function field(string $label, string $name, string $type = 'text', string $extra = '', string $val = ''): string {
    return '<label class="sv-f"><span>' . $label . '</span><input name="' . $name . '" type="' . $type . '" value="' . h($val) . '" ' . $extra . '></label>';
}
function login_page(string $err = '', string $user = ''): never {
    page('Connexion', '<div class="sv-login"><form class="sv-card" method="post" action="/login">'
      . '<img src="/assets/logo.png" alt="Sabor Voyages" width="170" height="88"><h1>Espace administrateur</h1>'
      . '<input type="hidden" name="csrf" value="' . h(csrf()) . '">'
      . field('Utilisateur', 'username', 'text', 'autocomplete="username" autocapitalize="none" required autofocus', $user)
      . field('Mot de passe', 'password', 'password', 'autocomplete="current-password" required')
      . ($err ? '<p class="sv-err">' . h($err) . '</p>' : '') . '<button class="sv-btn">Continuer</button></form></div>');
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
/* Apparence : ?ui=a|b choisit une des deux variantes à l'essai (mémorisée 30 jours dans ce navigateur). A est la recommandée. */
function ui_variant(): string {
    static $v = null;
    if ($v !== null) return $v;
    $v = (string)($_COOKIE['svui'] ?? 'a');
    if (isset($_GET['ui']) && in_array($_GET['ui'], ['a', 'b'], true)) {
        $v = (string)$_GET['ui'];
        if (!headers_sent()) setcookie('svui', $v, ['expires' => time() + 30 * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => is_https()]);
    }
    return in_array($v, ['a', 'b'], true) ? $v : 'a';
}
function ui_css(): string { return '<link rel="stylesheet" href="/assets/ui.css?v=' . av('ui.css') . '">'; }
function ui_body(string $extra = ''): string { return trim($extra . ' ui ui-' . ui_variant()); }
/** Pastille du menu : réservations à regarder (paiement à vérifier ou solde à encaisser). */
function nav_todo(): int {
    try { return (int)q('SELECT COUNT(*) c FROM bookings WHERE gateway<>\'sandbox\' AND (' . RS_CHECK_SQL . ' OR ' . RS_BAL_SQL . ')')->fetch()['c']; } catch (Throwable $e) { return 0; }
}
function topbar(array $u, string $cur = ''): string {
    $ic = [
        'home' => '<path d="M3 11l9-8 9 8M5 10v10h5v-6h4v6h5V10"/>', 'resa' => '<path d="M4 6h16M4 12h16M4 18h10"/>', 'stats' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'panel' => '<path d="M4 4h16v16H4zM4 10h16M10 10v10"/>', 'more' => '<path d="M5 12h.01M12 12h.01M19 12h.01"/>',
    ];
    $svg = fn($k) => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $ic[$k] . '</svg>';
    $todo = nav_todo();
    $l = fn($href, $t, $k, $extra = '') => '<a href="' . $href . '"' . ($cur === $k ? ' class="on" aria-current="page"' : '') . '>' . $t . $extra . '</a>';
    $badge = $todo ? '<i class="nb" title="À regarder">' . $todo . '</i>' : '';
    $main = $l('/', 'Accueil', 'home') . $l('/reservations', 'Réservations', 'resa', $badge) . $l('/stats', 'Statistiques', 'stats') . $l('/contenu', 'Contenu du site', 'panel');
    $mgmt = $l('/promos', 'Codes promo', 'promos') . $l('/bureaucratie', 'Factures', 'bureau') . $l('/trash', 'Corbeille', 'trash');
    $acct = ($u['role'] === 'owner' ? $l('/users', 'Équipe', 'users') . $l('/log', 'Activité', 'log') : '') . $l('/account', 'Mon compte', 'account') . '<a class="out" href="/logout">Se déconnecter</a>';
    $tab = fn($href, $t, $k, $ik, $extra = '') => '<a href="' . $href . '"' . ($cur === $k ? ' class="on"' : '') . '>' . $svg($ik) . '<span>' . $t . '</span>' . $extra . '</a>';
    return '<header class="sv-top"><a class="brand" href="/"><img src="/assets/logo.png" alt="Sabor Voyages" width="62" height="32"><span>Administration</span></a>'
      . '<button class="nv-t" type="button" aria-expanded="false" aria-controls="nv">Menu</button>'
      . '<nav id="nv" class="nv" aria-label="Navigation principale">'
      . '<form class="nv-s" action="/reservations" role="search"><input type="search" name="q" placeholder="Rechercher une réservation" aria-label="Rechercher une réservation" autocomplete="off"><kbd>/</kbd></form>'
      . '<div class="g">' . $main . '</div><div class="g"><span class="gl">Gestion</span>' . $mgmt . '</div><div class="g"><span class="gl">Compte</span>' . $acct . '</div>'
      . '</nav></header>'
      . '<nav class="tabbar" aria-label="Raccourcis">' . $tab('/', 'Accueil', 'home', 'home') . $tab('/reservations', 'Réservations', 'resa', 'resa', $badge) . $tab('/stats', 'Stats', 'stats', 'stats') . $tab('/contenu', 'Contenu', 'panel', 'panel') . '<button type="button" class="nv-t2">' . $svg('more') . '<span>Plus</span></button></nav>' . ui_preview()
      . '<script>(function(){var b=document.body,t=document.querySelector(".nv-t"),t2=document.querySelector(".nv-t2");function o(v){b.classList.toggle("nv-open",v);t.setAttribute("aria-expanded",v)}t.onclick=function(){o(!b.classList.contains("nv-open"))};t2.onclick=t.onclick;document.addEventListener("keydown",function(e){if(e.key==="Escape")o(false);var a=document.activeElement,f=a&&/^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName);if(e.key==="/"&&!f&&!a.isContentEditable){e.preventDefault();var s=document.querySelector(".nv-s input");if(s){o(true);s.focus()}}})})()</script>';
}
/** Aperçu des deux apparences : disparaît dès que Mohamed a choisi. */
function ui_preview(): string {
    $v = ui_variant(); $q = $_GET; unset($q['ui']);
    $href = fn($x) => h(strtok($_SERVER['REQUEST_URI'], '?') . '?' . http_build_query($q + ['ui' => $x]));
    return '<div class="pv"><span>Aperçu</span><a href="' . $href('a') . '"' . ($v === 'a' ? ' class="on"' : '') . '>A · Latérale</a><a href="' . $href('b') . '"' . ($v === 'b' ? ' class="on"' : '') . '>B · Horizontale</a></div>';
}
function shell(array $u, string $cur, string $title, string $inner): never {
    page($title, topbar($u, $cur) . '<main class="pn">' . $inner . '</main>', 'pn-page');
}
function panel_page(array $u): never {
    $data = doc_all();
    $tk = [];
    foreach ($data['acc'] as $r) foreach ($r['units'] ?? [] as $un) { $k = $r['id'] . '--' . ($un['id'] ?? ''); $tk[$k] = ical_token($k); }
    $boot = json_encode(['ical' => $tk, 'cron' => admin_base() . '/ical/sync?t=' . ical_token('cron'), 'avis' => ['u' => admin_base() . '/api/avis/import', 't' => avis_token()], 'SV' => $data, 'role' => $u['role'], 'user' => $u['username'], 'csrf' => csrf(), 'media' => rtrim(cfg()['media_url'] ?? '/uploads/', '/') . '/', 'img' => cfg()['public_url'] ?? 'https://saborvoyage.com/'],
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    $pub = h(rtrim(cfg()['public_url'] ?? 'https://saborvoyage.com/', '/'));
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob: $pub https://tiles.openfreemap.org; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; connect-src 'self' https://tiles.openfreemap.org; worker-src blob:; child-src blob:; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Administration · Sabor Voyages</title>'
       . '<link rel="icon" href="/assets/logo.png"><link rel="stylesheet" href="/assets/base.css?v=' . av('base.css') . '"><link rel="stylesheet" href="/assets/panel.css?v=' . av('panel.css') . '">' . ui_css() . '</head><body class="' . ui_body('adm-on') . '">'
       . topbar($u, 'panel') . '<div id="adm"></div>'
       . '<script>window.SVBOOT=' . $boot . ';</script>'
       . '<script src="/assets/px.js?v=' . av('px.js') . '"></script><script src="/assets/kit.js?v=' . av('kit.js') . '"></script><script src="/assets/store-api.js?v=' . av('store-api.js') . '"></script><script src="/assets/loc.js?v=' . av('loc.js') . '"></script><script src="/assets/legal.js?v=' . av('legal.js') . '"></script><script src="/assets/texts.js?v=' . av('texts.js') . '"></script><script src="/assets/prices.js?v=' . av('prices.js') . '"></script><script src="/assets/bk-import.js?v=' . av('bk-import.js') . '"></script><script src="/assets/reviews.js?v=' . av('reviews.js') . '"></script><script src="/assets/app.js?v=' . av('app.js') . '"></script></body></html>';
    exit;
}
