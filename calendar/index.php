<?php
declare(strict_types=1);
/* calendar.saborvoyage.com : calendrier d'équipe (trajets, excursions, logements).
   Utilise la base et le code de l'admin (dossier ../admin) ; les comptes sont ceux de Admin > Équipe > « Accès au calendrier ». */
$A = __DIR__ . '/../admin';
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify', 'teamcal', 'app', 'clean', 'vehicle', 'tgdrv', 'bank', 'guesser', 'appshell'] as $f) require $A . '/src/' . $f . '.php';
if (!is_file(conf_file())) { http_response_code(503); exit('Installation requise.'); }

$path = '/' . trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/', '/');
$method = $_SERVER['REQUEST_METHOD'];
start_session();
function tc_av(string $f): string { return (string)(@filemtime(__DIR__ . '/assets/' . $f) ?: 1); }
function sc_av(string $f): string { return (string)(@filemtime(__DIR__ . '/../admin/assets/' . $f) ?: 1); }
function tc_page(string $title, string $body, string $boot = ''): never {
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; connect-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#1C1B18">'
       . '<title>' . h($title) . ' · Sabor Voyage</title><link rel="icon" href="/assets/logo-v2.png"><link rel="stylesheet" href="/assets/svcal.css?v=' . sc_av('svcal.css') . '"><link rel="stylesheet" href="/assets/tc.css?v=' . tc_av('tc.css') . '"></head><body>' . $body . $boot . '<script src="/assets/pwtoggle.js?v=' . tc_av('pwtoggle.js') . '"></script></body></html>';
    exit;
}
function tc_login_page(string $err = '', string $user = ''): never {
    tc_page('Connexion', '<main class="lg"><form class="lg-c" method="post" action="/login"><img src="/assets/logo-v2.png" alt="Sabor Voyage" width="150" height="78"><h1>Calendrier de l\'équipe</h1>'
      . '<input type="hidden" name="csrf" value="' . h(csrf()) . '">'
      . '<label class="f"><span>Utilisateur</span><input name="username" value="' . h($user) . '" autocomplete="username" autocapitalize="none" required autofocus></label>'
      . '<label class="f"><span>Mot de passe</span><input name="password" type="password" autocomplete="current-password" required></label>'
      . '<label class="ck"><input type="checkbox" name="keep" value="1"> Rester connecté sur cet appareil</label>'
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
        'new' => ['fr' => 'Nouveau mot de passe (4 caractères minimum)', 'en' => 'New password (4 characters minimum)', 'es' => 'Nueva contraseña (mínimo 4 caracteres)', 'ar' => 'كلمة المرور الجديدة (4 أحرف على الأقل)'],
        'rep' => ['fr' => 'Répéter le nouveau mot de passe', 'en' => 'Repeat the new password', 'es' => 'Repetir la nueva contraseña', 'ar' => 'أعد كتابة كلمة المرور الجديدة'],
        'save' => ['fr' => 'Enregistrer', 'en' => 'Save', 'es' => 'Guardar', 'ar' => 'حفظ'],
        'back' => ['fr' => 'Retour', 'en' => 'Back', 'es' => 'Volver', 'ar' => 'رجوع'],
        'ok' => ['fr' => 'Mot de passe changé.', 'en' => 'Password changed.', 'es' => 'Contraseña cambiada.', 'ar' => 'تم تغيير كلمة المرور.'],
        'bad' => ['fr' => 'Mot de passe actuel incorrect.', 'en' => 'Current password is incorrect.', 'es' => 'La contraseña actual es incorrecta.', 'ar' => 'كلمة المرور الحالية غير صحيحة.'],
        'short' => ['fr' => 'Le nouveau mot de passe doit contenir au moins 10 caractères.', 'en' => 'The new password must have at least 10 characters.', 'es' => 'La nueva contraseña debe tener al menos 10 caracteres.', 'ar' => 'يجب أن تحتوي كلمة المرور الجديدة على 10 أحرف على الأقل.'],
        'diff' => ['fr' => 'Les deux mots de passe ne sont pas identiques.', 'en' => 'The two passwords do not match.', 'es' => 'Las dos contraseñas no coinciden.', 'ar' => 'كلمتا المرور غير متطابقتين.'],
        'same' => ['fr' => 'Choisissez un mot de passe différent de l\'actuel.', 'en' => 'Choose a password different from the current one.', 'es' => 'Elige una contraseña distinta de la actual.', 'ar' => 'اختر كلمة مرور مختلفة عن الحالية.'],
        'ask_t' => ['fr' => 'Demander un nouveau mot de passe', 'en' => 'Request a new password', 'es' => 'Pedir una contraseña nueva', 'ar' => 'طلب كلمة مرور جديدة'],
        'ask_d' => ['fr' => 'L\'administration le change et vous le transmet.', 'en' => 'Administration changes it and sends it to you.', 'es' => 'La administración la cambia y te la envía.', 'ar' => 'تغيّرها الإدارة وترسلها إليك.'],
        'ask_go' => ['fr' => 'Envoyer la demande', 'en' => 'Send the request', 'es' => 'Enviar la petición', 'ar' => 'إرسال الطلب'],
        'ask_ok' => ['fr' => 'Demande envoyée à l\'administration.', 'en' => 'Request sent to administration.', 'es' => 'Petición enviada a la administración.', 'ar' => 'تم إرسال الطلب إلى الإدارة.'],
        'csrf' => ['fr' => 'Session expirée : réessayez.', 'en' => 'Session expired: try again.', 'es' => 'Sesión caducada: inténtalo de nuevo.', 'ar' => 'انتهت الجلسة: حاول مرة أخرى.'],
        'wait' => ['fr' => 'Trop d\'essais. Patientez un quart d\'heure.', 'en' => 'Too many attempts. Wait fifteen minutes.', 'es' => 'Demasiados intentos. Espera un cuarto de hora.', 'ar' => 'محاولات كثيرة. انتظر ربع ساعة.'],
    ];
    return $T[$k][tc_lang()] ?? $T[$k]['fr'];
}

