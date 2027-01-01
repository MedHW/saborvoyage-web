<?php
declare(strict_types=1);
/* Application « Sabor Voyage Équipe » (PWA Android) : calendar.saborvoyage.com/app
   - Chauffeurs : leurs services du jour, « Commencer » / « Terminer », position (avec leur permission), avis 1 h avant.
   - Direction (rôle « boss ») : tous les services du jour, barre d'état, filtres, alertes de retard, appel / WhatsApp / message au chauffeur.
   Tout vient des réservations PAYÉES et réelles (tc_events) et de l'attribution du calendrier (cal_assign) : une seule source de vérité.
   Avis : Web Push SANS contenu (seul le VAPID est nécessaire) ; le service worker lit ensuite la boîte de réception du serveur.
   Le cron (/cron/app, toutes les 5 min) envoie les avis 1 h avant et les alertes de retard ; l'app ouverte déclenche aussi le même contrôle. */

require_once __DIR__ . '/task.php';
const APP_GRACE_MIN = 5;     // minutes après l'heure avant l'alerte « pas commencé »
const APP_ESCALATE_MIN = 20; // deuxième alerte si toujours pas commencé
const APP_PRE_MIN = 60;      // avis au chauffeur avant l'heure
const APP_NODRV_MIN = 120;   // alerte « sans chauffeur » à partir de 2 h avant
const APP_GEO_M = 250; const APP_PICKUP_M = 150;       // fin automatique : à moins de 250 m de la destination
const APP_LANGS = ['fr', 'en', 'es', 'ar'];
/* Comptes de départ : seuls les HACHAGES sont dans le dépôt, jamais les mots de passe. Provisoires : à changer dès que possible. */
const APP_SEED = [['mohamed', 'Mohamed', '$2y$10$KSEqoXbK0hwFV.TTbO2Le.kcVH7NyoAHWdiOeRy1xsg..MiRPwSR6'], ['badr', 'Badr', '$2y$10$jeG2dOJia5EEIUqy.vrc5.9arGyjeExz39AKAwNdxo/TKDMl.Ni/6']];

function ensure_app_schema(): void {
    static $done = false; if ($done) return; $done = true;
    ensure_tc_schema();
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $txt = is_mysql() ? 'TEXT' : 'TEXT';
    $p = db();
    $p->exec("CREATE TABLE IF NOT EXISTS app_svc (ev VARCHAR(64) NOT NULL PRIMARY KEY, state VARCHAR(8) NOT NULL DEFAULT 'todo', t_set VARCHAR(5) NOT NULL DEFAULT '', started_at VARCHAR(19) NULL, ended_at VARCHAR(19) NULL, by_user VARCHAR(40) NOT NULL DEFAULT '', end_how VARCHAR(8) NOT NULL DEFAULT '', lat DOUBLE NULL, lng DOUBLE NULL, pos_at VARCHAR(19) NULL, near INT NOT NULL DEFAULT 0)$eng");
    $p->exec("CREATE TABLE IF NOT EXISTS app_dev (id $ai, user_id INT NOT NULL, tok VARCHAR(64) NOT NULL UNIQUE, created_at VARCHAR(19) NOT NULL, seen_at VARCHAR(19) NOT NULL, ua VARCHAR(120) NOT NULL DEFAULT '', keep TINYINT NOT NULL DEFAULT 1)$eng");
    try { $p->query('SELECT keep FROM app_dev LIMIT 1'); } catch (Throwable $e) { try { $p->exec('ALTER TABLE app_dev ADD COLUMN keep TINYINT NOT NULL DEFAULT 1'); } catch (Throwable $e2) {} }
    $p->exec("CREATE TABLE IF NOT EXISTS app_push (id $ai, user_id INT NOT NULL, eh VARCHAR(40) NOT NULL UNIQUE, endpoint $txt NOT NULL, created_at VARCHAR(19) NOT NULL, last_ok VARCHAR(19) NULL)$eng");
    $p->exec("CREATE TABLE IF NOT EXISTS app_msg (id $ai, user_id INT NOT NULL, dkey VARCHAR(100) NOT NULL UNIQUE, kind VARCHAR(10) NOT NULL, title VARCHAR(140) NOT NULL, body VARCHAR(500) NOT NULL DEFAULT '', ev VARCHAR(64) NOT NULL DEFAULT '', from_name VARCHAR(80) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL, shown_at VARCHAR(19) NULL, read_at VARCHAR(19) NULL)$eng");
    $p->exec("CREATE TABLE IF NOT EXISTS app_loc (user_id INT NOT NULL PRIMARY KEY, lat DOUBLE NOT NULL, lng DOUBLE NOT NULL, acc INT NOT NULL DEFAULT 0, at VARCHAR(19) NOT NULL)$eng");
    $p->exec("CREATE TABLE IF NOT EXISTS app_chat (id $ai, driver_id INT NOT NULL, from_id INT NOT NULL, from_name VARCHAR(80) NOT NULL DEFAULT '', from_role VARCHAR(6) NOT NULL, body VARCHAR(500) NOT NULL, ev VARCHAR(64) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL)$eng");
    try { $p->query('SELECT staff_id FROM app_chat LIMIT 1'); } catch (Throwable $e) { try { $p->exec('ALTER TABLE app_chat ADD COLUMN staff_id INT NOT NULL DEFAULT 0'); } catch (Throwable $e2) {} }
    $p->exec("CREATE TABLE IF NOT EXISTS app_chat_read (user_id INT NOT NULL, driver_id INT NOT NULL, last_id INT NOT NULL DEFAULT 0, PRIMARY KEY (user_id, driver_id))$eng");
    /* comptes de départ de la direction (une seule fois : si l'un d'eux a été supprimé ou renommé, on ne le recrée pas) */
    try { $p->query('SELECT tg_chat FROM cal_users LIMIT 1'); } catch (Throwable $e) { try { $p->exec("ALTER TABLE cal_users ADD COLUMN tg_chat VARCHAR(24) NOT NULL DEFAULT ''"); } catch (Throwable $e2) {} }
    foreach (['wa' => "VARCHAR(30) NOT NULL DEFAULT ''", 'prof_done' => 'TINYINT NOT NULL DEFAULT 0', 'pw_req' => "VARCHAR(19) NOT NULL DEFAULT ''", 'removed_at' => "VARCHAR(19) NOT NULL DEFAULT ''"] as $c => $def) {
        try { $p->query("SELECT $c FROM cal_users LIMIT 1"); } catch (Throwable $e) { try { $p->exec("ALTER TABLE cal_users ADD COLUMN $c $def"); } catch (Throwable $e2) {} }
    }
    nt_meta_table();
    app_seed_bosses();
    app_chat_migrate();
    twin_gst_migrate();
    twin_heal_migrate();
    if (function_exists('veh_schema')) veh_schema();
}

/** Una sola vez (meta twin_gst_v2, decisión de Mohamed 31-dic): los accesos de app ya creados para personas «Gestion» pasan a poder confirmar check-in/out y ver las tareas, igual que los nuevos. Nada más cambia. */
function twin_gst_migrate(): void {
    if (nt_meta_get('twin_gst_v2') !== null) return;
    try {
        foreach (q("SELECT c.id FROM cal_users c JOIN users u ON c.username = CONCAT(u.username, '.app') WHERE u.role='gestion' AND c.role='coord'")->fetchAll() as $r) q('UPDATE cal_users SET tasks=1, cico=1 WHERE id=?', [(int)$r['id']]);
    } catch (Throwable $e) {   // SQLite (pruebas) no tiene CONCAT
        foreach (q("SELECT c.id FROM cal_users c JOIN users u ON c.username = u.username || '.app' WHERE u.role='gestion' AND c.role='coord'")->fetchAll() as $r) q('UPDATE cal_users SET tasks=1, cico=1 WHERE id=?', [(int)$r['id']]);
    }
    nt_meta_set('twin_gst_v2', gmdate('Y-m-d H:i:s'));
}
/** Una persona «Gestion» activa SIEMPRE tiene su acceso de app en regla: «<usuario>.app», Coordination, activo, con la misma clave (huella copiada, nunca en claro).
 *  Si lo que hay con ese nombre es un resto (inactivo, retirado o de otro rango), se archiva con su historial y se abre uno nuevo: nunca se hereda un rango más alto.
 *  Devuelve '' si queda en regla, o el motivo si no se toca (cuenta de app aparte con el mismo nombre). */
function twin_heal(array $w): string {
    if (($w['role'] ?? '') !== 'gestion' || !(int)($w['active'] ?? 0)) return '';
    $un = (string)$w['username']; if (mb_strlen($un) > 36) return 'long';
    $c = q('SELECT * FROM cal_users WHERE username=?', [$un . '.app'])->fetch();
    if ($c && (int)$c['active'] && (string)($c['removed_at'] ?? '') === '' && $c['role'] === 'coord') return '';
    if (q('SELECT 1 FROM cal_users WHERE username=? AND active=1', [$un])->fetch()) return 'doublon';   // tiene una cuenta de app aparte y activa con su mismo nombre: con ella entra; no se duplica
    if ($c) { q('UPDATE cal_users SET username=?, active=0 WHERE id=?', [mb_substr($un, 0, 28) . '~a' . $c['id'] . '.x', $c['id']]); app_revoke_all((int)$c['id']); }
    $T = TWIN_GESTION_APP;
    q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at,cico,gs) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [$un . '.app', (string)$w['name'], (string)$w['pass_hash'], $T['cals'], $T['level'], $T['tasks'], 'coord', '', gmdate('Y-m-d H:i:s'), $T['cico'], $T['gs']]);
    audit('user_jumeau_repare', null, 'user', $un, $c ? 'reste archivé' : 'accès application ouvert');
    return '';
}
/** Una sola vez (meta twin_heal_v1, 1-ene): las personas «Gestion» ya creadas cuyo acceso de app quedó a medias (nombre que tuvo antes otra cuenta) quedan en regla sin volver a crearlas. */
function twin_heal_migrate(): void {
    if (nt_meta_get('twin_heal_v1') !== null) return;
    nt_meta_set('twin_heal_v1', gmdate('Y-m-d H:i:s'));
    foreach (q("SELECT * FROM users WHERE role='gestion' AND active=1")->fetchAll() as $w) { try { twin_heal($w); } catch (Throwable $e) {} }
}
/** Una sola vez (meta app_seed2): Mohamed y Badr pidieron expresamente estas dos cuentas. Si el usuario ya existía en el calendario (otra clave, otro rol) se pone al día
 *  en lugar de dejarlo como estaba, para que usuario y clave valgan en el calendario y en la app. Después, cada uno cambia su clave en Équipe. */
function app_seed_bosses(): void {
    nt_meta_table();
    if (nt_meta_get('app_seed2') !== null) return;
    foreach (APP_SEED as [$un, $name, $hash]) {
        if (q('SELECT 1 FROM cal_users WHERE username=?', [$un])->fetch())
            q("UPDATE cal_users SET role='boss', pass_hash=?, cals='tr,ex,ac', level='edit', tasks=1, active=1 WHERE username=?", [$hash, $un]);
        else q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at) VALUES (?,?,?,?,?,?,?,?,?)', [$un, $name, $hash, 'tr,ex,ac', 'edit', 1, 'boss', '', gmdate('Y-m-d H:i:s')]);
        q('DELETE FROM attempts WHERE username=?', [mb_substr('tc:' . $un, 0, 40)]); // si se había bloqueado por intentos fallidos
    }
    nt_meta_set('app_seed2', gmdate('Y-m-d H:i:s')); nt_meta_set('app_seed', gmdate('Y-m-d H:i:s'));
}

