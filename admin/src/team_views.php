<?php
declare(strict_types=1);
/* Admin > Équipe. Une seule page d'ensemble, rangée par rôle, puis une fiche par personne.
   /users            ensemble : un bloc par rôle, une carte par personne (photo, nom, ce qu'elle voit)
   /users/new        ajouter : on choisit d'abord le rôle, puis le formulaire s'adapte
   /users/a/<id>     fiche d'un compte de l'administration (administrateur, gestionnaire, support technique)
   /users/c/<id>     fiche d'un compte du calendrier (coordination, chauffeur, gestionnaire de logements ou d'excursions)
   Les droits sont appliqués par le serveur (voir tc_filter, tc_can_edit et sup_gate dans teamcal.php), pas seulement cachés à l'écran.
   Réservé au propriétaire. */

const TM_GROUPS = [
    'admin'   => ['Propriétaires', 'Accès complet, comptes compris. Seul un propriétaire peut en créer un.'],
    'support' => ['Support technique', 'Lecture seule, uniquement les sections cochées.'],
    'gestion' => ['Coordination', 'Réservations et ce qui reste à payer, factures, état des véhicules et des appartements, chauffeurs à attribuer, check-in et check-out, tâches, Guesser. Rien d\'autre. Un seul identifiant et une seule clé pour l\'administration et l\'application (même accès limité).'],
    'reception' => ['Réception', 'Gère les logements, crée et attribue les chauffeurs, voit le calendrier et les alertes. Rien d\'autre (ni prix du site, ni factures, ni promos).'],
    'boss'    => ['Direction (application)', 'Voit tous les services dans l\'application, reçoit les alertes de retard, appelle les chauffeurs.'],
    'coord'   => ['Coordination (application seule)', 'Ancien accès : voit les calendriers cochés et attribue les chauffeurs. Pour l\'administration aussi, ouvrez-lui l\'accès sur sa fiche.'],
    'fleet'   => ['Chef des chauffeurs', 'Fait ses propres trajets, répartit ceux qui n\'ont pas commencé et suit les véhicules. Application seulement, sans prix ni e-mails.'],
    'driver'  => ['Chauffeurs', 'Ne voit que ses propres services (calendrier et application).'],
    'clean'   => ['Ménage', 'Application seulement : ne voit que ses ménages (appartement, horaires, contrôles, problèmes). Ni clients, ni prix, ni calendrier.'],
    'stays'   => ['Gestionnaires de logements', 'Ne voit que les réservations de ses logements.'],
    'tours'   => ['Gestionnaires d\'excursions', 'Ne voit que les réservations de ses excursions.'],
];
const TM_ADD = ['admin', 'gestion', 'driver', 'fleet', 'clean'];   // 31-déc (Mohamed) : quatre rôles — Propriétaire, Coordination, Chauffeur (avec chef), Ménage. Les autres ne se créent plus ; les comptes existants restent tels quels.
const TM_NEW = ['admin' => 'Propriétaire (accès complet)', 'gestion' => 'Coordination', 'reception' => 'Réceptionniste', 'support' => 'Support technique', 'boss' => 'Direction (application)', 'coord' => 'Coordination', 'driver' => 'Chauffeur', 'fleet' => 'Chef des chauffeurs', 'clean' => 'Ménage', 'stays' => 'Gestionnaire de logements', 'tours' => 'Gestionnaire d\'excursions'];

const TM_FLEET_DESC = 'Fait ses propres trajets, répartit ceux qui n\'ont pas commencé et suit les véhicules. Application seulement, sans prix ni e-mails.';
function tm_flash(string $kind, string $msg): void { start_session(); $_SESSION['tm_flash'] = [$kind, $msg]; }
function tm_take_flash(): string {
    start_session(); $f = $_SESSION['tm_flash'] ?? null; unset($_SESSION['tm_flash']);
    return $f ? '<p class="' . ($f[0] === 'err' ? 'sv-err' : 'sv-ok') . ' sv-tm-fl" role="status">' . h($f[1]) . '</p>' : '';
}
function tm_back(string $to, string $kind, string $msg): never {
    if ($kind === 'ok' && function_exists('app_rev_bump')) app_rev_bump();
    if (($_SERVER['HTTP_X_FETCH'] ?? '') === '1') json_out(['ok' => $kind === 'ok', 'msg' => $msg, 'to' => $to], $kind === 'ok' ? 200 : 422);   // fenêtre « mot de passe » et alta : réponse sans rechargement ; rien de secret n'est renvoyé
    tm_flash($kind, $msg); header('Location: ' . $to, true, 303); exit; }
/** Libère un identifiant tenu par un ancien compte qui ne sert plus (retiré de l'équipe ou désactivé) : l'ancien compte reste, inactif, sous « nom~a<id> », avec tout son historique.
 *  Jamais un compte actif. Renvoie les identifiants archivés. */
function tm_name_free(string $un): array {
    ensure_app_schema(); $out = [];
    $arc = fn(int $id) => mb_substr($un, 0, 28) . '~a' . $id;
    if (($r = q('SELECT id, active FROM users WHERE username=?', [$un])->fetch()) && !(int)$r['active']) {
        $nu = $arc((int)$r['id']); q('UPDATE users SET username=? WHERE id=?', [$nu, $r['id']]); $out[] = $un;
        if ($c = q('SELECT id FROM cal_users WHERE username=?', [$un . '.app'])->fetch()) { q('UPDATE cal_users SET username=?, active=0 WHERE id=?', [$nu . '.app', $c['id']]); app_revoke_all((int)$c['id']); }   // son accès application suit, toujours lié et toujours fermé
    }
    foreach ([$un, $un . '.app'] as $cn) {
        $c = q('SELECT id, active, removed_at FROM cal_users WHERE username=?', [$cn])->fetch(); if (!$c) continue;
        if ($cn !== $un && q('SELECT 1 FROM users WHERE username=?', [$un])->fetch()) continue;   // « nom.app » lié à un compte web actif : ce n'est pas un reste
        if ((int)$c['active'] && (string)$c['removed_at'] === '') continue;
        q('UPDATE cal_users SET username=?, active=0 WHERE id=?', [$arc((int)$c['id']) . ($cn !== $un ? '.x' : ''), $c['id']]); app_revoke_all((int)$c['id']); $out[] = $cn;
    }
    if ($out) audit('user_archive', null, 'user', $un, implode(', ', $out));
    return $out;
}
/** Qui tient déjà cet identifiant (compte actif), ou null s'il est libre. $twin : le rôle ouvre aussi « <identifiant>.app ». */
function tm_name_holder(string $un, bool $twin): ?string {
    if ($r = q('SELECT name, username FROM users WHERE username=?', [$un])->fetch()) return trim((string)$r['name']) !== '' ? (string)$r['name'] : (string)$r['username'];
    foreach ($twin ? [$un, $un . '.app'] : [$un] as $cn) if ($c = q('SELECT name, username FROM cal_users WHERE username=?', [$cn])->fetch()) return trim((string)$c['name']) !== '' ? (string)$c['name'] : (string)$c['username'];
    return null;
}
/** Vérification côté serveur, juste après l'alta : cet identifiant et cette clé ouvrent-ils vraiment ce que le rôle promet ? null = oui ; sinon, où ça bloque. N'ouvre aucune session et ne compte aucun essai. */
function tm_can_enter(string $un, string $pw, string $g): ?string {
    ensure_app_schema();
    if (in_array($g, ['admin', 'gestion', 'support', 'reception'], true)) {
        $r = q('SELECT * FROM users WHERE username=?', [$un])->fetch();
        if (!$r || !(int)$r['active'] || !pw_ok($pw, (string)$r['pass_hash'])) return 'administration';
        if ($g === 'support') return null;
    }
    $c = q('SELECT * FROM cal_users WHERE username=? AND active=1', [app_login_name($un, $pw)])->fetch();
    if (!$c || (string)$c['pass_hash'] === '' || rcp_pair_off($c) || !pw_ok($pw, (string)$c['pass_hash']) || app_role($c) === null) return 'application';
    return null;
}
function tm_hidden(string $do, array $more = []): string {
    $h = '<input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="' . h($do) . '">';
    foreach ($more as $k => $v) $h .= '<input type="hidden" name="' . h($k) . '" value="' . h((string)$v) . '">';
    return $h;
}
function tm_dots(array $parts): string { return '<small>' . implode(' · ', array_map(fn($x) => '<span>' . $x . '</span>', array_filter($parts, fn($x) => $x !== ''))) . '</small>'; }
function tm_initial(string $n): string { return h(mb_strtoupper(mb_substr(trim($n) !== '' ? trim($n) : '?', 0, 1))); }
function tm_avatar(string $photo, string $name, int $size = 56, string $color = ''): string {
    $url = photo_url($photo);
    return '<span class="sv-tm-av sv-dot" style="--s:' . $size . 'px' . ($color ? ';--c:' . h($color) : '') . '">' . ($url ? '<img src="' . h($url) . '" alt="" width="' . $size . '" height="' . $size . '" loading="lazy">' : '<i>' . tm_initial($name) . '</i>') . '</span>';
}
function tm_set_photo(string $table, int $id, ?array $file): string {
    [$name, $err] = photo_save($file);
    if (!$name) return $err;
    $old = (string)(q("SELECT photo FROM $table WHERE id=?", [$id])->fetch()['photo'] ?? '');
    q("UPDATE $table SET photo=? WHERE id=?", [$name, $id]);
    if (!essai_env() && preg_match('/^ph-[a-f0-9]{16}$/', $old)) @unlink(__DIR__ . '/../uploads/' . $old . '.jpg');
    return '';
}
function tm_clear_photo(string $table, int $id): void {
    $old = (string)(q("SELECT photo FROM $table WHERE id=?", [$id])->fetch()['photo'] ?? '');
    q("UPDATE $table SET photo='' WHERE id=?", [$id]);
    if (!essai_env() && preg_match('/^ph-[a-f0-9]{16}$/', $old)) @unlink(__DIR__ . '/../uploads/' . $old . '.jpg');
}
function tm_page(array $u, string $title, string $body, string $crumb = ''): never {
    shell($u, 'users', 'Équipe', '<link rel="stylesheet" href="/assets/tm-pw.css?v=' . av('tm-pw.css') . '"><script src="/assets/tm-pw.js?v=' . av('tm-pw.js') . '" defer></script>' . ($crumb ? '<p class="sv-tm-crumb"><a href="/users">Équipe</a></p>' : '') . '<h1>' . $title . '</h1>' . tm_take_flash() . $body);
}

