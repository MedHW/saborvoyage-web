<?php
declare(strict_types=1);
/* calendar.saborvoyage.com : calendrier d'équipe (trajets, excursions, logements).
   Utilise la base et le code de l'admin (dossier ../admin) ; les comptes sont ceux de Admin > Équipe > « Accès au calendrier ». */
$A = __DIR__ . '/../admin';
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify', 'teamcal'] as $f) require $A . '/src/' . $f . '.php';
if (!is_file($A . '/config.local.php')) { http_response_code(503); exit('Installation requise.'); }

$path = '/' . trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/', '/');
$method = $_SERVER['REQUEST_METHOD'];
start_session();
function tc_av(string $f): string { return (string)(@filemtime(__DIR__ . '/assets/' . $f) ?: 1); }
function tc_page(string $title, string $body, string $boot = ''): never {
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; connect-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#1C1B18">'
       . '<title>' . h($title) . ' · Sabor Voyage</title><link rel="icon" href="/assets/logo-v2.png"><link rel="stylesheet" href="/assets/tc.css?v=' . tc_av('tc.css') . '"></head><body>' . $body . $boot . '</body></html>';
    exit;
}
function tc_login_page(string $err = '', string $user = ''): never {
    tc_page('Connexion', '<main class="lg"><form class="lg-c" method="post" action="/login"><img src="/assets/logo-v2.png" alt="Sabor Voyage" width="150" height="78"><h1>Calendrier de l\'équipe</h1>'
      . '<input type="hidden" name="csrf" value="' . h(csrf()) . '">'
      . '<label class="f"><span>Utilisateur</span><input name="username" value="' . h($user) . '" autocomplete="username" autocapitalize="none" required autofocus></label>'
      . '<label class="f"><span>Mot de passe</span><input name="password" type="password" autocomplete="current-password" required></label>'
      . ($err ? '<p class="er">' . h($err) . '</p>' : '') . '<button class="bt">Entrer</button></form></main>');
}

/* Changer son propre mot de passe (FR/EN/ES/AR selon le navigateur ; ?l=fr|en|es|ar force la langue). */
function tc_lang(): string {
    $l = (string)($_GET['l'] ?? $_POST['l'] ?? ''); if (!in_array($l, ['fr', 'en', 'es', 'ar'], true)) $l = strtolower(substr((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), 0, 2));
    return in_array($l, ['en', 'es', 'ar'], true) ? $l : 'fr';
}
function tc_t(string $k): string {
    static $T = [
        'pw_link' => ['fr' => 'Mot de passe', 'en' => 'Password', 'es' => 'Contraseña', 'ar' => 'كلمة المرور'],
        'title' => ['fr' => 'Changer mon mot de passe', 'en' => 'Change my password', 'es' => 'Cambiar mi contraseña', 'ar' => 'تغيير كلمة المرور'],
        'cur' => ['fr' => 'Mot de passe actuel', 'en' => 'Current password', 'es' => 'Contraseña actual', 'ar' => 'كلمة المرور الحالية'],
        'new' => ['fr' => 'Nouveau mot de passe (10 caractères minimum)', 'en' => 'New password (10 characters minimum)', 'es' => 'Nueva contraseña (mínimo 10 caracteres)', 'ar' => 'كلمة المرور الجديدة (10 أحرف على الأقل)'],
        'rep' => ['fr' => 'Répéter le nouveau mot de passe', 'en' => 'Repeat the new password', 'es' => 'Repetir la nueva contraseña', 'ar' => 'أعد كتابة كلمة المرور الجديدة'],
        'save' => ['fr' => 'Enregistrer', 'en' => 'Save', 'es' => 'Guardar', 'ar' => 'حفظ'],
        'back' => ['fr' => 'Retour', 'en' => 'Back', 'es' => 'Volver', 'ar' => 'رجوع'],
        'ok' => ['fr' => 'Mot de passe changé.', 'en' => 'Password changed.', 'es' => 'Contraseña cambiada.', 'ar' => 'تم تغيير كلمة المرور.'],
        'bad' => ['fr' => 'Mot de passe actuel incorrect.', 'en' => 'Current password is incorrect.', 'es' => 'La contraseña actual es incorrecta.', 'ar' => 'كلمة المرور الحالية غير صحيحة.'],
        'short' => ['fr' => 'Le nouveau mot de passe doit contenir au moins 10 caractères.', 'en' => 'The new password must have at least 10 characters.', 'es' => 'La nueva contraseña debe tener al menos 10 caracteres.', 'ar' => 'يجب أن تحتوي كلمة المرور الجديدة على 10 أحرف على الأقل.'],
        'diff' => ['fr' => 'Les deux mots de passe ne sont pas identiques.', 'en' => 'The two passwords do not match.', 'es' => 'Las dos contraseñas no coinciden.', 'ar' => 'كلمتا المرور غير متطابقتين.'],
        'same' => ['fr' => 'Choisissez un mot de passe différent de l\'actuel.', 'en' => 'Choose a password different from the current one.', 'es' => 'Elige una contraseña distinta de la actual.', 'ar' => 'اختر كلمة مرور مختلفة عن الحالية.'],
        'csrf' => ['fr' => 'Session expirée : réessayez.', 'en' => 'Session expired: try again.', 'es' => 'Sesión caducada: inténtalo de nuevo.', 'ar' => 'انتهت الجلسة: حاول مرة أخرى.'],
        'wait' => ['fr' => 'Trop d\'essais. Patientez un quart d\'heure.', 'en' => 'Too many attempts. Wait fifteen minutes.', 'es' => 'Demasiados intentos. Espera un cuarto de hora.', 'ar' => 'محاولات كثيرة. انتظر ربع ساعة.'],
    ];
    return $T[$k][tc_lang()] ?? $T[$k]['fr'];
}

