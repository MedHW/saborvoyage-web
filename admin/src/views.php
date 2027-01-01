<?php
require_once __DIR__ . '/support.php';
require_once __DIR__ . '/nav.php';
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
/* Apparence de l'administration : assets/ui.css (pages) puis assets/v3.css (navigation et finitions), chargé en dernier. */
function ui_variant(): string { return 'v3'; }
function adm_js(): string { return '<script src="/assets/pwtoggle.js?v=' . av('pwtoggle.js') . '"></script><script src="/assets/adm-i18n.js?v=' . av('adm-i18n.js') . '"></script><script src="/assets/adm-dict.js?v=' . av('adm-dict.js') . '"></script>'; }
function ui_css(): string { return '<style>@media(prefers-reduced-motion:no-preference){@view-transition{navigation:auto}}</style><link rel="stylesheet" href="/assets/ui.css?v=' . av('ui.css') . '"><link rel="stylesheet" href="/assets/v3.css?v=' . av('v3.css') . '">' . (essai_env() ? essai_theme() : ''); }
/** Admin de pruebas (admin-essai): mismo amarillo y misma banda que la app SV ESSAI (#F2B705, texto #1C1B18, «ESSAI · MODE TEST»), fondo apenas más cálido.
 *  Solo se emite en el entorno de pruebas: el admin real no cambia en nada. */
function essai_theme(): string {
    return '<style id="essai-theme">'
      . 'html body.ui{--paper:#F8F1D8;--surface:#FFFCEF;--line:#E2D8AE;--line2:#F0E7C6;--e0:22px;padding-top:22px}'
      . 'html body.ui::before{content:"ESSAI \00B7  MODE TEST";position:fixed;z-index:2147483000;left:0;right:0;top:0;height:22px;line-height:22px;text-align:center;font:700 12px/22px system-ui,sans-serif;letter-spacing:.14em;color:#1C1B18;background:#F2B705;pointer-events:none}'
      . 'html .n3-b,html .n3-bot{background:#F2B705;color:#1C1B18}html .n3-logo img{filter:brightness(0)}'
      . 'html .n3-g a,html body.ui .n3-bot a,html body.ui .n3-bot button{color:#4A3A00}html .n3-g a:hover,html body.ui .n3-bot a.on{color:#1C1B18}html .n3-g a.on{background:#1C1B18;color:#fff}'
      . 'html .n3-ib:hover,html .n3-w summary:hover{background:rgba(28,27,24,.1)}'
      . '</style>';
}
function ui_body(string $extra = ''): string { return trim(($extra === '' ? 'sv-bare ' : '') . $extra . ' ui ui-' . ui_variant()); }
/** Pastille du menu : réservations à regarder (paiement à vérifier ou solde à encaisser). */
function nav_todo(): int {
    try { return (int)q('SELECT COUNT(*) c FROM bookings WHERE ' . SV_SQL_REAL . ' AND (' . RS_CHECK_SQL . ' OR ' . RS_BAL_SQL . ')')->fetch()['c']; } catch (Throwable $e) { return 0; }
}
function shell(array $u, string $cur, string $title, string $inner): never {
    page($title, topbar($u, $cur) . '<main class="pn">' . $inner . '</main>' . ($cur === 'home' || $cur === 'today' || $title === 'Réservations' ? '<script src="/assets/live.js?v=' . av('live.js') . '"></script>' : '') . (function_exists('ptn_live_js') ? ptn_live_js($u) : ''), 'pn-page');
}
function panel_page(array $u): never {
    if (function_exists('cal_ext_tag_once')) cal_ext_tag_once();
    $data = doc_all();
    $gst = $u['role'] === 'gestion'; $rcp = $u['role'] === 'reception' || $gst;   // comptes limités : ils ne reçoivent que les documents qu'ils peuvent modifier
    if ($rcp) $data = array_intersect_key($data, array_flip($gst ? array_merge(['acc', 'exc', 'cal', 'px'], pxr_can($u, 'trf') ? ['fleet', 'loc', 'tarif'] : []) : ['acc', 'cal', 'px'])) + array_fill_keys(KINDS, []);   // ni les tarifs des transferts, ni les réglages
    if ($rcp) $data['sg'] = ['rules' => sg_public((array)(doc_all()['sg']['rules'] ?? []))];   // la réception voit les prix majorés, pas le motif des hausses
    if ($rcp && !$gst && is_array($data['px'] ?? null)) $data['px'] = array_filter($data['px'], fn($k) => !str_starts_with((string)$k, 'x-'), ARRAY_FILTER_USE_KEY) ?: new stdClass();   // ni les prix des attractions
    $tk = [];
    foreach ($data['acc'] as $r) $tk += ical_tokens_for((string)$r['id'], $r);
    $boot = json_encode(['ical' => $tk, 'cron' => !can_edit($u) || $rcp ? '' : admin_base() . '/ical/sync?t=' . ical_token('cron'), 'avis' => !can_edit($u) || $rcp ? ['u' => '', 't' => ''] : ['u' => admin_base() . '/api/avis/import', 't' => avis_token()], 'SV' => $data, 'pxr' => $gst ? pxr_list('gestion') : null, 'role' => $u['role'], 'user' => $u['username'], 'csrf' => csrf(), 'media' => rtrim(cfg()['media_url'] ?? '/uploads/', '/') . '/', 'img' => cfg()['public_url'] ?? 'https://saborvoyage.com/'],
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