/* ---------- Textes des avis (langue de la personne qui les reçoit) ---------- */
const APP_TX = [
    'pwreq' => ['fr' => 'Nouveau mot de passe demandé : %s', 'en' => 'New password requested: %s', 'es' => 'Pide una contraseña nueva: %s', 'ar' => 'طلب كلمة مرور جديدة: %s'],
    'pwreq_b' => ['fr' => 'À changer dans Administration › Équipe.', 'en' => 'Change it in Administration › Team.', 'es' => 'Cámbiala en Administración › Equipo.', 'ar' => 'غيّرها من الإدارة ‹ الفريق.'],
    'pre'    => ['fr' => 'Dans 1 h : %s', 'en' => 'In 1 h: %s', 'es' => 'En 1 h: %s', 'ar' => 'بعد ساعة: %s'],
    'late'   => ['fr' => 'Pas commencé : %s', 'en' => 'Not started: %s', 'es' => 'Sin empezar: %s', 'ar' => 'لم تبدأ: %s'],
    'late2'  => ['fr' => 'TOUJOURS pas commencé : %s', 'en' => 'STILL not started: %s', 'es' => 'SIGUE sin empezar: %s', 'ar' => 'ما زالت لم تبدأ: %s'],
    'nodrv'  => ['fr' => 'Sans chauffeur : %s', 'en' => 'No driver: %s', 'es' => 'Sin conductor: %s', 'ar' => 'بدون سائق: %s'],
    'assign' => ['fr' => 'Nouveau service : %s', 'en' => 'New service: %s', 'es' => 'Nuevo servicio: %s', 'ar' => 'خدمة جديدة: %s'],
    'unassign' => ['fr' => 'Service retiré : %s', 'en' => 'Service removed: %s', 'es' => 'Servicio retirado: %s', 'ar' => 'أُلغيت الخدمة: %s'],
    'day'    => ['fr' => 'Aujourd\'hui : %d service(s)', 'en' => 'Today: %d service(s)', 'es' => 'Hoy: %d servicio(s)', 'ar' => 'اليوم: %d خدمة'],
    'reply'  => ['fr' => 'Réponse de %s', 'en' => 'Reply from %s', 'es' => 'Respuesta de %s', 'ar' => 'رد من %s'],
    'arrive' => ['fr' => 'Sur place : %s', 'en' => 'On site: %s', 'es' => 'En el lugar: %s', 'ar' => 'وصل إلى المكان: %s'],
    'msg'    => ['fr' => 'Message de %s', 'en' => 'Message from %s', 'es' => 'Mensaje de %s', 'ar' => 'رسالة من %s'],
    'issue'  => ['fr' => 'Problème : %s', 'en' => 'Problem: %s', 'es' => 'Problema: %s', 'ar' => 'مشكلة: %s'],
    'cancel' => ['fr' => 'Service ANNULÉ : %s', 'en' => 'Service CANCELLED: %s', 'es' => 'Servicio ANULADO: %s', 'ar' => 'أُلغيت الخدمة: %s'],
    'review' => ['fr' => 'Service à valider : %s', 'en' => 'Service to approve: %s', 'es' => 'Servicio por validar: %s', 'ar' => 'خدمة للموافقة: %s'],
    'unpaid' => ['fr' => 'Paiement à vérifier : %s', 'en' => 'Payment to check: %s', 'es' => 'Pago por revisar: %s', 'ar' => 'دفعة للتحقق: %s'],
    'approved' => ['fr' => 'Service validé : %s', 'en' => 'Service approved: %s', 'es' => 'Servicio validado: %s', 'ar' => 'تمت الموافقة على الخدمة: %s'],
    'returned' => ['fr' => 'À compléter : %s', 'en' => 'To complete: %s', 'es' => 'Por completar: %s', 'ar' => 'يجب إكمال: %s'],
    'end' => ['fr' => 'Arrivé ? Terminez le service : %s', 'en' => 'Arrived? Finish the service: %s', 'es' => '¿Has llegado? Termina el servicio: %s', 'ar' => 'وصلت؟ أنهِ الخدمة: %s'],
    'delay'  => ['fr' => '%d min de retard', 'en' => '%d min late', 'es' => '%d min de retraso', 'ar' => 'متأخر %d دقيقة'],
];
function app_t(string $k, string $lang, $a = null): string {
    $f = APP_TX[$k][in_array($lang, APP_LANGS, true) ? $lang : 'fr'] ?? APP_TX[$k]['fr'];
    return $a === null ? $f : sprintf($f, $a);
}
function app_lang_of(array $u): string { $l = (string)($u['alang'] ?? ''); return in_array($l, APP_LANGS, true) ? $l : 'fr'; }

/* ---------- Session de l'app : jeton d'appareil ----------
   « Rester connecté » (toujours, dans l'application installée) : la session ne se ferme JAMAIS toute seule (décision de Mohamed, 28-dic-2026).
   Elle se ferme seulement par : « Se déconnecter », un changement de mot de passe, un compte désactivé ou changé de rang, ou « Déconnecter l'appareil » dans Équipe.
   Pour remettre une limite d'inactivité un jour : APP_KEEP_DAYS (0 = sans limite). Sans « Rester connecté » (navigateur partagé) : 12 h. */
const APP_COOKIE = 'svapp';
const APP_KEEP_DAYS = 0;
const APP_COOKIE_DAYS = 395;   // les navigateurs refusent plus de 400 jours : le cookie est renvoyé à chaque usage, il ne s'éteint donc jamais sur un appareil utilisé
/** Jeton présenté par l'appareil : le cookie (web et application) ou, seulement si le cookie manque, l'en-tête que l'application installée garde de son côté.
 *  Un autre site ne peut pas envoyer cet en-tête (pas de CORS), et c'est le même jeton : il n'ouvre rien de plus que le cookie. */