if ($path === '/assets/logo-v2.png') { header('Content-Type: image/png'); header('Cache-Control: public, max-age=86400'); readfile($A . '/assets/logo-v2.png'); exit; }
if (preg_match('#^/assets/ph/(ph-[a-f0-9]{16})\.jpg$#', $path, $pm) && is_file($A . '/uploads/' . $pm[1] . '.jpg')) { header('Content-Type: image/jpeg'); header('Cache-Control: public, max-age=604800'); readfile($A . '/uploads/' . $pm[1] . '.jpg'); exit; }
if ($path === '/login' && $method === 'POST') {
    if (!csrf_ok($_POST['csrf'] ?? null)) tc_login_page('Session expirée : réessayez.');
    [$u, $err] = tc_login((string)($_POST['username'] ?? ''), (string)($_POST['password'] ?? ''));
    if (!$u) tc_login_page($err, (string)($_POST['username'] ?? ''));
    session_regenerate_id(true);
    $_SESSION['tc_uid'] = (int)$u['id']; $_SESSION['tc_seen'] = time();
    audit('cal_connexion', ['id' => null, 'username' => 'cal:' . $u['username']], 'user', $u['username']);
    header('Location: /', true, 302); exit;
}
if ($path === '/logout') { unset($_SESSION['tc_uid']); header('Location: /login', true, 302); exit; }
$u = tc_me();
if (!$u) {
    if (str_starts_with($path, '/api/')) json_out(['error' => 'auth'], 401);
    tc_login_page();
}
if ($path === '/password') {
    $msg = ''; $okm = false;
    if ($method === 'POST') {
        $cur = (string)($_POST['cur'] ?? ''); $new = (string)($_POST['new'] ?? ''); $rep = (string)($_POST['rep'] ?? '');
        $key = mb_substr('tcpw:' . $u['username'], 0, 40);
        if (!csrf_ok($_POST['csrf'] ?? null)) $msg = tc_t('csrf');
        elseif (throttled($key)) $msg = tc_t('wait');
        else {
            $row = q('SELECT pass_hash FROM cal_users WHERE id=?', [$u['id']])->fetch();
            $good = $row && $row['pass_hash'] !== '' && password_verify($cur, $row['pass_hash']);
            note_attempt($key, $good);
            if (!$good) $msg = tc_t('bad');
            elseif (mb_strlen($new) < 10) $msg = tc_t('short');
            elseif ($new !== $rep) $msg = tc_t('diff');
            elseif ($new === $cur) $msg = tc_t('same');
            else {
                q('UPDATE cal_users SET pass_hash=? WHERE id=?', [pw_hash($new), $u['id']]);
                audit('cal_user_mdp_self', ['id' => null, 'username' => 'cal:' . $u['username']], 'user', 'cal:' . $u['username']);
                session_regenerate_id(true); $okm = true; $msg = tc_t('ok');
            }
        }
    }
    $L = tc_lang(); $f = fn($n, $lbl, $ac) => '<label class="f"><span>' . tc_t($lbl) . '</span><input name="' . $n . '" type="password" autocomplete="' . $ac . '" required' . ($n === 'cur' ? '' : ' minlength="10"') . '></label>';
    tc_page(tc_t('title'), '<main class="lg"' . ($L === 'ar' ? ' dir="rtl"' : '') . '><form class="lg-c" method="post" action="/password"><h1>' . tc_t('title') . '</h1><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="l" value="' . $L . '">'
      . $f('cur', 'cur', 'current-password') . $f('new', 'new', 'new-password') . $f('rep', 'rep', 'new-password')
      . ($msg ? '<p class="' . ($okm ? 'ok' : 'er') . '">' . h($msg) . '</p>' : '') . '<button class="bt">' . tc_t('save') . '</button> <a href="/">' . tc_t('back') . '</a></form></main>');
}