if ($path === '/assets/logo-v2.png') { header('Content-Type: image/png'); header('Cache-Control: public, max-age=86400'); readfile($A . '/assets/logo-v2.png'); exit; }
if (preg_match('#^/assets/((?:svcal|svtask)\.(js|css))$#', $path, $pm)) { header('Content-Type: ' . ($pm[2] === 'js' ? 'text/javascript' : 'text/css') . '; charset=utf-8'); header('Cache-Control: public, max-age=604800'); readfile($A . '/assets/' . $pm[1]); exit; }   // calendrier commun à l'administration, au calendrier et à l'application
if (preg_match('#^/assets/ph/(ph-[a-f0-9]{16})\.jpg$#', $path, $pm) && is_file($A . '/uploads/' . $pm[1] . '.jpg')) { header('Content-Type: image/jpeg'); header('Cache-Control: public, max-age=604800'); readfile($A . '/uploads/' . $pm[1] . '.jpg'); exit; }
/* ---------- Application Android (PWA) : /app ---------- */
if ($path === '/cron/app') {
    if (!hash_equals(ical_token('cron-app'), (string)($_GET['t'] ?? ''))) { http_response_code(404); exit('Not found'); }
    header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store');
    try { require_once $A . '/src/partner.php'; require_once $A . '/src/third.php'; ptn_tick_all(); } catch (Throwable $e) {}   // sous-traitance : un délai dépassé passe le service au partenaire suivant
    $r = app_tick(true); nt_meta_set('app_last', gmdate('Y-m-d H:i:s')); echo 'ok ' . json_encode($r) . "\n"; exit;
}
if ($path === '/app/sso') {   // entrée depuis l'administration (réception) : jeton à usage unique, 60 s
    ensure_app_schema(); $t = (string)($_GET['t'] ?? ''); $k = sso_key('sso:', $t); $v = preg_match('/^[a-f0-9]{48}$/', $t) ? nt_meta_get($k) : null;
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer');
    if ($v !== null) { nt_meta_set($k, ''); }
    [$uid, $exp] = $v ? array_pad(explode('|', $v), 2, '0') : ['0', '0'];
    $au = (int)$uid > 0 && (int)$exp >= time() ? q("SELECT * FROM cal_users WHERE id=? AND active=1 AND role='boss'", [(int)$uid])->fetch() : null;
    $old = (string)($_COOKIE[APP_COOKIE] ?? '');
    if (preg_match('/^[a-f0-9]{64}$/', $old)) q('DELETE FROM app_dev WHERE tok=?', [hash('sha256', $old)]);   // jamais de session précédente conservée dans ce navigateur
    if (!$au) { app_logout(); header('Location: /app', true, 302); exit; }
    app_issue($au, true); $want = (int)$au['id'];
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>…</title><script>try{Object.keys(localStorage).filter(function(k){return k.indexOf("sv_day_")===0}).forEach(function(k){localStorage.removeItem(k)})}catch(e){}'
      . 'fetch("/app/api/day",{credentials:"same-origin",headers:{"X-SV-App":"1"}}).then(function(r){return r.json()}).then(function(d){if(d&&d.me&&d.me.id===' . $want . ')location.replace("/app");else fetch("/app/api/logout",{method:"POST",credentials:"same-origin",headers:{"X-SV-App":"1","Content-Type":"application/json"},body:"{}"}).then(function(){location.replace("/app")})}).catch(function(){location.replace("/app")})</script><noscript><a href="/app">Continuer</a></noscript>'; exit;   // page intermédiaire : le cookie Strict part avec la navigation suivante
}
if ($path === '/app/manifest.webmanifest') {
    header('Content-Type: application/manifest+json'); header('Cache-Control: no-cache');
    echo json_encode(['name' => 'Sabor Voyage Équipe', 'short_name' => 'SV Équipe', 'description' => 'Services du jour, chauffeurs et alertes en temps réel.', 'lang' => 'fr', 'start_url' => '/app', 'scope' => '/', 'display' => 'standalone', 'orientation' => 'portrait',
        'background_color' => '#1C1B18', 'theme_color' => '#1C1B18',
        'icons' => [['src' => '/assets/app-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'], ['src' => '/assets/app-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'], ['src' => '/assets/app-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable']]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
if ($path === '/app/www.json' || str_starts_with($path, '/app/www/')) appshell_serve($path);   // pantallas de la app instalada, para que se actualice sola
if ($path === '/app' || $path === '/app/') {
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob: https://tiles.openfreemap.org https://saborvoyage.com https://www.saborvoyage.com; style-src 'self' 'unsafe-inline'; script-src 'self'; connect-src 'self' https://tiles.openfreemap.org; worker-src 'self' blob:; child-src blob:; frame-src " . rtrim(preg_replace('#^(https?://[^/]+).*$#', '$1', app_admin_url()), '/') . "; frame-ancestors 'none'; form-action 'self'; base-uri 'none'; manifest-src 'self'");
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#1C1B18">'
       . '<title>Sabor Voyage · Équipe</title><link rel="manifest" href="/app/manifest.webmanifest"><link rel="icon" href="/assets/app-192.png"><link rel="apple-touch-icon" href="/assets/app-192.png">'
       . implode('', array_map(fn($f) => '<link rel="stylesheet" href="/assets/' . $f . '?v=' . filemtime(appshell_src($f)) . '">', appshell_conf()['css'])) . '</head><body><div id="root"></div>'
       . implode('', array_map(fn($f) => '<script src="/assets/' . $f . '?v=' . filemtime(appshell_src($f)) . '"></script>', appshell_conf()['js'])) . '</body></html>';
    exit;
}
if (str_starts_with($path, '/app/api/')) {
    header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
    ensure_app_schema();
    $api = substr($path, 9);
    $in = [];
    if ($method === 'POST') {
        if (($_SERVER['HTTP_X_SV_APP'] ?? '') !== '1') json_out(['error' => 'csrf'], 403); // en-tête personnalisé : un autre site ne peut pas l'envoyer
        $raw = file_get_contents('php://input'); $in = strlen($raw) < ($api === 'task' ? TASK_IMG_B64 + 20000 : 20000) ? json_decode($raw, true) : null;   // seules les étapes d'un service portent une photo
        if (!is_array($in)) json_out(['error' => 'json'], 400);
    }
    if ($api === 'login' && $method === 'POST') {
        $native = !empty($in['native']);   // application installée : toujours « rester connecté », et elle garde aussi le jeton de son côté
        [$au, $err, $tk] = array_pad(app_login((string)($in['username'] ?? ''), (string)($in['password'] ?? ''), $native || !empty($in['keep'])), 3, '');
        if ($au) { session_regenerate_id(true); $_SESSION['tc_uid'] = (int)$au['id']; $_SESSION['tc_pv'] = pw_mark($au); $_SESSION['tc_seen'] = time(); } // y el calendario también queda abierto
        $au ? json_out(['ok' => true] + ($native ? ['tok' => $tk] : [])) : json_out(['error' => $err ?: 'auth'], 401);
    }
    $au = app_me();
    if (!$au) json_out(['error' => 'auth'], 401);
    team_cookie();
    if (app_role($au) === 'clean') clean_api($au, $api, $method, $in, fn($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int)substr($d, 5, 2), (int)substr($d, 8, 2), (int)substr($d, 0, 4)));   // rang Ménage : liste blanche, tout le reste = 403 avant d'être lu
    $isAdmin = app_role($au) === 'admin';
    $okDay = fn($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int)substr($d, 5, 2), (int)substr($d, 8, 2), (int)substr($d, 0, 4));
    if ($api === 'poli/role' && $method === 'POST') {   // solo essai + usuario «poli»; el servidor decide, el selector solo lo pide
        if (!poli_active($au) || !poli_set_role($au, (string)($in['role'] ?? ''))) json_out(['error' => 'forbidden'], 403);
        json_out(['ok' => true]);
    }
    if ($api === 'logout' && $method === 'POST') { app_logout(); unset($_SESSION['tc_uid']); json_out(['ok' => true]); }
    if ($api === 'day') {
        $d = (string)($_GET['d'] ?? today_ma()); if (!$okDay($d)) json_out(['error' => 'date'], 400);
        try { app_tick(); } catch (Throwable $e) {}
        $pl = app_day_payload($au, $d);
        if (appshell_old_stop($au)) $pl = appshell_old_day($au, $pl);
        json_out($pl);
    }
    if (($api === 'range' || $api === 'search') && appshell_old_stop($au)) json_out(['events' => []]);   // paquete antiguo: solo la tarjeta que pide actualizar
    if ($api === 'range') {
        $a = (string)($_GET['from'] ?? ''); $b = (string)($_GET['to'] ?? '');
        if (!$okDay($a) || !$okDay($b) || $b < $a || nights_between($a, $b) > 45) json_out(['error' => 'dates'], 400);
        json_out(app_range_payload($au, $a, $b));
    }
    if ($api === 'feed') {   // Accueil : journal du jour, seulement la propriété ; tout autre compte reçoit 403 sans aucune donnée
        if (!app_feed_ok($au)) json_out(['error' => 'forbidden'], 403);
        $d = (string)($_GET['d'] ?? today_ma()); if (!$okDay($d) || abs(nights_between(today_ma(), $d)) > 400) json_out(['error' => 'date'], 400);
        json_out(app_feed($au, $d));
    }
    if ($api === 'search') json_out(app_search_payload($au, (string)($_GET['q'] ?? '')));
    if ($api === 'sync') json_out(['v' => app_sync_ver($au), 'chat' => (int)q('SELECT COALESCE(MAX(id),0) m FROM app_chat WHERE staff_id=? OR driver_id=?', [$au['id'], $au['id']])->fetch()['m']]);
    if ($api === 'loc' && $method === 'POST') { $okl = app_loc_save($au, (float)($in['lat'] ?? 0), (float)($in['lng'] ?? 0), (int)($in['acc'] ?? 0)); json_out(['ok' => $okl]); }
    if ($api === 'guesser' || $api === 'guesser/event') {   // Guesser : seulement la propriété ; tout autre compte reçoit 403 sans aucune donnée
        if (!app_guesser_ok($au)) json_out(['error' => 'forbidden'], 403);
        if ($api === 'guesser/event') { if ($method !== 'POST') json_out(['error' => 'method'], 405); gs_event_api($in, ['id' => null, 'username' => 'cal:' . $au['username']]); }
        json_out(gs_data());
    }
    if ($api === 'fleet') { if (!$isAdmin) json_out(['error' => 'forbidden'], 403); json_out(['drivers' => app_fleet($au), 'now' => gmdate('c')]); }
    if ($api === 'bank' || $api === 'bank/collab') {   // gains : seulement le chauffeur connecté, et seulement ses lignes validées
        if (app_role($au) !== 'driver') json_out(['error' => 'forbidden'], 403);
        if ($api === 'bank/collab') {
            if ($method !== 'POST') json_out(['error' => 'method'], 405);
            [$okc, $errc] = bank_collab_declare($au, (string)($in['ev'] ?? ''), (string)($in['concept'] ?? ''), (int)round(((float)str_replace(',', '.', (string)($in['amount'] ?? '0'))) * 100));
            if (!$okc) json_out(['error' => $errc], 400);
        }
        json_out(bank_driver_payload($au));
    }
    if ($api === 'crew') { if (!app_is_fleet($au)) json_out(['error' => 'forbidden'], 403); json_out(['drivers' => veh_fleet_view($au), 'cars' => veh_cars_view(), 'now' => gmdate('c')]); }   // jefe de conductores: sin importes
    if ($api === 'crew/plan') { $pl = crew_plan($au); isset($pl['forbidden']) ? json_out(['error' => 'forbidden'], 403) : json_out($pl); }   // jefe: servicios por repartir, sin importes ni correos
    if ($api === 'crew/assign') {
        if ($method !== 'POST') json_out(['error' => 'method'], 405);
        [$oka, $ra, $ha] = crew_assign($au, (string)($in['ev'] ?? ''), (string)($in['who'] ?? ''));
        $oka ? json_out(['ok' => true, 'who' => $ra]) : json_out(['error' => $ra], $ha);
    }
    if ($api === 'veh') {   // estado del vehículo: cada chófer (jefe incluido) declara y ve SOLO lo suyo; no se edita ni se borra
        if (app_role($au) !== 'driver') json_out(['error' => 'forbidden'], 403);
        if ($method === 'POST') { [$okv, $ev2] = veh_log($au, (string)($in['ev'] ?? ''), (string)($in['phase'] ?? 'check'), ['strict' => true] + $in); $okv ? json_out(['ok' => true, 'warn' => $ev2]) : json_out(['error' => $ev2], $ev2 === 'forbidden' ? 403 : 400); }
        $hv = veh_history((int)$au['id'], 20); if (!app_is_fleet($au)) $hv = array_map(fn($r) => ['km' => null] + $r, $hv);   // un chauffeur ne reçoit jamais le compteur d'une voiture
        json_out(['history' => $hv, 'checks' => VEH_CHECKS, 'cars' => array_map(fn($c) => $c + ['state' => veh_state($c['id'])], veh_cars())]);
    }
    if ($api === 'car/add' && $method === 'POST') { [$okc, $ec] = veh_car_add($au, (string)($in['plate'] ?? ''), (string)($in['label'] ?? ''), (string)($in['emoji'] ?? '')); $okc ? json_out(['ok' => true, 'cars' => veh_cars()]) : json_out(['error' => $ec], $ec === 'forbidden' ? 403 : 400); }
    if ($api === 'car/emoji' && $method === 'POST') { [$okc, $ec] = veh_car_emoji($au, (int)($in['id'] ?? 0), (string)($in['emoji'] ?? '')); $okc ? json_out(['ok' => true]) : json_out(['error' => $ec], $ec === 'forbidden' ? 403 : 400); }
    if ($api === 'car/off' && $method === 'POST') { [$okc, $ec] = veh_car_off($au, (int)($in['id'] ?? 0)); $okc ? json_out(['ok' => true, 'cars' => veh_cars()]) : json_out(['error' => $ec], 403); }
    if ($api === 'car/fix' && $method === 'POST') {   // avería resuelta: solo el jefe de conductores y la dirección
        if (!app_is_fleet($au) && !veh_can_manage($au)) json_out(['error' => 'forbidden'], 403);
        [$okc, $ec] = veh_fault_fix(veh_app_who($au), (int)($in['id'] ?? 0), (string)($in['item'] ?? ''), tc_label($au));
        $okc ? json_out(['ok' => true, 'cars' => veh_cars_view()]) : json_out(['error' => $ec], 409);
    }
    if ($api === 'cars') { if (!tc_sees_money($au) && !app_is_fleet($au)) json_out(['error' => 'forbidden'], 403); json_out(['cars' => veh_cars_view(), 'emojis' => VEH_EMOJIS]); }
    if ($api === 'driver/fleet' && $method === 'POST') { [$okf, $ef] = veh_set_fleet($au, (int)($in['id'] ?? 0), !empty($in['on'])); $okf ? json_out(['ok' => true]) : json_out(['error' => $ef], $ef === 'forbidden' ? 403 : 404); }
    if ($api === 'vapid') json_out(['key' => app_vapid_pub()]);
    if ($api === 'push' && $method === 'POST') {
        $ep = (string)($in['endpoint'] ?? '');
        if (!preg_match('#^https://[^\s]{10,480}$#', $ep)) json_out(['error' => 'endpoint'], 400);
        $eh = substr(hash('sha256', $ep), 0, 40);
        q('DELETE FROM app_push WHERE eh=?', [$eh]);
        q('INSERT INTO app_push (user_id,eh,endpoint,created_at) VALUES (?,?,?,?)', [$au['id'], $eh, $ep, gmdate('Y-m-d H:i:s')]);
        json_out(['ok' => true]);
    }
    if ($api === 'push/off' && $method === 'POST') { q('DELETE FROM app_push WHERE user_id=?', [$au['id']]); json_out(['ok' => true]); }
    if ($api === 'lang' && $method === 'POST') { $l = (string)($in['lang'] ?? ''); if (in_array($l, APP_LANGS, true)) q('UPDATE cal_users SET alang=? WHERE id=?', [$l, $au['id']]); json_out(['ok' => true]); }
    if ($api === 'inbox') {
        $sw = isset($_GET['sw']); $now = gmdate('Y-m-d H:i:s');
        if ($sw) { // le service worker ne reçoit que ce qu'il n'a pas encore affiché
            $rows = q('SELECT * FROM app_msg WHERE user_id=? AND shown_at IS NULL AND created_at>? ORDER BY id LIMIT 8', [$au['id'], gmdate('Y-m-d H:i:s', time() - 6 * 3600)])->fetchAll();
            foreach ($rows as $r) q('UPDATE app_msg SET shown_at=? WHERE id=?', [$now, $r['id']]);
        } else $rows = q('SELECT * FROM app_msg WHERE user_id=? ORDER BY id DESC LIMIT 60', [$au['id']])->fetchAll();
        json_out(['msgs' => array_map(fn($r) => ['id' => (int)$r['id'], 'kind' => $r['kind'], 'title' => $r['title'], 'body' => $r['body'], 'ev' => $r['ev'], 'from' => $r['from_name'], 'at' => $r['created_at'], 'read' => $r['read_at'] !== null], $rows)]);
    }
    if ($api === 'profile' && $method === 'POST') { $e = app_profile_save($au, $in); $e ? json_out(['error' => $e], 400) : json_out(['ok' => true]); }
    if ($api === 'pw/ask' && $method === 'POST') { app_pw_ask($au) ? json_out(['ok' => true]) : json_out(['error' => 'forbidden'], 403); }
    if ($api === 'driver/create' && $method === 'POST') {
        if (!app_can_add($au)) json_out(['error' => 'forbidden'], 403);
        [$ok, $err] = app_driver_create($au, (string)($in['name'] ?? ''), (string)($in['username'] ?? ''), (string)($in['password'] ?? ''), (string)($in['role'] ?? 'driver'));
        $ok ? json_out(['ok' => true]) : json_out(['error' => $err], 400);
    }
    if ($api === 'ptn/release' && $method === 'POST') {   // « Retirer la délégation » depuis la fiche de l'application : seulement un propriétaire lié à son compte d'administration, vérifié ici
        $ad = app_owner_admin($au); if (!$ad) json_out(['error' => 'forbidden'], 403);
        require_once $A . '/src/partner.php'; require_once $A . '/src/third.php'; if (!ptn_role($ad)) json_out(['error' => 'forbidden'], 403);
        $ref = is_string($in['ref'] ?? null) && preg_match('/^SV-[A-Z0-9]{7}$/D', $in['ref']) ? $in['ref'] : ''; ensure_booking_schema();
        $b = $ref !== '' ? booking_get($ref) : null; if (!$b) json_out(['error' => 'not_found'], 404);
        $r = ptn_release($b, $ad); isset($r['err']) ? json_out(['error' => $r['err']], 409) : json_out(['ok' => true]);
    }
    if ($api === 'admin/link' && $method === 'POST') {   // (solo la recepción lo obtiene: ver rcp_locked_cal)   // réception : ouvre l'administration limitée sans second mot de passe
        $un = (string)$au['username'];
        $ur = rcp_locked_cal($au) ? q("SELECT * FROM users WHERE username=? AND active=1 AND role='reception'", [substr($un, 0, -4)])->fetch() : null;
        if (!$ur) $ur = app_owner_admin($au);   // propriétaire : son propre compte d'administration, sans mot de passe ni code (voir app_owner_admin)
        if (!$ur) json_out(['error' => 'forbidden'], 403);
        $t = bin2hex(random_bytes(24)); nt_meta_set(sso_key('asso:', $t), $ur['id'] . '|' . (time() + 60) . '|' . hash('sha256', app_tok()));   // lié à cet appareil : quand l'application se ferme, l'administration aussi
        $r = is_string($in['r'] ?? null) && preg_match('/^SV-[A-Z0-9]{7}$/D', $in['r']) ? '&r=' . $in['r'] . (($in['at'] ?? '') === 'd' ? '&at=d' : '') : '';
        json_out(['url' => app_admin_url() . 'sso?t=' . $t . $r]);
    }
    /* Conversations individuelles : seuls le chauffeur et la personne de la direction concernés les voient (même la propriété n'a pas accès aux autres). */
    if (str_starts_with($api, 'chat') && !in_array(app_role($au), ['admin', 'driver'], true)) json_out(['error' => 'forbidden'], 403);   // mensajería: solo chóferes y dirección
    if ($api === 'chat') {
        $other = fn(int $id) => q('SELECT * FROM cal_users WHERE id=? AND active=1', [$id])->fetch();
        if ($method === 'POST') {
            $text = (string)($in['text'] ?? '');
            $peer = $other((int)($in['with'] ?? 0));
            if (!$peer || trim($text) === '' || (app_role($peer) === 'driver') === !$isAdmin) json_out(['error' => 'Message vide ou destinataire introuvable.'], 400);
            if (!app_chat_send($au, $peer, $text, (string)($in['ev'] ?? ''))) json_out(['error' => 'forbidden'], 403);
            [$dv, $st] = $isAdmin ? [(int)$peer['id'], (int)$au['id']] : [(int)$au['id'], (int)$peer['id']];
            json_out(['ok' => true, 'thread' => app_chat_thread($dv, $st)]);
        }
        if (!isset($_GET['with'])) json_out($isAdmin ? ['threads' => app_chat_threads($au)] : ['contacts' => app_chat_contacts($au)]);
        $peer = $other((int)$_GET['with']);
        if (!$peer || (app_role($peer) === 'driver') === !$isAdmin) json_out(['thread' => []]);
        if (!app_chat_allowed($isAdmin ? $au : $peer)) json_out(['thread' => []]);   // conversations anciennes conservées mais masquées
        json_out(['thread' => $isAdmin ? app_chat_thread((int)$peer['id'], (int)$au['id']) : app_chat_thread((int)$au['id'], (int)$peer['id'])]);
    }
    if ($api === 'chat/read' && $method === 'POST') {
        $w = (int)($in['with'] ?? 0);
        if ($w > 0) { if ($isAdmin) app_chat_mark((int)$au['id'], $w, (int)$au['id']); else app_chat_mark((int)$au['id'], (int)$au['id'], $w); }
        json_out(['ok' => true]);
    }
    if ($api === 'read' && $method === 'POST') { q('UPDATE app_msg SET read_at=? WHERE user_id=? AND read_at IS NULL', [gmdate('Y-m-d H:i:s'), $au['id']]); json_out(['ok' => true]); }
    /* --- dossier d'un service : étapes, photos, validation (toutes les règles sont dans task.php) --- */
    if ($api === 'file' && $method === 'GET') { $f = app_file_get((int)($_GET['id'] ?? 0)); if ($f && !app_file_can($au, $f)) json_out(['error' => 'forbidden'], 403); app_file_audit($au, $f); app_file_send($f); }
    if ($api === 'task') {
        $ev = (string)($method === 'POST' ? ($in['ev'] ?? '') : ($_GET['ev'] ?? ''));
        try {
            if ($method === 'POST') {
                $n = fn($k, $a, $b) => isset($in[$k]) && is_numeric($in[$k]) && $in[$k] > $a && $in[$k] < $b ? (float)$in[$k] : null;
                $la = $n('lat', 20, 37); $lo = $n('lng', -18, 0); $act = (string)($in['act'] ?? '');
                if ($act === 'ok' || $act === 'back') {
                    if (!tc_sees_money($au) || !tc_can_edit($au)) json_out(['error' => 'forbidden'], 403);
                    $t = task_review(['id' => null, 'name' => tc_label($au), 'username' => 'cal:' . $au['username']], $ev, $act, (string)($in['text'] ?? ''), (array)($in['f'] ?? []));
                } else $t = task_do($au, $ev, $act, $in, $la !== null && $lo !== null ? ['lat' => $la, 'lng' => $lo] : null);
            } else {
                $t = task_get($ev); if (!$t) json_out(['error' => 'none'], 404);
            }
            $lv = task_level($au, $t); if ($lv === '') json_out(['error' => 'forbidden'], 403);
            json_out(['task' => task_view($t, $lv, (int)$au['id'], (int)($method === 'POST' ? ($in['dv'] ?? 0) : ($_GET['dv'] ?? 0)) < 2) + ($lv === 'full' && $t['status'] === 'sent' && function_exists('bank_task_field') ? ['field' => bank_task_field($t)] : [])]);
        } catch (TaskError $e) { json_out(['error' => $e->getMessage()], $e->http); }
    }
    if ($api === 'reviews' && $method === 'GET') { if (!tc_sees_money($au)) json_out(['error' => 'forbidden'], 403); json_out(['tasks' => task_list('sent')]); }
    /* --- solde encaissé sur place : direction seulement (ceux qui voient les montants), jamais réception, coordination ni chauffeur --- */
    if ($api === 'collect') {
        if ($method !== 'POST') json_out(['error' => 'method'], 405);
        if (!tc_sees_money($au) || !tc_can_edit($au)) json_out(['error' => 'forbidden'], 403);
        $ref = (string)($in['ref'] ?? ''); $b = preg_match('/^SV-[A-Z0-9]{7}$/', $ref) ? booking_get($ref) : null;
        if (!$b) json_out(['error' => 'notfound'], 404);
        $res = booking_collect($b, (string)($in['how'] ?? ''), ['id' => null, 'username' => 'cal:' . $au['username'], 'name' => tc_label($au)], 'depuis l\'application');
        isset($res['ok']) ? json_out(['ok' => true]) : json_out(['error' => $res['err']], isset(B_COLLECT[(string)($in['how'] ?? '')]) ? 409 : 400);
    }
    /* --- actions sur un service --- */
    if (in_array($api, ['start', 'finish', 'ping', 'assign', 'time', 'msg', 'issue', 'note', 'cico'], true) && $method === 'POST') {
        $ev = (string)($in['ev'] ?? '');
        $s = app_find($ev, $isAdmin && !in_array($api, ['start', 'finish', 'ping', 'issue'], true) ? (string)($in['d'] ?? '') : null);
        if ($s && $isAdmin && !app_only_mine($au, [$s])) $s = null;   // calendrier non autorisé pour cette coordination
        if (!$s) json_out(['error' => 'Service introuvable (réservation annulée, non payée ou hors de la période).'], 404);
        $mine = ($s['who'] ?? '') !== '' && $s['who'] === tc_label($au);
        $lat = isset($in['lat']) && is_numeric($in['lat']) ? (float)$in['lat'] : null; $lng = isset($in['lng']) && is_numeric($in['lng']) ? (float)$in['lng'] : null;
        $pos = ($lat !== null && $lng !== null && $lat > 20 && $lat < 37 && $lng > -18 && $lng < 0) ? ['lat' => $lat, 'lng' => $lng] : null;
        if ($api === 'cico') { if (!$isAdmin) json_out(['error' => 'forbidden'], 403); $e = app_cico_mark($au, $s); $e === 'forbidden' ? json_out(['error' => 'forbidden'], 403) : ($e ? json_out(['error' => $e], 409) : json_out(['ok' => true])); }
        if ($api === 'start' || $api === 'finish') {
            $e = app_action($api, $au, $s, $pos);
            $e ? json_out(['error' => $e], str_starts_with($e, 'Ce service') ? 403 : 409) : json_out(['ok' => true]);
        }
        if ($api === 'issue') {
            if (!$mine && !$isAdmin) json_out(['error' => 'Ce service n\'est pas attribué à votre compte.'], 403);
            app_report($au, $s, (string)($in['kind'] ?? 'other'), (string)($in['text'] ?? '')); json_out(['ok' => true]);
        }
        if ($api === 'ping') {
            if (!$mine || !$pos) json_out(['ok' => false]);
            json_out(['ok' => true, 'done' => app_ping($s, $au, $pos['lat'], $pos['lng'])]);
        }
        if (!$isAdmin) json_out(['error' => 'forbidden'], 403);
        if ($api === 'assign') {
            if (!tc_can_edit($au)) json_out(['error' => 'Lecture seule.'], 403);
            $who = (string)($in['who'] ?? ''); $old = (string)($s['who'] ?? '');
            if (array_key_exists('gain', $in) && $who !== '' && tc_sees_money($au) && ($s['type'] ?? '') !== 'acc' && ($ge = bank_plan_set($ev, (string)$in['gain'], 'cal:' . $au['username']))) json_out(['error' => $ge], 400);
            if ($who !== '' && !empty($in['back']) && third_map([$ev])) {   // service chez un tiers : seule la direction le reprend, car l'encaissement noté est annulé
                if (!tc_sees_money($au)) json_out(['error' => 'Seule la direction peut reprendre un service géré par un tiers.'], 403);
                if (in_array($who, tc_people(), true) && ($te = third_back(['id' => null, 'username' => 'cal:' . $au['username'], 'name' => tc_label($au), 'role' => 'owner'], $ev))) json_out(['error' => $te], 409);
            }
            [$ok, $r] = svc_assign($au, $ev, $who);
            if (!$ok) json_out(['error' => $r], 400);
            json_out(['ok' => true]);
        }
        if ($api === 'time') {
            $t = (string)($in['time'] ?? '');
            if ($t !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t)) json_out(['error' => 'time'], 400);
            if (!q('SELECT 1 FROM app_svc WHERE ev=?', [$ev])->fetch()) q('INSERT INTO app_svc (ev,state) VALUES (?,?)', [$ev, 'todo']);
            q('UPDATE app_svc SET t_set=? WHERE ev=?', [$t, $ev]); app_rev_bump();
            if ($t !== (string)($s['time'] ?? '')) bk_log_add((string)($s['ref'] ?? ''), $ev, 'time', (string)($s['time'] ?? ''), $t, tc_label($au));
            json_out(['ok' => true]);
        }
        if ($api === 'note') {   // note de changement (adresse, jour, heure…) sur une réservation : direction qui peut modifier uniquement
            if (!tc_can_edit($au)) json_out(['error' => 'Lecture seule.'], 403);
            $txt = trim(mb_substr(strip_tags((string)($in['text'] ?? '')), 0, 300)); $f = (string)($in['field'] ?? 'note');
            if ($txt === '' || !isset(BK_LOG_FIELDS[$f])) json_out(['error' => 'Note vide.'], 400);
            bk_log_add((string)($s['ref'] ?? ''), $ev, $f, '', $txt, tc_label($au));
            json_out(['ok' => true]);
        }
        if ($api === 'msg') {
            $text = trim(mb_substr(strip_tags((string)($in['text'] ?? '')), 0, 300));
            $d = app_driver_user((string)($s['who'] ?? ''));
            if ($text === '' || !$d) json_out(['error' => 'Aucun chauffeur attribué ou message vide.'], 400);
            app_chat_send($au, $d, $text, $ev);
            json_out(['ok' => true]);
        }
    }
    json_out(['error' => 'unknown'], 404);
}
if ($path === '/login' && $method === 'POST') {
    if (!csrf_ok($_POST['csrf'] ?? null)) tc_login_page('Session expirée : réessayez.');
    [$u, $err] = tc_login(app_login_name((string)($_POST['username'] ?? ''), (string)($_POST['password'] ?? '')), (string)($_POST['password'] ?? ''));
    if ($u && mb_strlen((string)($_POST['password'] ?? '')) < PW_MIN) { $u = null; $err = 'Clé trop courte : demandez-en une nouvelle à la direction.'; }
    if ($u && ($u['role'] ?? '') === 'clean') { $u = null; $err = 'Ce compte utilise seulement l\'application.'; }   // pas de calendrier web pour le ménage
    if (!$u) tc_login_page($err, (string)($_POST['username'] ?? ''));
    session_regenerate_id(true);
    $_SESSION['tc_uid'] = (int)$u['id']; $_SESSION['tc_pv'] = pw_mark($u); $_SESSION['tc_seen'] = time();
    ensure_app_schema(); app_logout();   // l'application restait ouverte au nom de la personne précédente sur un navigateur partagé
    $keep = !empty($_POST['keep']);
    if (app_role($u) !== null || $keep) app_issue($u, $keep); // una sola entrada: la app (/app) queda abierta con el mismo usuario; «Rester connecté» = sin caducidad
    audit('cal_connexion', ['id' => null, 'username' => 'cal:' . $u['username']], 'user', $u['username']);
    header('Location: /', true, 302); exit;
}
if ($path === '/logout') { unset($_SESSION['tc_uid']); ensure_app_schema(); app_logout(); header('Location: /login', true, 302); exit; }
$u = tc_me();
if (!$u && ($au0 = app_me(true))) { session_regenerate_id(true); $_SESSION['tc_uid'] = (int)$au0['id']; $_SESSION['tc_pv'] = pw_mark($au0); $_SESSION['tc_seen'] = time(); $u = tc_me(); } // abierto desde la app: mismo usuario
if (!$u) {
    if (str_starts_with($path, '/api/')) json_out(['error' => 'auth'], 401);
    tc_login_page();
}
team_cookie();
if ($path === '/password') {
    $msg = ''; $okm = false;
    if (rcp_locked_cal($u)) { header('Location: /', true, 302); exit; }   // le mot de passe de la réception est géré par le propriétaire
    if (tc_role($u) === 'driver') {   // un chauffeur ne change pas son mot de passe : il le demande (vérifié ici, pas seulement masqué)
        ensure_app_schema(); $L = tc_lang();
        if ($method === 'POST') { if (!csrf_ok($_POST['csrf'] ?? null)) $msg = tc_t('csrf'); else app_pw_ask($u); }
        $sent = (string)(q('SELECT pw_req FROM cal_users WHERE id=?', [$u['id']])->fetch()['pw_req'] ?? '') !== '';
        tc_page(tc_t('ask_t'), '<main class="lg"' . ($L === 'ar' ? ' dir="rtl"' : '') . '><form class="lg-c" method="post" action="/password"><h1>' . tc_t('ask_t') . '</h1><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="l" value="' . $L . '"><p>' . h(tc_t('ask_d')) . '</p>'
          . ($msg ? '<p class="er">' . h($msg) . '</p>' : '') . ($sent ? '<p class="ok">' . h(tc_t('ask_ok')) . '</p>' : '<button class="bt">' . tc_t('ask_go') . '</button> ') . '<a href="/">' . tc_t('back') . '</a></form></main>');
    }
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
            elseif (mb_strlen($new) < PW_MIN) $msg = tc_t('short');
            elseif ($new !== $rep) $msg = tc_t('diff');
            elseif ($new === $cur) $msg = tc_t('same');
            else {
                q('UPDATE cal_users SET pass_hash=? WHERE id=?', [pw_hash($new), $u['id']]);
                $_SESSION['tc_pv'] = pw_mark(q('SELECT pass_hash FROM cal_users WHERE id=?', [$u['id']])->fetch()); ensure_app_schema(); app_revoke_all((int)$u['id']); app_issue($u, true); // los demás dispositivos tienen que volver a entrar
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
$occOk = in_array('ac', $mine, true) && tc_role($u) !== 'driver';   // un chauffeur voit ses check-in dans son calendrier, jamais l'occupation des logements
$slug = ['trajets' => 'tr', 'excursions' => 'ex', 'logements' => 'ac'];

if ($path === '/api/events') {
    $c = (string)($_GET['c'] ?? ''); $a = (string)($_GET['from'] ?? ''); $b = (string)($_GET['to'] ?? '');
    $ok = fn($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int)substr($d, 5, 2), (int)substr($d, 8, 2), (int)substr($d, 0, 4));
    if (!in_array($c, $mine, true) || ($c === 'ac' && !$occOk)) json_out(['error' => 'forbidden'], 403);
    if (!$ok($a) || !$ok($b) || $b < $a || nights_between($a, $b) > 14) json_out(['error' => 'dates'], 400);
    $ev = tc_events($c, $a, $b, $u);
    $names = array_values(array_unique(array_filter(array_column($ev, 'who'))));
    /* la liste complète des chauffeurs (avec photo et couleur) n'est donnée qu'à qui peut attribuer ; les autres ne reçoivent que les noms de leurs propres événements */
    $drv = tc_can_edit($u) ? tc_drivers() : [];
    $ppl = $drv ? array_column($drv, 'name') : [];
    json_out(['events' => $ev, 'people' => $ppl, 'drivers' => $drv, 'colors' => tc_colors(array_values(array_unique(array_merge($ppl, $names)))), 'photos' => tc_photos(), 'rows' => $c === 'ac' ? tc_rows($u) : [], 'now' => gmdate('c')]);
}
/* Calendrier commun : exactement les mêmes données que l'application, limitées aux calendriers de la personne. */
if ($path === '/api/range') {
    $a = (string)($_GET['from'] ?? ''); $b = (string)($_GET['to'] ?? '');
    $ok = fn($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int)substr($d, 5, 2), (int)substr($d, 8, 2), (int)substr($d, 0, 4));
    if (!$mine || app_role($u) === null) json_out(['error' => 'forbidden'], 403);
    if (!$ok($a) || !$ok($b) || $b < $a || nights_between($a, $b) > 45) json_out(['error' => 'dates'], 400);
    json_out(app_range_payload($u, $a, $b) + ['drivers' => tc_can_edit($u) ? tc_drivers() : []]);
}
if ($path === '/api/assign' && $method === 'POST') {
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in) || !csrf_ok((string)($in['csrf'] ?? ''))) json_out(['error' => 'csrf'], 403);
    if (!tc_can_edit($u)) json_out(['error' => 'Lecture seule : vous ne pouvez pas attribuer.'], 403);
    $ev = (string)($in['ev'] ?? '');
    if (str_ends_with($ev, '-out') || str_ends_with($ev, '-back')) $cal = 'tr';
    else $cal = ((string)(q('SELECT kind FROM bookings WHERE ref=?', [$ev])->fetch()['kind'] ?? '') === 'exc') ? 'ex' : 'ac';
    if (!in_array($cal, $mine, true)) json_out(['error' => 'forbidden'], 403);
    [$ok, $r] = svc_assign($u, $ev, (string)($in['who'] ?? ''));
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
$home = $mine ? 'calendrier' : ($hasTasks ? 'taches' : '');
if (!$mine && !$hasTasks) tc_page('Calendrier', '<main class="lg"><div class="lg-c"><h1>Aucun calendrier</h1><p>Votre compte n\'a accès à aucun calendrier. Demandez au propriétaire de vous en donner un.</p><a class="bt" href="/logout">Se déconnecter</a></div></main>');
$tabs = function (string $on) use ($mine, $hasTasks, $occOk): string {
    $t = ''; foreach (($mine ? ['all' => ['calendrier', 'Calendrier']] : []) + ($occOk ? ['ac' => ['logements', 'Occupation']] : []) as $k => [$s, $n]) $t .= '<a href="/' . $s . '"' . ($k === $on ? ' class="on" aria-current="page"' : '') . '>' . $n . '</a>';
    if ($hasTasks) $t .= '<a href="/taches"' . ($on === 'tk' ? ' class="on" aria-current="page"' : '') . '>Tâches</a>';
    return $t;
};
$av = function () use ($u): string { $p = photo_url((string)($u['photo'] ?? ''), '/assets/ph/'); return $p ? '<img class="av" src="' . h($p) . '" alt="" width="28" height="28">' : '<i class="av">' . h(mb_strtoupper(mb_substr(tc_label($u), 0, 1))) . '</i>'; };
$meBox = fn() => '<div class="me" id="me"><button type="button" class="avb" aria-label="Mon compte" aria-expanded="false" onclick="var m=document.getElementById(\'me\');m.classList.toggle(\'open\');this.setAttribute(\'aria-expanded\',m.classList.contains(\'open\'))">' . $av() . '</button><span>' . h(tc_label($u)) . '</span>' . (rcp_locked_cal($u) ? '' : '<a href="/password">' . tc_t('pw_link') . '</a>') . '<a href="/logout">Quitter</a></div>';
if (trim($path, '/') === 'taches') {
    if (!$hasTasks) { http_response_code(403); tc_page('Accès refusé', '<main class="lg"><div class="lg-c"><h1>Accès refusé</h1><p>Les tâches ne sont pas activées pour votre compte.</p><a class="bt" href="/">Retour</a></div></main>'); }
    $boot = '<script>window.TK=' . json_encode(['csrf' => csrf(), 'user' => tc_label($u)], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ';</script><script src="/assets/tk.js?v=' . tc_av('tk.js') . '"></script>';
    tc_page('Tâches', '<header class="top"><a class="brand" href="/"><img src="/assets/logo-v2.png" alt="Sabor Voyage" width="62" height="32"></a><nav class="tabs" aria-label="Sections">' . $tabs('tk') . '</nav>' . $meBox() . '</header><div id="app" class="tk"></div>', $boot);
}
$pg = trim($path, '/');
if ($pg !== 'calendrier' && $pg !== 'logements') { header('Location: /' . $home, true, 302); exit; }   // /trajets et /excursions vivent désormais dans le calendrier unique
if (!$mine || ($pg === 'logements' && !$occOk)) { http_response_code(403); tc_page('Accès refusé', '<main class="lg"><div class="lg-c"><h1>Accès refusé</h1><p>Ce calendrier n\'est pas autorisé pour votre compte.</p><a class="bt" href="/">Retour</a></div></main>'); }
$occ = $pg === 'logements'; $tl = $occ ? 'Occupation' : 'Calendrier';
$kinds = array_merge(in_array('tr', $mine, true) ? ['ville', 'depart', 'arrive', 'chauf'] : [], in_array('ex', $mine, true) ? ['exc'] : [], in_array('ac', $mine, true) ? ['ci', 'co'] : []);
$boot = '<script>window.TC=' . json_encode(['mode' => $occ ? 'ac' : 'cal', 'kinds' => $kinds, 'edit' => tc_can_edit($u), 'driver' => tc_role($u) === 'driver', 'csrf' => csrf(), 'today' => today_ma()], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ';</script><script src="/assets/svcal.js?v=' . sc_av('svcal.js') . '"></script><script src="/assets/tc.js?v=' . tc_av('tc.js') . '"></script>';
tc_page($tl, '<header class="top"><a class="brand" href="/"><img src="/assets/logo-v2.png" alt="Sabor Voyage" width="62" height="32"></a><nav class="tabs" aria-label="Sections">' . $tabs($occ ? 'ac' : 'all') . '</nav>'
  . $meBox() . '</header><div id="app"></div>', $boot);
