<?php
declare(strict_types=1);
/* Admin > Équipe : trois pages bien séparées.
   /users            Administration : les comptes qui ouvrent ce panneau (rôle, 2FA).
   /users/calendrier Calendrier & tâches : les comptes de calendar.saborvoyage.com (calendriers visibles, niveau, onglet Tâches).
   /users/chauffeurs Chauffeurs : la liste des noms proposés pour les attributions et la couleur de chacun dans le calendrier.
   Chaque personne a une photo de profil (carré recodé en JPEG, voir photo_save). Réservé au propriétaire. */

function tm_flash(string $kind, string $msg): void { start_session(); $_SESSION['tm_flash'] = [$kind, $msg]; }
function tm_take_flash(): string {
    start_session(); $f = $_SESSION['tm_flash'] ?? null; unset($_SESSION['tm_flash']);
    return $f ? '<p class="' . ($f[0] === 'err' ? 'sv-err' : 'sv-ok') . '" role="status">' . h($f[1]) . '</p>' : '';
}
function tm_hidden(string $do, int $id = 0, array $more = []): string {
    $h = '<input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="' . h($do) . '">' . ($id ? '<input type="hidden" name="id" value="' . $id . '">' : '');
    foreach ($more as $k => $v) $h .= '<input type="hidden" name="' . h($k) . '" value="' . h((string)$v) . '">';
    return $h;
}
function tm_btn(string $do, int $id, string $label, string $cls = 'sv-txt', array $more = [], string $confirm = ''): string {
    return '<form method="post" class="inl"' . ($confirm ? ' onsubmit="return confirm(\'' . h($confirm) . '\')"' : '') . '>' . tm_hidden($do, $id, $more) . '<button class="' . $cls . '">' . $label . '</button></form>';
}
function tm_avatar(string $photo, string $label, string $do, int $id, string $kind = ''): string {
    $url = photo_url($photo);
    $in = $url ? '<img src="' . h($url) . '" alt="" width="56" height="56">' : '<i>' . h(mb_strtoupper(mb_substr($label, 0, 1))) . '</i>';
    return '<form method="post" enctype="multipart/form-data" class="sv-tm-av">' . tm_hidden($do, $id, $kind ? ['kind' => $kind] : [])
      . '<label title="Changer la photo">' . $in . '<span>Photo</span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" onchange="this.form.submit()"></label></form>';
}
/** Petites lignes « a · b · c » : chaque morceau dans son <span>, pour que le sélecteur de langue traduise chacun. */
function tm_dots(array $parts): string { return '<small>' . implode(' · ', array_map(fn($x) => '<span>' . $x . '</span>', array_filter($parts, fn($x) => $x !== ''))) . '</small>'; }
function tm_tabs(string $cur): string {
    $t = ['/users' => 'Administration', '/users/calendrier' => 'Calendrier & tâches', '/users/chauffeurs' => 'Chauffeurs'];
    $o = ''; foreach ($t as $k => $v) $o .= '<a href="' . $k . '"' . ($k === $cur ? ' class="on" aria-current="page"' : '') . '>' . h($v) . '</a>';
    return '<nav class="sv-tm-tabs" aria-label="Équipe">' . $o . '</nav>';
}
function tm_page(array $u, string $cur, string $lead, string $body): never {
    shell($u, 'users', 'Équipe', '<h1>Équipe</h1>' . tm_tabs($cur) . '<p class="hint">' . $lead . '</p>' . tm_take_flash() . $body);
}
function tm_back(string $to, string $kind, string $msg): never { tm_flash($kind, $msg); header('Location: ' . $to, true, 303); exit; }
function tm_set_photo(string $table, int $id, ?array $file, array $u, string $audit): string {
    [$name, $err] = photo_save($file);
    if (!$name) return $err;
    $old = (string)(q("SELECT photo FROM $table WHERE id=?", [$id])->fetch()['photo'] ?? '');
    q("UPDATE $table SET photo=? WHERE id=?", [$name, $id]);
    if (preg_match('/^ph-[a-f0-9]{16}$/', $old)) @unlink(__DIR__ . '/../uploads/' . $old . '.jpg');
    audit($audit, $u, 'user', (string)$id);
    return '';
}
function tm_clear_photo(string $table, int $id): void {
    $old = (string)(q("SELECT photo FROM $table WHERE id=?", [$id])->fetch()['photo'] ?? '');
    q("UPDATE $table SET photo='' WHERE id=?", [$id]);
    if (preg_match('/^ph-[a-f0-9]{16}$/', $old)) @unlink(__DIR__ . '/../uploads/' . $old . '.jpg');
}