$mine = tc_user_cals($u);
$slug = ['trajets' => 'tr', 'excursions' => 'ex', 'logements' => 'ac'];

if ($path === '/api/events') {
    $c = (string)($_GET['c'] ?? ''); $a = (string)($_GET['from'] ?? ''); $b = (string)($_GET['to'] ?? '');
    $ok = fn($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int)substr($d, 5, 2), (int)substr($d, 8, 2), (int)substr($d, 0, 4));
    if (!in_array($c, $mine, true)) json_out(['error' => 'forbidden'], 403);
    if (!$ok($a) || !$ok($b) || $b < $a || nights_between($a, $b) > 14) json_out(['error' => 'dates'], 400);
    $ev = tc_events($c, $a, $b, $u);
    $names = array_values(array_unique(array_filter(array_column($ev, 'who'))));
    /* la liste complète des chauffeurs (avec photo et couleur) n'est donnée qu'à qui peut attribuer ; les autres ne reçoivent que les noms de leurs propres événements */
    $drv = tc_can_edit($u) ? tc_drivers() : [];
    $ppl = $drv ? array_column($drv, 'name') : [];
    json_out(['events' => $ev, 'people' => $ppl, 'drivers' => $drv, 'colors' => tc_colors(array_values(array_unique(array_merge($ppl, $names)))), 'photos' => tc_photos(), 'rows' => $c === 'ac' ? tc_rows($u) : [], 'now' => gmdate('c')]);
}
if ($path === '/api/assign' && $method === 'POST') {
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in) || !csrf_ok((string)($in['csrf'] ?? ''))) json_out(['error' => 'csrf'], 403);
    if (!tc_can_edit($u)) json_out(['error' => 'Lecture seule : vous ne pouvez pas attribuer.'], 403);
    $ev = (string)($in['ev'] ?? '');
    if (str_ends_with($ev, '-out') || str_ends_with($ev, '-back')) $cal = 'tr';
    else $cal = ((string)(q('SELECT kind FROM bookings WHERE ref=?', [$ev])->fetch()['kind'] ?? '') === 'exc') ? 'ex' : 'ac';
    if (!in_array($cal, $mine, true)) json_out(['error' => 'forbidden'], 403);
    [$ok, $r] = tc_assign($u, $ev, (string)($in['who'] ?? ''));
    $drv = tc_drivers();
    $ok ? json_out(['ok' => true, 'who' => $r, 'people' => array_column($drv, 'name'), 'drivers' => $drv, 'colors' => tc_colors(array_column($drv, 'name'))]) : json_out(['error' => $r], 400);
}
if ($path === '/api/tasks') {
    if (!tc_can_tasks($u)) json_out(['error' => 'forbidden'], 403);
    if ($method === 'GET') json_out(['me' => tc_label($u), 'tasks' => tc_tasks_list()]);
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in) || !csrf_ok((string)($in['csrf'] ?? ''))) json_out(['error' => 'csrf'], 403);
    $act = (string)($in['a'] ?? '');
    if (!in_array($act, ['add', 'upd', 'del'], true)) json_out(['error' => 'unknown'], 404);
    [$ok, $err] = tc_tasks_do($u, $act, $in);
    $ok ? json_out(['ok' => true]) : json_out(['error' => $err], 400);
}