function app_tok(): string {
    $t = (string)($_COOKIE[APP_COOKIE] ?? '');
    if ($t === '') $t = (string)($_SERVER['HTTP_X_SV_TOKEN'] ?? '');
    return preg_match('/^[a-f0-9]{64}$/', $t) ? $t : '';
}
function app_cookie_set(string $tok, bool $keep): void {
    if (headers_sent()) return;
    setcookie(APP_COOKIE, $tok, ['expires' => $keep ? time() + APP_COOKIE_DAYS * 86400 : 0, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Strict']);
}
/** Pestaña «Admin» de la app : solo para la propiedad (Mohamed, Badr) y, por enlace de un solo uso, para la recepción. Nadie más, aunque tenga rol de dirección o de coordinación. */
function app_admin_tab(?array $u): bool {
    if (!$u) return false;
    $un = strtolower((string)($u['username'] ?? ''));
    return in_array($un, array_column(APP_SEED, 0), true) || rcp_locked_cal($u);
}
/* ---------- Propriétaires : l'onglet Admin de l'application ouvre l'administration sans redemander mot de passe ni code ----------
   Décision de Mohamed (28-dic-2026), en connaissance du risque : qui tient le téléphone déverrouillé d'un propriétaire a toute l'administration.
   Seulement les deux accès propriétaires de l'application, chacun vers SON compte d'administration, qui doit être actif et « owner ».
   Personne d'autre : ni direction, ni coordination, ni réception (qui garde son lien limité), ni chauffeur. Tout est décidé ici, côté serveur.
   Ouvert sur l'environnement d'essai le 28-déc et sur le vrai site le 29-déc (« Publica todo »). Pour le refermer sur le vrai site : APP_OWNER_SSO_REAL = false. */
const APP_OWNER_ADMIN = ['mohamed' => 'admin2', 'badr' => 'admin'];
const APP_OWNER_SSO_REAL = true;
function app_owner_sso_on(): bool { return APP_OWNER_SSO_REAL || essai_env(); }
/** Compte d'administration propriétaire lié à cet accès de l'application, ou null. */
function app_owner_admin(?array $u, ?bool $on = null): ?array {
    if (!$u || !($on ?? app_owner_sso_on()) || tc_role($u) !== 'boss' || (int)($u['active'] ?? 0) !== 1) return null;
    $an = APP_OWNER_ADMIN[strtolower((string)($u['username'] ?? ''))] ?? '';
    if ($an === '') return null;
    $a = q("SELECT * FROM users WHERE username=? AND active=1 AND role='owner'", [$an])->fetch();
    return $a ?: null;
}
/** Empreinte de départ, écrite dans le code (dépôt public) : tant que le mot de passe n'a pas été changé, elle n'ouvre jamais l'application sans le code à 6 chiffres. */
function app_seed_hash(string $h): bool { defined('PK_ADMIN2_HASH') || require_once __DIR__ . '/passkey.php'; return hash_equals(PK_ADMIN2_HASH, $h); }
/** Bouton « Guesser » de l'app : seulement la propriété (Mohamed, Badr). Ni la réception, ni la direction, ni la coordination, ni les chauffeurs.
 *  Dans l'essai et dans l'app réelle (décision de Mohamed, 29-déc). */
function app_guesser_ok(?array $u): bool {
    if (!$u || rcp_locked_cal($u) || app_role($u) !== 'admin') return false;
    if (in_array(strtolower((string)($u['username'] ?? '')), array_column(APP_SEED, 0), true)) return true;
    // Coordination avec la case « Guesser » cochée par un propriétaire dans Équipe (30-déc, Khadija et Yassine) : rien d'autre ne s'ouvre pour autant.
    return tc_role($u) === 'coord' && !empty($u['gs']) && (int)($u['active'] ?? 1) === 1 && tc_can_edit($u);
}
/** Onglet « Accueil » de l'app (journal du jour : tout ce qui se passe) : seulement la propriété (Mohamed, Badr).
 *  Ni la réception, ni une autre direction, ni la coordination, ni les chauffeurs : ni bouton ni données (demande de Mohamed, 28-déc). */
function app_feed_ok(?array $u): bool {
    return $u !== null && in_array(strtolower((string)($u['username'] ?? '')), array_column(APP_SEED, 0), true) && !rcp_locked_cal($u) && tc_role($u) === 'boss' && tc_can_edit($u) && (int)($u['active'] ?? 1) === 1;
}
function app_role(?array $u): ?string {
    if (!$u) return null;
    $r = tc_role($u);
    if ($r === 'driver') return 'driver';
    if ($r === 'clean') return 'clean';
    if ($r === 'boss' || ($r === 'coord' && tc_can_edit($u))) return 'admin';
    if ($r === 'stays' || $r === 'tours' || ($r === 'coord' && tc_user_cals($u))) return 'viewer';   // lectura: ven solo lo suyo, sin acciones
    return null;
}
/** Categoría de la persona (clave que la app traduce): lo que ve cada una está definido aquí y en app_tabs(). */
function app_cat(array $u): string {
    if (rcp_locked_cal($u)) return 'reception';
    $r = tc_role($u);
    if ($r === 'boss') return app_admin_tab($u) ? 'owner' : 'boss';
    if ($r === 'driver' && app_is_fleet($u)) return 'fleet';
    return $r === 'coord' ? (tc_can_edit($u) ? 'coord' : 'coordv') : $r;
}
/** Pestañas del chófer y del jefe de conductores: única lista, la usan la app y la matriz «Qui voit quoi». */
function app_driver_tabs(bool $fleet): array { return $fleet ? ['day', 'crew', 'veh', 'bank', 'msg', 'acc'] : ['day', 'cal', 'veh', 'bank', 'msg', 'acc']; }
/** Pestañas de la app por rol (única fuente: el cliente las dibuja tal cual, el servidor decide). */
function app_tabs(array $u): array {
    switch (app_role($u)) {
        case 'driver': return app_driver_tabs(app_is_fleet($u));
        case 'admin': return array_merge(app_feed_ok($u) ? ['home'] : [], ['day', 'cal', 'alerts', 'team'], app_guesser_ok($u) ? ['gs'] : [], app_admin_tab($u) ? ['adm'] : [], ['acc']);
        case 'viewer': return ['day', 'cal', 'acc'];
        case 'clean': return ['day', 'acc'];
    }
    return [];
}
/** Nombres de lo que gestiona un gestor de alojamientos o excursiones ('' = todo). */
function app_scope_names(array $u): array {
    $r = tc_role($u); if ($r !== 'stays' && $r !== 'tours') return [];
    $sc = tc_scope($u); if (in_array('*', $sc, true)) return ['*'];
    $kind = $r === 'stays' ? 'acc' : 'exc'; $o = [];
    foreach (doc_all()[$kind] as $d) if (in_array((string)$d['id'], $sc, true)) $o[] = (string)($kind === 'acc' ? ($d['name'] ?? $d['id']) : ($d['n'] ?? $d['id']));
    return $o;
}
/** Jeton de dispositivo. «Rester connecté» = sin caducidad (revocable en Équipe). Sin marcar = cookie de sesión y 12 h. Devuelve el jeton (solo la app instalada lo recibe). */
function app_issue(array $u, bool $keep = true): string {
    $tok = bin2hex(random_bytes(32)); $now = gmdate('Y-m-d H:i:s');
    q('INSERT INTO app_dev (user_id,tok,created_at,seen_at,ua,keep) VALUES (?,?,?,?,?,?)', [$u['id'], hash('sha256', $tok), $now, $now, mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120), $keep ? 1 : 0]);
    app_cookie_set($tok, $keep);
    return $tok;
}
/** $any = true: sirve también a las cuentas que solo usan el calendario (gestores de alojamientos o de excursiones). */
function app_me(bool $any = false): ?array {
    $tok = app_tok();
    if ($tok === '') return null;
    ensure_app_schema();
    $d = q('SELECT * FROM app_dev WHERE tok=?', [hash('sha256', $tok)])->fetch();
    if (!$d) return null;
    $max = (int)$d['keep'] ? APP_KEEP_DAYS * 86400 : 12 * 3600;   // 0 = sans limite
    if ($max > 0 && strtotime($d['seen_at'] . ' UTC') < time() - $max) { q('DELETE FROM app_dev WHERE id=?', [$d['id']]); return null; }
    $u = q('SELECT * FROM cal_users WHERE id=? AND active=1', [$d['user_id']])->fetch();
    if (!$u || $u['pass_hash'] === '' || rcp_pair_off($u) || (!$any && app_role($u) === null)) return null;
    if (strtotime($d['seen_at'] . ' UTC') < time() - 600) {
        q('UPDATE app_dev SET seen_at=? WHERE id=?', [gmdate('Y-m-d H:i:s'), $d['id']]);
        if ((int)$d['keep'] && isset($_COOKIE[APP_COOKIE])) app_cookie_set($tok, true);   // la date de fin du cookie recule à chaque usage
    }
    $u['_dev'] = (int)$d['id'];
    return $u;
}
/** Aparatos conectados de una persona (para cortar uno solo: móvil perdido). */
function app_devices(int $uid): array { ensure_app_schema(); return q('SELECT id, created_at, seen_at, ua, keep FROM app_dev WHERE user_id=? ORDER BY seen_at DESC', [$uid])->fetchAll(); }
function app_revoke_dev(int $uid, int $devId): bool { ensure_app_schema(); return q('DELETE FROM app_dev WHERE id=? AND user_id=?', [$devId, $uid])->rowCount() > 0; }
/** Nombre legible de un aparato a partir de su navegador. */
function app_dev_label(string $ua): string {
    foreach (['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Macintosh' => 'Mac', 'Linux' => 'Linux'] as $k => $v) if (stripos($ua, $k) !== false) return $v . (stripos($ua, 'wv)') !== false || stripos($ua, 'okhttp') !== false ? ' (app)' : '');
    return $ua !== '' ? 'Appareil' : 'Appareil inconnu';
}
/** Cierra la sesión de todos los dispositivos de una persona (cambio de clave, teléfono perdido). */
function app_revoke_all(int $uid): int { ensure_app_schema(); return q('DELETE FROM app_dev WHERE user_id=?', [$uid])->rowCount(); }
function app_device_count(int $uid): int { ensure_app_schema(); return (int)q('SELECT COUNT(*) c FROM app_dev WHERE user_id=?', [$uid])->fetch()['c']; }
function app_logout(): void {
    foreach (array_unique([(string)($_COOKIE[APP_COOKIE] ?? ''), (string)($_SERVER['HTTP_X_SV_TOKEN'] ?? '')]) as $tok)   // les deux, s'ils diffèrent : rien ne reste ouvert
        if (preg_match('/^[a-f0-9]{64}$/', $tok)) q('DELETE FROM app_dev WHERE tok=?', [hash('sha256', $tok)]);
    if (!headers_sent()) setcookie(APP_COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Strict']);
}
/** Un seul identifiant pour l'administration, l'application et le calendrier : « khadija » ouvre son accès « khadija.app ». */
function app_login_name(string $un, string $pw): string {
    ensure_app_schema();
    $ul = strtolower(trim($un));   // réception : même identifiant que dans l'administration (l'accès application est « <identifiant>.app »)
    if ($ul !== '' && !q('SELECT 1 FROM cal_users WHERE username=?', [$ul])->fetch() && ($ra = q("SELECT pass_hash FROM users WHERE username=? AND active=1 AND (role IN ('reception','gestion') OR (role='owner' AND EXISTS (SELECT 1 FROM cal_users c WHERE c.username=? AND c.role='boss')))", [$ul, $ul . '.app'])->fetch())) {
        $un = $ul . '.app';
        /* un solo usuario y una sola clave : si la clave vale en el administrador, el acceso de la app se pone al día solo */
        if ($pw !== '' && pw_ok($pw, (string)$ra['pass_hash']) && ($ca = q('SELECT id, pass_hash FROM cal_users WHERE username=?', [$un])->fetch()) && !password_verify($pw, (string)$ca['pass_hash'])) {
            q('UPDATE cal_users SET pass_hash=? WHERE id=?', [$ra['pass_hash'], $ca['id']]); app_revoke_all((int)$ca['id']);
        }
    }
    /* propriétaires, là où l'entrée directe à l'administration est ouverte : un seul mot de passe. « admin » / « admin2 » ouvrent l'accès « badr » / « mohamed »,
       et le mot de passe du compte d'administration lié vaut dans l'application (l'accès de l'application se met à jour seul). Jamais pour un autre compte. */
    if ($ul !== '' && app_owner_sso_on()) {
        $cn = isset(APP_OWNER_ADMIN[$ul]) ? $ul : (string)(array_search($ul, APP_OWNER_ADMIN, true) ?: '');
        if ($cn !== '' && $cn !== $ul && q('SELECT 1 FROM cal_users WHERE username=?', [$ul])->fetch()) $cn = '';   // un accès qui porte déjà ce nom garde la priorité
        if ($cn !== '' && ($ca = q("SELECT * FROM cal_users WHERE username=? AND role='boss' AND active=1", [$cn])->fetch())) {
            if ($cn !== $ul) $un = $cn;
            if ($pw !== '' && !throttled(mb_substr('tc:' . $cn, 0, 40)) && ($ra = app_owner_admin($ca)) && !app_seed_hash((string)$ra['pass_hash']) && !password_verify($pw, (string)$ca['pass_hash']) && password_verify($pw, (string)$ra['pass_hash'])) {
                q('UPDATE cal_users SET pass_hash=? WHERE id=?', [$ra['pass_hash'], $ca['id']]); app_revoke_all((int)$ca['id']);
            }
        }
    }
    return $un;
}
/** Connexion : mêmes comptes et même limite d'essais que le calendrier. [user|null, message]. */
function app_login(string $un, string $pw, bool $keep = true): array {
    ensure_app_schema();
    $un = app_login_name($un, $pw);
    [$u, $err] = tc_login($un, $pw);
    if (!$u) return [null, str_starts_with($err, 'Trop') ? 'wait' : 'bad'];
    if (mb_strlen($pw) < PW_MIN) return [null, 'weak'];   // clave corta: no se abre nada; la dirección genera una nueva en Équipe   // códigos: la app los traduce a su idioma
    if (app_role($u) === null) return [null, 'noaccess'];
    app_logout();   // l'accès précédent de cet appareil s'arrête ici, avec l'administration qu'il avait ouverte
    $tok = app_issue($u, $keep);
    audit('app_connexion', ['id' => null, 'username' => 'cal:' . $u['username']], 'user', 'cal:' . $u['username']);
    return [$u, '', $tok];
}

/* ---------- Services du jour ---------- */
function app_tz(): DateTimeZone { return new DateTimeZone('Africa/Casablanca'); }
function app_now(): DateTime { return new DateTime('now', app_tz()); }
function app_dt(string $day, string $time): ?DateTime {
    if (!preg_match('/^\d{2}:\d{2}$/', $time)) return null;
    try { return new DateTime($day . ' ' . $time, app_tz()); } catch (Throwable $e) { return null; }
}
function app_type_of(array $e, string $cal): string { return $cal === 'tr' ? (str_contains((string)($e['to'] ?? ''), 'Chauffeur privé') ? 'chauf' : 'trf') : ($cal === 'ex' ? 'exc' : 'acc'); }
/** Tous les services d'un jour (trajets, excursions, arrivées et départs en logement), fusionnés avec leur état. $who = nom du chauffeur à garder, ou null pour tout. */
function app_services(string $day, ?string $who = null, ?array $viewer = null): array { return app_services_range($day, $day, $who, $viewer); }
/** Même chose sur plusieurs jours (calendrier) : chaque carte porte son jour. */
function app_services_range(string $from, string $to, ?string $who = null, ?array $viewer = null): array {
    ensure_app_schema();
    $out = []; $in = fn($d) => $d >= $from && $d <= $to;
    foreach ($viewer ? tc_user_cals($viewer) : ['tr', 'ex', 'ac'] as $cal) {
        foreach (tc_events($cal, $from, $to, $viewer) as $e) {
            if ($who !== null && ($e['who'] ?? '') !== $who && ($cal !== 'ac' || ($e['who_co'] ?? '') !== $who)) continue;
            if ($cal === 'ac') {   // logement : l'arrivée (check-in) et le départ (check-out), deux cartes distinctes
                $co = (string)($e['who_co'] ?? ''); $mi = $who === null || ($e['who'] ?? '') === $who; $mo = $who === null || $co === $who; unset($e['who_co']);
                if ($mi && $in($e['date'] ?? '')) $out[] = ['cal' => $cal, 'type' => 'acc', 'day' => $e['date']] + $e;
                if ($mo && $in($e['end'] ?? '')) { $c = $e; $c['who'] = $co; $c['id'] = $e['id'] . '-co'; $c['kc'] = 'co'; $c['arr'] = ''; $c['time'] = (string)($e['out'] ?? '11:00'); $out[] = ['cal' => $cal, 'type' => 'acc', 'day' => $e['end']] + $c; }
                continue;
            }
            if ($in($e['date'] ?? '')) $out[] = ['cal' => $cal, 'type' => app_type_of($e, $cal), 'day' => $e['date']] + $e;
        }
    }
    if (!$out) return [];
    $st = [];
    foreach (array_chunk(array_column($out, 'id'), 400) as $ch) foreach (q('SELECT * FROM app_svc WHERE ev IN (' . implode(',', array_fill(0, count($ch), '?')) . ')', $ch)->fetchAll() as $r) $st[$r['ev']] = $r;
    $now = app_now(); $th = third_map(array_column($out, 'id'));
    $pm = []; try { require_once __DIR__ . '/partner.php'; $pm = ptn_marks(array_filter(array_map(fn($x) => ($x['cal'] ?? '') === 'ac' ? '' : (string)($x['ref'] ?? ''), $out))); } catch (Throwable $x) {}
    foreach ($out as &$e) {
        $r = $st[$e['id']] ?? null;
        $tset = (string)($r['t_set'] ?? '');
        $time = $tset !== '' ? $tset : (string)($e['time'] ?? ($e['arr'] ?? ''));
        $e['time'] = preg_match('/^\d{2}:\d{2}$/', $time) ? $time : '';
        $e['state'] = $r && in_array($r['state'], ['doing', 'done'], true) ? $r['state'] : 'todo';
        if (isset($pm[$e['ref'] ?? ''])) $e['ptn'] = $pm[$e['ref']];
        $e['cb'] = ($r['end_how'] ?? '') === 'cico' ? (string)($r['by_user'] ?? '') : ''; $e['started_at'] = $r['started_at'] ?? null; $e['ended_at'] = $r['ended_at'] ?? null; $e['end_how'] = (string)($r['end_how'] ?? '');
        if (isset($th[$e['id']])) { $e['state'] = 'done'; $e['end_how'] = 'third'; $e['ended_at'] = (string)$th[$e['id']]['at_ts']; }   // assuré par un tiers : ni chauffeur, ni retard, ni alerte
        $e['pos'] = ($r && $r['lat'] !== null) ? ['lat' => (float)$r['lat'], 'lng' => (float)$r['lng'], 'at' => $r['pos_at']] : null;
        $e['city'] = app_city($e);
        $e['at_pickup'] = false;
        if ($e['pos'] && isset($e['flat']) && $e['flat'] !== null && $e['state'] !== 'done' && strtotime($e['pos']['at'] . ' UTC') > time() - 600)
            $e['at_pickup'] = app_dist_m($e['pos']['lat'], $e['pos']['lng'], (float)$e['flat'], (float)$e['flng']) <= APP_PICKUP_M;
        $dt = $e['time'] !== '' ? app_dt($e['day'], $e['time']) : null;
        $e['mins'] = $dt ? (int)floor(($dt->getTimestamp() - $now->getTimestamp()) / 60) : null; // minutes avant l'heure (négatif : en retard)
        $e['late'] = $e['cal'] !== 'ac' && $e['state'] === 'todo' && $e['mins'] !== null && $e['mins'] <= -APP_GRACE_MIN;
        $e['nodrv'] = ($e['who'] ?? '') === '' && $e['state'] === 'todo' && ($e['cal'] !== 'ac') && ($e['mins'] === null || $e['mins'] <= APP_NODRV_MIN);
    }
    unset($e);
    usort($out, fn($a, $b) => [$a['day'], $a['time'] === '' ? '99:99' : $a['time'], $a['id']] <=> [$b['day'], $b['time'] === '' ? '99:99' : $b['time'], $b['id']]);
    return $out;
}
/** Retrouve un service par son identifiant (aujourd'hui ± 1 jour) : sert de contrôle « réservation payée et réelle ». */
function app_find(string $ev, ?string $day = null): ?array {
    if (!preg_match('/^(SV-[A-Z0-9]{7})(-out|-back|-co)?$/', $ev)) return null;
    $today = today_ma(); $days = [$today, ics_add_days($today, -1), ics_add_days($today, 1)];
    if ($day !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) && abs(nights_between($today, $day)) <= 120) array_unshift($days, $day); // l'administration peut préparer les jours à venir
    foreach (array_unique($days) as $d) foreach (app_services($d) as $s) if ($s['id'] === $ev) return $s;
    return null;
}
/** Une coordination ne reçoit que les calendriers cochés sur sa fiche ; la direction les a tous. */
function app_only_mine(?array $u, array $sv): array { if (!$u) return $sv; $c = tc_user_cals($u); return array_values(array_filter($sv, fn($s) => in_array($s['cal'] ?? '', $c, true))); }
function app_driver_user(string $label): ?array {
    if ($label === '') return null;
    foreach (q("SELECT * FROM cal_users WHERE role='driver' AND active=1")->fetchAll() as $u) if (tc_label($u) === $label) return $u;
    return null;
}
function app_bosses(): array { return array_values(array_filter(q("SELECT * FROM cal_users WHERE role='boss' AND active=1 AND pass_hash<>''")->fetchAll(), fn($u) => !rcp_pair_off($u))); }
function app_summary(array $s): string {
    $r = $s['type'] === 'chauf' ? ($s['from'] ?? '') . ' · ' . ($s['to'] ?? '') : (($s['from'] ?? '') !== '' ? ($s['from'] . ' → ' . ($s['to'] ?? '')) : ($s['label'] ?? ''));
    return trim(($s['time'] !== '' ? $s['time'] . ' · ' : '') . $r . ' · ' . ($s['client'] ?? '') . ((int)($s['pax'] ?? 0) > 0 ? ' · ' . (int)$s['pax'] . ' pers.' : ''));
}

/* ---------- Actions ---------- */
function app_set_state(array $s, string $state, string $by, ?array $pos = null, string $how = ''): void {
    $now = gmdate('Y-m-d H:i:s'); $ev = $s['id'];
    $row = q('SELECT 1 FROM app_svc WHERE ev=?', [$ev])->fetch();
    if (!$row) q('INSERT INTO app_svc (ev,state) VALUES (?,?)', [$ev, 'todo']);
    $lat = $pos['lat'] ?? null; $lng = $pos['lng'] ?? null;
    if ($state === 'doing') q('UPDATE app_svc SET state=?, started_at=?, by_user=?, ended_at=NULL, end_how=?, near=0, lat=?, lng=?, pos_at=? WHERE ev=?', ['doing', $now, $by, '', $lat, $lng, $lat !== null ? $now : null, $ev]);
    else q('UPDATE app_svc SET state=?, ended_at=?, end_how=?, lat=COALESCE(?,lat), lng=COALESCE(?,lng), pos_at=? WHERE ev=?', ['done', $now, $how !== '' ? $how : 'manual', $lat, $lng, $lat !== null ? $now : null, $ev]);
    app_rev_bump();
    audit($state === 'doing' ? 'app_demarre' : 'app_termine', ['id' => null, 'username' => 'cal:' . $by], 'booking', (string)substr($ev, 0, 10), $ev . ($how === 'geo' ? ' (fin automatique par position)' : ''));
    try { tgd_announce($state, $s, $by, $how); } catch (Throwable $e) {}
}
/** Commencer / Terminer, avec les mêmes règles pour l'application et pour Telegram. Retourne un message d'erreur ou null. */
function app_action(string $act, array $u, array $s, ?array $pos): ?string {
    $mine = ($s['who'] ?? '') !== '' && $s['who'] === tc_label($u);
    if (!$mine && app_role($u) !== 'admin') return 'Ce service n\'est pas attribué à votre compte.';
    if (app_role($u) === 'driver') return 'Ouvrez l\'application : chaque service se fait étape par étape.';   // manifeste, compteur, photos : voir task.php
    if ($s['cal'] === 'ac') return 'Un logement ne se démarre pas.';
    if ($act === 'start') { if ($s['state'] !== 'todo') return 'Déjà commencé.'; app_set_state($s, 'doing', $u['username'], $pos); return null; }
    if ($s['state'] !== 'doing') return $s['state'] === 'done' ? 'Déjà terminé.' : 'Pas encore commencé.';
    app_set_state($s, 'done', $u['username'], $pos, 'manual'); return null;
}
const APP_ISSUES = ['docs' => ['fr' => 'documents du check-in incomplets', 'en' => 'check-in documents incomplete', 'es' => 'documentos del check-in incompletos', 'ar' => 'مستندات تسجيل الوصول ناقصة'], 'noshow' => ['fr' => 'client absent', 'en' => 'client not there', 'es' => 'cliente ausente', 'ar' => 'العميل غائب'], 'clientlate' => ['fr' => 'client en retard', 'en' => 'client late', 'es' => 'cliente con retraso', 'ar' => 'العميل متأخر'],
    'breakdown' => ['fr' => 'panne / accident', 'en' => 'breakdown / accident', 'es' => 'avería / accidente', 'ar' => 'عطل / حادث'], 'car' => ['fr' => 'voiture à vérifier', 'en' => 'car needs checking', 'es' => 'coche por revisar', 'ar' => 'السيارة تحتاج فحصًا'], 'other' => ['fr' => 'autre', 'en' => 'other', 'es' => 'otro', 'ar' => 'أخرى']];
/** Un chauffeur signale un problème sur un service : alerte à la direction (application + Telegram privé) et au tema du groupe. */
function app_report(array $u, array $s, string $kind, string $text): void {
    if (!isset(APP_ISSUES[$kind])) $kind = 'other';
    $text = trim(mb_substr(strip_tags($text), 0, 200)); $sum = app_summary($s);
    foreach (app_bosses() as $b) { $bl = app_lang_of($b); app_notify((int)$b['id'], 'issue', app_t('issue', $bl, APP_ISSUES[$kind][$bl]) . ' · ' . tc_label($u), trim($sum . ($text !== '' ? ' · ' . $text : '')), $s['id'], 'iss:' . $s['id'] . ':' . $b['id'] . ':' . bin2hex(random_bytes(3)), tc_label($u)); }
    tgd_sta('❗ <b>' . tgd_t('Problem', 'Problème', 'Problema') . ' · ' . tg_h(APP_ISSUES[$kind][in_array(tg_lang(), ['fr', 'es'], true) ? tg_lang() : 'en']) . '</b> · ' . tg_h(tc_label($u)) . "\n" . tg_h($sum . ($text !== '' ? ' · ' . $text : '')));
    audit('app_probleme', ['id' => null, 'username' => 'cal:' . $u['username']], 'booking', substr($s['id'], 0, 10), $kind . ($text !== '' ? ' : ' . $text : ''));
}
/** Réservation annulée ou remboursée : le chauffeur attribué est prévenu (application + Telegram) et le tema du groupe aussi. */
function app_booking_closed(array $b): void {
    try {
        ensure_app_schema(); $d = json_decode((string)($b['details'] ?? ''), true) ?: [];
        $when = trim((string)($d['date'] ?? $b['starts_on']) . ' ' . (string)($d['time'] ?? ''));
        foreach (['', '-out', '-back', '-co'] as $sfx) {
            $ev = $b['ref'] . $sfx; $a = q('SELECT who FROM cal_assign WHERE ev=?', [$ev])->fetch(); if (!$a) continue;
            $sum = trim($when . ' · ' . ($b['item_label'] ?? '') . ' · ' . ($b['customer_name'] ?? ''), ' ·');
            if ($dv = app_driver_user((string)$a['who'])) app_notify((int)$dv['id'], 'cancel', app_t('cancel', app_lang_of($dv), $sum), '', '', 'cx:' . $ev . ':' . $dv['id']);
            tgd_sta('❌ <b>' . tgd_t('Cancelled', 'Annulé', 'Anulado') . '</b> · ' . tg_h((string)$a['who']) . "\n" . tg_h($sum));
            q('DELETE FROM cal_assign WHERE ev=?', [$ev]);
        }
    } catch (Throwable $e) { error_log('app_booking_closed: ' . $e->getMessage()); }
}
function app_dist_m(float $a, float $b, float $c, float $d): float {
    $r = 6371000.0; $p1 = deg2rad($a); $p2 = deg2rad($c); $dp = $p2 - $p1; $dl = deg2rad($d - $b);
    $x = sin($dp / 2) ** 2 + cos($p1) * cos($p2) * sin($dl / 2) ** 2;
    return 2 * $r * asin(min(1, sqrt($x)));
}
/** Position envoyée par l'app d'un chauffeur pendant un service. Après deux relevés consécutifs près de la destination, on lui rappelle de terminer : la fin exige le compteur, elle n'est jamais automatique. */
function app_ping(array $s, array $u, float $lat, float $lng): bool {
    if (!in_array($s['state'], ['todo', 'doing'], true) || $lat < 20 || $lat > 37 || $lng < -18 || $lng > 0) return false;
    $now = gmdate('Y-m-d H:i:s');
    if ($s['state'] === 'todo') { // avant de commencer : on retient la position pour savoir si le chauffeur est au point de prise en charge
        if (!q('SELECT 1 FROM app_svc WHERE ev=?', [$s['id']])->fetch()) q('INSERT INTO app_svc (ev,state) VALUES (?,?)', [$s['id'], 'todo']);
        q('UPDATE app_svc SET lat=?, lng=?, pos_at=? WHERE ev=?', [$lat, $lng, $now, $s['id']]);
        if (isset($s['flat']) && $s['flat'] !== null && app_dist_m($lat, $lng, (float)$s['flat'], (float)$s['flng']) <= APP_PICKUP_M) {
            foreach (app_bosses() as $b) app_notify((int)$b['id'], 'arrive', app_t('arrive', app_lang_of($b), tc_label($u) . ' · ' . app_summary($s)), '', $s['id'], 'arr:' . $s['id'] . ':' . $b['id'], tc_label($u));
        }
        return false;
    }
    $near = 0;
    if (isset($s['tlat'], $s['tlng']) && $s['tlat'] !== null && $s['started_at'] && strtotime($s['started_at'] . ' UTC') < time() - 120) {
        $near = app_dist_m($lat, $lng, (float)$s['tlat'], (float)$s['tlng']) <= APP_GEO_M ? 1 : 0;
    }
    $cur = (int)(q('SELECT near FROM app_svc WHERE ev=?', [$s['id']])->fetch()['near'] ?? 0);
    $n = $near ? $cur + 1 : 0;
    q('UPDATE app_svc SET lat=?, lng=?, pos_at=?, near=? WHERE ev=?', [$lat, $lng, $now, $n, $s['id']]);
    if ($n === 2) app_notify((int)$u['id'], 'end', app_t('end', app_lang_of($u), app_summary($s)), '', $s['id'], 'end:' . $s['id'] . ':' . $u['id']);
    return false;
}

/* ---------- Boîte de réception + Web Push ---------- */
function b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function app_vapid_key() {
    $pem = nt_meta_get('vapid_pem');
    if (!$pem) {
        $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if (!$k) throw new RuntimeException('openssl');
        openssl_pkey_export($k, $pem); nt_meta_set('vapid_pem', $pem);
    }
    return openssl_pkey_get_private($pem);
}
function app_vapid_pub(): string {
    $d = openssl_pkey_get_details(app_vapid_key())['ec'];
    return b64u("\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT));
}
/** Signature ECDSA DER d'OpenSSL → r||s (64 octets) exigés par ES256. */
function app_der_to_raw(string $der): string {
    $o = 2; if (ord($der[1]) & 0x80) $o += ord($der[1]) & 0x7f;
    $rl = ord($der[$o + 1]); $r = substr($der, $o + 2, $rl); $o += 2 + $rl;
    $sl = ord($der[$o + 1]); $s = substr($der, $o + 2, $sl);
    return str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT) . str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT);
}
function app_vapid_header(string $endpoint): string {
    $u = parse_url($endpoint);
    $aud = ($u['scheme'] ?? 'https') . '://' . ($u['host'] ?? '');
    $h = b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])) . '.' . b64u(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => 'mailto:saborvoyage@gmail.com']));
    openssl_sign($h, $sig, app_vapid_key(), OPENSSL_ALGO_SHA256);
    return 'vapid t=' . $h . '.' . b64u(app_der_to_raw($sig)) . ', k=' . app_vapid_pub();
}
/** Réveille les appareils d'une personne (push sans contenu). Retourne le nombre d'appareils joints. */
function app_push_wake(int $uid): int {   // tous les appareils à la fois, 6 s au plus en tout
    if (!function_exists('curl_multi_init')) return 0;
    $n = 0; $mh = curl_multi_init(); $hs = [];
    foreach (q('SELECT * FROM app_push WHERE user_id=?', [$uid])->fetchAll() as $sub) {
        $ep = (string)$sub['endpoint']; if (!preg_match('#^https://#', $ep)) continue;
        $ch = curl_init($ep);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_HTTPHEADER => ['Authorization: ' . app_vapid_header($ep), 'TTL: 7200', 'Urgency: high', 'Content-Length: 0']]);
        curl_multi_add_handle($mh, $ch); $hs[] = [$ch, $sub['id']];
    }
    if (!$hs) return 0;
    do { $st = curl_multi_exec($mh, $run); if ($run && curl_multi_select($mh, 1.0) === -1) usleep(50000); } while ($run && $st === CURLM_OK);
    foreach ($hs as [$ch, $id]) {
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_multi_remove_handle($mh, $ch);
        if ($code >= 200 && $code < 300) { $n++; q('UPDATE app_push SET last_ok=? WHERE id=?', [gmdate('Y-m-d H:i:s'), $id]); }
        elseif ($code === 404 || $code === 410) q('DELETE FROM app_push WHERE id=?', [$id]);
    }
    return $n;
}
/** Dépose un avis dans la boîte de réception d'une personne (une seule fois par $dkey) et réveille ses appareils. Retourne true si c'est nouveau. */
function app_notify(int $uid, string $kind, string $title, string $body, string $ev, string $dkey, string $from = ''): bool {
    try { q('INSERT INTO app_msg (user_id,dkey,kind,title,body,ev,from_name,created_at) VALUES (?,?,?,?,?,?,?,?)', [$uid, mb_substr($dkey, 0, 100), $kind, mb_substr($title, 0, 140), mb_substr($body, 0, 500), $ev, mb_substr($from, 0, 80), gmdate('Y-m-d H:i:s')]); }
    catch (Throwable $e) { return false; }
    try { app_push_wake($uid); } catch (Throwable $e) {}
    try { tgd_mirror($uid, $kind, $title, $body, $ev); } catch (Throwable $e) {}
    return true;
}
function app_tg(string $html): void { tgd_sta($html); }