/** Rôle « interface » d'une ligne : [type a|c, clé de groupe]. */
function tm_group(string $type, array $r): string {
    if ($type === 'a') return $r['role'] === 'viewer' ? 'support' : ($r['role'] === 'reception' ? 'reception' : ($r['role'] === 'gestion' ? 'gestion' : 'admin'));
    if (tc_role($r) === 'driver' && (int)($r['fleet'] ?? 0) === 1) return 'fleet';
    return tc_role($r);
}
/** Éléments (id => nom) que peut gérer un gestionnaire de logements (acc) ou d'excursions (exc). */
function tm_items(string $kind): array {
    $o = []; foreach (doc_all()[$kind] as $d) $o[(string)$d['id']] = (string)($kind === 'acc' ? ($d['name'] ?? $d['id']) : ($d['n'] ?? $d['id'])); return $o;
}
function tm_scope_names(array $r, string $role): array {
    $sc = tc_scope($r); if (in_array('*', $sc, true)) return ['Tous'];
    $all = tm_items($role === 'stays' ? 'acc' : 'exc'); $o = [];
    foreach ($sc as $id) if (isset($all[$id])) $o[] = $all[$id];
    return $o;
}
function tm_checks(string $name, array $opts, array $on): string {
    $h = ''; foreach ($opts as $k => $v) $h .= '<label class="ck"><input type="checkbox" name="' . $name . '[]" value="' . h((string)$k) . '"' . (in_array((string)$k, $on, true) ? ' checked' : '') . '> ' . h($v) . '</label>';
    return '<div class="sv-tm-ck">' . $h . '</div>';
}
/** Palette de couleurs : grands ronds. Une couleur déjà prise est grisée avec l'initiale de la personne ; la couleur choisie porte une coche. */
function tm_palette(string $sel, string $me = ''): string {
    $used = []; foreach (q('SELECT who,color FROM cal_colors')->fetchAll() as $r) if ($r['who'] !== $me) $used[strtoupper($r['color'])] = (string)$r['who'];
    $h = '';
    foreach (TC_PALETTE as $c) {
        $by = $used[$c] ?? null;
        $h .= '<label class="sv-pal-o' . ($by !== null ? ' used' : '') . '" style="--c:' . $c . '"' . ($by !== null ? ' title="Pris par ' . h($by) . '"' : '') . '><input type="radio" name="color" value="' . $c . '"' . ($sel === $c ? ' checked' : '') . ($by !== null ? ' disabled' : '') . '><span class="sv-dot"' . ($by !== null ? ' data-i="' . tm_initial($by) . '"' : '') . '></span></label>';
    }
    return '<div class="sv-pal" role="radiogroup" aria-label="Couleur dans le calendrier">' . $h . '</div>';
}
function tm_free_color(string $me = ''): string {
    $used = []; foreach (q('SELECT who,color FROM cal_colors')->fetchAll() as $r) if ($r['who'] !== $me) $used[strtoupper($r['color'])] = 1;
    foreach (TC_PALETTE as $c) if (!isset($used[$c])) return $c;
    return TC_PALETTE[0];
}
function tm_sections_clean($v): string {
    $a = is_array($v) ? $v : []; $o = array_values(array_filter(array_keys(SUP_SECTIONS), fn($k) => in_array($k, $a, true)));
    return $o ? implode(',', $o) : '-';
}
function tm_scope_clean($v, string $kind): string {
    $a = is_array($v) ? array_map('strval', $v) : [];
    if (in_array('*', $a, true)) return '*';
    $all = array_keys(tm_items($kind)); return implode(',', array_values(array_filter($all, fn($k) => in_array((string)$k, $a, true))));
}
function tm_field(string $label, string $inner, string $hint = ''): string { return '<div class="sv-f"><span>' . $label . '</span>' . $inner . ($hint ? '<small class="sv-tm-hint">' . $hint . '</small>' : '') . '</div>'; }

/** Champs propres à chaque rôle (création et fiche). $r = ligne existante ou null. */
function tm_role_fields(string $g, ?array $r): string {
    $o = '';
    if ($g === 'support') {
        $sc = $r ? (sup_scope($r) ?? array_keys(SUP_SECTIONS)) : [];
        $o .= tm_field('Ce que cette personne peut lire', tm_checks('sections', SUP_SECTIONS, $sc), 'Lecture seule : elle ne peut rien modifier.');
    } elseif ($g === 'reception') {
        $o .= tm_field('Fonctions supplémentaires (éteintes par défaut)', tm_checks('rcp', RCP_FEATURES, $r ? rcp_features($r) : []), 'Toujours actifs : logements, calendriers, prix.');
    } elseif ($g === 'coord') {
        $mine = $r ? tc_user_cals($r) : array_keys(TC_CALS);
        $lv = ''; foreach (TC_LEVELS as $k => $v) $lv .= '<option value="' . $k . '"' . (($r['level'] ?? 'edit') === $k ? ' selected' : '') . '>' . h($v) . '</option>';
        $o .= tm_field('Calendriers visibles', tm_checks('cals', TC_CALS, $mine)) . '<label class="sv-f"><span>Niveau</span><select name="level">' . $lv . '</select></label>'
            . '<label class="ck"><input type="checkbox" name="tasks" value="1"' . (!empty($r['tasks']) ? ' checked' : '') . '> Accès aux tâches</label>'
            . '<label class="ck"><input type="checkbox" name="cico" value="1"' . (!empty($r['cico']) ? ' checked' : '') . '> Peut confirmer les check-in et check-out (son nom et l\'heure sont gardés ; aucun montant, document ni validation de chauffeur)</label>'
            . '<label class="ck"><input type="checkbox" name="gs" value="1"' . (!empty($r['gs']) ? ' checked' : '') . '> Voit le Guesser (affluence touristique) dans l\'application, rien d\'autre des statistiques</label>';
    } elseif ($g === 'driver' || $g === 'boss') {
        $o .= '<label class="sv-f"><span>Téléphone (appels et WhatsApp)</span><input name="phone" type="tel" maxlength="30" autocomplete="off" placeholder="+212 6…" value="' . h((string)($r['phone'] ?? '')) . '"></label>'
            . '<label class="sv-f"><span>E-mail</span><input name="email" type="email" maxlength="120" autocomplete="off" value="' . h((string)($r['email'] ?? '')) . '"></label>';
    } elseif ($g === 'stays' || $g === 'tours') {
        $items = tm_items($g === 'stays' ? 'acc' : 'exc'); $sc = $r ? tc_scope($r) : [];
        $all = in_array('*', $sc, true);
        $o .= tm_field($g === 'stays' ? 'Logements qu\'elle gère' : 'Excursions qu\'elle gère',
            '<label class="ck"><input type="checkbox" name="scope[]" value="*"' . ($all ? ' checked' : '') . '> Tous</label>' . tm_checks('scope', $items, $all ? [] : $sc), 'Elle ne voit que les réservations de ce qui est coché.');
    }
    return $o;
}


/* ===== Qui voit quoi : la grille se calcule avec les barrières réelles (sup_allows, rcp_page, app_tabs, tc_user_cals), elle ne peut donc pas mentir ===== */
const TM_AREAS = ['resa' => ['Réservations et clients', '/reservations'], 'resx' => ['Réservations externes', '/reservations-externes'], 'stats' => ['Statistiques', '/stats'], 'contenu' => ['Contenu du site', '/contenu'], 'promos' => ['Codes promo et ambassadeurs', '/promos'], 'factures' => ['Factures', '/bureaucratie'],
    'calendriers' => ['Calendrier des réservations et synchronisation', '/calendriers'], 'telegram' => ['Avis Telegram', '/telegram'], 'paiement' => ['Moyens de paiement', '/moyens-paiement'], 'trash' => ['Corbeille', '/trash'], 'equipe' => ['Équipe', '/users'], 'journal' => ['Journal d\'activité', '/log']];