$hasTasks = tc_can_tasks($u);
$home = $mine ? array_search($mine[0], $slug, true) : ($hasTasks ? 'taches' : '');
if (!$mine && !$hasTasks) tc_page('Calendrier', '<main class="lg"><div class="lg-c"><h1>Aucun calendrier</h1><p>Votre compte n\'a accès à aucun calendrier. Demandez au propriétaire de vous en donner un.</p><a class="bt" href="/logout">Se déconnecter</a></div></main>');
$tabs = function (string $on) use ($mine, $slug, $hasTasks): string {
    $t = ''; foreach ($mine as $k) { $s = array_search($k, $slug, true); $t .= '<a href="/' . $s . '"' . ($k === $on ? ' class="on" aria-current="page"' : '') . '>' . h(TC_CALS[$k]) . '</a>'; }
    if ($hasTasks) $t .= '<a href="/taches"' . ($on === 'tk' ? ' class="on" aria-current="page"' : '') . '>Tâches</a>';
    return $t;
};
$av = function () use ($u): string { $p = photo_url((string)($u['photo'] ?? ''), '/assets/ph/'); return $p ? '<img class="av" src="' . h($p) . '" alt="" width="28" height="28">' : '<i class="av">' . h(mb_strtoupper(mb_substr(tc_label($u), 0, 1))) . '</i>'; };
$meBox = fn() => '<div class="me" id="me"><button type="button" class="avb" aria-label="Mon compte" aria-expanded="false" onclick="var m=document.getElementById(\'me\');m.classList.toggle(\'open\');this.setAttribute(\'aria-expanded\',m.classList.contains(\'open\'))">' . $av() . '</button><span>' . h(tc_label($u)) . '</span><a href="/password">' . tc_t('pw_link') . '</a><a href="/logout">Quitter</a></div>';
if (trim($path, '/') === 'taches') {
    if (!$hasTasks) { http_response_code(403); tc_page('Accès refusé', '<main class="lg"><div class="lg-c"><h1>Accès refusé</h1><p>Les tâches ne sont pas activées pour votre compte.</p><a class="bt" href="/">Retour</a></div></main>'); }
    $boot = '<script>window.TK=' . json_encode(['csrf' => csrf(), 'user' => tc_label($u)], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ';</script><script src="/assets/tk.js?v=' . tc_av('tk.js') . '"></script>';
    tc_page('Tâches', '<header class="top"><a class="brand" href="/"><img src="/assets/logo-v2.png" alt="Sabor Voyage" width="62" height="32"></a><nav class="tabs" aria-label="Sections">' . $tabs('tk') . '</nav>' . $meBox() . '</header><div id="app" class="tk"></div>', $boot);
}
$cal = $slug[trim($path, '/')] ?? null;
if ($cal === null) { header('Location: /' . $home, true, 302); exit; }
if (!in_array($cal, $mine, true)) { http_response_code(403); tc_page('Accès refusé', '<main class="lg"><div class="lg-c"><h1>Accès refusé</h1><p>Ce calendrier n\'est pas autorisé pour votre compte.</p><a class="bt" href="/">Retour</a></div></main>'); }

$boot = '<script>window.TC=' . json_encode(['cal' => $cal, 'user' => tc_label($u), 'edit' => tc_can_edit($u), 'restricted' => tc_role($u) !== 'coord', 'csrf' => csrf(), 'today' => today_ma(), 'cals' => array_map(fn($k) => [$k, array_search($k, $slug, true), TC_CALS[$k]], $mine)],
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ';</script><script src="/assets/tc.js?v=' . tc_av('tc.js') . '"></script>';
tc_page(TC_CALS[$cal], '<header class="top"><a class="brand" href="/"><img src="/assets/logo-v2.png" alt="Sabor Voyage" width="62" height="32"></a><nav class="tabs" aria-label="Calendriers">' . $tabs($cal) . '</nav>'
  . $meBox() . '</header><div id="app"></div>', $boot);