/* ---------- Contrôle périodique : avis 1 h avant et alertes de retard ---------- */
function app_tick(bool $force = false): array {
    ensure_app_schema();
    $last = (int)(nt_meta_get('app_tick') ?? 0);
    if (!$force && time() - $last < 50) return ['skipped' => true];
    nt_meta_set('app_tick', (string)time());
    $day = today_ma(); $now = app_now();
    $sv = app_services($day); $n = ['pre' => 0, 'late' => 0, 'nodrv' => 0, 'day' => 0];
    $bosses = app_bosses();
    foreach ($sv as $s) {
        if ($s['state'] !== 'todo' || $s['time'] === '' || $s['mins'] === null) continue;
        $m = $s['mins']; $sum = app_summary($s); $drv = app_driver_user((string)$s['who']);
        if ($drv) {
            if ($m <= APP_PRE_MIN && $m > -APP_GRACE_MIN && app_notify((int)$drv['id'], 'pre', app_t('pre', app_lang_of($drv), $s['time'] . ' ' . ($s['type'] === 'exc' ? ($s['label'] ?? '') : ($s['from'] ?? ''))), $sum, $s['id'], 'pre:' . $s['id'] . ':' . $drv['id'])) $n['pre']++;
        }
        if ($s['cal'] === 'ac') continue;   // la remise des clés suit l'arrivée du client : rappel au chauffeur, jamais d'alerte de retard
        if ($m <= -APP_GRACE_MIN) {
            foreach ([['late', APP_GRACE_MIN], ['late2', APP_ESCALATE_MIN]] as [$k, $thr]) {
                if ($m > -$thr) continue;
                $first = false;
                foreach ($bosses as $b) {
                    $bl = app_lang_of($b);
                    $body = app_t('delay', $bl, -$m) . ' · ' . ($drv ? tc_label($drv) : '—') . ' · ' . $sum;
                    if (app_notify((int)$b['id'], $k, app_t($k, $bl, $s['time'] . ' ' . ($s['from'] ?? $s['label'] ?? '')), $body, $s['id'], $k . ':' . $s['id'] . ':' . $b['id'])) $first = true;
                }
                if ($drv) app_notify((int)$drv['id'], $k, app_t($k, app_lang_of($drv), $s['time'] . ' ' . ($s['from'] ?? '')), $sum, $s['id'], $k . ':' . $s['id'] . ':' . $drv['id']);
                if ($first) { $n['late']++; app_tg('⚠️ <b>' . tg_h($k === 'late2' ? tgd_t('STILL not started', 'TOUJOURS pas commencé', 'SIGUE sin empezar') : tgd_t('Not started', 'Pas commencé', 'Sin empezar')) . '</b> · ' . tg_h((string)$s['time']) . ' · +' . (-$m) . ' min' . "\n" . tg_h(($drv ? tc_label($drv) : tgd_t('No driver', 'Sans chauffeur', 'Sin conductor')) . ' · ' . $sum)); }
            }
        }
        if (!$drv && $s['cal'] !== 'ac' && $m <= APP_NODRV_MIN) {
            $first = false;
            foreach ($bosses as $b) if (app_notify((int)$b['id'], 'nodrv', app_t('nodrv', app_lang_of($b), $s['time'] . ' ' . ($s['from'] ?? $s['label'] ?? '')), $sum, $s['id'], 'nodrv:' . $s['id'] . ':' . $b['id'])) $first = true;
            if ($first) { $n['nodrv']++; app_tg('🚫 <b>' . tgd_t('No driver assigned', 'Sans chauffeur', 'Sin conductor') . '</b> · ' . tg_h($sum)); }
        }
    }
    /* résumé du matin pour chaque chauffeur (à partir de 07 h, heure du Maroc) */
    if ((int)$now->format('G') >= 7) {
        tgd_day_program($day, $sv);
        $by = [];
        foreach ($sv as $s) if (($s['who'] ?? '') !== '') $by[$s['who']] = ($by[$s['who']] ?? 0) + 1;
        foreach ($by as $who => $c) if ($d = app_driver_user($who)) if (app_notify((int)$d['id'], 'day', app_t('day', app_lang_of($d), $c), '', '', 'day:' . $day . ':' . $d['id'])) $n['day']++;
    }
    return $n;
}
function app_cron_url(): string { return tc_base() . '/cron/app?t=' . ical_token('cron-app'); }