function tm_probe_admin(array $u): array {
    $o = [];
    foreach (TM_AREAS as $k => [$label, $path]) {
        $ok = ($u['role'] ?? '') === 'reception' ? rcp_page($u, $path) && !in_array($k, ['equipe'], true) : (($path === '/users' || $path === '/log') ? ($u['role'] ?? '') === 'owner' : sup_allows($u, sup_section_of($path)));
        if ($k === 'contenu' && ($u['role'] ?? '') === 'reception') $label = 'Logements (textes, prix, photos, calendriers)';
        if ($ok) $o[] = $label;
    }
    return $o;
}
/** [clé => [titre, description, admin[], app[], calendriers[], notes]] : une ligne par catégorie, avec ce que le serveur laisse réellement voir. */
function tm_role_matrix(): array {
    $tabsOf = fn(array $u) => array_map(fn($k) => ['home' => 'Accueil', 'day' => 'Jour', 'cal' => 'Calendrier', 'alerts' => 'Alertes', 'team' => 'Chauffeurs', 'adm' => 'Admin', 'msg' => 'Messages', 'acc' => 'Compte', 'veh' => 'Véhicule', 'bank' => 'Gains', 'crew' => 'Flotte'][$k] ?? $k, app_tabs($u));
    $calsOf = fn(array $u) => array_map(fn($k) => TC_CALS[$k], tc_user_cals($u));
    $m = [];
    $m['admin'] = [TM_GROUPS['admin'][0], TM_GROUPS['admin'][1], tm_probe_admin(['role' => 'owner']), array_merge($tabsOf(['role' => 'boss', 'level' => 'edit', 'username' => 'mohamed']), []), $calsOf(['role' => 'boss']), 'Seul rôle qui voit tout. Seul à voir Équipe et Journal, à créer des comptes et à modifier les droits.'];
    $gu = ['role' => 'gestion']; $ga = []; foreach (TM_AREAS as [$label, $path]) if (gst_page($gu, $path)) $ga[] = $label === 'Contenu du site' ? 'Contenu du site (logements, excursions, attractions)' : $label;
    foreach (['/aujourdhui' => 'Aujourd\'hui', '/prix' => 'Prix et pauses', '/encaissements' => 'Ce qui reste à payer', '/appartements' => 'Appartements', '/vehicules' => 'Véhicules (lecture)', '/chauffeur' => 'Chauffeur privé', '/location' => 'Location de voitures'] as $path => $label) if (gst_page($gu, $path)) $ga[] = $label;
    $m['gestion'] = [TM_GROUPS['gestion'][0], TM_GROUPS['gestion'][1], $ga, $tabsOf(['role' => 'coord', 'level' => TWIN_GESTION_APP['level'], 'cals' => TWIN_GESTION_APP['cals'], 'tasks' => TWIN_GESTION_APP['tasks'], 'cico' => TWIN_GESTION_APP['cico'], 'username' => 'x.app']), $calsOf(['role' => 'coord', 'cals' => TWIN_GESTION_APP['cals']]), 'Un seul identifiant pour l\'administration et l\'application. Ne supprime rien ; ni comptes, ni statistiques, ni encaissements en main. Les prix qu\'il peut changer se règlent ci-dessus.'];
    $m['manager'] = ['Gestionnaire (compte admin)', 'Ancien rôle : tout sauf Équipe et Journal.', tm_probe_admin(['role' => 'manager']), [], [], 'Peut modifier les réservations et le contenu ; ne gère pas les comptes.'];
    $m['support'] = [TM_GROUPS['support'][0], TM_GROUPS['support'][1], ['Au choix, section par section (fiche de la personne)'], [], [], 'Ne modifie rien : lecture seule, y compris exports et recherche.'];
    $m['reception'] = [TM_GROUPS['reception'][0], TM_GROUPS['reception'][1], tm_probe_admin(['role' => 'reception', 'scope' => '']), $tabsOf(['role' => 'boss', 'level' => 'edit', 'username' => 'x.app']), $calsOf(['role' => 'boss']), 'Se connecte une seule fois (même identifiant dans l\'administration et dans l\'application). Les options Réservations et Statistiques (lecture) sont à activer sur sa fiche.'];
    $m['boss'] = [TM_GROUPS['boss'][0], TM_GROUPS['boss'][1], [], $tabsOf(['role' => 'boss', 'level' => 'edit', 'username' => 'zz']), $calsOf(['role' => 'boss']), 'Voit tous les services, attribue les chauffeurs, reçoit les alertes. Pas d\'accès à l\'administration (sauf Mohamed et Badr, via l\'onglet Admin).'];
    $m['coord'] = [TM_GROUPS['coord'][0], TM_GROUPS['coord'][1], [], $tabsOf(['role' => 'coord', 'level' => 'edit', 'cals' => 'tr,ex,ac']), ['Ceux cochés sur sa fiche'], 'Avec « Peut attribuer » : modifie les chauffeurs d\'un service ; sinon lecture seule.'];
    $m['driver'] = [TM_GROUPS['driver'][0], TM_GROUPS['driver'][1], [], $tabsOf(['role' => 'driver']), $calsOf(['role' => 'driver']), 'Ses trajets et excursions attribués. Ni prix, ni autres chauffeurs ; messages privés avec la direction uniquement.'];
    $lbl = fn(array $ks) => array_map(fn($k) => ['day' => 'Jour', 'cal' => 'Calendrier', 'msg' => 'Messages', 'acc' => 'Compte', 'veh' => 'Véhicule', 'bank' => 'Gains', 'crew' => 'Flotte'][$k] ?? $k, $ks);
    $m['fleet'] = ['Chef des chauffeurs', 'Un chauffeur de confiance : ses propres services, la répartition des trajets et la flotte.', [], $lbl(app_driver_tabs(true)), $calsOf(['role' => 'driver']), 'Attribue les trajets non commencés (aux chauffeurs ou à lui-même). Voit en plus la position, les tâches du jour avec le nom du client, le kilométrage et l\'état des véhicules des autres chauffeurs. Ni prix, ni gains des autres, ni administration.'];
    $m['clean'] = [TM_GROUPS['clean'][0], TM_GROUPS['clean'][1], [], $tabsOf(['role' => 'clean']), [], 'Ses ménages attribués, rien d\'autre : pas de calendrier web, pas d\'administration, pas de clients ni de montants.'];
    $m['stays'] = [TM_GROUPS['stays'][0], TM_GROUPS['stays'][1], [], $tabsOf(['role' => 'stays', 'scope' => '*']), $calsOf(['role' => 'stays']), 'Lecture seule, uniquement les logements qui lui sont confiés.'];
    $m['tours'] = [TM_GROUPS['tours'][0], TM_GROUPS['tours'][1], [], $tabsOf(['role' => 'tours', 'scope' => '*']), $calsOf(['role' => 'tours']), 'Lecture seule, uniquement les excursions qui lui sont confiées.'];
    return $m;
}
/** « Prix modifiables » d'un rôle : un interrupteur par service. Seul un propriétaire les change ; le serveur les applique (pxr_can / pxr_guard). */
function tm_pxr_block(array $u, string $k): string {
    $own = ($u['role'] ?? '') === 'owner';
    $css = '<style>.pxr{margin:14px 0 0;border-top:1px solid var(--line);padding-top:12px}.pxr h3{margin:0 0 2px;font-size:15px}.pxr>p{margin:0 0 8px;color:var(--mute);font-size:13px}.pxr ul{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:0 22px}.pxr li{display:flex;align-items:center;justify-content:space-between;gap:12px;min-height:46px;border-bottom:1px solid var(--line)}.pxr li span{font-size:15px}.pxr form{margin:0;display:flex}'
         . '.pxr-sw{appearance:none;-webkit-appearance:none;border:0;padding:0;width:51px;height:31px;border-radius:31px!important;background:#d1d1d6;position:relative;cursor:pointer;transition:background .2s;flex:none}.pxr-sw i{position:absolute;top:2px;left:2px;width:27px;height:27px;border-radius:50%!important;background:#fff;box-shadow:0 2px 4px #0003;transition:transform .2s}.pxr-sw[aria-checked=true]{background:#34c759}.pxr-sw[aria-checked=true] i{transform:translateX(20px)}.pxr-sw:disabled{opacity:.55;cursor:default}.pxr-sw:focus-visible{outline:2px solid #0a84ff;outline-offset:2px}</style>';
    $sw = fn(string $sv, string $lab, bool $on, bool $can) => '<li><span>' . h($lab) . '</span>' . ($can
        ? '<form method="post" action="/users/roles">' . tm_hidden('pxr', ['role' => $k, 'svc' => $sv, 'on' => $on ? '0' : '1']) . '<button class="pxr-sw rr" role="switch" aria-checked="' . ($on ? 'true' : 'false') . '" aria-label="' . h($lab) . ' : prix modifiables"><i></i></button></form>'
        : '<button type="button" class="pxr-sw rr" role="switch" aria-checked="' . ($on ? 'true' : 'false') . '" aria-label="' . h($lab) . '" disabled><i></i></button>') . '</li>';
    if ($k === 'admin') { $rows = ''; foreach (PXR_SVC as $sv => $lab) $rows .= $sw($sv, $lab, true, false); return $css . '<div class="pxr"><h3>Prix modifiables</h3><p>Le propriétaire règle tous les prix.</p><ul>' . $rows . '</ul></div>'; }
    if (!isset(PXR_DEFAULT[$k])) return '';
    $list = pxr_list($k); $rows = ''; foreach (PXR_SVC as $sv => $lab) $rows .= $sw($sv, $lab, in_array($sv, $list, true), $own);
    return $css . '<div class="pxr"><h3>Prix modifiables</h3><p>Allumé : ce rôle change les prix de ce service. Éteint : il garde la fiche, pas les prix.</p><ul>' . $rows . '</ul></div>';
}
function tm_roles_page(array $u): never {
    $mat = tm_role_matrix(); $mem = [];
    foreach (q('SELECT * FROM users WHERE active=1 ORDER BY id')->fetchAll() as $r) $mem[$r['role'] === 'viewer' ? 'support' : ($r['role'] === 'reception' ? 'reception' : ($r['role'] === 'gestion' ? 'gestion' : ($r['role'] === 'manager' ? 'manager' : 'admin')))][] = trim((string)$r['name']) !== '' ? (string)$r['name'] : (string)$r['username'];
    foreach (q('SELECT * FROM cal_users WHERE active=1 ORDER BY name')->fetchAll() as $r) if (!rcp_locked_cal($r) && !twin_web($r)) $mem[tc_role($r) === 'driver' && (int)($r['fleet'] ?? 0) === 1 ? 'fleet' : tc_role($r)][] = trim((string)$r['name']) !== '' ? (string)$r['name'] : (string)$r['username'];
    $li = fn(array $a, string $none) => $a ? implode('', array_map(fn($x) => '<span class="sv-tm-b on">' . h($x) . '</span>', $a)) : '<span class="sv-tm-none">' . h($none) . '</span>';
    $o = '<p class="hint">Ce tableau se calcule avec les barrières réelles du serveur : ce qui est écrit ici est exactement ce que chaque personne peut ouvrir. Seul l\'administrateur voit tout.</p><style>.rm{display:grid;gap:14px;margin-top:14px}.rm section{border:1px solid var(--line);padding:14px 16px;background:var(--surface)}.rm h2{margin:0 0 2px;font-size:17px}.rm .d{color:var(--mute);font-size:13.5px;margin:0 0 10px}.rm dl{display:grid;grid-template-columns:150px 1fr;gap:8px 14px;margin:0}.rm dt{color:var(--mute);font-size:13px;padding-top:3px}.rm dd{margin:0;display:flex;flex-wrap:wrap;gap:6px;align-items:center}.rm .n{font-size:13px;color:var(--mute);margin:10px 0 0}@media(max-width:600px){.rm dl{grid-template-columns:1fr}.rm dt{padding:0}}</style><div class="rm">';
    foreach ($mat as $k => [$title, $desc, $adm, $app, $cals, $note]) {
        $who = $mem[$k] ?? [];
        $o .= '<section id="r-' . h($k) . '"><h2>' . h($title) . '</h2><p class="d">' . h($desc) . '</p><dl>'
           . '<dt>Membres (' . count($who) . ')</dt><dd>' . $li($who, 'Personne pour le moment') . '</dd>'
           . '<dt>Administration</dt><dd>' . $li($adm, 'Aucun accès à l\'administration') . '</dd>'
           . '<dt>Application</dt><dd>' . $li($app, 'Pas d\'application') . '</dd>'
           . '<dt>Calendriers</dt><dd>' . $li($cals, '—') . '</dd></dl>' . tm_pxr_block($u, (string)$k) . '<p class="n">' . h($note) . '</p></section>';
    }
    tm_page($u, 'Qui voit quoi', $o . '</div>', '1');
}
const APP_PLAY_URL = 'https://play.google.com/apps/internaltest/4701604305569634258';   // prueba interna de Play (solo la ven los probadores); se puede cambiar en Équipe
function team_route(array $u, string $path, string $method): never {
    ensure_tc_schema();
    $post = $method === 'POST';
    if ($path === '/users/calendrier' || $path === '/users/chauffeurs') { header('Location: /users', true, 301); exit; }
    if ($post && !csrf_ok($_POST['csrf'] ?? null)) tm_back($path, 'err', 'Session expirée.');
    $rcp = $u['role'] === 'reception';   // la réception ne gère que les chauffeurs
    if ($rcp) {
        if ($path === '/users/new') { $_GET['role'] = 'driver'; $_POST['role'] = 'driver'; }
        elseif (preg_match('#^/users/([ac])/(\d+)$#', $path, $mm)) {
            $row = $mm[1] === 'c' ? q('SELECT role FROM cal_users WHERE id=?', [(int)$mm[2]])->fetch() : false;
            if (!$row || $row['role'] !== 'driver') { http_response_code(403); tm_page($u, 'Accès refusé', '<p>Vous ne gérez que les chauffeurs.</p><p><a href="/users">Retour</a></p>'); }
        } elseif ($path !== '/users') { http_response_code(404); tm_page($u, 'Introuvable', '<p><a href="/users">Retour</a></p>'); }
    }
    $do = (string)($_POST['do'] ?? '');
    if ($post && $path === '/users' && $do === 'applink') {   // lien de téléchargement de l'application : propriétaire seulement, vérifié ici
        if (($u['role'] ?? '') !== 'owner') tm_back('/users', 'err', 'Réservé au propriétaire.');
        $l = trim((string)($_POST['link'] ?? ''));
        if ($l !== '' && (!preg_match('#^https://[^\s<>"\']{4,300}$#i', $l))) tm_back('/users', 'err', 'Collez un lien qui commence par https://.');
        nt_meta_set('app_dl_url', $l); audit('app_lien_telechargement', $u, 'users', '', $l === '' ? 'Lien par défaut rétabli' : 'Lien de téléchargement modifié');
        tm_back('/users', 'ok', 'Lien enregistré.');
    }

    /* ===== Fiche d'une personne ===== */
    if (preg_match('#^/users/([ac])/(\d+)$#', $path, $m)) {
        $type = $m[1]; $id = (int)$m[2]; $tbl = $type === 'a' ? 'users' : 'cal_users';
        $r = q("SELECT * FROM $tbl WHERE id=?", [$id])->fetch();
        if (!$r) { http_response_code(404); tm_page($u, 'Introuvable', '<p><a href="/users">Retour à l\'équipe</a></p>'); }
        $g = tm_group($type, $r); $gf = $g; if ($g === 'fleet') $g = 'driver'; $self = $type === 'a' && $r['id'] == $u['id'];
        $name = trim((string)$r['name']) !== '' ? (string)$r['name'] : (string)$r['username'];
        if ($post) {
            if ($do === 'photo') { $e = tm_set_photo($tbl, $id, $_FILES['photo'] ?? null); tm_back($path, $e ? 'err' : 'ok', $e ?: 'Photo enregistrée.'); }
            if ($do === 'photo_del') { tm_clear_photo($tbl, $id); tm_back($path, 'ok', 'Photo retirée.'); }
            if ($do === 'toggle') {
                if ($self) tm_back($path, 'err', 'Vous ne pouvez pas désactiver votre propre compte.');
                q("UPDATE $tbl SET active=? WHERE id=?", [$r['active'] ? 0 : 1, $id]);
                if ($type === 'a') { pk_forget($id, false); if (in_array($r['role'], TWIN_ROLES, true) && ($ta = twin_app($r))) { q('UPDATE cal_users SET active=? WHERE id=?', [$r['active'] ? 0 : 1, $ta['id']]); } }
                if ($type === 'a' && !$r['active'] && $r['role'] === 'gestion') { ensure_app_schema(); twin_heal(q('SELECT * FROM users WHERE id=?', [$id])->fetch()); }
                if ($type === 'c' && $r['active']) app_revoke_all($id);
                audit($r['active'] ? 'user_desactive' : 'user_active', $u, 'user', ($type === 'c' ? 'cal:' : '') . $r['username']); tm_back($path, 'ok', 'Compte mis à jour.');
            }
            if ($type === 'c' && $do === 'dev_revoke1') { $okd = app_revoke_dev($id, (int)($_POST['dev'] ?? 0)); audit('app_appareil_deconnecte', $u, 'user', 'cal:' . $r['username'], '#' . (int)($_POST['dev'] ?? 0)); tm_back($path, $okd ? 'ok' : 'err', $okd ? 'Appareil déconnecté.' : 'Appareil introuvable.'); }
            if ($type === 'c' && $do === 'dev_revoke') { $n = app_revoke_all($id); audit('app_appareils_deconnectes', $u, 'user', 'cal:' . $r['username'], $n . ' appareil(s)'); tm_back($path, 'ok', 'Tous les appareils sont déconnectés (' . $n . ').'); }
            if ($do === 'setpw') {
                $pw = trim((string)($_POST['password'] ?? '')); if ($e = pw_strong($pw)) tm_back($path, 'err', $e);
                q("UPDATE $tbl SET pass_hash=? WHERE id=?", [pw_hash($pw), $id]); if ($type === 'c') { app_revoke_all($id); q("UPDATE cal_users SET pw_req='' WHERE id=?", [$id]); app_rev_bump(); } else pk_forget($id, false);
                if ($self) $_SESSION['pv'] = pw_mark(q('SELECT pass_hash FROM users WHERE id=?', [$id])->fetch());
                /* réception : un seul identifiant et un seul mot de passe pour l'administration et l'application */
                if ($type === 'a' && $r['role'] === 'gestion') { ensure_app_schema(); twin_heal(q('SELECT * FROM users WHERE id=?', [$id])->fetch()); }   // si son accès application était resté à moitié, il est remis en règle avec la clé neuve
                if ($type === 'a' && in_array($r['role'], TWIN_ROLES, true) && ($ca = twin_app($r))) { q('UPDATE cal_users SET pass_hash=? WHERE id=?', [pw_hash($pw), $ca['id']]); app_revoke_all((int)$ca['id']); }
                if ($type === 'c' && str_ends_with((string)$r['username'], '.app') && ($ua = twin_web($r))) q('UPDATE users SET pass_hash=? WHERE id=?', [pw_hash($pw), $ua['id']]); audit($type === 'a' ? 'user_mdp_reset' : 'cal_user_mdp', $u, 'user', ($type === 'c' ? 'cal:' : '') . $r['username']); tm_back($path, 'ok', 'Mot de passe changé.');
            }
            if ($do === 'login') { if ($type !== 'c') tm_back($path, 'err', 'Action inconnue.'); [$okl, $ml] = app_driver_rename($u, $r, (string)($_POST['username'] ?? '')); tm_back($path, $okl ? 'ok' : 'err', $ml); }
            if ($do === 'rank') {   // propriétaire : change le rang de n'importe qui (sauf le sien) vers Direction, Coordination ou Chauffeur ; sessions coupées, plus aucun droit de l'ancien rang
                $new = (string)($_POST['rank'] ?? ''); ensure_app_schema(); veh_schema();
                if ($type === 'c' && ($new === 'fleet' || ($new === 'driver' && (int)($r['fleet'] ?? 0) === 1))) {   // chef des chauffeurs : un chauffeur marqué, il garde identifiant, clé et historique ; propriétaire seulement
                    if (($u['role'] ?? '') !== 'owner') tm_back($path, 'err', 'Réservé au propriétaire.');
                    if ($self || app_acct_protected($r)) tm_back($path, 'err', 'Rang impossible.');
                    if ($new === 'fleet' && ($r['role'] ?? '') !== 'driver') { [$o1, $e1] = app_acct_rank_apply($u, $r, 'driver'); if (!$o1) tm_back($path, 'err', $e1 === 'dupname' ? 'Un chauffeur porte déjà ce nom.' : 'Rang impossible.'); }
                    q('UPDATE cal_users SET fleet=? WHERE id=?', [$new === 'fleet' ? 1 : 0, $id]); app_rev_bump();
                    audit('cal_user_fleet', $u, 'user', 'cal:' . $r['username'], $new === 'fleet' ? 'on' : 'off');
                    tm_back($path, 'ok', $new === 'fleet' ? 'Désormais chef des chauffeurs : il garde son identifiant, sa clé et son historique.' : 'Redevenu chauffeur.');
                }
                if ($self) tm_back($path, 'err', 'Vous ne pouvez pas changer votre propre rang.');
                $cal = $type === 'c' ? $r : (($r['role'] ?? '') === 'reception' ? q('SELECT * FROM cal_users WHERE username=?', [$r['username'] . '.app'])->fetch() : null);
                if (!$cal) tm_back($path, 'err', 'Ce compte n\'a pas d\'accès application : changez son rôle avec le sélecteur.');
                if (app_acct_protected($cal)) tm_back($path, 'err', 'Les comptes propriétaire se gèrent dans l\'administration (rôle), jamais par ce sélecteur.');
                [$okr, $er] = app_acct_rank_apply($u, $cal, $new);
                tm_back($type === 'a' ? '/users' : $path, $okr ? 'ok' : 'err', $okr ? 'Rang modifié : sessions fermées.' : ($er === 'dupname' ? 'Un chauffeur porte déjà ce nom.' : 'Rang impossible.'));
            }
            if ($type === 'c' && $do === 'webopen') {   // ancienne Coordination (application seule) : on lui ouvre l'administration, même identifiant et même clé ; ses droits d'application ne changent pas
                if (($u['role'] ?? '') !== 'owner') tm_back($path, 'err', 'Réservé aux propriétaires.');
                $b = (string)$r['username'];
                if (app_acct_kind($r) !== 'coord' || !(int)$r['active'] || (string)$r['pass_hash'] === '' || str_ends_with($b, '.app') || !preg_match('/^[a-z0-9._-]{3,36}$/', $b)) tm_back($path, 'err', 'Ce compte ne peut pas recevoir l\'accès administration ici.');
                if (q('SELECT 1 FROM users WHERE username=?', [$b])->fetch() || q('SELECT 1 FROM cal_users WHERE username=?', [$b . '.app'])->fetch()) tm_back($path, 'err', 'Cet identifiant existe déjà côté administration.');
                $p = db(); $p->beginTransaction();
                try {
                    q('INSERT INTO users (username,name,role,pass_hash,created_at,scope) VALUES (?,?,?,?,?,?)', [$b, $r['name'], 'gestion', $r['pass_hash'], gmdate('Y-m-d H:i:s'), null]);
                    q('UPDATE cal_users SET username=? WHERE id=?', [$b . '.app', $id]); q('UPDATE app_svc SET by_user=? WHERE by_user=?', [$b . '.app', $b]);
                    $p->commit();
                } catch (Throwable $e) { $p->rollBack(); tm_back($path, 'err', 'Impossible : cet identifiant existe déjà.'); }
                app_revoke_all($id); app_rev_bump(); audit('cal_user_admin_ouvert', $u, 'user', 'cal:' . $b . '.app', 'accès administration');
                tm_back($path, 'ok', 'Accès administration ouvert : même identifiant, même clé.' . (in_array('gestion', NO_2FA_ROLES, true) ? '' : ' À sa première connexion il enregistre le code à 6 chiffres.'));
            }
            if ($type === 'a' && $do === 'twin') {   // personne « Gestion » déjà créée sans accès application : on lui ouvre le jumeau, même identifiant et même clé (empreinte copiée, jamais affichée)
                if (($r['role'] ?? '') !== 'gestion' || !(int)$r['active']) tm_back($path, 'err', 'Seul un compte Gestion actif a un accès application jumeau.');
                if (twin_app($r)) tm_back($path, 'err', 'L\'accès application existe déjà.');
                if (q('SELECT 1 FROM cal_users WHERE username=?', [$r['username']])->fetch()) tm_back($path, 'err', 'Il existe déjà un accès application séparé au même nom (doublon) : retirez-le dans la liste d\'abord, puis recommencez.');
                ensure_app_schema(); $T = TWIN_GESTION_APP;
                q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at,cico,gs) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [$r['username'] . '.app', $r['name'], $r['pass_hash'], $T['cals'], $T['level'], $T['tasks'], 'coord', '', gmdate('Y-m-d H:i:s'), $T['cico'], $T['gs']]);
                audit('user_jumeau_cree', $u, 'user', $r['username'], 'accès application'); tm_back($path, 'ok', 'Accès application ouvert : même identifiant, même clé.');
            }
            if ($type === 'a' && $do === 'reset2fa') { q("UPDATE users SET totp_secret='', totp_ok=0, totp_last=0 WHERE id=?", [$id]); pk_forget($id, true); audit('user_2fa_reset', $u, 'user', $r['username']); tm_back($path, 'ok', 'Double vérification réinitialisée.'); }
            if ($type === 'a' && $do === 'role' && isset(ROLES[$_POST['role'] ?? ''])) {
                if ($self) tm_back($path, 'err', 'Vous ne pouvez pas changer votre propre rôle.');
                if ($r['role'] === 'owner' && $_POST['role'] !== 'owner' && (int)q("SELECT COUNT(*) c FROM users WHERE role='owner' AND active=1 AND id<>?", [$id])->fetch()['c'] < 1) tm_back($path, 'err', 'Il doit rester au moins un propriétaire.');
                $sc = $_POST['role'] === $r['role'] ? $r['scope'] : ($_POST['role'] === 'viewer' ? '-' : null);   // nouveau rôle : aucune option héritée ; un support technique commence sans aucune section
                q('UPDATE users SET role=?, scope=? WHERE id=?', [$_POST['role'], $sc, $id]); pk_forget($id, false);
                if (($ta = q('SELECT * FROM cal_users WHERE username=?', [$r['username'] . '.app'])->fetch())) {   // accès application jumeau : il suit le nouveau rôle, ou se ferme si le nouveau rôle n'existe pas dans l'application
                    app_revoke_all((int)$ta['id']);
                    if ($_POST['role'] === 'gestion') q("UPDATE cal_users SET role='coord', cals=?, level=?, tasks=?, cico=?, gs=?, scope='', pw_req='', active=1 WHERE id=?", [TWIN_GESTION_APP['cals'], TWIN_GESTION_APP['level'], TWIN_GESTION_APP['tasks'], TWIN_GESTION_APP['cico'], TWIN_GESTION_APP['gs'], $ta['id']]);
                    elseif ($_POST['role'] === 'owner') q("UPDATE cal_users SET role='boss', cals=?, level=?, tasks=?, cico=?, gs=?, scope='', pw_req='', active=1 WHERE id=?", [TWIN_OWNER_APP['cals'], TWIN_OWNER_APP['level'], TWIN_OWNER_APP['tasks'], TWIN_OWNER_APP['cico'], TWIN_OWNER_APP['gs'], $ta['id']]);
                    elseif ($_POST['role'] === 'reception') q("UPDATE cal_users SET role='boss', cals='tr,ex,ac', level='edit', tasks=0, cico=0, gs=0, scope='', pw_req='', active=1 WHERE id=?", [$ta['id']]);
                    else q('UPDATE cal_users SET active=0 WHERE id=?', [$ta['id']]);
                } audit('user_role', $u, 'user', $r['username'], $r['role'] . ' → ' . $_POST['role']); tm_back($path, 'ok', 'Rôle modifié.');
            }
            if ($type === 'c' && $do === 'tg_unlink') { q('UPDATE cal_users SET tg_chat=? WHERE id=?', ['', $id]); audit('telegram_delie', $u, 'user', 'cal:' . $r['username']); tm_back($path, 'ok', 'Telegram délié.'); }
            if ($type === 'c' && $do === 'del') {
                /* retirer = désactiver et masquer : trajets, photos, chats et gains de cette personne restent dans l'historique */
                if (function_exists('app_acct_remove')) { ensure_app_schema(); app_acct_remove($u, $r); } tm_back('/users', 'ok', 'Personne retirée de l\'équipe.');
            }
            if ($do === 'save') {
                $nn = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80);
                if ($nn === '' && $type === 'c') tm_back($path, 'err', 'Le nom est obligatoire.');
                if ($type === 'a') {
                    $sc = $g === 'support' ? tm_sections_clean($_POST['sections'] ?? []) : ($g === 'reception' ? implode(',', array_values(array_filter((array)($_POST['rcp'] ?? []), fn($x) => isset(RCP_FEATURES[$x])))) : ($r['scope'] ?? null));
                    q('UPDATE users SET name=?, scope=? WHERE id=?', [$nn, $sc, $id]); audit('user_modifie', $u, 'user', $r['username']);
                    tm_back($path, 'ok', 'Enregistré.');
                }
                if ($g === 'driver' || $g === 'boss') {
                    $em = mb_substr(trim((string)($_POST['email'] ?? '')), 0, 120); $ph = preg_replace('/[^\d+ ]/', '', mb_substr((string)($_POST['phone'] ?? ''), 0, 30));
                    if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) tm_back($path, 'err', 'E-mail invalide.');
                    q('UPDATE cal_users SET email=?, phone=? WHERE id=?', [$em, trim($ph), $id]);
                }
                if ($g === 'driver') {
                    if ($nn !== $name) {
                        foreach (q("SELECT * FROM cal_users WHERE role='driver' AND id<>?", [$id])->fetchAll() as $o) if (mb_strtolower(tc_label($o)) === mb_strtolower($nn)) tm_back($path, 'err', 'Un chauffeur porte déjà ce nom.');
                    }
                    $col = strtoupper((string)($_POST['color'] ?? ''));
                    if ($col !== '') { tc_colors([$name]); [$ok, $err] = tc_color_set($name, $col); if (!$ok) tm_back($path, 'err', $err); }
                    if ($nn !== $name) { // le nom sert de lien avec les attributions et la couleur : on les suit
                        q('UPDATE cal_assign SET who=? WHERE who=?', [$nn, $name]); q('UPDATE cal_colors SET who=? WHERE who=?', [$nn, $name]);
                    }
                    q('UPDATE cal_users SET name=? WHERE id=?', [$nn, $id]); audit('cal_user_modifie', $u, 'user', 'cal:' . $r['username'], 'chauffeur');
                    tm_back($path, 'ok', 'Enregistré.');
                }
                $scope = ($g === 'stays' || $g === 'tours') ? tm_scope_clean($_POST['scope'] ?? [], $g === 'stays' ? 'acc' : 'exc') : '';
                if (($g === 'stays' || $g === 'tours') && $scope === '') tm_back($path, 'err', 'Cochez au moins un élément, ou « Tous ».');
                if ($g === 'coord') {
                    $cs = tc_cals_clean($_POST['cals'] ?? []); $tk = !empty($_POST['tasks']) ? 1 : 0;
                    if ($cs === '' && !$tk) tm_back($path, 'err', 'Cochez au moins un calendrier ou les tâches.');
                    $lv = isset(TC_LEVELS[$_POST['level'] ?? '']) ? $_POST['level'] : 'view';
                    q('UPDATE cal_users SET name=?, cals=?, level=?, tasks=?, cico=?, gs=? WHERE id=?', [$nn, $cs, $lv, $tk, !empty($_POST['cico']) ? 1 : 0, !empty($_POST['gs']) ? 1 : 0, $id]);
                } else q('UPDATE cal_users SET name=?, scope=? WHERE id=?', [$nn, $scope, $id]);
                audit('cal_user_modifie', $u, 'user', 'cal:' . $r['username'], $g . ($scope ? ' : ' . $scope : ''));
                tm_back($path, 'ok', 'Enregistré.');
            }
            tm_back($path, 'err', 'Action inconnue.');
        }
        /* --- affichage de la fiche --- */
        $color = $g === 'driver' ? (tc_colors([$name])[$name] ?? '') : '';
        $form = '<form method="post" class="sv-tm-f">' . tm_hidden('save') . '<label class="sv-f"><span>Nom affiché</span><input name="name" value="' . h($r['name']) . '" maxlength="80"' . ($type === 'c' ? ' required' : '') . '></label>';
        if ($g === 'driver') $form .= tm_field('Couleur dans le calendrier', tm_palette($color, $name), 'Chaque chauffeur a sa propre couleur : celles déjà prises sont grisées.');
        $form .= tm_role_fields($g, $r) . '<button class="sv-btn">Enregistrer</button></form>';
        $login = $type === 'c' && $r['pass_hash'] === '';
        $wu = twin_web($r) ? substr((string)$r['username'], 0, -4) : (string)$r['username'];   // l'utilisateur qu'on tape pour entrer (le jumeau .app se tape sans suffixe)
        $pw = '<div class="sv-pwrow"><div><span class="sv-pwl">Mot de passe</span><b class="sv-pwd" aria-label="' . ($login ? 'Aucun accès' : 'Mot de passe défini') . '">' . ($login ? 'Aucun accès' : '••••••••••') . '</b></div><button type="button" class="sv-btn ghost" data-pw-open>' . ($login ? 'Créer l\'accès' : 'Changer le mot de passe') . '</button></div>'
          . '<dialog class="sv-pwdlg" data-pw-dlg data-user="' . h($wu) . '"><form method="post" class="sv-tm-f" data-pw-form>' . tm_hidden('setpw') . '<h3>' . ($login ? 'Créer l\'accès' : 'Changer le mot de passe') . '</h3><p class="hint">Utilisateur : <b>' . h($wu) . '</b></p>'
          . '<label class="sv-f"><span>Nouveau mot de passe</span><input name="password" type="password" autocomplete="new-password" autocapitalize="none" spellcheck="false" required minlength="10"><small class="hint">10 caractères au minimum.</small></label>'
          . '<button type="button" class="sv-txt" data-pw-gen>Générer un mot de passe</button><p class="sv-err" data-pw-err hidden></p><div class="acts"><button type="button" class="sv-txt" data-pw-cancel>Annuler</button><button class="sv-btn">OK</button></div></form><div data-pw-done hidden></div></dialog>';
        if ($g === 'driver' && !$login && ($u['role'] ?? '') === 'owner') $pw = '<form method="post" class="sv-tm-f">' . tm_hidden('login') . '<label class="sv-f"><span>Utilisateur</span><input name="username" value="' . h($r['username']) . '" autocomplete="off" autocapitalize="none" spellcheck="false" required minlength="3" maxlength="40" pattern="[a-z0-9._\-]+"></label><button class="sv-btn">Changer l\'utilisateur</button></form>' . $pw;
        $acts = '<div class="acts">';
        if ($type === 'a') {
            $opts = ''; foreach (ROLES as $k => $v) if (in_array($k, ['owner', 'gestion', $r['role']], true)) $opts .= '<option value="' . $k . '"' . ($r['role'] === $k ? ' selected' : '') . '>' . h($k === 'owner' ? 'Administrateur' : ($k === 'viewer' ? 'Support technique' : $v)) . '</option>';
            $acts .= '<form method="post" class="inl">' . tm_hidden('role') . '<select name="role" onchange="this.form.submit()" aria-label="Rôle"' . ($self ? ' disabled' : '') . '>' . $opts . '</select></form>'
                  . '<form method="post" class="inl">' . tm_hidden('reset2fa') . '<button class="sv-txt">Réinit. 2FA</button></form>'
                  . (($r['role'] ?? '') === 'gestion' && (int)$r['active'] && !twin_app($r) ? '<form method="post" class="inl">' . tm_hidden('twin') . '<button class="sv-txt">Ouvrir l\'accès application</button></form>' : '');
        }
        if ($type === 'c' && ($u['role'] ?? '') === 'owner' && app_acct_kind($r) === 'coord' && (int)$r['active'] && (string)$r['pass_hash'] !== '' && !str_ends_with((string)$r['username'], '.app')) $acts .= '<form method="post" class="inl" onsubmit="return confirm(\'Ouvrir aussi l administration ? Même identifiant, même clé.\')">' . tm_hidden('webopen') . '<button class="sv-txt">Ouvrir l\'accès administration</button></form>';
        $kindNow = $type === 'c' ? app_acct_kind($r) : ($r['role'] === 'reception' ? 'reception' : '');
        if (!$self && $kindNow !== '' && $kindNow !== 'owner' && $kindNow !== 'gestion') {
            $ro = ''; $isFleet = $type === 'c' && (int)($r['fleet'] ?? 0) === 1 && $kindNow === 'driver';
            foreach (['coord' => 'Coordination', 'driver' => 'Chauffeur', 'fleet' => 'Chef des chauffeurs'] as $k => $v) { if ($k === 'fleet' && ($u['role'] ?? '') !== 'owner') continue; $sel = $k === 'fleet' ? $isFleet : ($kindNow === $k && !($k === 'driver' && $isFleet)); $ro .= '<option value="' . $k . '"' . ($sel ? ' selected' : '') . '>' . h($v) . '</option>'; }
            $acts .= '<form method="post" class="inl" onsubmit="return this.rank.value===\'fleet\'||confirm(\'Changer le rang ? Ses sessions seront fermées.\')">' . tm_hidden('rank') . '<select name="rank" aria-label="Rang" onchange="this.form.requestSubmit()">' . ($kindNow === 'reception' ? '<option value="reception" selected>Réception</option>' : '') . ($kindNow === 'boss' ? '<option value="boss" selected>Direction (ancien rang)</option>' : '') . ($kindNow === 'stays' || $kindNow === 'tours' ? '<option value="' . $kindNow . '" selected>' . h(TM_NEW[$kindNow]) . '</option>' : '') . $ro . '</select></form>';
        }
        if (!$self) $acts .= '<form method="post" class="inl">' . tm_hidden('toggle') . '<button class="' . ($r['active'] ? 'sv-txt x' : 'sv-txt') . '">' . ($r['active'] ? 'Désactiver' : 'Réactiver') . '</button></form>';
        if ($type === 'c') $acts .= '<form method="post" class="inl" onsubmit="return confirm(\'Retirer cette personne de l\\\'équipe ?\')">' . tm_hidden('del') . '<button class="sv-txt x">Retirer de l\'équipe</button></form>';
        $acts .= '</div>';
        $head = '<div class="sv-tm-hd"><form method="post" enctype="multipart/form-data" class="sv-tm-up">' . tm_hidden('photo') . '<label title="Changer la photo">' . tm_avatar((string)$r['photo'], $name, 88, $color) . '<span class="sv-tm-upl sv-dot">Photo</span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" onchange="this.form.submit()"></label></form>'
          . '<div class="sv-tm-i"><b>' . h($name) . '</b><span class="sv-tm-role">' . h(TM_NEW[$gf] ?? $gf) . '</span>' . tm_dots([h($r['username']), $r['active'] ? '' : 'Désactivé', $r['last_login'] ? 'dernière connexion ' . h($r['last_login']) . ' UTC' : 'jamais connecté'])
          . (!empty($r['photo']) ? '<form method="post" class="inl">' . tm_hidden('photo_del') . '<button class="sv-txt">Retirer la photo</button></form>' : '') . '</div></div>';
        $devs = $type === 'c' ? app_device_count($id) : 0;
        $devList = '';
        if ($type === 'c') foreach (app_devices($id) as $dv) $devList .= '<form method="post" class="inl" style="display:block;margin:4px 0">' . tm_hidden('dev_revoke1', ['dev' => (int)$dv['id']]) . '<span class="hint">' . h(app_dev_label((string)$dv['ua'])) . ' · connecté le ' . h(substr((string)$dv['created_at'], 0, 10)) . ' · vu ' . h(substr((string)$dv['seen_at'], 0, 16)) . ' UTC </span><button class="sv-txt x" onclick="return confirm(\'Déconnecter cet appareil ?\')">Déconnecter</button></form>';
        $devBox = $devList . ($devs ? '<form method="post" class="inl">' . tm_hidden('dev_revoke') . '<span class="hint">' . $devs . ' appareil(s) connecté(s) (« Rester connecté »). </span><button class="sv-txt x" onclick="return confirm(\'Déconnecter tous les appareils de cette personne ?\')">Déconnecter tous les appareils</button></form>' : '');
        $tgBox = '';
        if ($type === 'c' && in_array($g, ['driver', 'boss'], true) && !$login && tgd_on()) {
            $lnk = tgd_link($r); $linked = trim((string)($r['tg_chat'] ?? '')) !== '';
            $tgBox = '<section class="sv-tm-sec"><h2>Telegram</h2>' . ($linked
                ? '<p class="sv-ok">Relié : cette personne reçoit ses services en privé (avis, « Commencer » / « Terminer » depuis Telegram).</p><form method="post" class="inl">' . tm_hidden('tg_unlink') . '<button class="sv-txt x">Délier Telegram</button></form>'
                : ($lnk ? '<p class="hint">Envoyez ce lien à la personne (ou faites-lui scanner le code) : elle appuie une seule fois sur « Démarrer » dans Telegram et le compte est relié.</p><div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap">' . qr_svg($lnk, 150) . '<input readonly value="' . h($lnk) . '" onfocus="this.select()" style="flex:1;min-width:220px"></div>' : '<p class="hint">Le bot Telegram ne répond pas pour le moment.</p>')) . '</section>';
        }
        tm_page($u, h($name), $head . '<section class="sv-tm-sec"><h2>Informations</h2>' . $form . '</section><section class="sv-tm-sec"><h2>Accès</h2>' . ($type === 'c' && ($r['pw_req'] ?? '') !== '' ? '<p class="sv-ok">Demande un nouveau mot de passe.</p>' : '') . ($login ? '<p class="hint">Cette personne n\'a pas de connexion : elle apparaît seulement dans la liste des chauffeurs.</p>' : '') . $pw . $acts . $devBox . '</section>' . $tgBox, '1');
    }

    /* ===== Ajouter ===== */
    if ($path === '/users/new') {
        $g = (string)($_GET['role'] ?? $_POST['role'] ?? '');
        $chief = $g === 'fleet';   // « Chef des chauffeurs » : un chauffeur marqué chef, avec accès obligatoire
        if ($post && in_array($g, TM_ADD, true)) {
            $here0 = '/users/new?role=' . $g; if ($chief) $g = 'driver';
            $nn = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80); $here = $here0;
            $un = mb_strtolower(trim((string)($_POST['username'] ?? ''))); $pw = trim((string)($_POST['password'] ?? ''));
            if ($nn === '') tm_back($here, 'err', 'Le nom est obligatoire.');
            $needLogin = !in_array($g, ['driver'], true) || $chief || $un !== '' || $pw !== '';
            if ($needLogin) {
                if (!preg_match('/^[a-z0-9._-]{3,40}$/', $un)) tm_back($here, 'err', 'Utilisateur : 3 à 40 caractères (lettres, chiffres, . _ -).');
                if ($e = pw_strong($pw)) tm_back($here, 'err', $e);
                $twinG = in_array($g, ['admin', 'gestion', 'reception'], true);   // rôles qui ouvrent aussi « <identifiant>.app »
                if ($twinG && mb_strlen($un) > 36) tm_back($here, 'err', 'Utilisateur : 36 caractères au plus pour ce rôle.');
                $freed = tm_name_free($un);   // un ancien compte retiré ou désactivé ne bloque plus l'identifiant : il est archivé avec son historique
                if ($holder = tm_name_holder($un, $twinG)) tm_back($here, 'err', 'L\'identifiant « ' . $un . ' » est déjà utilisé par un compte actif (' . $holder . '). Choisissez-en un autre, ou désactivez d\'abord ce compte.');
            }
            $now = gmdate('Y-m-d H:i:s'); $photoFile = $_FILES['photo'] ?? null;
            if ($g === 'admin' || $g === 'support' || $g === 'reception' || $g === 'gestion') {
                $sc = $g === 'support' ? tm_sections_clean($_POST['sections'] ?? []) : null;
                q('INSERT INTO users (username,name,role,pass_hash,created_at,scope) VALUES (?,?,?,?,?,?)', [$un, $nn, $g === 'admin' ? 'owner' : ($g === 'reception' ? 'reception' : ($g === 'gestion' ? 'gestion' : 'viewer')), pw_hash($pw), $now, $sc]);
                if ($g === 'admin') {   // propriétaire créé par un propriétaire : même personne dans l'application (direction complète, sans onglet Admin), même identifiant et même clé
                    $ua = $un . '.app'; $T = TWIN_OWNER_APP;
                    if (!q('SELECT 1 FROM cal_users WHERE username=?', [$ua])->fetch()) q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at,cico,gs) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [$ua, $nn, pw_hash($pw), $T['cals'], $T['level'], $T['tasks'], 'boss', '', $now, $T['cico'], $T['gs']]);
                }
                if ($g === 'gestion') {   // même personne dans l'application : coordination limitée à ce que Gestion ouvre sur le web, même identifiant et même clé
                    $ua = $un . '.app'; $T = TWIN_GESTION_APP;
                    if (!q('SELECT 1 FROM cal_users WHERE username=?', [$ua])->fetch()) q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at,cico,gs) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [$ua, $nn, pw_hash($pw), $T['cals'], $T['level'], $T['tasks'], 'coord', '', $now, $T['cico'], $T['gs']]);
                }
                if ($g === 'reception') {   // même personne dans l'application : direction sans accès aux chiffres, avec le même mot de passe
                    $ua = $un . '.app';
                    if (!q('SELECT 1 FROM cal_users WHERE username=?', [$ua])->fetch()) q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at) VALUES (?,?,?,?,?,?,?,?,?)', [$ua, $nn, pw_hash($pw), 'tr,ex,ac', 'edit', 0, 'boss', '', $now]);
                }
                $id = (int)q('SELECT id FROM users WHERE username=?', [$un])->fetch()['id']; $tbl = 'users'; $dest = '/users/a/' . $id;
                audit('user_cree', $u, 'user', $un, $g);
            } else {
                $role = $g === 'coord' ? 'coord' : $g; $cals = ''; $level = 'view'; $tk = 0; $scope = '';
                if ($g === 'coord') {
                    $cals = tc_cals_clean($_POST['cals'] ?? []); $tk = !empty($_POST['tasks']) ? 1 : 0; $level = isset(TC_LEVELS[$_POST['level'] ?? '']) ? $_POST['level'] : 'view';
                    if ($cals === '' && !$tk) tm_back($here, 'err', 'Cochez au moins un calendrier ou les tâches.');
                } elseif ($g === 'stays' || $g === 'tours') {
                    $scope = tm_scope_clean($_POST['scope'] ?? [], $g === 'stays' ? 'acc' : 'exc');
                    if ($scope === '') tm_back($here, 'err', 'Cochez au moins un élément, ou « Tous ».');
                } elseif ($g === 'boss') { $cals = 'tr,ex,ac'; $level = 'edit'; $tk = 1;
                } elseif ($g === 'clean') { $role = 'clean';   // pas de couleur ni de calendrier : seulement l'application
                } else {
                    foreach (q("SELECT * FROM cal_users WHERE role='driver'")->fetchAll() as $o) if (mb_strtolower(tc_label($o)) === mb_strtolower($nn)) tm_back($here, 'err', 'Un chauffeur porte déjà ce nom.');
                    $col = strtoupper((string)($_POST['color'] ?? tm_free_color()));
                    if (!in_array($col, TC_PALETTE, true)) $col = tm_free_color();
                    if (q('SELECT who FROM cal_colors WHERE color=? AND who<>?', [$col, $nn])->fetch()) tm_back($here, 'err', 'Cette couleur est déjà prise.');
                    if ($un === '') $un = 'drv-' . bin2hex(random_bytes(4));
                }
                $hash = $needLogin ? pw_hash($pw) : '';
                $em = mb_substr(trim((string)($_POST['email'] ?? '')), 0, 120); $ph = trim(preg_replace('/[^\d+ ]/', '', mb_substr((string)($_POST['phone'] ?? ''), 0, 30)));
                if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) tm_back($here, 'err', 'E-mail invalide.');
                q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at) VALUES (?,?,?,?,?,?,?,?,?)', [$un, $nn, $hash, $cals, $level, $tk, $role, $scope, $now]);
                $id = (int)q('SELECT id FROM cal_users WHERE username=?', [$un])->fetch()['id']; $tbl = 'cal_users'; $dest = '/users/c/' . $id;
                q('UPDATE cal_users SET email=?, phone=? WHERE id=?', [$em, $ph, $id]);
                if ($chief) { veh_schema(); q('UPDATE cal_users SET fleet=1 WHERE id=?', [$id]); audit('cal_user_fleet', $u, 'user', 'cal:' . $un, 'on'); }
                if ($g === 'driver') { tc_colors([$nn]); q('UPDATE cal_colors SET color=? WHERE who=?', [$col, $nn]); }
                audit('cal_user_cree', $u, 'user', 'cal:' . $un, $g);
            }
            /* avant de dire « créé » : le serveur vérifie que cette personne entre vraiment, avec cet identifiant et cette clé, là où son rôle l'amène. Sinon rien n'est gardé. */
            if ($needLogin && ($why = tm_can_enter($un, $pw, $g))) {
                q('DELETE FROM users WHERE username=? AND created_at=?', [$un, $now]); q('DELETE FROM cal_users WHERE username IN (?,?) AND created_at=?', [$un, $un . '.app', $now]);
                audit('user_cree_echec', $u, 'user', $un, $g . ' : ' . $why);
                tm_back($here, 'err', 'Le compte n\'a pas été créé : la vérification de connexion a échoué (' . $why . '). Rien n\'a été enregistré ; réessayez ou changez d\'identifiant.');
            }
            $msg = $nn . ' a été ajouté(e).' . (!empty($freed) ? ' L\'ancien compte inactif qui portait cet identifiant a été archivé.' : '');
            if ($photoFile && ($photoFile['error'] ?? 4) !== UPLOAD_ERR_NO_FILE) { $e = tm_set_photo($tbl, $id, $photoFile); if ($e) $msg .= ' Photo non enregistrée : ' . $e; }
            tm_back($dest, 'ok', $msg);
        }
        if (!in_array($g, TM_ADD, true)) {
            $cards = ''; foreach (TM_ADD as $k) { $v = TM_NEW[$k]; $cards .= '<a class="sv-tm-role-card" href="/users/new?role=' . $k . '"><b>' . h($v) . '</b><span>' . h($k === 'fleet' ? TM_FLEET_DESC : TM_GROUPS[$k][1]) . '</span></a>'; }
            tm_page($u, 'Ajouter une personne', '<p class="hint">Quel est son rôle ? Le formulaire s\'adapte au choix.</p><div class="sv-tm-roles">' . $cards . '</div>', '1');
        }
        $gf = $g; if ($chief) $g = 'driver';
        $f = '<form method="post" enctype="multipart/form-data" class="sv-tm-f" data-create>' . tm_hidden('create', ['role' => $gf]) . '<label class="sv-f"><span>Nom affiché</span><input name="name" maxlength="80" required autofocus value="' . h(mb_substr(trim((string)($_GET['name'] ?? '')), 0, 80)) . '"></label>'
           . '<label class="sv-f"><span>Photo (facultatif)</span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>';
        if ($g === 'driver') $f .= tm_field('Couleur dans le calendrier', tm_palette(tm_free_color()), 'Chaque chauffeur a sa propre couleur : celles déjà prises sont grisées.');
        $f .= tm_role_fields($g, null);
        $f .= '<h2 class="sv-tm-h2">' . ($g === 'driver' ? 'Connexion au calendrier et à l\'application (facultatif)' : 'Connexion') . '</h2>'
           . ($g === 'gestion' && in_array('gestion', NO_2FA_ROLES, true) ? '<p class="hint">Le même identifiant et le même mot de passe ouvrent l\'administration et l\'application, sans code supplémentaire.</p>' : (in_array($g, ['admin', 'gestion', 'support'], true) ? '<p class="hint">À sa première connexion à l\'administration, la personne enregistre un code à 6 chiffres dans une application d\'authentification : prévoyez son téléphone. La même clé ouvre aussi l\'application' . ($g === 'gestion' ? '.' : ' seulement si son rôle y a un accès.') . '</p>' : ''))
           . ($g === 'driver' && !$chief ? '<p class="hint">Laissez vide : le chauffeur apparaît dans la liste mais ne se connecte pas. Avec un accès, il voit ses services dans l\'application (calendar.saborvoyage.com/app) et reçoit les avis sur son téléphone.</p>' : '')
           . field('Utilisateur', 'username', 'text', 'autocapitalize="none" autocomplete="off"' . ($g === 'driver' && !$chief ? '' : ' required'))
           . field('Mot de passe (généré pour vous, modifiable) : il s\'affichera une fois après l\'ajout', 'password', 'text', 'autocomplete="off" autocapitalize="none" spellcheck="false" minlength="10" style="font-family:ui-monospace,Menlo,monospace;letter-spacing:.04em"' . ($g === 'driver' && !$chief ? '' : ' required'), pw_gen())
           . '<p class="sv-err" data-create-msg hidden></p><button class="sv-btn">Ajouter</button></form>';
        tm_page($u, h(TM_NEW[$gf]), '<p class="hint">' . h($chief ? TM_FLEET_DESC : TM_GROUPS[$g][1]) . '</p>' . $f, '1');
    }

    /* ===== Ensemble ===== */
    if ($path === '/users/roles' && !$rcp && $post && $do === 'pxr') {   // interrupteurs « Prix modifiables » : propriétaire seulement
        $rk = (string)($_POST['role'] ?? ''); $sv = (string)($_POST['svc'] ?? ''); $on = ($_POST['on'] ?? '') === '1';
        if (($u['role'] ?? '') !== 'owner' || !isset(PXR_DEFAULT[$rk]) || !isset(PXR_SVC[$sv])) { http_response_code(403); tm_page($u, 'Accès refusé', '<p>Seul un propriétaire règle les prix modifiables.</p><p><a href="/users/roles">Retour</a></p>'); }
        $l = array_values(array_diff(pxr_list($rk), [$sv])); if ($on) $l[] = $sv;
        nt_meta_set('pxr_' . $rk, json_encode(array_values(array_intersect(array_keys(PXR_SVC), $l))));
        audit('role_prix', $u, 'role', $rk, PXR_SVC[$sv] . ($on ? ' : allumé' : ' : éteint'));
        if (function_exists('app_rev_bump')) app_rev_bump();
        header('Location: /users/roles#r-' . $rk, true, 303); exit;
    }
    if ($path === '/users/roles' && !$rcp) tm_roles_page($u);
    if ($path !== '/users') { http_response_code(404); shell($u, '', 'Introuvable', '<h1>Page introuvable</h1>'); }
    $buckets = array_fill_keys(array_keys(TM_GROUPS), []);
    foreach (q('SELECT * FROM users ORDER BY id')->fetchAll() as $r) $buckets[tm_group('a', $r)][] = ['a', $r];
    foreach (q("SELECT * FROM cal_users WHERE removed_at='' ORDER BY name, id")->fetchAll() as $r) $buckets[tm_group('c', $r)][] = ['c', $r];
    ensure_app_schema();
    $push = []; foreach (q('SELECT user_id, COUNT(*) c FROM app_push GROUP BY user_id')->fetchAll() as $pr) $push[(int)$pr['user_id']] = (int)$pr['c'];
    $drv = tc_drivers(); $dcol = array_column($drv, 'color', 'name');
    $legacy = array_values(array_filter($drv, fn($d) => $d['legacy']));
    $out = '';
    foreach (TM_GROUPS as $g => [$title, $desc]) {
        if ($rcp && !in_array($g, ['driver', 'fleet'], true)) continue;
        $cards = '';
        foreach ($buckets[$g] as [$t, $r]) {
            $name = trim((string)$r['name']) !== '' ? (string)$r['name'] : (string)$r['username'];
            $chips = '';
            if ($g === 'support') { $sc = sup_scope($r); $chips = $sc === null ? '<span class="sv-tm-b">Tout lire</span>' : (count($sc) ? implode('', array_map(fn($k) => '<span class="sv-tm-b">' . h(SUP_SECTIONS[$k]) . '</span>', array_slice($sc, 0, 3))) . (count($sc) > 3 ? '<span class="sv-tm-b">+' . (count($sc) - 3) . '</span>' : '') : '<span class="sv-tm-b">Aucune section</span>'); }
            elseif ($g === 'coord') { foreach (tc_user_cals($r) as $k) $chips .= '<span class="sv-tm-b">' . h(TC_CALS[$k]) . '</span>'; if (!empty($r['tasks'])) $chips .= '<span class="sv-tm-b on">Tâches</span>'; if (tc_can_edit($r)) $chips .= '<span class="sv-tm-b on">Attribue</span>'; }
            elseif ($g === 'stays' || $g === 'tours') { $n = tm_scope_names($r, $g); $chips = $n ? implode('', array_map(fn($x) => '<span class="sv-tm-b">' . h($x) . '</span>', array_slice($n, 0, 2))) . (count($n) > 2 ? '<span class="sv-tm-b">+' . (count($n) - 2) . '</span>' : '') : '<span class="sv-tm-b">Aucun élément</span>'; }
            elseif ($g === 'boss') $chips = '<span class="sv-tm-b on">Alertes</span>' . (!empty($r['phone']) ? '<span class="sv-tm-b">' . h($r['phone']) . '</span>' : '') . ($push[(int)$r['id']] ?? 0 ? '<span class="sv-tm-b on">Notifications actives</span>' : '<span class="sv-tm-b">Notifications : à activer</span>');
            elseif ($g === 'driver' || $g === 'fleet') $chips = (($r['pw_req'] ?? '') !== '' ? '<span class="sv-tm-b on">Mot de passe demandé</span>' : '') . ($r['pass_hash'] === '' ? '<span class="sv-tm-b">Sans connexion</span>' : '<span class="sv-tm-b on">Accès application</span>' . ($push[(int)$r['id']] ?? 0 ? '<span class="sv-tm-b on">Notifications actives</span>' : '<span class="sv-tm-b">Notifications : à activer</span>')) . (empty($r['phone']) ? '<span class="sv-tm-b">Sans téléphone</span>' : '');
            $col = $g === 'driver' || $g === 'fleet' ? ($dcol[$name] ?? '') : '';
            $cards .= '<a class="sv-tm-c' . ($r['active'] ? '' : ' off') . '" href="/users/' . $t . '/' . (int)$r['id'] . '">' . tm_avatar((string)$r['photo'], $name, 44, $col)
              . '<span class="sv-tm-ci"><b>' . h($name) . '</b>' . ($r['active'] ? '' : '<em>Désactivé</em>') . '<span class="sv-tm-bs">' . $chips . '</span></span><span class="sv-tm-go" aria-hidden="true"></span></a>';
        }
        if ($g === 'driver') foreach ($legacy as $d) $cards .= '<a class="sv-tm-c legacy" href="/users/new?role=driver&amp;name=' . h(rawurlencode($d['name'])) . '"><span class="sv-tm-av sv-dot" style="--s:44px;--c:' . h($d['color']) . '"><i>' . tm_initial($d['name']) . '</i></span><span class="sv-tm-ci"><b>' . h($d['name']) . '</b><span class="sv-tm-bs"><span class="sv-tm-b">Ancien nom, sans fiche</span></span></span><span class="sv-tm-go" aria-hidden="true"></span></a>';
        $n = count($buckets[$g]) + ($g === 'driver' ? count($legacy) : 0);
        $out .= '<section class="sv-tm-g' . ($cards === '' ? ' empty' : '') . '"><header><div><h2><a class="sv-tm-rl" href="/users/roles#r-' . h($g) . '">' . h($title) . '</a>' . ($n ? ' <span class="sv-tm-n">' . $n . '</span>' : '') . '</h2><p>' . h($desc) . '</p></div><a class="sv-tm-add" href="/users/new?role=' . $g . '">+ Ajouter</a></header>'
              . ($cards !== '' ? '<div class="sv-tm-grid">' . $cards . '</div>' : '') . '</section>';
    }
    if ($rcp) tm_page($u, 'Chauffeurs', '<p class="hint">Créez, modifiez ou retirez les chauffeurs. Leur position en direct se voit dans l\'application (onglet Chauffeurs).</p>' . $out);
    $tick = (int)(nt_meta_get('app_tick') ?? 0);
    $dl = (string)(nt_meta_get('app_dl_url') ?? ''); $dl = $dl !== '' ? $dl : APP_PLAY_URL;
    $appBox = '<section class="sv-tm-app"><div class="sv-tm-qr">' . qr_svg($dl, 132) . '<div><h2>Application de l\'équipe</h2><p>Chaque personne l\'installe depuis Google Play avec son compte Google, une fois son e-mail ajouté comme testeur dans Play Console. Il lui faut aussi son compte Équipe.</p><p><b style="word-break:break-all">' . h($dl) . '</b></p><p><a class="sv-tm-pill pri" href="' . h($dl) . '" target="_blank" rel="noopener">Ouvrir le lien</a> <button type="button" class="sv-tm-pill" onclick="navigator.clipboard&&navigator.clipboard.writeText(this.dataset.u).then(()=>{this.textContent=\'Copié\'})" data-u="' . h($dl) . '">Copier le lien</button></p></div></div>'
      . '<details class="sv-tm-cron"><summary>Changer le lien</summary><form method="post" action="/users"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="applink"><p><input name="link" type="url" inputmode="url" maxlength="300" placeholder="https://play.google.com/…" value="' . h($dl === APP_PLAY_URL ? '' : $dl) . '" style="width:100%;max-width:520px"></p><p><button class="sv-tm-pill pri">Enregistrer</button> <small>Vide : le lien de la prueba interne.</small></p></form></details>'
      . '<details class="sv-tm-cron"><summary>Alertes même application fermée</summary><p>Pour les avis 1 h avant et les alertes de retard, créez UNE fois ce Cron dans Hostinger (hPanel > Avancé > Tâches Cron), toutes les 5 minutes : <code>wget -q -O /dev/null "' . h(app_cron_url()) . '"</code></p><p>Dernier passage : <b>' . ($tick ? h(gmdate('Y-m-d H:i', $tick)) . ' UTC' : 'jamais') . '</b></p></details></section>';
    tm_page($u, 'Équipe', '<div class="sv-tm-top"><p>Chaque personne a un rôle ; le serveur fait respecter ce qu\'elle voit.</p><span><a class="sv-tm-pill" href="/users/roles">Qui voit quoi</a><a class="sv-tm-pill pri" href="/users/new">+ Ajouter une personne</a></span></div>' . $out . $appBox);
}
