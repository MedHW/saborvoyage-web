<?php
/* version por fecha del archivo: el navegador (y el CDN) recargan el CSS/JS en cuanto cambia */
function av(string $f): string { return (string)(@filemtime(__DIR__ . '/../assets/' . $f) ?: 1); }
function page(string $title, string $body, string $class = '', string $formAction = ''): never {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https://saborvoyage.com https://www.saborvoyage.com; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; connect-src 'self'; frame-ancestors 'none'; form-action 'self' " . $formAction . "; base-uri 'none'");
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<meta name="robots" content="noindex,nofollow"><title>' . h($title) . ' · Sabor Voyages</title>'
       . '<link rel="icon" href="/assets/logo.png"><link rel="stylesheet" href="/assets/base.css?v=' . av('base.css') . '"><link rel="stylesheet" href="/assets/panel.css?v=' . av('panel.css') . '"><link rel="stylesheet" href="/assets/resa.css?v=' . av('resa.css') . '"><link rel="stylesheet" href="/assets/promo.css?v=' . av('promo.css') . '"></head>'
       . '<body class="' . h($class) . '">' . $body . '</body></html>';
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
function topbar(array $u, string $cur = ''): string {
    $l = fn($href, $t, $k) => '<a href="' . $href . '"' . ($cur === $k ? ' class="on"' : '') . '>' . $t . '</a>';
    return '<header class="sv-top"><img src="/assets/logo.png" alt="Sabor Voyages" width="62" height="32"><b>Administration</b>'
      . $l('/', 'Contenu', 'panel') . $l('/reservations', 'Réservations', 'resa') . $l('/promos', 'Codes promo', 'promos') . $l('/stats', 'Statistiques', 'stats') . $l('/bureaucratie', 'Bureaucratie', 'bureau') . $l('/trash', 'Corbeille', 'trash') . ($u['role'] === 'owner' ? $l('/users', 'Équipe', 'users') . $l('/log', 'Activité', 'log') : '')
      . $l('/account', 'Mon compte', 'account') . '<a class="out" href="/logout">Sortir</a></header>';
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
       . '<link rel="icon" href="/assets/logo.png"><link rel="stylesheet" href="/assets/base.css?v=' . av('base.css') . '"><link rel="stylesheet" href="/assets/panel.css?v=' . av('panel.css') . '"></head><body class="adm-on">'
       . topbar($u, 'panel') . '<div id="adm"></div>'
       . '<script>window.SVBOOT=' . $boot . ';</script>'
       . '<script src="/assets/px.js?v=' . av('px.js') . '"></script><script src="/assets/kit.js?v=' . av('kit.js') . '"></script><script src="/assets/store-api.js?v=' . av('store-api.js') . '"></script><script src="/assets/loc.js?v=' . av('loc.js') . '"></script><script src="/assets/legal.js?v=' . av('legal.js') . '"></script><script src="/assets/texts.js?v=' . av('texts.js') . '"></script><script src="/assets/prices.js?v=' . av('prices.js') . '"></script><script src="/assets/bk-import.js?v=' . av('bk-import.js') . '"></script><script src="/assets/reviews.js?v=' . av('reviews.js') . '"></script><script src="/assets/app.js?v=' . av('app.js') . '"></script></body></html>';
    exit;
}