/* ---------- Réponses JSON pour l'application ---------- */
function app_public(array $s, bool $admin, bool $money = true, bool $cash = false): array {
    $keep = ['id', 'cal', 'type', 'day', 'time', 'state', 'started_at', 'ended_at', 'end_how', 'mins', 'late', 'nodrv', 'who', 'client', 'phone', 'label', 'from', 'to', 'pax', 'vehicle', 'flight', 'seats', 'note', 'min', 'map', 'flat', 'flng', 'tlat', 'tlng', 'city', 'at_pickup', 'hotel', 'back', 'nights', 'end', 'sign', 'km', 'ref', 'kc', 'cb', 'ext', 'src', 'log', 'slot', 'mode'];
    $o = array_intersect_key($s, array_flip($keep));
    if ($admin) $o['pos'] = $s['pos'];
    if ($admin && $money && !empty($s['ptn'])) $o['ptn'] = $s['ptn'];   // sous-traitée à un partenaire (nom compris) : direction uniquement
    if ($cash && ($s['who'] ?? '') !== '') { $o['rest'] = $s['rest'] ?? ''; if (!empty($s['ref'])) { $o['pay'] = task_pay_state((string)$s['ref']); if ($o['pay']['known'] && $o['pay']['due'] === 0) $o['rest'] = ''; } }   // ce qu'il reste à encaisser et si tout est déjà payé en ligne, jamais le total ni le payé   // el chófer ve lo que debe cobrar en SUS trayectos (elegido por Mohamed), nada más
    if ($admin && $money) { $o['rest'] = $s['rest'] ?? ''; $o['total'] = $s['total'] ?? ''; $o['paid'] = $s['paid'] ?? ''; $o['email'] = $s['email'] ?? ''; }
    if ($admin && $money && ($s['rest'] ?? '') !== '' && !empty($s['ref']) && function_exists('booking_declared')) { $dx = booking_declared([(string)$s['ref']])[(string)$s['ref']] ?? []; if ($dx) $o['decl'] = array_map(fn($x) => ['who' => $x['who'], 'cat' => $x['cat'], 'amount' => $x['amount'] === null ? '' : money($x['amount'], $x['cur']), 'status' => $x['status']], $dx); }   // ce que le chauffeur a déclaré à sa dernière étape : seulement pour qui voit les montants   // solo propietarios y dirección ven importes; ni recepción ni coordinación ven importes ni correos de clientes
    return $o;
}
/* ---------- Position en direct des chauffeurs (carte de la direction) : seulement tant que leur application est ouverte ---------- */
function app_loc_save(array $u, float $lat, float $lng, int $acc = 0): bool {
    ensure_app_schema();
    if (app_role($u) !== 'driver' || $lat < 20 || $lat > 37 || $lng < -18 || $lng > 0) return false;
    $now = gmdate('Y-m-d H:i:s'); $acc = max(0, min(100000, $acc));
    if (q('SELECT 1 FROM app_loc WHERE user_id=?', [$u['id']])->fetch()) q('UPDATE app_loc SET lat=?, lng=?, acc=?, at=? WHERE user_id=?', [$lat, $lng, $acc, $now, $u['id']]);
    else q('INSERT INTO app_loc (user_id,lat,lng,acc,at) VALUES (?,?,?,?,?)', [$u['id'], $lat, $lng, $acc, $now]);
    return true;
}
/** Carte de la direction : chaque chauffeur actif avec sa dernière position, son service en cours ou le prochain, et la distance à sa cible. */
function app_fleet(?array $viewer = null): array {
    ensure_app_schema();
    $svc = app_only_mine($viewer, app_services(today_ma(), null)); $now = time(); $out = [];
    $col = [];
    $drv = q("SELECT * FROM cal_users WHERE role='driver' AND active=1 ORDER BY name")->fetchAll();
    $col = tc_colors(array_map('tc_label', $drv));
    foreach ($drv as $d) {
        $name = tc_label($d);
        $l = q('SELECT * FROM app_loc WHERE user_id=?', [$d['id']])->fetch();
        $mine = array_values(array_filter($svc, fn($s) => ($s['who'] ?? '') === $name && $s['type'] !== 'acc' && $s['state'] !== 'done'));
        usort($mine, fn($a, $b) => [$a['state'] === 'doing' ? 0 : 1, (string)$a['time']] <=> [$b['state'] === 'doing' ? 0 : 1, (string)$b['time']]);
        $cur = $mine[0] ?? null; $dist = null; $tgt = null;
        if ($cur) {
            $tgt = $cur['state'] === 'doing' ? [$cur['tlat'] ?? null, $cur['tlng'] ?? null] : [$cur['flat'] ?? null, $cur['flng'] ?? null];
            if ($l && $tgt[0] !== null && $tgt[1] !== null) $dist = (int)round(app_dist_m((float)$l['lat'], (float)$l['lng'], (float)$tgt[0], (float)$tgt[1]));
        }
        $age = $l ? max(0, $now - (int)strtotime($l['at'] . ' UTC')) : null;
        $out[] = ['id' => (int)$d['id'], 'name' => $name, 'phone' => (string)$d['phone'], 'wa' => (string)($d['wa'] ?? ''), 'color' => $col[$name] ?? '#555',
            'lat' => $l ? (float)$l['lat'] : null, 'lng' => $l ? (float)$l['lng'] : null, 'acc' => $l ? (int)$l['acc'] : 0, 'age' => $age, 'live' => $age !== null && $age < 120,
            'svc' => $cur ? ['id' => $cur['id'], 'state' => $cur['state'], 'time' => (string)$cur['time'], 'from' => (string)($cur['from'] ?? ''), 'to' => (string)($cur['to'] ?? ''), 'label' => (string)($cur['label'] ?? ''), 'tlat' => $tgt[0], 'tlng' => $tgt[1], 'dist' => $dist] : null];
    }
    return $out;
}
/** Version ligne de l'état visible par cette personne : agrégats très légers, sans calculer la journée. Change dès qu'une affectation, un état, une heure, un message ou une réservation change. */
function app_sync_ver(array $u): string {
    ensure_app_schema(); $uid = (int)$u['id'];
    $r = q("SELECT (SELECT COUNT(*) FROM cal_assign) a1, (SELECT COALESCE(MAX(updated_at),'') FROM cal_assign) a2, (SELECT COUNT(*) FROM app_svc) s1, (SELECT COALESCE(MAX(started_at),'') FROM app_svc) s2, (SELECT COALESCE(MAX(ended_at),'') FROM app_svc) s3, (SELECT COALESCE(MAX(pos_at),'') FROM app_svc) s4,
        (SELECT COALESCE(MAX(updated_at),'') FROM bookings) b1, (SELECT COUNT(*) FROM bookings) b2, (SELECT COUNT(*) FROM bookings WHERE status='paid') b3, (SELECT COALESCE(MAX(id),0) FROM app_msg WHERE user_id=?) m1, (SELECT COUNT(*) FROM app_msg WHERE user_id=? AND read_at IS NULL) m2,
        (SELECT COALESCE(MAX(id),0) FROM app_chat WHERE staff_id=? OR driver_id=?) c1, (SELECT COALESCE(SUM(last_id),0) FROM app_chat_read WHERE user_id=?) c2, (SELECT COUNT(*) FROM cal_users WHERE active=1) u1, (SELECT COALESCE(MAX(id),0) FROM app_veh) v1", [$uid, $uid, $uid, $uid, $uid])->fetch();
    return substr(md5(json_encode(array_values($r ?: [])) . '|' . (string)nt_meta_get('app_rev') . '|' . app_role($u)), 0, 12);
}
function app_rev_bump(): void { try { nt_meta_set('app_rev', (string)microtime(true)); } catch (Throwable $e) {} }
/** URL de l'administration (admin.*) à ouvrir dans l'application, réservée à la direction. */
function app_admin_url(): string {
    $c = cfg()['admin_url'] ?? '';
    if ($c) return rtrim($c, '/') . '/';
    $b = (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'calendar.saborvoyage.com');
    return preg_replace(['#//calendar-essai\.#', '#//calendar\.#'], ['//admin-essai.', '//admin.'], $b, 1) . '/';
}
/** Calendrier : les réservations d'une période, avec exactement le même périmètre que la journée (chauffeur : les siennes ; gestionnaires : leurs biens). */
function app_range_payload(array $u, string $from, string $to): array {
    $role = app_role($u); $admin = $role === 'admin'; $money = tc_sees_money($u);
    $sv = app_only_mine($u, app_services_range($from, $to, $role === 'driver' ? tc_label($u) : null, $role === 'viewer' ? $u : null));
    $col = tc_colors(array_values(array_unique(array_filter(array_column($sv, 'who')))));
    $mk = app_task_marks($u, $sv);
    return ['events' => array_map(fn($s) => ['date' => $s['day'], 'whoc' => $col[$s['who'] ?? ''] ?? ''] + app_public($s, $admin, $money, $role === 'driver') + (isset($mk[$s['id']]) ? ['task' => $mk[$s['id']]] : []), $sv), 'today' => today_ma()];
}
/** Recherche par mots dans l'application : on réutilise EXACTEMENT le périmètre du calendrier (app_range_payload : un chauffeur ne trouve que ses services,
    un gestionnaire que ses biens, ni montants ni e-mails hors direction) ; seule la sélection par mots est ajoutée. Fenêtre : 45 jours avant, 135 après. */
function app_search_payload(array $u, string $q): array {
    $norm = function (string $x): string { return strtr(mb_strtolower($x), ['à' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n']); };
    $words = array_values(array_filter(preg_split('/\s+/u', $norm(trim(mb_substr($q, 0, 80)))) ?: [], fn($w) => $w !== ''));
    if (!$words) return ['events' => []];
    $t = new DateTimeImmutable(today_ma()); $out = []; $tail = null;
    for ($a = $t->modify('-45 days'); $a <= $t->modify('+135 days'); $a = $a->modify('+45 days')) {
        $pl = app_range_payload($u, $a->format('Y-m-d'), $a->modify('+44 days')->format('Y-m-d'));
        foreach ($pl['events'] as $e) {
            $h = $norm(implode(' ', array_map(fn($k) => (string)($e[$k] ?? ''), ['id', 'client', 'phone', 'label', 'from', 'to', 'hotel', 'flight', 'who', 'city', 'note'])));
            $ok = true; foreach ($words as $w) if (!str_contains($h, $w)) { $ok = false; break; }
            if ($ok) $out[] = $e;
        }
    }
    usort($out, fn($x, $y) => abs(strtotime($x['date']) - strtotime(today_ma())) <=> abs(strtotime($y['date']) - strtotime(today_ma())));
    return ['events' => array_slice($out, 0, 30)];
}
/** Étape et état du dossier de chaque service déjà commencé : chauffeur (les siens) et direction ; rien pour les gestionnaires en lecture. */
function app_task_marks(array $u, array $sv): array { return app_role($u) === 'viewer' || !$sv ? [] : task_marks(array_column($sv, 'id')); }
function app_day_payload(array $u, string $day): array {
    $role = app_role($u); $admin = $role === 'admin';
    $sv = app_only_mine($u, app_services($day, $role === 'driver' ? tc_label($u) : null, $role === 'viewer' ? $u : null));
    $drivers = []; $mk = app_task_marks($u, $sv);
    if ($admin) foreach (q("SELECT * FROM cal_users WHERE role='driver' AND active=1 AND removed_at='' ORDER BY name")->fetchAll() as $d) $drivers[] = ['id' => (int)$d['id'], 'name' => tc_label($d), 'phone' => (string)$d['phone'], 'wa' => (string)($d['wa'] ?? ''), 'login' => $d['pass_hash'] !== '', 'chief' => (int)($d['fleet'] ?? 0) === 1, 'push' => (int)q('SELECT COUNT(*) c FROM app_push WHERE user_id=?', [$d['id']])->fetch()['c'] > 0] + (app_can_add($u) ? ['pwreq' => (string)($d['pw_req'] ?? '') !== ''] : []);
    $col = tc_colors(array_values(array_unique(array_merge(array_column($drivers, 'name'), array_filter(array_column($sv, 'who'))))));
    return ['role' => $role, 'edit' => $admin && tc_can_edit($u), 'add' => app_can_add($u), 'cico' => $admin && app_cico_ok($u), 'me' => ['id' => (int)$u['id'], 'name' => tc_label($u), 'first' => tc_first($u), 'photo' => photo_url((string)($u['photo'] ?? ''), '/assets/ph/'), 'color' => tc_color_of($u), 'lang' => app_lang_of($u), 'phone' => (string)($u['phone'] ?? ''), 'wa' => (string)($u['wa'] ?? ''), 'email' => (string)($u['email'] ?? ''), 'pwreq' => (string)($u['pw_req'] ?? '') !== '', 'prof' => $role !== 'driver' || (int)($u['prof_done'] ?? 0) === 1, 'poli' => poli_active($u) ? ['role' => tc_role($u), 'opts' => POLI_ROLES] : null], 'day' => $day, 'today' => today_ma(), 'now' => gmdate('c'), 'admin_url' => $admin && app_admin_tab($u) ? app_admin_url() : '', 'admin_sso' => $admin && (rcp_locked_cal($u) || app_owner_admin($u) !== null),
        'services' => array_map(fn($s) => app_public($s, $admin, tc_sees_money($u), $role === 'driver' || task_proxy_ok($u)) + (isset($mk[$s['id']]) ? ['task' => $mk[$s['id']]] : []) + (tc_sees_money($u) && function_exists('bank_plan_c') && ($s['type'] ?? '') !== 'acc' ? ['gain' => bank_plan_c((string)$s['id'])] : []), $sv), 'open' => $role === 'driver' ? task_open_for($u, $day) : [], 'review' => tc_sees_money($u) ? task_counts()['sent'] : null, 'drivers' => $drivers, 'fleet' => app_is_fleet($u), 'vman' => function_exists('veh_can_manage') && veh_can_manage($u), 'tabs' => app_tabs($u), 'cat' => app_cat($u), 'scope' => app_scope_names($u), 'colors' => $col, 'kinds' => array_map(fn($k) => $k[1], TC_KINDS),
        'unread' => (int)q('SELECT COUNT(*) c FROM app_msg WHERE user_id=? AND read_at IS NULL', [$u['id']])->fetch()['c'],
        'chat_unread' => app_chat_unread($u),
        'push' => (int)q('SELECT COUNT(*) c FROM app_push WHERE user_id=?', [$u['id']])->fetch()['c'] > 0];
}


/* ---------- Accueil : le journal d'un jour ----------
   Rien de nouveau n'est enregistré : le journal se lit dans ce que l'application garde déjà (réservations, modifications, attributions,
   services commencés, terminés et validés, messages, alertes). Jour = jour du Maroc. Réservé à la propriété (app_feed_ok, vérifié par l'appelant ET ici).
   Messages : seulement les conversations de la personne connectée (elles sont individuelles : personne d'autre ne les lit, pas même la propriété). */
const APP_FEED_ALERTS = ['late', 'late2', 'nodrv', 'arrive', 'issue', 'unpaid', 'pwreq', 'ptn'];   // ptn : réponse d'un partenaire (direction qui voit les montants, voir ptn_event)
const APP_FEED_MAX = 400;
function app_feed(array $u, string $day): array {
    if (!app_feed_ok($u)) return ['day' => $day, 'today' => today_ma(), 'events' => []];
    ensure_app_schema(); ensure_tc_schema(); ensure_booking_schema(); if (function_exists('ensure_task_schema')) ensure_task_schema();
    $utc = new DateTimeZone('UTC'); $d0 = new DateTime($day . ' 00:00:00', app_tz());
    $a = (clone $d0)->setTimezone($utc)->format('Y-m-d H:i:s'); $b = (clone $d0)->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s');
    $uid = (int)$u['id']; $me = tc_label($u); $ev = [];
    $names = []; foreach (q('SELECT id, username, name FROM cal_users')->fetchAll() as $r) { $names['u:' . strtolower((string)$r['username'])] = tc_label($r); $names['i:' . (int)$r['id']] = tc_label($r); }
    $real = '(' . SV_SQL_REAL . " OR (is_test=1 AND details LIKE '%\"app_demo\":1%'))";
    $first = fn(array $bk) => $bk['ref'] . (in_array($bk['kind'], ['transfer', 'chauf'], true) ? '-out' : '');

    /* réservations confirmées ce jour-là, et annulées ce jour-là */
    foreach (q("SELECT ref, kind, total_c, currency, details, COALESCE(paid_at, created_at) t FROM bookings WHERE status='paid' AND $real AND ((paid_at>=? AND paid_at<?) OR (paid_at IS NULL AND created_at>=? AND created_at<?))", [$a, $b, $a, $b])->fetchAll() as $r) {
        $ext = !empty((json_decode((string)$r['details'], true) ?: [])['ext']);
        $ev[] = ['at' => (string)$r['t'], 'c' => 'resa', 'a' => $ext ? 'new_ext' : 'new', 'ev' => $first($r), 'ref' => (string)$r['ref'], 'r' => money((int)$r['total_c'], (string)$r['currency'])];
    }
    foreach (q("SELECT ref, kind, updated_at FROM bookings WHERE status IN ('cancelled','refunded') AND $real AND updated_at>=? AND updated_at<?", [$a, $b])->fetchAll() as $r)
        $ev[] = ['at' => (string)$r['updated_at'], 'c' => 'resa', 'a' => 'cancel', 'ev' => $first($r), 'ref' => (string)$r['ref']];
    /* modifications d'une réservation (heure, date, lieu, note…) */
    foreach (q('SELECT id, ref, ev, field, old_v, new_v, by_name, at_ts FROM bk_log WHERE at_ts>=? AND at_ts<? ORDER BY id', [$a, $b])->fetchAll() as $r)
        $ev[] = ['at' => (string)$r['at_ts'], 'c' => 'resa', 'a' => 'edit', 'ev' => (string)($r['ev'] !== '' ? $r['ev'] : $r['ref']), 'ref' => (string)$r['ref'], 'who' => (string)$r['by_name'], 'f' => (string)$r['field'], 'old' => (string)$r['old_v'], 'new' => (string)$r['new_v'], 'k' => 'l' . $r['id']];
    /* attribution d'un chauffeur (la dernière de chaque service) */
    foreach (q("SELECT ev, who, by_user, updated_at FROM cal_assign WHERE who<>'' AND updated_at>=? AND updated_at<?", [$a, $b])->fetchAll() as $r)
        $ev[] = ['at' => (string)$r['updated_at'], 'c' => 'resa', 'a' => 'assign', 'ev' => (string)$r['ev'], 'who' => $names['u:' . strtolower((string)$r['by_user'])] ?? '', 'with' => (string)$r['who']];
    /* services : commencés, terminés (envoyés à la direction) et validés */
    $tk = [];
    try {
        foreach (q('SELECT ev, who, started_at, sent_at, ok_at, ok_by FROM app_task WHERE (started_at>=? AND started_at<?) OR (sent_at>=? AND sent_at<?) OR (ok_at>=? AND ok_at<?)', [$a, $b, $a, $b, $a, $b])->fetchAll() as $r) {
            $in = fn($t) => $t !== null && $t >= $a && $t < $b;
            if ($in($r['started_at'])) $ev[] = ['at' => (string)$r['started_at'], 'c' => 'start', 'a' => 'start', 'ev' => (string)$r['ev'], 'who' => (string)$r['who']];
            if ($in($r['sent_at'])) $ev[] = ['at' => (string)$r['sent_at'], 'c' => 'end', 'a' => 'end', 'ev' => (string)$r['ev'], 'who' => (string)$r['who'], 'min' => max(0, (int)round((strtotime($r['sent_at'] . ' UTC') - strtotime($r['started_at'] . ' UTC')) / 60))];
            if ($in($r['ok_at'])) $ev[] = ['at' => (string)$r['ok_at'], 'c' => 'end', 'a' => 'valid', 'ev' => (string)$r['ev'], 'who' => (string)$r['ok_by'], 'with' => (string)$r['who']];
        }
        foreach (q('SELECT ev FROM app_task')->fetchAll() as $r) $tk[$r['ev']] = 1;
    } catch (Throwable $e) {}
    /* services sans étapes (anciens, ou check-in marqué par la coordination) : leur état simple */
    foreach (q('SELECT ev, started_at, ended_at, by_user FROM app_svc WHERE (started_at>=? AND started_at<?) OR (ended_at>=? AND ended_at<?)', [$a, $b, $a, $b])->fetchAll() as $r) {
        if (isset($tk[$r['ev']])) continue;
        $who = $names['u:' . strtolower((string)$r['by_user'])] ?? (string)$r['by_user'];
        if ($r['started_at'] !== null && $r['started_at'] >= $a && $r['started_at'] < $b) $ev[] = ['at' => (string)$r['started_at'], 'c' => 'start', 'a' => 'start', 'ev' => (string)$r['ev'], 'who' => $who];
        if ($r['ended_at'] !== null && $r['ended_at'] >= $a && $r['ended_at'] < $b) $ev[] = ['at' => (string)$r['ended_at'], 'c' => 'end', 'a' => 'end', 'ev' => (string)$r['ev'], 'who' => $who] + ($r['started_at'] !== null ? ['min' => max(0, (int)round((strtotime($r['ended_at'] . ' UTC') - strtotime($r['started_at'] . ' UTC')) / 60))] : []);
    }
    /* messages : MES conversations seulement */
    foreach (q('SELECT id, driver_id, staff_id, from_id, from_name, body, ev, created_at FROM app_chat WHERE created_at>=? AND created_at<? AND (staff_id=? OR driver_id=?) ORDER BY id', [$a, $b, $uid, $uid])->fetchAll() as $r) {
        $mine = (int)$r['from_id'] === $uid; $other = (int)$r['driver_id'] === $uid ? (int)$r['staff_id'] : (int)$r['driver_id'];
        $ev[] = ['at' => (string)$r['created_at'], 'c' => 'msg', 'a' => 'msg', 'ev' => (string)$r['ev'], 'who' => $mine ? $me : (string)$r['from_name'], 'with' => $mine ? ($names['i:' . $other] ?? '') : $me, 'txt' => (string)$r['body'], 'th' => (int)$r['driver_id'], 'k' => 'c' . $r['id']];
    }
    /* alertes reçues par cette personne (retards, sans chauffeur, sur place, incidents, impayés) */
    $ph = implode(',', array_fill(0, count(APP_FEED_ALERTS), '?'));
    foreach (q("SELECT id, kind, title, body, ev, from_name, created_at FROM app_msg WHERE user_id=? AND created_at>=? AND created_at<? AND kind IN ($ph) ORDER BY id", array_merge([$uid, $a, $b], APP_FEED_ALERTS))->fetchAll() as $r)
        $ev[] = ['at' => (string)$r['created_at'], 'c' => 'alert', 'a' => (string)$r['kind'], 'ev' => (string)$r['ev'], 'who' => (string)$r['from_name'], 'title' => (string)$r['title'], 'txt' => (string)$r['body'], 'k' => 'm' . $r['id']];

    usort($ev, fn($x, $y) => [$y['at'], $y['c']] <=> [$x['at'], $x['c']]);
    $ev = array_slice($ev, 0, APP_FEED_MAX);
    /* le service de chaque ligne (type, trajet, client, jour) : ce que la direction voit déjà dans Réservations */
    $refs = []; foreach ($ev as $e) if (preg_match('/^(SV-[A-Z0-9]{7})/', (string)($e['ev'] ?? ''), $m)) $refs[$m[1]] = 1;
    $svc = []; $bk = [];
    foreach (array_chunk(array_keys($refs), 300) as $ch) foreach (q('SELECT ref, kind, status, item_label, customer_name, starts_on, ends_on FROM bookings WHERE ref IN (' . implode(',', array_fill(0, count($ch), '?')) . ')', $ch)->fetchAll() as $r) $bk[$r['ref']] = $r;
    $live = array_filter($bk, fn($r) => $r['status'] === 'paid' && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$r['starts_on']));
    if ($live) {
        $lo = min(array_column($live, 'starts_on')); $hi = max(array_map(fn($r) => max((string)$r['starts_on'], (string)$r['ends_on']), $live));
        $spans = nights_between($lo, $hi) <= 62 ? [[$lo, $hi]] : array_values(array_unique(array_map(fn($r) => [(string)$r['starts_on'], max((string)$r['starts_on'], (string)$r['ends_on'])], $live), SORT_REGULAR));
        foreach ($spans as [$f, $t]) foreach (app_services_range($f, $t) as $s) if (isset($refs[substr((string)$s['id'], 0, 10)])) $svc[$s['id']] = $s;
    }
    $pick = ['id', 'day', 'time', 'type', 'kc', 'from', 'to', 'label', 'hotel', 'client', 'pax', 'ext'];
    $out = [];
    foreach ($ev as $i => $e) {
        $id = (string)($e['ev'] ?? ''); $s = $svc[$id] ?? null; $r = preg_match('/^(SV-[A-Z0-9]{7})/', $id, $m) ? ($bk[$m[1]] ?? null) : null;
        $t = (new DateTime($e['at'], $utc))->setTimezone(app_tz());
        $o = ['id' => substr(md5($e['a'] . '|' . ($e['k'] ?? $id) . '|' . $e['at']), 0, 12), 't' => $t->format('H:i'), 'c' => $e['c'], 'a' => $e['a'], 'who' => (string)($e['who'] ?? ''), 'with' => (string)($e['with'] ?? '')];
        foreach (['r', 'f', 'old', 'new', 'min', 'txt', 'title', 'th', 'ref'] as $k) if (isset($e[$k]) && $e[$k] !== '') $o[$k] = $e[$k];
        if ($s) $o['s'] = array_intersect_key($s, array_flip($pick));
        elseif ($r) $o['gone'] = ['label' => (string)$r['item_label'], 'client' => (string)$r['customer_name'], 'kind' => (string)$r['kind']];
        $out[] = $o;
    }
    return ['day' => $day, 'today' => today_ma(), 'me' => $me, 'events' => $out];
}


/* ---------- Messagerie interne : conversations INDIVIDUELLES (comme WhatsApp) ----------
   Une conversation = un chauffeur + une personne de la direction ou de la réception (staff_id). Seuls ces deux-là la voient, personne d'autre, ni la propriété. */
/** Anciennes conversations (un fil partagé par chauffeur) : chaque message de direction va à son auteur ; la réponse d'un chauffeur va à la personne qui lui avait écrit juste avant ; le reste n'est visible de personne. Une seule fois. */
function app_chat_migrate(): void {
    try {
        if (nt_meta_get('chat_priv_1') !== null) return;
        q("UPDATE app_chat SET staff_id=from_id WHERE from_role='boss' AND staff_id=0");
        $last = [];
        foreach (q("SELECT id, driver_id, from_role, staff_id FROM app_chat WHERE staff_id=0 OR from_role='boss' ORDER BY id")->fetchAll() as $r) {
            if ($r['from_role'] === 'boss') { $last[(int)$r['driver_id']] = (int)$r['staff_id']; continue; }
            if (isset($last[(int)$r['driver_id']])) q('UPDATE app_chat SET staff_id=? WHERE id=?', [$last[(int)$r['driver_id']], $r['id']]);
        }
        nt_meta_set('chat_priv_1', gmdate('Y-m-d H:i:s'));
    } catch (Throwable $e) { error_log('app_chat_migrate: ' . $e->getMessage()); }
}
/** Marque la conversation (chauffeur, personne de la direction) comme lue pour $uid. La clé de lecture est l'AUTRE personne. */
function app_chat_mark(int $uid, int $drv, int $staff): void {
    $m = (int)(q('SELECT MAX(id) m FROM app_chat WHERE driver_id=? AND staff_id=?', [$drv, $staff])->fetch()['m'] ?? 0);
    $peer = $uid === $drv ? $staff : $drv;
    if (q('SELECT 1 FROM app_chat_read WHERE user_id=? AND driver_id=?', [$uid, $peer])->fetch()) q('UPDATE app_chat_read SET last_id=? WHERE user_id=? AND driver_id=?', [$m, $uid, $peer]);
    else q('INSERT INTO app_chat_read (user_id,driver_id,last_id) VALUES (?,?,?)', [$uid, $peer, $m]);
}
/** Messages sans lecture pour cette personne, uniquement dans SES conversations. */
function app_chat_unread(array $u): int {
    $uid = (int)$u['id'];
    if (app_role($u) === 'admin')
        return (int)q("SELECT COUNT(*) n FROM app_chat c WHERE c.staff_id=? AND c.from_role='driver' AND c.id > COALESCE((SELECT r.last_id FROM app_chat_read r WHERE r.user_id=? AND r.driver_id=c.driver_id),0)", [$uid, $uid])->fetch()['n'];
    return (int)q("SELECT COUNT(*) n FROM app_chat c WHERE c.driver_id=? AND c.from_role='boss' AND c.id > COALESCE((SELECT r.last_id FROM app_chat_read r WHERE r.user_id=? AND r.driver_id=c.staff_id),0)", [$uid, $uid])->fetch()['n'];
}
/** Personnes de la direction avec qui un chauffeur peut échanger (identifiants de compte). Par défaut : Badr seulement.
 *  Pour élargir : meta `chat_contacts` = liste séparée par des virgules (ex. « badr,mohamed,khadija.app »). Les conversations existantes ne sont jamais effacées, seulement masquées. */
function app_chat_allowed_users(): array {
    $v = nt_meta_get('chat_contacts');
    $l = array_filter(array_map(fn($x) => strtolower(trim($x)), explode(',', $v !== null && trim($v) !== '' ? $v : 'badr')));
    return array_values($l);
}
function app_chat_allowed(array $staff): bool { return in_array(strtolower((string)($staff['username'] ?? '')), app_chat_allowed_users(), true); }
/** $to = le chauffeur (si $from est de la direction) ou la personne de la direction (si $from est un chauffeur). */
function app_chat_send(array $from, array $to, string $text, string $ev = ''): bool {
    $text = trim(mb_substr(strip_tags($text), 0, 500));
    if ($text === '') return false;
    $isDrv = app_role($from) === 'driver';
    if ($isDrv === (app_role($to) === 'driver')) return false;   // il faut un chauffeur et une personne de la direction
    $drv = $isDrv ? $from : $to; $staff = $isDrv ? $to : $from;
    if (!app_chat_allowed($staff)) return false;   // contrôle côté serveur : seuls les contacts autorisés
    q('INSERT INTO app_chat (driver_id,staff_id,from_id,from_name,from_role,body,ev,created_at) VALUES (?,?,?,?,?,?,?,?)', [$drv['id'], $staff['id'], $from['id'], tc_label($from), $isDrv ? 'driver' : 'boss', $text, mb_substr($ev, 0, 64), gmdate('Y-m-d H:i:s')]);
    $id = (int)db()->lastInsertId();
    app_chat_mark((int)$from['id'], (int)$drv['id'], (int)$staff['id']);
    $who = tc_label($from);
    if ($isDrv) app_notify((int)$staff['id'], 'reply', app_t('reply', app_lang_of($staff), $who), $text, $ev, 'chat:' . $id . ':' . $staff['id'], $who);
    else app_notify((int)$drv['id'], 'msg', app_t('msg', app_lang_of($drv), $who), $text, $ev, 'chat:' . $id . ':' . $drv['id'], $who);
    app_rev_bump();
    return true;
}
function app_chat_thread(int $drv, int $staff, int $limit = 80): array {
    $rows = q('SELECT * FROM app_chat WHERE driver_id=? AND staff_id=? ORDER BY id DESC LIMIT ' . (int)$limit, [$drv, $staff])->fetchAll();
    return array_map(fn($r) => ['id' => (int)$r['id'], 'uid' => (int)$r['from_id'], 'role' => $r['from_role'], 'from' => $r['from_name'], 'body' => $r['body'], 'ev' => $r['ev'], 'at' => $r['created_at']], array_reverse($rows));
}
/** Direction : un résumé par chauffeur actif, avec MA conversation seulement (dernier message, sans lecture). */
function app_chat_threads(array $u): array {
    $out = [];
    foreach (q("SELECT * FROM cal_users WHERE role='driver' AND active=1 ORDER BY name")->fetchAll() as $d) {
        $last = q('SELECT * FROM app_chat WHERE driver_id=? AND staff_id=? ORDER BY id DESC LIMIT 1', [$d['id'], $u['id']])->fetch();
        $un = (int)q("SELECT COUNT(*) n FROM app_chat c WHERE c.driver_id=? AND c.staff_id=? AND c.from_role='driver' AND c.id > COALESCE((SELECT r.last_id FROM app_chat_read r WHERE r.user_id=? AND r.driver_id=?),0)", [$d['id'], $u['id'], $u['id'], $d['id']])->fetch()['n'];
        $out[] = ['id' => (int)$d['id'], 'name' => tc_label($d), 'phone' => (string)$d['phone'], 'last' => $last ? $last['body'] : '', 'last_role' => $last ? $last['from_role'] : '', 'at' => $last ? $last['created_at'] : '', 'unread' => $un];
    }
    usort($out, fn($a, $b) => [$b['unread'] > 0, $b['at']] <=> [$a['unread'] > 0, $a['at']]);
    return $out;
}
/** Chauffeur : les personnes de la direction / réception avec qui il peut parler, et SES conversations avec chacune. */
function app_chat_contacts(array $u): array {
    $out = [];
    foreach (q("SELECT * FROM cal_users WHERE active=1 AND pass_hash<>'' ORDER BY name")->fetchAll() as $s) {
        if ((int)$s['id'] === (int)$u['id'] || app_role($s) !== 'admin' || !app_chat_allowed($s)) continue;
        $last = q('SELECT * FROM app_chat WHERE driver_id=? AND staff_id=? ORDER BY id DESC LIMIT 1', [$u['id'], $s['id']])->fetch();
        $un = (int)q("SELECT COUNT(*) n FROM app_chat c WHERE c.driver_id=? AND c.staff_id=? AND c.from_role='boss' AND c.id > COALESCE((SELECT r.last_id FROM app_chat_read r WHERE r.user_id=? AND r.driver_id=?),0)", [$u['id'], $s['id'], $u['id'], $s['id']])->fetch()['n'];
        $out[] = ['id' => (int)$s['id'], 'name' => tc_label($s), 'last' => $last ? $last['body'] : '', 'at' => $last ? $last['created_at'] : '', 'unread' => $un];
    }
    usort($out, fn($a, $b) => [$b['unread'] > 0, $b['at']] <=> [$a['unread'] > 0, $a['at']]);
    return $out;
}


/* ---------- Ville d'un service (filtre de la direction) ---------- */
const APP_CITIES = ['Marrakech' => [31.63, -8.01], 'Agadir' => [30.42, -9.60], 'Essaouira' => [31.51, -9.77], 'Ouarzazate' => [30.92, -6.89], 'Casablanca' => [33.57, -7.59], 'Rabat' => [34.02, -6.84],
    'Fès' => [34.03, -5.00], 'Tanger' => [35.77, -5.80], 'Chefchaouen' => [35.17, -5.27], 'Meknès' => [33.89, -5.55], 'Merzouga' => [31.10, -4.01], 'Taghazout' => [30.54, -9.71]];
function app_city(array $e): string {
    if (isset($e['flat']) && $e['flat'] !== null) {
        $best = ''; $bd = 60000.0;
        foreach (APP_CITIES as $n => [$la, $lo]) { $d = app_dist_m((float)$e['flat'], (float)$e['flng'], $la, $lo); if ($d < $bd) { $bd = $d; $best = $n; } }
        if ($best !== '') return $best;
    }
    $txt = mb_strtolower(($e['from'] ?? '') . ' ' . ($e['hotel'] ?? '') . ' ' . ($e['label'] ?? ''));
    foreach (APP_CITIES as $n => $_) if (str_contains($txt, mb_strtolower($n))) return $n;
    return $e['cal'] === 'ex' || $e['cal'] === 'ac' ? 'Marrakech' : '';
}

/* ---------- Profil du chauffeur et création de chauffeurs depuis l'app ---------- */
function app_profile_save(array $u, array $in): ?string {
    $tel = trim(preg_replace('/[^\d+ ]/', '', mb_substr((string)($in['phone'] ?? ''), 0, 30)));
    $same = !empty($in['same']);
    $wa = $same ? $tel : trim(preg_replace('/[^\d+ ]/', '', mb_substr((string)($in['wa'] ?? ''), 0, 30)));
    $em = mb_substr(trim((string)($in['email'] ?? '')), 0, 120);
    if (strlen(preg_replace('/\D/', '', $tel)) < 8) return 'phone';
    if (!$same && strlen(preg_replace('/\D/', '', $wa)) < 8) return 'wa';
    if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) return 'email';
    q('UPDATE cal_users SET phone=?, wa=?, email=?, prof_done=1 WHERE id=?', [$tel, $wa, $em, $u['id']]);
    return null;
}
/** Un chauffeur ne change jamais son mot de passe lui-même : il le demande, et la direction ou la réception en pose un nouveau dans Équipe. */
function app_pw_ask(array $u): bool {
    if (tc_role($u) !== 'driver') return false;
    $now = gmdate('Y-m-d H:i:s');
    /* une seule demande à la fois (relance possible après 24 h) ; la condition dans l'UPDATE évite les doublons */
    if (!q("UPDATE cal_users SET pw_req=? WHERE id=? AND (pw_req='' OR pw_req<?)", [$now, $u['id'], gmdate('Y-m-d H:i:s', time() - 86400)])->rowCount()) return true;
    audit('cal_user_mdp_demande', ['id' => null, 'username' => 'cal:' . $u['username']], 'user', 'cal:' . $u['username']);
    app_rev_bump();
    foreach (app_bosses() as $b) { $l = app_lang_of($b); app_notify((int)$b['id'], 'pwreq', app_t('pwreq', $l, tc_label($u)), app_t('pwreq_b', $l), '', 'pwreq:' . $u['id'] . ':' . $now . ':' . $b['id'], tc_label($u)); }
    return true;
}
/** Créer un chauffeur : direction et réception. La coordination attribue, elle ne crée pas de comptes. */
/** Direction (pas la réception : ses comptes .app ne gèrent aucun compte, cahier de Mohamed du 26-dic). */
function app_can_add(array $u): bool { return tc_role($u) === 'boss' && tc_can_edit($u) && !rcp_locked_cal($u); }
/* ---------- Comptes gérés par la direction (cahier de Mohamed, 26-dic) ----------
   Propriété (compte « admin » de l'administration, Mohamed et Badr dans l'application) : seul le propriétaire les gère, depuis Admin > Équipe.
   Direction : crée des comptes, change les mots de passe et retire les comptes de tous les autres, jamais d'un propriétaire, jamais le sien.
   Retirer = désactiver et fermer les sessions : l'historique (trajets, photos, chats, gains) ne s'efface jamais. Tout est vérifié ici, côté serveur. */
function app_acct_protected(array $c): bool {
    $un = strtolower((string)($c['username'] ?? ''));
    if (in_array($un, array_column(APP_SEED, 0), true)) return true;
    $base = str_ends_with($un, '.app') ? substr($un, 0, -4) : $un;
    foreach ([$un, $base] as $n) { $r = q('SELECT role FROM users WHERE username=?', [$n])->fetch(); if ($r && $r['role'] === 'owner') return true; }
    return false;
}
/** Change le nom d'utilisateur d'un chauffeur : seul un propriétaire de l'administration. Le compte, son mot de passe, ses sessions et son historique restent les mêmes. [ok, message]. */
function app_driver_rename(array $by, array $c, string $new): array {
    ensure_app_schema(); $un = mb_strtolower(trim($new)); $old = (string)$c['username'];
    if (($by['role'] ?? '') !== 'owner' || !isset($by['totp_ok'])) return [false, 'Réservé aux propriétaires.'];   // compte de la table users, jamais un compte de l'application
    if (($c['role'] ?? '') !== 'driver' || app_acct_protected($c) || (string)($c['removed_at'] ?? '') !== '') return [false, 'Ce compte ne peut pas changer d\'utilisateur ici.'];
    if (!preg_match('/^[a-z0-9._-]{3,40}$/', $un)) return [false, 'Utilisateur : 3 à 40 caractères (lettres, chiffres, . _ -).'];
    if ($un === $old) return [true, 'Aucun changement.'];
    if (str_ends_with($un, '.app') || app_acct_protected(['username' => $un])) return [false, 'Cet utilisateur est réservé.'];
    foreach (['users', 'cal_users'] as $t) if (q("SELECT 1 FROM $t WHERE LOWER(username)=? OR LOWER(username)=?", [$un, $un . '.app'])->fetch()) return [false, 'Cet utilisateur existe déjà.'];
    $p = db(); $p->beginTransaction();
    try {
        q('UPDATE cal_users SET username=? WHERE id=?', [$un, (int)$c['id']]);
        q('UPDATE app_svc SET by_user=? WHERE by_user=?', [$un, $old]);   // les services faits restent liés au chauffeur (gains)
        $p->commit();
    } catch (Throwable $e) { $p->rollBack(); return [false, 'Cet utilisateur existe déjà.']; }
    audit('cal_user_identifiant', $by, 'user', 'cal:' . $un, $old . ' → ' . $un); app_rev_bump();
    return [true, 'Utilisateur changé : ' . $un . '.'];
}
/** Retire un compte sans toucher à l'historique : désactivé, sessions fermées, masqué des listes. */
function app_acct_remove(array $by, array $c): void {
    q("UPDATE cal_users SET active=0, removed_at=?, pw_req='', tg_chat='' WHERE id=?", [gmdate('Y-m-d H:i:s'), (int)$c['id']]);
    app_revoke_all((int)$c['id']); q('DELETE FROM app_push WHERE user_id=?', [(int)$c['id']]); app_rev_bump();
    if (str_ends_with((string)$c['username'], '.app')) q("UPDATE users SET active=0 WHERE username=? AND role IN ('reception','gestion')", [substr((string)$c['username'], 0, -4)]);
    audit('cal_user_supprime', ['id' => $by['id'] ?? null, 'username' => 'cal:' . ($by['username'] ?? 'admin')], 'user', 'cal:' . $c['username'], 'retiré');
}
/* ---------- Rangs (26-dic) : propriétaire (4) > direction (3) > réception, coordination (2) > chauffeur, gestionnaires, soutien (1) ----------
   Le propriétaire change le rang de tous ; la direction seulement celui d'un rang STRICTEMENT inférieur au sien, et vers un rang inférieur au sien :
   personne ne se promeut ni ne promeut un autre à son propre niveau. Tout ce qui tient au rang précédent disparaît avec le changement. */
const ACCT_RANK = ['owner' => 4, 'boss' => 3, 'reception' => 2, 'gestion' => 2, 'coord' => 2, 'driver' => 1, 'clean' => 1, 'stays' => 1, 'tours' => 1, 'support' => 1];
const ACCT_CAL_TARGETS = ['coord', 'driver'];   // rangs vers lesquels un compte de l'application peut passer (les gestionnaires ont une liste d'éléments : leur fiche)
/** Rang d'un compte de l'application (cal_users) : « owner » pour la propriété et les accès liés à un propriétaire, « reception » pour l'accès .app d'une réceptionniste. */
function app_acct_kind(array $c): string {
    if (app_acct_protected($c)) return 'owner';
    if (rcp_locked_cal($c)) return 'reception';
    if (twin_web($c)) return 'gestion';
    return tc_role($c);
}
/** Change le rang d'un compte de l'application sans contrôler QUI le demande (appelé après vérification : voir app_acct_rank et Équipe). */
function app_acct_rank_apply(array $by, array $c, string $new): array {
    if (!in_array($new, ACCT_CAL_TARGETS, true)) return [false, 'rank'];
    if ((($tw = twin_web($c)) && $tw['role'] === 'gestion')) return [false, 'rank'];   // jumeau de Gestion : le rang web et le rang application ne se séparent jamais ; on change le rôle du compte web
    $id = (int)$c['id']; $name = tc_label($c); $old = app_acct_kind($c);
    if ($old === $new) return [true, ''];
    if ($new === 'driver') foreach (q("SELECT * FROM cal_users WHERE role='driver' AND id<>? AND removed_at=''", [$id])->fetchAll() as $o) if (mb_strtolower(tc_label($o)) === mb_strtolower($name)) return [false, 'dupname'];
    $now = gmdate('Y-m-d H:i:s'); $un = (string)$c['username'];
    if ($old === 'reception') {   // il n'y a plus de compte d'administration : « khadija » devient un compte de l'application, même identifiant et même historique
        $base = substr($un, 0, -4); $ur = q("SELECT * FROM users WHERE username=? AND role='reception'", [$base])->fetch();
        if ($ur) {
            q("UPDATE users SET username=?, role='viewer', scope='-', active=0, pass_hash=?, totp_secret='', totp_ok=0 WHERE id=?", [mb_substr($base, 0, 30) . '~r' . $ur['id'], pw_hash(bin2hex(random_bytes(16))), $ur['id']]);
            pk_forget((int)$ur['id'], true);
            if (!q('SELECT 1 FROM cal_users WHERE username=?', [$base])->fetch() && !q('SELECT 1 FROM users WHERE username=?', [$base])->fetch()) { q('UPDATE cal_users SET username=? WHERE id=?', [$base, $id]); $un = $base; }
        }
    }
    [$cals, $lv, $tk] = $new === 'boss' ? ['tr,ex,ac', 'edit', 1] : ($new === 'coord' ? ['tr', 'view', 0] : ['', 'view', 0]);
    $cico = 0; if ($old === 'reception' && $new === 'coord') { $cals = 'tr,ex,ac'; $lv = 'edit'; $cico = 1; }   // la réceptionniste devenue coordination garde ce qu'elle faisait côté calendriers : trajets, logements, excursions, attribuer, confirmer check-in/out
    q("UPDATE cal_users SET role=?, cals=?, level=?, tasks=?, scope='', fleet=0, pw_req='', gs=0, cico=? WHERE id=?", [$new, $cals, $lv, $tk, $cico, $id]);
    if ($new === 'driver') tc_colors([$name]);
    app_revoke_all($id); q('DELETE FROM app_push WHERE user_id=?', [$id]); app_rev_bump();
    audit('cal_user_rang', ['id' => $by['id'] ?? null, 'username' => ($by['username'] ?? 'admin')], 'user', 'cal:' . $un, $old . ' → ' . $new);
    return [true, ''];
}
/** Coordination avec le droit « confirmer check-in / check-out » : marque qu'une arrivée ou un départ de logement est fait (nom et heure gardés). Rien d'autre : ni montants, ni documents, ni validation des chauffeurs. */
function app_cico_ok(array $u): bool { return tc_role($u) === 'coord' && !empty($u['cico']) && (int)($u['active'] ?? 1) === 1 && tc_can_edit($u); }
function app_cico_mark(array $u, array $s): ?string {
    if (!app_cico_ok($u)) return 'forbidden';
    if (($s['cal'] ?? '') !== 'ac' || !in_array($s['kc'] ?? 'ci', ['ci', 'co'], true)) return 'Seuls un check-in ou un check-out se confirment ici.';
    if (($s['state'] ?? '') === 'done') return 'Déjà confirmé.';
    $now = gmdate('Y-m-d H:i:s'); $ev = (string)$s['id'];
    if (!q('SELECT 1 FROM app_svc WHERE ev=?', [$ev])->fetch()) q('INSERT INTO app_svc (ev,state) VALUES (?,?)', [$ev, 'todo']);
    q("UPDATE app_svc SET state='done', started_at=?, ended_at=?, end_how='cico', by_user=? WHERE ev=?", [$now, $now, $u['username'], $ev]);
    app_rev_bump(); audit('app_cico', ['id' => null, 'username' => 'cal:' . $u['username']], 'booking', substr($ev, 0, 10), $ev . ' · ' . tc_label($u));
    return null;
}
function app_driver_create(array $by, string $name, string $username, string $pw, string $role = 'driver'): array {
    if (!app_can_add($by)) return [false, 'forbidden'];
    $name = trim(mb_substr($name, 0, 80)); $un = strtolower(trim($username));
    if ($name === '' || !preg_match('/^[a-z0-9._-]{3,30}$/', $un)) return [false, $name === '' ? 'name' : 'user'];
    if (pw_strong($pw)) return [false, 'pw'];
    if (q('SELECT 1 FROM users WHERE username=?', [$un])->fetch() || q('SELECT 1 FROM cal_users WHERE username=?', [$un])->fetch()) return [false, 'dup'];
    $role = 'driver';   // la direction ne crée que des chauffeurs
    foreach (q("SELECT * FROM cal_users WHERE role=?", [$role])->fetchAll() as $o) if (mb_strtolower(tc_label($o)) === mb_strtolower($name)) return [false, 'dupname'];
    if ($role === 'coord') q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at) VALUES (?,?,?,?,?,?,?,?,?)', [$un, $name, pw_hash($pw), 'tr', 'view', 0, 'coord', '', gmdate('Y-m-d H:i:s')]);
    else { q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at) VALUES (?,?,?,?,?,?,?,?,?)', [$un, $name, pw_hash($pw), '', 'view', 0, 'driver', '', gmdate('Y-m-d H:i:s')]); tc_colors([$name]); }
    app_rev_bump();
    audit('cal_user_cree', ['id' => $by['id'], 'username' => 'cal:' . $by['username']], 'user', 'cal:' . $un, $role);
    return [true, ''];
}