function team_route(array $u, string $path, string $method): never {
    ensure_tc_schema();
    $post = $method === 'POST';
    if ($post && !csrf_ok($_POST['csrf'] ?? null)) tm_back($path, 'err', 'Session expirée.');
    $do = (string)($_POST['do'] ?? '');

    /* ===== Administration ===== */
    if ($path === '/users') {
        if ($post) {
            if ($do === 'add') {
                $un = mb_strtolower(trim((string)$_POST['username'])); $pw = (string)$_POST['password']; $role = (string)$_POST['role'];
                if (!preg_match('/^[a-z0-9._-]{3,40}$/', $un)) tm_back($path, 'err', 'Utilisateur : 3 à 40 caractères (lettres, chiffres, . _ -).');
                if (!isset(ROLES[$role])) tm_back($path, 'err', 'Rôle inconnu.');
                if ($e = pw_strong($pw)) tm_back($path, 'err', $e);
                if (q('SELECT 1 FROM users WHERE username=?', [$un])->fetch()) tm_back($path, 'err', 'Cet utilisateur existe déjà.');
                q('INSERT INTO users (username,name,role,pass_hash,created_at) VALUES (?,?,?,?,?)', [$un, mb_substr(trim((string)$_POST['name']), 0, 80), $role, pw_hash($pw), gmdate('Y-m-d H:i:s')]);
                audit('user_cree', $u, 'user', $un, "Rôle : $role");
                tm_back($path, 'ok', "Utilisateur « $un » créé. Il configurera la double vérification à sa première connexion.");
            }
            $t = q('SELECT * FROM users WHERE id=?', [(int)($_POST['id'] ?? 0)])->fetch();
            if (!$t) tm_back($path, 'err', 'Introuvable.');
            if ($do === 'toggle') {
                if ($t['id'] == $u['id']) tm_back($path, 'err', 'Vous ne pouvez pas désactiver votre propre compte.');
                q('UPDATE users SET active=? WHERE id=?', [$t['active'] ? 0 : 1, $t['id']]); audit($t['active'] ? 'user_desactive' : 'user_active', $u, 'user', $t['username']); tm_back($path, 'ok', 'Compte mis à jour.');
            } elseif ($do === 'role' && isset(ROLES[$_POST['role'] ?? ''])) {
                if ($t['id'] == $u['id']) tm_back($path, 'err', 'Vous ne pouvez pas changer votre propre rôle.');
                q('UPDATE users SET role=? WHERE id=?', [$_POST['role'], $t['id']]); audit('user_role', $u, 'user', $t['username'], $t['role'] . ' → ' . $_POST['role']); tm_back($path, 'ok', 'Rôle modifié.');
            } elseif ($do === 'rename') {
                q('UPDATE users SET name=? WHERE id=?', [mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80), $t['id']]); audit('user_nom', $u, 'user', $t['username']); tm_back($path, 'ok', 'Nom enregistré.');
            } elseif ($do === 'reset2fa') {
                q("UPDATE users SET totp_secret='', totp_ok=0, totp_last=0 WHERE id=?", [$t['id']]); audit('user_2fa_reset', $u, 'user', $t['username']); tm_back($path, 'ok', 'Double vérification réinitialisée.');
            } elseif ($do === 'setpw') {
                if ($e = pw_strong((string)$_POST['password'])) tm_back($path, 'err', $e);
                q('UPDATE users SET pass_hash=? WHERE id=?', [pw_hash((string)$_POST['password']), $t['id']]); audit('user_mdp_reset', $u, 'user', $t['username']); tm_back($path, 'ok', 'Mot de passe changé.');
            } elseif ($do === 'photo') {
                $e = tm_set_photo('users', (int)$t['id'], $_FILES['photo'] ?? null, $u, 'user_photo'); tm_back($path, $e ? 'err' : 'ok', $e ?: 'Photo enregistrée.');
            } elseif ($do === 'photo_del') { tm_clear_photo('users', (int)$t['id']); tm_back($path, 'ok', 'Photo retirée.'); }
            tm_back($path, 'err', 'Action inconnue.');
        }
        $rows = '';
        foreach (q('SELECT * FROM users ORDER BY id')->fetchAll() as $r) {
            $id = (int)$r['id']; $name = trim((string)$r['name']) !== '' ? (string)$r['name'] : (string)$r['username']; $me = $r['id'] == $u['id'];
            $opts = ''; foreach (ROLES as $k => $v) $opts .= '<option value="' . $k . '"' . ($r['role'] === $k ? ' selected' : '') . '>' . h($v) . '</option>';
            $rows .= '<li class="sv-tm-p' . ($r['active'] ? '' : ' off') . '"><div class="sv-tm-h">' . tm_avatar((string)($r['photo'] ?? ''), $name, 'photo', $id)
              . '<div class="sv-tm-i"><b>' . h($name) . '</b>' . tm_dots([h($r['username']), h(ROLES[$r['role']] ?? $r['role']), $r['active'] ? '' : 'Désactivé'])
              . tm_dots([$r['totp_ok'] ? '2FA activée' : '2FA à configurer', $r['last_login'] ? 'dernière connexion ' . h($r['last_login']) . ' UTC' : 'jamais connecté']) . '</div></div>'
              . '<details class="sv-tm-m"><summary>Modifier</summary><div class="acts">'
              . '<form method="post" class="inl">' . tm_hidden('rename', $id) . '<input name="name" value="' . h($r['name']) . '" placeholder="Nom affiché" maxlength="80" aria-label="Nom affiché"><button class="sv-txt">Enregistrer</button></form>'
              . '<form method="post" class="inl">' . tm_hidden('role', $id) . '<select name="role" onchange="this.form.submit()" aria-label="Rôle"' . ($me ? ' disabled' : '') . '>' . $opts . '</select></form>'
              . '<form method="post" class="inl">' . tm_hidden('setpw', $id) . '<input name="password" type="password" placeholder="Nouveau mot de passe" autocomplete="new-password" required minlength="10"><button class="sv-txt">Changer</button></form>'
              . tm_btn('reset2fa', $id, 'Réinit. 2FA') . ($me ? '' : tm_btn('toggle', $id, $r['active'] ? 'Désactiver' : 'Réactiver', $r['active'] ? 'sv-txt x' : 'sv-txt'))
              . (!empty($r['photo']) ? tm_btn('photo_del', $id, 'Retirer la photo') : '') . '</div></details></li>';
        }
        $ro = ''; foreach (ROLES as $k => $v) $ro .= '<option value="' . $k . '"' . ($k === 'manager' ? ' selected' : '') . '>' . h($v) . '</option>';
        tm_page($u, '/users', 'Propriétaire : tout, y compris équipe et activité. Gestionnaire : modifie logements, excursions, transferts, photos, prix. Lecture seule : consulte sans modifier.',
            '<ul class="sv-tm-l">' . $rows . '</ul><details class="sv-tm-add"><summary>Ajouter un utilisateur</summary><form method="post" class="sv-card flat">' . tm_hidden('add')
          . field('Utilisateur', 'username', 'text', 'autocapitalize="none" required') . field('Nom (facultatif)', 'name') . field('Mot de passe provisoire (10 caractères minimum)', 'password', 'password', 'autocomplete="new-password" required')
          . '<label class="sv-f"><span>Rôle</span><select name="role">' . $ro . '</select></label><button class="sv-btn">Créer</button></form></details>');
    }

    /* ===== Calendrier & tâches ===== */
    if ($path === '/users/calendrier') {
        if ($post) {
            if ($do === 'cal_add') {
                $un = mb_strtolower(trim((string)$_POST['username'])); $pw = (string)$_POST['password']; $cs = tc_cals_clean($_POST['cals'] ?? []); $tk = !empty($_POST['tasks']) ? 1 : 0;
                if (!preg_match('/^[a-z0-9._-]{3,40}$/', $un)) tm_back($path, 'err', 'Utilisateur : 3 à 40 caractères (lettres, chiffres, . _ -).');
                if ($e = pw_strong($pw)) tm_back($path, 'err', $e);
                if (q('SELECT 1 FROM cal_users WHERE username=?', [$un])->fetch()) tm_back($path, 'err', 'Cet utilisateur du calendrier existe déjà.');
                if ($cs === '' && !$tk) tm_back($path, 'err', 'Cochez au moins un calendrier ou les tâches.');
                q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,created_at) VALUES (?,?,?,?,?,?,?)', [$un, mb_substr(trim((string)$_POST['name']), 0, 80), pw_hash($pw), $cs, isset(TC_LEVELS[$_POST['level'] ?? '']) ? $_POST['level'] : 'view', $tk, gmdate('Y-m-d H:i:s')]);
                audit('cal_user_cree', $u, 'user', 'cal:' . $un, 'Calendriers : ' . $cs . ($tk ? ' · tâches' : ''));
                tm_back($path, 'ok', "Accès « $un » créé.");
            }
            $t = q('SELECT * FROM cal_users WHERE id=?', [(int)($_POST['id'] ?? 0)])->fetch();
            if (!$t) tm_back($path, 'err', 'Introuvable.');
            $id = (int)$t['id'];
            if ($do === 'cal_toggle') { q('UPDATE cal_users SET active=? WHERE id=?', [$t['active'] ? 0 : 1, $id]); audit($t['active'] ? 'cal_user_desactive' : 'cal_user_active', $u, 'user', 'cal:' . $t['username']); tm_back($path, 'ok', 'Accès mis à jour.'); }
            if ($do === 'cal_save') {
                $cs = tc_cals_clean($_POST['cals'] ?? []); $tk = !empty($_POST['tasks']) ? 1 : 0;
                if ($cs === '' && !$tk) tm_back($path, 'err', 'Cochez au moins un calendrier ou les tâches (ou désactivez l\'accès).');
                $lv = isset(TC_LEVELS[$_POST['level'] ?? '']) ? $_POST['level'] : 'view';
                q('UPDATE cal_users SET cals=?, level=?, tasks=?, name=? WHERE id=?', [$cs, $lv, $tk, mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80), $id]);
                audit('cal_user_modifie', $u, 'user', 'cal:' . $t['username'], "Calendriers : $cs · $lv" . ($tk ? ' · tâches' : ''));
                tm_back($path, 'ok', 'Accès enregistré.');
            }
            if ($do === 'cal_pw') { if ($e = pw_strong((string)$_POST['password'])) tm_back($path, 'err', $e); q('UPDATE cal_users SET pass_hash=? WHERE id=?', [pw_hash((string)$_POST['password']), $id]); audit('cal_user_mdp', $u, 'user', 'cal:' . $t['username']); tm_back($path, 'ok', 'Mot de passe changé.'); }
            if ($do === 'cal_del') { tm_clear_photo('cal_users', $id); q('DELETE FROM cal_users WHERE id=?', [$id]); audit('cal_user_supprime', $u, 'user', 'cal:' . $t['username']); tm_back($path, 'ok', 'Accès supprimé.'); }
            if ($do === 'photo') { $e = tm_set_photo('cal_users', $id, $_FILES['photo'] ?? null, $u, 'cal_user_photo'); tm_back($path, $e ? 'err' : 'ok', $e ?: 'Photo enregistrée.'); }
            if ($do === 'photo_del') { tm_clear_photo('cal_users', $id); tm_back($path, 'ok', 'Photo retirée.'); }
            tm_back($path, 'err', 'Action inconnue.');
        }
        $rows = '';
        foreach (q('SELECT * FROM cal_users ORDER BY id')->fetchAll() as $r) {
            $id = (int)$r['id']; $mine = tc_user_cals($r); $name = tc_label($r);
            $cb = ''; foreach (TC_CALS as $k => $v) $cb .= '<label class="ck"><input type="checkbox" name="cals[]" value="' . $k . '"' . (in_array($k, $mine, true) ? ' checked' : '') . '> ' . h($v) . '</label> ';
            $lv = ''; foreach (TC_LEVELS as $k => $v) $lv .= '<option value="' . $k . '"' . ($r['level'] === $k ? ' selected' : '') . '>' . h($v) . '</option>';
            $badges = ''; foreach ($mine as $k) $badges .= '<span class="sv-tm-b">' . h(TC_CALS[$k]) . '</span>';
            if (!empty($r['tasks'])) $badges .= '<span class="sv-tm-b on">Tâches</span>';
            $rows .= '<li class="sv-tm-p' . ($r['active'] ? '' : ' off') . '"><div class="sv-tm-h">' . tm_avatar((string)($r['photo'] ?? ''), $name, 'photo', $id)
              . '<div class="sv-tm-i"><b>' . h($name) . '</b>' . tm_dots([h($r['username']), h(TC_LEVELS[$r['level']] ?? ''), $r['active'] ? '' : 'Désactivé']) . '<div class="sv-tm-bs">' . ($badges ?: '<span class="sv-tm-b">Aucun accès</span>') . '</div>'
              . tm_dots([$r['last_login'] ? 'dernière connexion ' . h($r['last_login']) . ' UTC' : 'jamais connecté']) . '</div></div>'
              . '<details class="sv-tm-m"><summary>Modifier</summary><form method="post" class="sv-tm-f">' . tm_hidden('cal_save', $id)
              . '<label class="sv-f"><span>Nom affiché</span><input name="name" value="' . h($r['name']) . '" maxlength="80"></label>'
              . '<div class="sv-f"><span>Calendriers visibles</span><div>' . $cb . '</div></div>'
              . '<label class="ck"><input type="checkbox" name="tasks" value="1"' . (!empty($r['tasks']) ? ' checked' : '') . '> Accès aux tâches</label>'
              . '<label class="sv-f"><span>Niveau</span><select name="level">' . $lv . '</select></label><button class="sv-btn">Enregistrer</button></form>'
              . '<div class="acts">' . tm_btn('cal_toggle', $id, $r['active'] ? 'Désactiver' : 'Réactiver', $r['active'] ? 'sv-txt x' : 'sv-txt')
              . '<form method="post" class="inl">' . tm_hidden('cal_pw', $id) . '<input name="password" type="password" placeholder="Nouveau mot de passe" autocomplete="new-password" required minlength="10"><button class="sv-txt">Changer</button></form>'
              . (!empty($r['photo']) ? tm_btn('photo_del', $id, 'Retirer la photo') : '') . tm_btn('cal_del', $id, 'Supprimer', 'sv-txt x', [], 'Supprimer cet accès ?') . '</div></details></li>';
        }
        $cbNew = ''; foreach (TC_CALS as $k => $v) $cbNew .= '<label class="ck"><input type="checkbox" name="cals[]" value="' . $k . '" checked> ' . h($v) . '</label> ';
        $lvNew = ''; foreach (TC_LEVELS as $k => $v) $lvNew .= '<option value="' . $k . '">' . h($v) . '</option>';
        tm_page($u, '/users/calendrier', 'Chaque personne voit seulement ce qui est coché. « Peut attribuer un chauffeur » permet de dire qui s\'occupe d\'un trajet. Ces comptes n\'ouvrent pas l\'administration.',
            '<p class="hint"><a href="' . h(tc_base()) . '" target="_blank" rel="noopener">' . h(preg_replace('#^https?://#', '', tc_base())) . '</a></p>' . '<ul class="sv-tm-l">' . ($rows ?: '<li class="hint">Aucun accès pour le moment.</li>') . '</ul><details class="sv-tm-add"><summary>Ajouter un accès</summary><form method="post" class="sv-card flat">' . tm_hidden('cal_add')
          . field('Utilisateur', 'username', 'text', 'autocapitalize="none" required') . field('Nom affiché (ex. Badr)', 'name') . field('Mot de passe provisoire (10 caractères minimum)', 'password', 'password', 'autocomplete="new-password" required')
          . '<div class="sv-f"><span>Calendriers visibles</span><div>' . $cbNew . '</div></div><label class="ck"><input type="checkbox" name="tasks" value="1"> Accès aux tâches</label>'
          . '<label class="sv-f"><span>Niveau</span><select name="level">' . $lvNew . '</select></label><button class="sv-btn">Créer l\'accès</button></form></details>');
    }

    /* ===== Chauffeurs ===== */
    if ($path === '/users/chauffeurs') {
        if ($post) {
            $who = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)($_POST['who'] ?? '')))), 0, 60);
            if ($who === '') tm_back($path, 'err', 'Nom manquant.');
            if ($do === 'drv_add') {
                if (q('SELECT 1 FROM cal_colors WHERE who=?', [$who])->fetch()) tm_back($path, 'err', 'Ce nom existe déjà.');
                tc_colors([$who]); audit('chauffeur_ajout', $u, 'user', $who); tm_back($path, 'ok', "« $who » ajouté.");
            }
            if ($do === 'drv_color') {
                $c = strtoupper((string)($_POST['color'] ?? ''));
                if (!in_array($c, TC_PALETTE, true)) tm_back($path, 'err', 'Couleur inconnue.');
                tc_colors([$who]); q('UPDATE cal_colors SET color=? WHERE who=?', [$c, $who]); audit('chauffeur_couleur', $u, 'user', $who, $c); tm_back($path, 'ok', 'Couleur enregistrée.');
            }
            if ($do === 'drv_del') {
                $acc = false; foreach (q('SELECT username,name FROM cal_users')->fetchAll() as $x) if (tc_label($x) === $who) $acc = true;
                $used = (int)q('SELECT COUNT(*) c FROM cal_assign WHERE who=?', [$who])->fetch()['c'];
                if ($acc || $used) tm_back($path, 'err', 'Impossible : ce nom a un compte ou des attributions.');
                q('DELETE FROM cal_colors WHERE who=?', [$who]); audit('chauffeur_retire', $u, 'user', $who); tm_back($path, 'ok', 'Chauffeur retiré.');
            }
            tm_back($path, 'err', 'Action inconnue.');
        }
        $names = tc_people(); $col = tc_colors($names); $ph = tc_photos();
        $accounts = []; foreach (q('SELECT username,name FROM cal_users')->fetchAll() as $x) $accounts[tc_label($x)] = true;
        $cnt = []; foreach (q('SELECT who, COUNT(*) c FROM cal_assign GROUP BY who')->fetchAll() as $x) $cnt[$x['who']] = (int)$x['c'];
        $rows = '';
        foreach ($names as $n) {
            $sw = ''; foreach (TC_PALETTE as $c) $sw .= '<button name="color" value="' . $c . '" class="sv-tm-sw' . ($col[$n] === $c ? ' on' : '') . '" style="--c:' . $c . '" aria-label="' . $c . '" title="' . $c . '"></button>';
            $url = isset($ph[$n]) ? photo_url($ph[$n]) : '';
            $rows .= '<li class="sv-tm-p"><div class="sv-tm-h"><span class="sv-tm-dot" style="--c:' . h($col[$n]) . '">' . ($url ? '<img src="' . h($url) . '" alt="" width="44" height="44">' : '<i>' . h(mb_strtoupper(mb_substr($n, 0, 1))) . '</i>') . '</span>'
              . '<div class="sv-tm-i"><b>' . h($n) . '</b>' . tm_dots([isset($accounts[$n]) ? 'Compte calendrier' : 'Nom libre', ($cnt[$n] ?? 0) . ' attribution' . (($cnt[$n] ?? 0) > 1 ? 's' : '')]) . '</div></div>'
              . '<form method="post" class="sv-tm-sws">' . tm_hidden('drv_color') . '<input type="hidden" name="who" value="' . h($n) . '">' . $sw . '</form>'
              . ((isset($accounts[$n]) || ($cnt[$n] ?? 0)) ? '' : '<form method="post" class="inl" onsubmit="return confirm(\'Retirer ce chauffeur ?\')">' . tm_hidden('drv_del') . '<input type="hidden" name="who" value="' . h($n) . '"><button class="sv-txt x">Retirer</button></form>') . '</li>';
        }
        tm_page($u, '/users/chauffeurs', 'Les noms proposés quand on attribue un trajet ou une excursion, et la couleur de chacun dans le calendrier. Chaque chauffeur garde sa couleur ; elle change ici seulement.',
            '<ul class="sv-tm-l">' . ($rows ?: '<li class="hint">Aucun chauffeur pour le moment.</li>') . '</ul><details class="sv-tm-add"><summary>Ajouter un chauffeur</summary><form method="post" class="sv-card flat">' . tm_hidden('drv_add')
          . field('Nom', 'who', 'text', 'maxlength="60" required') . '<button class="sv-btn">Ajouter</button></form></details>');
    }
    http_response_code(404); shell($u, '', 'Introuvable', '<h1>Page introuvable</h1>');
}
