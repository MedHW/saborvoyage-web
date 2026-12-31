<?php
declare(strict_types=1);
/* Admin: codigos promocionales (un solo uso, o ilimitados para colaboradores con comision). Campanas (que descuento, a quien, hasta cuando) y listas de destinatarios
   (automaticas a partir de los clientes de la web, o manuales). Ver, para las reglas de fiabilidad, src/promo.php. */

function pr_redirect(string $to, ?string $ok = null, ?string $err = null): never { rs_flash($ok, $err); header('Location: ' . $to); exit; }
function pr_state(array $c, array $camp): array {
    if ($c['status'] === 'redeemed') return ['paid', 'Utilisé'];
    if ($c['status'] === 'void') return ['cancelled', 'Annulé'];
    if (!(int)$camp['active']) return ['expired', 'Campagne arrêtée'];
    if ($camp['expires_on'] !== '' && $camp['expires_on'] < today_ma()) return ['expired', 'Expiré'];
    if ((int)($camp['unlimited'] ?? 0)) return ['due', 'Illimité'];
    if ($c['status'] === 'held' && ($c['held_until'] ?? '') > now_utc()) return ['pending', 'Paiement en cours'];
    return ['due', 'Disponible'];
}
const PR_TABS = ['' => 'Tous', 'free' => 'Disponibles', 'used' => 'Utilisés', 'void' => 'Annulés'];
function pr_status_sql(string $st): string {
    return match ($st) { 'used' => " AND status='redeemed'", 'free' => " AND status IN ('issued','held')", 'void' => " AND status='void'", default => '' };
}
/** Una fila de codigo: estado, destinatario, y si se uso: cuando, quien y la compra (importe, remise, enlace a la reserva). */
function pr_row(array $c, array $camp, bool $edit, string $self): string {
    [$k, $lbl] = pr_state($c, $camp);
    $acts = '';
    if ($edit && in_array($c['status'], ['issued', 'held'], true)) {
        if (false && $c['email'] !== '') $acts .= pr_form($self, '<input type="hidden" name="do" value="send"><input type="hidden" name="cid" value="' . $c['id'] . '"><button class="sv-txt">' . ($c['emailed_at'] ? 'Renvoyer' : 'Envoyer') . '</button>');
        $acts .= pr_form($self, '<input type="hidden" name="do" value="void"><input type="hidden" name="cid" value="' . $c['id'] . '"><button class="sv-txt x">Annuler</button>', 'Annuler ce code ? Il ne fonctionnera plus.');
    }
    if ($edit && ((int)($camp['unlimited'] ?? 0) ? $c['status'] !== 'void' : $c['status'] === 'issued'))
        $acts .= '<details class="pr-ren"><summary class="sv-txt">Renommer</summary>' . pr_form($self, '<input type="hidden" name="do" value="rename"><input type="hidden" name="cid" value="' . $c['id'] . '"><input name="newcode" maxlength="20" required autocapitalize="characters" autocomplete="off" spellcheck="false" placeholder="SABOR20" aria-label="Nouveau code"><button class="sv-btn ghost">Enregistrer</button>') . '</details>';
    $use = '';
    if ((int)($camp['unlimited'] ?? 0)) {
        $x = q("SELECT COUNT(*) n, COALESCE(SUM(total_c),0) s FROM bookings WHERE status='paid' AND promo_code=? AND " . SV_SQL_REAL, [$c['code']])->fetch();
        $use = '<div class="pr-use"><b>' . (int)$x['n'] . ' réservation' . ((int)$x['n'] > 1 ? 's' : '') . ' payée' . ((int)$x['n'] > 1 ? 's' : '') . '</b>' . ((int)$x['n'] ? '<span>Total ' . h(rs_mad((int)$x['s'])) . '</span>' : '') . '</div>';
    } elseif ($c['status'] === 'redeemed') {
        $b = $c['redeemed_ref'] !== '' ? q('SELECT ref, customer_name, email, total_c, promo_c, status, item_label, kind FROM bookings WHERE ref=?', [$c['redeemed_ref']])->fetch() : null;
        $use = '<div class="pr-use"><b>Utilisé le ' . h(rs_dt($c['redeemed_at'])) . '</b>';
        if ($b) $use .= '<span>Par ' . h($b['customer_name']) . ' · ' . h($b['email']) . '</span><span>' . h(B_KIND[$b['kind']] ?? $b['kind']) . ' : ' . h($b['item_label']) . '</span>'
          . '<span>Total payé ' . h(rs_mad((int)$b['total_c'])) . ' · remise <b>−' . h(rs_mad((int)$b['promo_c'])) . '</b>' . (in_array($b['status'], ['cancelled', 'refunded'], true) ? ' · réservation ' . h(mb_strtolower(B_STATUS[$b['status']])) : '') . '</span>'
          . '<a href="/reservations/' . h($b['ref']) . '">Voir la réservation ' . h($b['ref']) . ' →</a>';
        else $use .= '<span>Réservation introuvable (' . h($c['redeemed_ref']) . ')</span>';
        $use .= '</div>';
    }
    return '<li class="pr-code"><div><code>' . h(promo_show($c['code'])) . '</code> <span class="bd bd-' . h($k) . '">' . h($lbl) . '</span>' . (isset($c['camp_name']) ? ' <a class="pr-cn" href="/promos/c/' . (int)$c['campaign_id'] . '">' . h($c['camp_name']) . '</a>' : '') . '</div>'
      . '<small>' . ($c['email'] !== '' ? h(trim($c['name'] . ' · ' . $c['email'], ' ·')) : ((int)($camp['unlimited'] ?? 0) ? 'Code illimité à donner' : 'Code à distribuer')) . ($c['emailed_at'] ? ' · envoyé le ' . h(rs_dt($c['emailed_at'])) : '') . '</small>'
      . $use . ($acts ? '<div class="acts">' . $acts . '</div>' : '') . '</li>';
}
function pr_offer(array $c): string {
    return $c['type'] === 'pct' ? (int)$c['value'] . ' %' : rs_mad((int)$c['value']);
}
function pr_scope(string $s): string {
    $k = array_values(array_filter(explode(',', $s)));
    return count($k) >= count(PROMO_SCOPES) ? 'Tous les services' : implode(' · ', array_map(fn($x) => PROMO_SCOPES[$x] ?? $x, $k));
}
function pr_counts(int $camp): array {
    $o = ['issued' => 0, 'held' => 0, 'redeemed' => 0, 'void' => 0, 'all' => 0, 'mailed' => 0];
    foreach (q('SELECT status, COUNT(*) n, SUM(CASE WHEN emailed_at IS NULL THEN 0 ELSE 1 END) m FROM promo_codes WHERE campaign_id=? GROUP BY status', [$camp])->fetchAll() as $r) {
        $o[$r['status']] = (int)$r['n']; $o['all'] += (int)$r['n']; $o['mailed'] += (int)$r['m'];
    }
    return $o;
}
function pr_flash_html(): string {
    $f = rs_flash_take();
    return ($f['err'] ? '<p class="rs-note bad">' . h($f['err']) . '</p>' : '') . ($f['ok'] ? '<p class="rs-note ok">' . h($f['ok']) . '</p>' : '');
}
/** Comision en % (0 a 50, hasta 2 decimales) -> centesimas de %; null si no vale. */
function pr_parse_comm($v): ?int {
    $v = trim(str_replace(',', '.', (string)$v)); if ($v === '') return 0;
    if (!is_numeric($v) || (float)$v < 0 || (float)$v > 50) return null;
    return (int)round((float)$v * 100);
}
/** Frases (cada una en su propio elemento, para poder traducirlas) que resumen las reglas de una campana. */
function pr_usage_html(array $c): string {
    $l = [];
    if ((int)$c['unlimited']) $l[] = 'Code illimité : il peut servir autant de fois que vous voulez.';
    else $l[] = (int)$c['bind'] ? 'Un code ne peut servir qu\'une seule fois, et seulement avec l\'e-mail de son destinataire.' : 'Un code ne peut servir qu\'une seule fois, par n\'importe quel client.';
    if ((int)$c['full_only']) $l[] = 'Valable seulement si le client paie la totalité maintenant.';
    if ($c['partner'] !== '') $l[] = 'Collaborateur : ' . $c['partner'] . ((int)$c['comm_bp'] ? ' · commission ' . promo_comm_text((int)$c['comm_bp']) : '');
    return implode('', array_map(fn($x) => '<span class="pr-s">' . h($x) . '</span>', $l));
}
function pr_csrf_ok(): bool { return csrf_ok($_POST['csrf'] ?? null); }
function pr_form(string $action, string $inner, string $confirm = ''): string {
    return '<form method="post" action="' . h($action) . '" class="inl"' . ($confirm !== '' ? ' data-c="' . h($confirm) . '"' : '') . '><input type="hidden" name="csrf" value="' . h(csrf()) . '">' . $inner . '</form>';
}

/** Mover a la papelera, restaurar o borrar del todo : solo propietario y gestores (la recepcion puede editar, pero no suprimir). */
function pr_boss(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'manager'], true); }
function pr_trash_count(): int { return (int)q('SELECT COUNT(*) c FROM promo_campaigns WHERE trashed_at IS NOT NULL')->fetch()['c']; }

/** Papelera de campañas. */
function promo_trash(array $u): never {
    $rows = '';
    foreach (q('SELECT * FROM promo_campaigns WHERE trashed_at IS NOT NULL ORDER BY trashed_at DESC, id DESC')->fetchAll() as $c) {
        $n = pr_counts((int)$c['id']);
        $rows .= '<li class="pr-c"><a href="/promos/c/' . $c['id'] . '"><div class="pr-top"><b>' . h($c['name']) . '</b><span class="pr-off">−' . h(pr_offer($c)) . '</span></div>'
          . '<small>' . h(pr_scope($c['scope'])) . ' · supprimée le ' . h(rs_d(substr((string)$c['trashed_at'], 0, 10))) . '</small>'
          . '<div class="pr-n"><span><b>' . $n['all'] . '</b> codes</span><span><b>' . $n['redeemed'] . '</b> utilisés</span></div></a></li>';
    }
    shell($u, 'promos', 'Corbeille', '<div class="rs"><p class="pr-back"><a href="/promos">← Codes promo</a></p><header class="rs-h"><h1>Corbeille</h1><p>Les codes de ces campagnes ne fonctionnent plus. Ouvrez une campagne pour la restaurer ou la supprimer définitivement.</p></header>'
      . pr_flash_html() . ($rows ? '<ul class="pr-l">' . $rows . '</ul>' : '<div class="rs-empty"><b>La corbeille est vide</b><span>Les campagnes supprimées arrivent ici.</span></div>') . '</div>');
}

function promo_route(array $u, string $path, string $method): never {
    promo_ensure();
    $edit = can_edit($u);
    if ($method === 'POST' && (!$edit || !pr_csrf_ok())) pr_redirect($path, null, $edit ? 'Session expirée : rechargez la page et recommencez.' : 'Votre rôle ne permet pas de modifier.');
    if (preg_match('#^/promos/c/(\d+)(\.csv)?$#', $path, $m)) promo_campaign($u, (int)$m[1], !empty($m[2]), $method);
    if ($path === '/promos/codes') promo_all($u);
    if ($path === '/promos/corbeille') promo_trash($u);
    if (preg_match('#^/promos/l/(\d+)$#', $path, $m)) promo_list($u, (int)$m[1], $method);
    if ($path !== '/promos') { http_response_code(404); shell($u, 'promos', 'Introuvable', '<h1>Page introuvable</h1>'); }
    if ($method === 'POST') promo_home_post($u);
    promo_home($u);
}

/* ---------- Inicio: campanas y listas ---------- */
function promo_home_post(array $u): never {
    $a = (string)($_POST['do'] ?? '');
    if ($a === 'new_camp') {
        $name = s_clean($_POST['name'] ?? '', 100); $type = ($_POST['type'] ?? '') === 'fixed' ? 'fixed' : 'pct';
        $val = (float)str_replace(',', '.', (string)($_POST['value'] ?? '0'));
        $scope = array_values(array_intersect(array_keys(PROMO_SCOPES), (array)($_POST['scope'] ?? [])));
        $exp = (string)($_POST['expires_on'] ?? ''); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $exp)) $exp = '';
        $dest = 'anon'; $list = 0; $count = (int)($_POST['count'] ?? 0);
        $unl = ($_POST['usage'] ?? '') === 'unlimited'; $full = !empty($_POST['full_only']); $partner = s_clean($_POST['partner'] ?? '', 80); $pmail = amb_clean_email($_POST['partner_email'] ?? '');
        $comm = pr_parse_comm($_POST['comm'] ?? ''); $custom = promo_norm($_POST['custom'] ?? '');
        $err = '';
        if ($name === '') $err = 'Donnez un nom à la campagne.';
        elseif ($type === 'pct' && ($val < 1 || $val > 100 || $val != floor($val))) $err = 'Le pourcentage doit être un nombre entier entre 1 et 100.';
        elseif ($type === 'fixed' && ($val < 1 || $val > 100000)) $err = 'Indiquez un montant en dirhams (par exemple 100).';
        elseif (!$scope) $err = 'Choisissez pour quel service est ce code : un, plusieurs, ou tous.';
        elseif ($exp !== '' && $exp < today_ma()) $err = 'La date de fin est déjà passée.';
        elseif ($comm === null) $err = 'La commission doit être un pourcentage entre 0 et 50.';
        elseif ($comm > 0 && $partner === '') $err = 'Indiquez le nom du collaborateur qui touche la commission.';
        elseif ($pmail === null) $err = 'Adresse e-mail du collaborateur invalide.';
        elseif ($pmail !== '' && $partner === '') $err = 'Indiquez le nom du collaborateur qui reçoit les avis.';
        elseif ($custom !== '' && ($e2 = promo_custom_error($custom)) !== '') $err = $e2;
        $L = null;
        if (!$err && $dest === 'list') { $L = q('SELECT * FROM promo_lists WHERE id=?', [$list])->fetch(); if (!$L) $err = 'Choisissez une liste (ou des codes sans destinataire).'; }
        if (!$err && $dest !== 'list' && !$unl && $custom === '' && ($count < 1 || $count > 500)) $err = 'Nombre de codes : entre 1 et 500.';
        if ($err) pr_redirect('/promos', null, $err);
        q('INSERT INTO promo_campaigns (name,list_id,type,value,scope,expires_on,active,bind,unlimited,full_only,partner,partner_email,comm_bp,created_at,created_by) VALUES (?,?,?,?,?,?,1,?,?,?,?,?,?,?,?)',
          [$name, $L ? (int)$L['id'] : 0, $type, $type === 'pct' ? (int)$val : (int)round($val * 100), implode(',', $scope), $exp, !empty($_POST['bind']) && $L ? 1 : 0, $unl ? 1 : 0, $full ? 1 : 0, $partner, (string)$pmail, (int)$comm, now_utc(), $u['username']]);
        $id = (int)db()->lastInsertId(); $pmail = amb_sync_email($id, $partner, (string)$pmail, true);
        $camp = q('SELECT * FROM promo_campaigns WHERE id=?', [$id])->fetch();
        if ($L) $n = promo_generate_list($camp, $L);
        elseif ($unl || $custom !== '') {
            try { promo_issue($id, '', '', 'fr', $custom); $n = 1; }
            catch (BookingError $e) { q('DELETE FROM promo_campaigns WHERE id=?', [$id]); pr_redirect('/promos', null, 'Ce code existe déjà. Choisissez-en un autre.'); }
        } else { for ($i = 0; $i < $count; $i++) promo_issue($id, '', '', 'fr'); $n = $count; }
        audit('promo_campagne', $u, 'promo', (string)$id, $name . ' · ' . pr_offer($camp) . ' · ' . pr_scope($camp['scope']) . ' · ' . $n . ' code(s) générés' . ($unl ? ' · illimité' : '') . ($full ? ' · paiement total obligatoire' : '') . ($partner !== '' ? ' · collaborateur ' . $partner . ' (' . promo_comm_text((int)$comm) . ')' : '') . ($pmail !== '' ? ' · avis à ' . $pmail : '') . ($L ? ' pour la liste « ' . $L['name'] . ' »' : ''));
        pr_redirect('/promos/c/' . $id, $unl ? 'Code créé. Il peut servir un nombre illimité de fois.' : $n . ' code' . ($n > 1 ? 's' : '') . ' généré' . ($n > 1 ? 's' : '') . '. Chacun ne peut servir qu\'une seule fois.');
    }
    if ($a === 'pause') {
        $off = !empty($_POST['off']);
        nt_meta_set('promo_off', $off ? '1' : '0');
        audit('promo_pause', $u, 'promo', 'all', $off ? 'Tous les codes promo désactivés' : 'Codes promo réactivés');
        pr_redirect('/promos', $off ? 'Tous les codes promo sont désactivés. Aucun code ne fonctionne tant que vous ne les réactivez pas.' : 'Codes promo réactivés : chaque code est comme avant.');
    }
    if ($a === 'new_list') {
        $name = s_clean($_POST['name'] ?? '', 80); $auto = ($_POST['kind'] ?? '') === 'auto';
        if ($name === '') pr_redirect('/promos', null, 'Donnez un nom à la liste.');
        $rule = $auto ? json_encode(['min_n' => max(1, (int)($_POST['min_n'] ?? 1)), 'min_mad' => max(0, (int)($_POST['min_mad'] ?? 0)), 'kind' => isset(B_KIND[$_POST['skind'] ?? '']) ? $_POST['skind'] : ''], JSON_UNESCAPED_UNICODE) : '';
        q('INSERT INTO promo_lists (name,kind,rule,created_at) VALUES (?,?,?,?)', [$name, $auto ? 'auto' : 'manual', $rule, now_utc()]);
        $id = (int)db()->lastInsertId();
        audit('promo_liste', $u, 'promo', 'L' . $id, 'Liste « ' . $name . ' » créée (' . ($auto ? 'depuis les clients du site' : 'manuelle') . ')');
        pr_redirect('/promos/l/' . $id, 'Liste créée.');
    }
    pr_redirect('/promos');
}
function promo_home(array $u): never {
    $edit = can_edit($u);
    $camps = ''; $groups = []; $cat = (string)($_GET['cat'] ?? '');
    if ($cat !== '' && !isset(PROMO_SCOPES[$cat])) $cat = '';
    foreach (q('SELECT * FROM promo_campaigns WHERE trashed_at IS NULL ORDER BY id DESC')->fetchAll() as $c) {
        $n = pr_counts((int)$c['id']);
        $over = $c['expires_on'] !== '' && $c['expires_on'] < today_ma();
        $sk = array_values(array_intersect(array_keys(PROMO_SCOPES), explode(',', (string)$c['scope'])));
        if ($cat !== '' && !in_array($cat, $sk, true)) continue;
        $gk = implode(',', $sk);
        $groups[$gk] = ($groups[$gk] ?? '') . '<li class="pr-c"><a href="/promos/c/' . $c['id'] . '"><div class="pr-top"><b>' . h($c['name']) . '</b><span class="pr-off">−' . h(pr_offer($c)) . '</span></div>'
          . '<small>' . h(pr_scope($c['scope'])) . ($c['expires_on'] !== '' ? ' · jusqu\'au ' . h(rs_d($c['expires_on'])) : ' · sans date de fin') . '</small>'
          . ((int)$c['unlimited'] || $c['partner'] !== '' ? '<small>' . h(implode(' · ', array_filter([(int)$c['unlimited'] ? 'Code illimité' : '', $c['partner'], (int)$c['comm_bp'] ? 'commission ' . promo_comm_text((int)$c['comm_bp']) : '']))) . '</small>' : '')
          . '<div class="pr-n"><span><b>' . $n['issued'] . '</b> disponibles</span><span><b>' . $n['held'] . '</b> en cours</span><span><b>' . $n['redeemed'] . '</b> utilisés</span></div>'
          . (!(int)$c['active'] ? '<span class="bd bd-cancelled">Arrêtée</span>' : ($over ? '<span class="bd bd-expired">Terminée</span>' : '')) . '</a>'
          . (pr_boss($u) && $edit ? '<div class="acts">' . pr_form('/promos/c/' . (int)$c['id'], '<input type="hidden" name="do" value="trash"><button class="sv-txt x">Supprimer</button>', 'Mettre « ' . $c['name'] . ' » à la corbeille ? Ses codes cesseront de fonctionner. Vous pourrez la restaurer.') . '</div>' : '') . '</li>';
    }
    /* une section par combinaison de services : « Tous », puis chaque service seul, puis les mélanges */
    uksort($groups, function ($a, $b) { $ca = count(explode(',', $a)); $cb = count(explode(',', $b)); $fa = $ca === count(PROMO_SCOPES) ? 0 : ($ca === 1 ? 1 : 2); $fb = $cb === count(PROMO_SCOPES) ? 0 : ($cb === 1 ? 1 : 2); return [$fa, $a] <=> [$fb, $b]; });
    foreach ($groups as $gk => $li) $camps .= '<h3 class="pr-g">' . h(pr_scope($gk)) . '</h3><ul class="pr-l">' . $li . '</ul>';
    $tn = pr_trash_count();
    $chips = '<nav class="pr-f" aria-label="Filtrer par service"><a href="/promos"' . ($cat === '' ? ' class="on"' : '') . '>Tous</a>' . implode('', array_map(fn($k, $v) => '<a href="/promos?cat=' . $k . '"' . ($cat === $k ? ' class="on"' : '') . '>' . h($v) . '</a>', array_keys(PROMO_SCOPES), PROMO_SCOPES)) . ($edit && $tn ? '<a href="/promos/corbeille">Corbeille (' . $tn . ')</a>' : '') . '</nav>';
    $lists = '';
    foreach (q('SELECT * FROM promo_lists ORDER BY id DESC')->fetchAll() as $l) {
        $cnt = count(promo_members($l));
        $lists .= '<li class="pr-c"><a href="/promos/l/' . $l['id'] . '"><div class="pr-top"><b>' . h($l['name']) . '</b><span class="bd">' . ($l['kind'] === 'auto' ? 'Clients du site' : 'Liste manuelle') . '</span></div><small>' . $cnt . ' destinataire' . ($cnt > 1 ? 's' : '') . ($l['kind'] === 'auto' ? ' · mise à jour automatique' : '') . '</small></a></li>';
    }
    $ls = q('SELECT id, name FROM promo_lists ORDER BY name')->fetchAll();
    $opts = '<option value="">—</option>'; foreach ($ls as $l) $opts .= '<option value="' . $l['id'] . '">' . h($l['name']) . '</option>';
    $sc = '<label class="chk"><input type="checkbox" id="pr-all"> <b>Tous les services</b></label>'; foreach (PROMO_SCOPES as $k => $v) $sc .= '<label class="chk"><input type="checkbox" class="pr-sc" name="scope[]" value="' . $k . '"> ' . h($v) . '</label>';
    $sc .= '<script>(function(){var a=document.getElementById("pr-all"),s=document.querySelectorAll(".pr-sc");if(!a)return;a.onchange=function(){s.forEach(function(x){x.checked=a.checked})};s.forEach(function(x){x.onchange=function(){a.checked=[].every.call(s,function(y){return y.checked})}})})()</script>';
    $off = promo_paused();
    $pause = $edit ? '<div class="sv-card flat pr-pause">' . ($off ? '<p><b>Tous les codes sont désactivés.</b> Aucun client ne peut en utiliser, y compris les codes des ambassadeurs.</p>' : '<p>Désactivez tous les codes d\'un coup. Les réservations déjà faites ne changent pas.</p>')
      . pr_form('/promos', '<input type="hidden" name="do" value="pause"><input type="hidden" name="off" value="' . ($off ? '0' : '1') . '"><button class="sv-btn ' . ($off ? '' : 'ghost') . '">' . ($off ? 'Réactiver les codes promo' : 'Désactiver tous les codes promo') . '</button>',
          $off ? '' : 'Désactiver TOUS les codes promo, y compris ceux des ambassadeurs ? Vous pourrez les réactiver : chaque code reviendra comme avant.') . '</div>'
      : ($off ? '<p class="hint">Tous les codes promo sont désactivés.</p>' : '');
    $forms = $edit ? '<details class="sv-card flat pr-new"><summary class="sv-btn">Nouvelle campagne de codes</summary>'
      . '<form method="post" action="/promos"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="new_camp">'
      . field('Nom (pour vous)', 'name', 'text', 'required maxlength="100" placeholder="Ex. VIP Noël 2026"')
      . '<label class="sv-f"><span>Type de remise</span><select name="type"><option value="pct">Pourcentage (%)</option><option value="fixed">Montant fixe (MAD)</option></select></label>'
      . field('Valeur (20 = 20 % ou 20 MAD)', 'value', 'text', 'required inputmode="decimal" placeholder="20"')
      . '<fieldset class="sv-f"><span>Valable pour (obligatoire)</span><div class="pr-chk">' . $sc . '</div></fieldset>'
      . field('Valable jusqu\'au (facultatif)', 'expires_on', 'date')
      . '<label class="sv-f"><span>Usage</span><select name="usage"><option value="single">Un seul usage par code</option><option value="unlimited">Illimité (un code, autant de fois que l\'on veut)</option></select></label>'
      . field('Nombre de codes à générer (usage unique)', 'count', 'number', 'min="1" max="500" value="10"')
      . field('Code personnalisé (facultatif, 4 à 16 lettres ou chiffres)', 'custom', 'text', 'maxlength="20" autocapitalize="characters" autocomplete="off" spellcheck="false" placeholder="SABOR20"')
      . '<label class="chk"><input type="checkbox" name="full_only" value="1"> Valable seulement si le client paie la totalité maintenant (pas avec l\'acompte de 30 %)</label>'
      . field('Collaborateur (facultatif, pour suivre ses clients)', 'partner', 'text', 'maxlength="80" placeholder="Ex. Karim, guide"')
      . field('E-mail du collaborateur (il est prévenu des réservations, changements et annulations)', 'partner_email', 'email', 'maxlength="160" autocomplete="off"')
      . field('Commission du collaborateur, en % (facultatif)', 'comm', 'text', 'inputmode="decimal" placeholder="10"')
      . '<p class="hint">Le client paie toujours au moins 10 MAD. Un code à usage unique ne peut servir qu\'une fois, même si la réservation est annulée ensuite. Un code illimité sert à un collaborateur : chaque réservation payée avec ce code lui est attribuée. Avec un code personnalisé, un seul code est créé.</p>'
      . '<button class="sv-btn">Créer et générer les codes</button></form></details>' : '';
    $forms2 = $edit ? '<details class="sv-card flat pr-new"><summary class="sv-btn ghost">Nouvelle liste</summary>'
      . '<form method="post" action="/promos"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="new_list">'
      . field('Nom de la liste', 'name', 'text', 'required maxlength="80" placeholder="Ex. Clients VIP"')
      . '<label class="sv-f"><span>D\'où viennent les destinataires ?</span><select name="kind"><option value="manual">Liste manuelle (j\'ajoute nom + e-mail)</option><option value="auto">Clients du site (selon leurs réservations payées)</option></select></label>'
      . '<p class="hint">Pour « Clients du site », réglez les seuils ci-dessous. Pour une liste manuelle ils sont ignorés.</p>'
      . field('Au moins … réservations payées', 'min_n', 'number', 'min="1" value="1"') . field('Et au moins … MAD dépensés (0 = peu importe)', 'min_mad', 'number', 'min="0" value="0"')
      . '<label class="sv-f"><span>Service</span><select name="skind"><option value="">Tous</option>' . implode('', array_map(fn($k, $v) => '<option value="' . $k . '">' . h($v) . '</option>', array_keys(B_KIND), B_KIND)) . '</select></label>'
      . '<button class="sv-btn">Créer la liste</button></form></details>' : '';
    shell($u, 'promos', 'Codes promo', '<div class="rs"><header class="rs-h"><h1>Codes promotionnels</h1><p>Chaque code est unique, impossible à deviner et ne sert qu\'une seule fois. On crée une <b>campagne</b> (la remise, les services, la date de fin) et le site génère le nombre de codes voulu : vous les donnez à qui vous voulez.</p></header>'
      . pr_flash_html() . $pause . $forms
      . '<p><a class="sv-btn ghost" href="/promos/codes">Voir tous les codes et leur utilisation</a></p><h2 class="pr-h">Campagnes</h2>' . $chips . ($camps ?: '<div class="rs-empty"><b>Aucune campagne</b><span>' . ($cat !== '' ? 'Aucune campagne ne concerne ce service.' : 'Créez-en une pour générer vos premiers codes.') . '</span></div>')
      . '</div>' . rs_js());
}

/* ---------- Campana ---------- */
function promo_campaign(array $u, int $id, bool $csv, string $method): never {
    $camp = q('SELECT * FROM promo_campaigns WHERE id=?', [$id])->fetch();
    if (!$camp) { http_response_code(404); shell($u, 'promos', 'Introuvable', '<h1>Campagne introuvable</h1><p><a href="/promos">Retour</a></p>'); }
    $self = '/promos/c/' . $id; $edit = can_edit($u);
    $trashed = $camp['trashed_at'] !== null && $camp['trashed_at'] !== '';
    if ($trashed) $edit = false;   // a la papelera : solo se ve, se restaura o se borra
    if ($csv) {
        if (!$edit) { http_response_code(403); shell($u, 'promos', 'Accès refusé', '<h1>Accès refusé</h1><p>L\'export contient les codes et les e-mails : réservé au propriétaire et aux gestionnaires.</p>'); }
        if (isset($_GET['r'])) {
            audit('promo_export', $u, 'promo', (string)$id, 'Export CSV du rapport de « ' . $camp['name'] . ' »');
            header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="rapport-promo-' . $id . '.csv"'); header('Cache-Control: no-store');
            $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
            $safe = fn($v) => is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") ? "'" . $v : $v;
            fputcsv($o, ['Réservation', 'Payée le', 'Client', 'E-mail', 'Service', 'Détail', 'Code', 'Remise (MAD)', 'Total (MAD)', 'Commission (MAD)'], ';');
            [$rr] = promo_report($id, (int)$camp['comm_bp']);
            foreach ($rr as $x) fputcsv($o, array_map($safe, [$x['ref'], (string)$x['paid_at'], $x['customer_name'], $x['email'], B_KIND[$x['kind']] ?? $x['kind'], $x['item_label'], $x['promo_code'], number_format($x['promo_c'] / 100, 2, ',', ''), number_format($x['base_c'] / 100, 2, ',', ''), number_format($x['comm_c'] / 100, 2, ',', '')]), ';');
            exit;
        }
        audit('promo_export', $u, 'promo', (string)$id, 'Export CSV des codes de « ' . $camp['name'] . ' »');
        header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="codes-promo-' . $id . '.csv"'); header('Cache-Control: no-store');
        $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
        $safe = fn($v) => is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") ? "'" . $v : $v;
        fputcsv($o, ['Code', 'Nom', 'E-mail', 'Langue', 'État', 'Envoyé le', 'Utilisé le', 'Réservation', 'Remise', 'Valable pour', 'Jusqu\'au'], ';');
        foreach (q('SELECT * FROM promo_codes WHERE campaign_id=? ORDER BY id', [$id])->fetchAll() as $c)
            fputcsv($o, array_map($safe, [promo_show($c['code']), $c['name'], $c['email'], $c['lang'], pr_state($c, $camp)[1], (string)$c['emailed_at'], (string)$c['redeemed_at'], $c['redeemed_ref'], pr_offer($camp), pr_scope($camp['scope']), $camp['expires_on']]), ';');
        exit;
    }
    if ($method === 'POST') {
        $a = (string)($_POST['do'] ?? ''); $cid = (int)($_POST['cid'] ?? 0);
        $row = $cid ? q('SELECT * FROM promo_codes WHERE id=? AND campaign_id=?', [$cid, $id])->fetch() : null;
        if (in_array($a, ['trash', 'restore', 'purge'], true)) {
            // servidor : solo direccion (propietario o gestor), nunca solo ocultando el boton
            if (!pr_boss($u)) { audit('acces_refuse', $u, 'promo', (string)$id, 'Tentative de suppression de campagne sans droit'); pr_redirect($self, null, 'Seule la direction peut supprimer une campagne.'); }
            if ($a === 'trash' && !$trashed) {
                q('UPDATE promo_campaigns SET trashed_at=? WHERE id=?', [now_utc(), $id]);
                audit('promo_campagne_corbeille', $u, 'promo', (string)$id, 'Campagne « ' . $camp['name'] . ' » mise à la corbeille : ses codes ne fonctionnent plus');
                pr_redirect('/promos/corbeille', 'Campagne mise à la corbeille. Ses codes ne fonctionnent plus.');
            }
            if ($a === 'restore' && $trashed) {
                q('UPDATE promo_campaigns SET trashed_at=NULL WHERE id=?', [$id]);
                audit('promo_campagne_restauree', $u, 'promo', (string)$id, 'Campagne « ' . $camp['name'] . ' » restaurée');
                pr_redirect($self, 'Campagne restaurée.');
            }
            if ($a === 'purge' && $trashed) {
                if (trim((string)($_POST['confirm'] ?? '')) !== 'SUPPRIMER') pr_redirect($self, null, 'Tapez SUPPRIMER pour confirmer.');
                $sm = promo_purge_summary($id);
                promo_purge($id, (string)$u['username']);
                audit('promo_campagne_supprimee', $u, 'promo', (string)$id, 'Campagne « ' . $camp['name'] . ' » supprimée définitivement (' . $sm['codes'] . ' code(s) ; ' . $sm['n'] . ' réservation(s) payée(s) conservée(s))');
                pr_redirect('/promos/corbeille', 'Campagne supprimée définitivement. Les réservations, factures et commissions restent inchangées.');
            }
            pr_redirect($self);
        }
        if ($trashed) pr_redirect($self, null, 'Cette campagne est à la corbeille : restaurez-la pour la modifier.');
        if ($a === 'toggle') {
            q('UPDATE promo_campaigns SET active=? WHERE id=?', [(int)$camp['active'] ? 0 : 1, $id]);
            audit('promo_campagne_etat', $u, 'promo', (string)$id, (int)$camp['active'] ? 'Campagne arrêtée : plus aucun code ne fonctionne' : 'Campagne réactivée');
            pr_redirect($self, (int)$camp['active'] ? 'Campagne arrêtée : plus aucun de ses codes ne fonctionne.' : 'Campagne réactivée.');
        }
        if ($a === 'void' && $row) {
            $n = q("UPDATE promo_codes SET status='void' WHERE id=? AND status IN ('issued','held')", [$cid])->rowCount();
            if ($n) audit('promo_code_annule', $u, 'promo', promo_show($row['code']), 'Code annulé à la main');
            pr_redirect($self, $n ? 'Code annulé.' : null, $n ? null : 'Ce code a déjà été utilisé : on ne peut plus l\'annuler.');
        }
        if ($a === 'send' && $row) {
            if ($row['status'] !== 'issued' && $row['status'] !== 'held') pr_redirect($self, null, 'Ce code n\'est plus utilisable.');
            $ok = promo_send($row, $camp);
            audit($ok ? 'promo_envoye' : 'email_erreur', $u, 'promo', promo_show($row['code']), $ok ? 'Envoyé à ' . $row['email'] : 'Code promo : ' . mail_error());
            pr_redirect($self, $ok ? 'E-mail envoyé à ' . $row['email'] . '.' : null, $ok ? null : 'L\'e-mail n\'a pas pu être envoyé : ' . mail_error());
        }
        if ($a === 'send_all') {
            $ok = 0; $ko = 0;
            foreach (q("SELECT * FROM promo_codes WHERE campaign_id=? AND status='issued' AND email<>'' AND emailed_at IS NULL ORDER BY id", [$id])->fetchAll() as $r) { if (promo_send($r, $camp)) $ok++; else $ko++; }
            audit('promo_envoye', $u, 'promo', (string)$id, $ok . ' e-mail(s) envoyé(s)' . ($ko ? ', ' . $ko . ' échec(s)' : ''));
            pr_redirect($self, $ok ? $ok . ' e-mail' . ($ok > 1 ? 's' : '') . ' envoyé' . ($ok > 1 ? 's' : '') . '.' . ($ko ? " $ko n'ont pas pu partir." : '') : null, $ok ? null : ($ko ? 'Aucun e-mail n\'a pu partir : ' . mail_error() : 'Rien à envoyer : tous les destinataires ont déjà reçu leur code.'));
        }
        if ($a === 'more' && (int)$camp['list_id']) {
            $L = q('SELECT * FROM promo_lists WHERE id=?', [(int)$camp['list_id']])->fetch();
            $n = $L ? promo_generate_list($camp, $L) : 0;
            if ($n) audit('promo_codes_generes', $u, 'promo', (string)$id, $n . ' code(s) pour les nouveaux de la liste');
            pr_redirect($self, $n ? $n . ' nouveau' . ($n > 1 ? 'x' : '') . ' code' . ($n > 1 ? 's' : '') . ' généré' . ($n > 1 ? 's' : '') . '.' : 'Tous les membres de la liste ont déjà un code.');
        }
        if ($a === 'edit') {
            $name = s_clean($_POST['name'] ?? '', 100); $partner = s_clean($_POST['partner'] ?? '', 80); $pmail = amb_clean_email($_POST['partner_email'] ?? ''); $comm = pr_parse_comm($_POST['comm'] ?? '');
            $val = (float)str_replace(',', '.', (string)($_POST['value'] ?? '0')); $pct = $camp['type'] === 'pct';
            $exp = (string)($_POST['expires_on'] ?? ''); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $exp)) $exp = '';
            $err = '';
            if ($name === '') $err = 'Donnez un nom à la campagne.';
            elseif ($pct && ($val < 1 || $val > 100 || $val != floor($val))) $err = 'Le pourcentage doit être un nombre entier entre 1 et 100.';
            elseif (!$pct && ($val < 1 || $val > 100000)) $err = 'Indiquez un montant en dirhams (par exemple 100).';
            elseif ($comm === null) $err = 'La commission doit être un pourcentage entre 0 et 50.';
            elseif ($comm > 0 && $partner === '') $err = 'Indiquez le nom du collaborateur qui touche la commission.';
            elseif ($pmail === null) $err = 'Adresse e-mail du collaborateur invalide.';
            elseif ($pmail !== '' && $partner === '') $err = 'Indiquez le nom du collaborateur qui reçoit les avis.';
            if ($err) pr_redirect($self, null, $err);
            $nv = $pct ? (int)$val : (int)round($val * 100); $full = !empty($_POST['full_only']) ? 1 : 0;
            q('UPDATE promo_campaigns SET name=?, partner=?, partner_email=?, comm_bp=?, value=?, expires_on=?, full_only=? WHERE id=?', [$name, $partner, (string)$pmail, (int)$comm, $nv, $exp, $full, $id]);
            // autre collaborateur mais adresse laissée telle quelle : c'est celle de l'ancien ; on prend la sienne si elle est connue
            $moved = $partner !== (string)$camp['partner']; $old = (string)$camp['partner_email'];
            $pmail = amb_sync_email($id, $partner, $moved && $pmail === $old ? '' : (string)$pmail, $moved);
            if ($moved && $pmail === '' && $old !== '' && !empty($_POST['partner_email'])) $pmail = amb_sync_email($id, $partner, $old, false);   // simple correction du nom
            audit('promo_campagne_etat', $u, 'promo', (string)$id, 'Campagne modifiée : remise ' . ($pct ? $nv . ' %' : money($nv)) . ', commission ' . promo_comm_text((int)$comm) . ($partner !== '' ? ' (' . $partner . ')' : '') . ($pmail !== (string)($camp['partner_email'] ?? '') ? ', avis à ' . ($pmail !== '' ? $pmail : 'personne') : '') . ($full ? ', paiement total obligatoire' : '') . ($exp !== '' ? ', jusqu\'au ' . $exp : ', sans date de fin'));
            pr_redirect($self, 'Modifications enregistrées. Elles comptent pour les prochaines réservations.');
        }
        if ($a === 'rename' && $row) {
            $new = promo_norm($_POST['newcode'] ?? ''); $unl = (int)$camp['unlimited'];
            if (!$unl && $row['status'] !== 'issued') pr_redirect($self, null, 'Seul un code encore libre peut être renommé.');
            if ($row['status'] === 'void') pr_redirect($self, null, 'Ce code est annulé.');
            if ($unl && (int)q("SELECT COUNT(*) c FROM bookings WHERE status='pending' AND promo_code=?", [$row['code']])->fetch()['c']) pr_redirect($self, null, 'Un client est en train de payer avec ce code : réessayez dans quelques minutes.');
            if ($new === $row['code']) pr_redirect($self);
            $e2 = promo_custom_error($new, (int)$row['id']); if ($e2 !== '') pr_redirect($self, null, $e2);
            try {
                q('UPDATE promo_codes SET code=? WHERE id=?', [$new, $cid]);
                if ($unl) q('UPDATE bookings SET promo_code=? WHERE promo_code=?', [$new, $row['code']]);
            } catch (PDOException $e) { pr_redirect($self, null, 'Ce code existe déjà. Choisissez-en un autre.'); }
            audit('promo_code_renomme', $u, 'promo', $new, 'Code ' . $row['code'] . ' renommé en ' . $new);
            pr_redirect($self, 'Code renommé : ' . $new . '.');
        }
        if ($a === 'add_custom') {
            $new = promo_norm($_POST['newcode'] ?? ''); $e2 = promo_custom_error($new); if ($e2 !== '') pr_redirect($self, null, $e2);
            try { promo_issue($id, '', '', 'fr', $new); } catch (BookingError $e) { pr_redirect($self, null, 'Ce code existe déjà. Choisissez-en un autre.'); }
            audit('promo_codes_generes', $u, 'promo', (string)$id, 'Code personnalisé ' . $new);
            pr_redirect($self, 'Code ' . $new . ' ajouté.');
        }
        if ($a === 'add_anon') {
            $n = max(1, min(500, (int)($_POST['count'] ?? 0)));
            for ($i = 0; $i < $n; $i++) promo_issue($id, '', '', 'fr');
            audit('promo_codes_generes', $u, 'promo', (string)$id, $n . ' code(s) sans destinataire');
            pr_redirect($self, $n . ' codes ajoutés.');
        }
        pr_redirect($self);
    }
    $n = pr_counts($id); $listName = '';
    if ((int)$camp['list_id']) { $L = q('SELECT * FROM promo_lists WHERE id=?', [(int)$camp['list_id']])->fetch(); $listName = $L ? $L['name'] : ''; }
    $st = $_GET['s'] ?? '';
    $W = pr_status_sql($st); $q = trim((string)($_GET['q'] ?? ''));
    $p = [$id]; if ($q !== '') { $W .= ' AND (code LIKE ? OR email LIKE ? OR name LIKE ? OR redeemed_ref LIKE ?)'; $e = fn($x) => '%' . str_replace(['%', '_'], ['\\%', '\\_'], mb_substr($x, 0, 60)) . '%'; $nc = promo_norm($q); array_push($p, $e($nc !== '' ? $nc : $q), $e($q), $e($q), $e($q)); }
    $rows = '';
    foreach (q("SELECT * FROM promo_codes WHERE campaign_id=?$W ORDER BY id LIMIT 300", $p)->fetchAll() as $c) $rows .= pr_row($c, $camp, $edit, $self);
    $tabs = ''; foreach (PR_TABS as $k => $lbl) $tabs .= '<a class="rs-tab' . ($st === $k ? ' on' : '') . '" href="' . $self . ($k !== '' ? '?s=' . $k : '') . '">' . h($lbl) . '</a>';
    $act = '';
    if ($edit) {
        $toSend = (int)q("SELECT COUNT(*) c FROM promo_codes WHERE campaign_id=? AND status='issued' AND email<>'' AND emailed_at IS NULL", [$id])->fetch()['c'];
        if (false && $toSend) $act .= pr_form($self, '<input type="hidden" name="do" value="send_all"><button class="sv-btn">Envoyer par e-mail à ' . $toSend . ' personne' . ($toSend > 1 ? 's' : '') . '</button>', 'Envoyer maintenant ' . $toSend . ' e-mail(s) avec leur code personnel ?');
        $act .= '<a class="sv-btn ghost" href="' . $self . '.csv">Exporter (CSV)</a>';
        if (false) $act .= pr_form($self, '<input type="hidden" name="do" value="more"><button class="sv-btn ghost">Codes pour les nouveaux de la liste</button>');
        $act .= pr_form($self, '<input type="hidden" name="do" value="add_anon"><input type="number" name="count" min="1" max="500" value="10" aria-label="Nombre"><button class="sv-btn ghost">Générer d\'autres codes</button>');
        $act .= pr_form($self, '<input type="hidden" name="do" value="add_custom"><input name="newcode" maxlength="20" required autocapitalize="characters" autocomplete="off" spellcheck="false" placeholder="SABOR20" aria-label="Code personnalisé"><button class="sv-btn ghost">Ajouter ce code</button>');
        $act .= pr_form($self, '<input type="hidden" name="do" value="toggle"><button class="sv-btn ghost' . ((int)$camp['active'] ? ' danger-o' : '') . '">' . ((int)$camp['active'] ? 'Arrêter la campagne' : 'Réactiver') . '</button>', (int)$camp['active'] ? 'Arrêter la campagne ? Aucun de ses codes ne fonctionnera plus.' : '');
    }
    if ($trashed) $act = '';
    $boss = pr_boss($u) && can_edit($u);
    $tbox = '';
    if ($boss && !$trashed) $tbox = pr_form($self, '<input type="hidden" name="do" value="trash"><button class="sv-btn ghost danger-o">Supprimer la campagne</button>', 'Mettre cette campagne à la corbeille ? Ses codes cesseront de fonctionner. Vous pourrez la restaurer.');
    if ($boss && $trashed) {
        $sm = promo_purge_summary($id);
        $tbox = '<div class="sv-card flat"><h2>Campagne à la corbeille</h2><p class="hint">Ses codes ne fonctionnent plus. Vous pouvez la restaurer, ou la supprimer pour toujours.</p>'
          . pr_form($self, '<input type="hidden" name="do" value="restore"><button class="sv-btn">Restaurer la campagne</button>')
          . '<details class="pr-ren"><summary class="sv-btn ghost danger-o">Supprimer définitivement</summary>'
          . '<p><b>Sera supprimé :</b> la campagne et ses ' . $sm['codes'] . ' code' . ($sm['codes'] > 1 ? 's' : '') . ' (dont ' . $sm['used'] . ' utilisé' . ($sm['used'] > 1 ? 's' : '') . ').</p>'
          . '<p><b>Reste inchangé :</b> les ' . $sm['n'] . ' réservation' . ($sm['n'] > 1 ? 's' : '') . ' payée' . ($sm['n'] > 1 ? 's' : '') . ' avec ces codes (' . h(rs_mad($sm['paid_c'])) . ', remises ' . h(rs_mad($sm['disc_c'])) . '), leurs factures'
          . ((int)$camp['comm_bp'] ? ', et la commission de ' . h(rs_mad($sm['comm_c'])) . ' (déjà versée ou à verser) dans « Ambassadeurs » et « Chauffeurs »' : '') . '.</p>'
          . '<p class="hint">Cette action est définitive : la campagne ne pourra plus être restaurée.</p>'
          . pr_form($self, '<input type="hidden" name="do" value="purge"><input name="confirm" required autocomplete="off" placeholder="SUPPRIMER" aria-label="Tapez SUPPRIMER"><button class="sv-btn danger-o">Supprimer pour toujours</button>')
          . '</details></div>';
    }
    $edform = $edit ? '<details class="sv-card flat pr-new"><summary class="sv-btn ghost">Modifier la campagne</summary><form method="post" action="' . $self . '"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="edit">'
      . field('Nom (pour vous)', 'name', 'text', 'required maxlength="100"', $camp['name'])
      . field($camp['type'] === 'pct' ? 'Remise en %' : 'Remise en MAD', 'value', 'text', 'required inputmode="decimal"', $camp['type'] === 'pct' ? (string)(int)$camp['value'] : (string)((int)$camp['value'] / 100))
      . field('Valable jusqu\'au (facultatif)', 'expires_on', 'date', '', (string)$camp['expires_on'])
      . '<label class="chk"><input type="checkbox" name="full_only" value="1"' . ((int)$camp['full_only'] ? ' checked' : '') . '> Valable seulement si le client paie la totalité maintenant</label>'
      . field('Collaborateur (facultatif)', 'partner', 'text', 'maxlength="80"', $camp['partner'])
      . field('E-mail du collaborateur (il est prévenu des réservations, changements et annulations)', 'partner_email', 'email', 'maxlength="160" autocomplete="off"', (string)($camp['partner_email'] ?? ''))
      . field('Commission du collaborateur, en %', 'comm', 'text', 'inputmode="decimal"', (int)$camp['comm_bp'] ? rtrim(rtrim(number_format((int)$camp['comm_bp'] / 100, 2, '.', ''), '0'), '.') : '')
      . '<p class="hint">Les changements comptent pour les prochaines réservations. Les réservations déjà payées gardent leur remise ; la commission du rapport est recalculée avec le pourcentage actuel.</p><button class="sv-btn">Enregistrer</button></form></details>' : '';
    $report = '';
    if ((int)$camp['unlimited'] || $camp['partner'] !== '' || (int)$camp['comm_bp']) {
        [$rr, $T] = promo_report($id, (int)$camp['comm_bp']); $rl = '';
        foreach (array_slice($rr, 0, 100) as $x)
            $rl .= '<li class="pr-code"><div><a href="/reservations/' . h($x['ref']) . '"><code>' . h($x['ref']) . '</code></a> <span class="bd bd-paid">' . h(rs_dt($x['paid_at'], false)) . '</span></div><small>' . h($x['customer_name']) . ' · ' . h($x['email']) . ' · ' . h(B_KIND[$x['kind']] ?? $x['kind']) . ' : ' . h($x['item_label']) . '</small>'
              . '<small>Total ' . h(rs_mad($x['base_c'])) . ' · remise −' . h(rs_mad((int)$x['promo_c'])) . ((int)$camp['comm_bp'] ? ' · commission ' . h(rs_mad($x['comm_c'])) : '') . '</small></li>';
        $report = '<h2 class="pr-h">Réservations apportées' . ($camp['partner'] !== '' ? ' par ' . h($camp['partner']) : '') . '</h2>'
          . '<div class="rs-kp"><div><small>Réservations payées</small><b>' . $T['n'] . '</b></div><div><small>Clients</small><b>' . $T['clients'] . '</b></div><div><small>Chiffre d\'affaires</small><b>' . h(rs_mad($T['base_c'])) . '</b></div>'
          . ((int)$camp['comm_bp'] ? '<div><small>Commission à verser</small><b>' . h(rs_mad($T['comm_c'])) . '</b></div>' : '') . '</div>'
          . '<p class="hint">Seules les réservations payées et réelles comptent (pas les tests, les annulées ni les remboursées). La commission se calcule sur le total payé par le client, remise déduite' . ((int)$camp['comm_bp'] ? ', au taux de ' . h(promo_comm_text((int)$camp['comm_bp'])) : '') . '.</p>'
          . ($edit && $rr ? '<p><a class="sv-btn ghost" href="' . $self . '.csv?r=1">Exporter le rapport (CSV)</a></p>' : '')
          . ($rl ? '<ul class="pr-codes">' . $rl . '</ul>' : '<div class="rs-empty"><b>Aucune réservation pour le moment</b><span>Elles apparaîtront ici dès qu\'un client paie avec ce code.</span></div>');
    }
    shell($u, 'promos', $camp['name'], '<div class="rs"><p class="pr-back"><a href="/promos">← Codes promo</a></p><header class="rs-h"><h1>' . h($camp['name']) . '</h1><p><b>−' . h(pr_offer($camp)) . '</b> sur ' . h(mb_strtolower(pr_scope($camp['scope']))) . ($camp['expires_on'] !== '' ? ' · jusqu\'au ' . h(rs_d($camp['expires_on'])) : ' · sans date de fin') . '</p><p>' . pr_usage_html($camp) . '</p></header>'
      . pr_flash_html() . (!(int)$camp['active'] ? '<p class="rs-note warn">Cette campagne est arrêtée : ses codes ne fonctionnent plus.</p>' : '') . ($trashed ? '<p class="rs-note warn">Cette campagne est à la corbeille : ses codes ne fonctionnent plus.</p>' : '')
      . '<div class="rs-kp"><div><small>Codes</small><b>' . $n['all'] . '</b></div><div><small>Disponibles</small><b>' . ($n['issued'] + $n['held']) . '</b></div><div><small>Utilisés</small><b>' . $n['redeemed'] . '</b></div></div>'
      . $edform . $report
      . $tbox . '<div class="pr-act">' . $act . '</div><nav class="rs-tabs">' . $tabs . '</nav>'
      . '<form class="rs-flt" method="get"><input type="hidden" name="s" value="' . h($st) . '"><input class="q" type="search" name="q" placeholder="Rechercher : code, nom, e-mail, réservation" value="' . h($q) . '"><button class="sv-btn">Chercher</button></form>'
      . ($rows ? '<ul class="pr-codes">' . $rows . '</ul>' : '<div class="rs-empty"><b>Aucun code</b><span>Rien ne correspond à ce filtre.</span></div>') . '</div>' . rs_js());
}

/* ---------- Lista ---------- */
function promo_list(array $u, int $id, string $method): never {
    $L = q('SELECT * FROM promo_lists WHERE id=?', [$id])->fetch();
    if (!$L) { http_response_code(404); shell($u, 'promos', 'Introuvable', '<h1>Liste introuvable</h1><p><a href="/promos">Retour</a></p>'); }
    $self = '/promos/l/' . $id; $edit = can_edit($u);
    if ($method === 'POST') {
        $a = (string)($_POST['do'] ?? '');
        if ($a === 'add' && $L['kind'] === 'manual') {
            $added = 0; $bad = [];
            $lines = (string)($_POST['bulk'] ?? '');
            if (trim((string)($_POST['email'] ?? '')) !== '') $lines = s_clean($_POST['name'] ?? '', 120) . ', ' . trim((string)$_POST['email']) . ', ' . ($_POST['lang'] ?? 'fr') . "\n" . $lines;
            foreach (preg_split('/\R/', $lines) as $ln) {
                $ln = trim($ln); if ($ln === '') continue;
                $parts = array_map('trim', preg_split('/[;,\t]/', $ln));
                $em = ''; $nm = ''; $lg = 'fr';
                foreach ($parts as $x) { if (filter_var($x, FILTER_VALIDATE_EMAIL)) $em = mb_strtolower($x); elseif (in_array(strtolower($x), ['fr', 'en', 'es'], true)) $lg = strtolower($x); elseif ($x !== '') $nm = s_clean($x, 120); }
                if (!promo_ok_email($em)) { $bad[] = $ln; continue; }
                try { q('INSERT INTO promo_members (list_id,name,email,lang,created_at) VALUES (?,?,?,?,?)', [$id, $nm, $em, $lg, now_utc()]); $added++; } catch (PDOException $e) { /* ya estaba */ }
            }
            if ($added) audit('promo_liste', $u, 'promo', 'L' . $id, $added . ' destinataire(s) ajouté(s) à « ' . $L['name'] . ' »');
            pr_redirect($self, $added ? $added . ' ajouté' . ($added > 1 ? 's' : '') . '.' : null, $bad ? 'Adresse e-mail non reconnue : ' . implode(' | ', array_slice($bad, 0, 3)) : ($added ? null : 'Rien à ajouter (déjà dans la liste ?).'));
        }
        if ($a === 'del' && $L['kind'] === 'manual') {
            q('DELETE FROM promo_members WHERE id=? AND list_id=?', [(int)($_POST['mid'] ?? 0), $id]);
            audit('promo_liste', $u, 'promo', 'L' . $id, 'Destinataire retiré de « ' . $L['name'] . ' » (ses codes déjà générés restent valables : annulez-les dans la campagne si besoin)');
            pr_redirect($self, 'Retiré de la liste.');
        }
        if ($a === 'rule' && $L['kind'] === 'auto') {
            $rule = json_encode(['min_n' => max(1, (int)($_POST['min_n'] ?? 1)), 'min_mad' => max(0, (int)($_POST['min_mad'] ?? 0)), 'kind' => isset(B_KIND[$_POST['skind'] ?? '']) ? $_POST['skind'] : '']);
            q('UPDATE promo_lists SET rule=? WHERE id=?', [$rule, $id]); audit('promo_liste', $u, 'promo', 'L' . $id, 'Seuils de « ' . $L['name'] . ' » modifiés');
            pr_redirect($self, 'Seuils enregistrés.');
        }
        if ($a === 'delete') {
            if ((int)q('SELECT COUNT(*) c FROM promo_campaigns WHERE list_id=?', [$id])->fetch()['c']) pr_redirect($self, null, 'Cette liste sert à des campagnes : on ne peut pas la supprimer.');
            q('DELETE FROM promo_members WHERE list_id=?', [$id]); q('DELETE FROM promo_lists WHERE id=?', [$id]);
            audit('promo_liste', $u, 'promo', 'L' . $id, 'Liste « ' . $L['name'] . ' » supprimée');
            pr_redirect('/promos', 'Liste supprimée.');
        }
        pr_redirect($self);
    }
    $mem = promo_members($L); $rows = '';
    foreach (array_slice($mem, 0, 500) as $m) {
        $del = $edit && $L['kind'] === 'manual' ? pr_form($self, '<input type="hidden" name="do" value="del"><input type="hidden" name="mid" value="' . (int)$m['id'] . '"><button class="sv-txt x">Retirer</button>', 'Retirer cette personne de la liste ?') : '';
        $rows .= '<li class="pr-code"><div><b>' . h($m['name'] ?: '—') . '</b> <span class="bd">' . h(strtoupper($m['lang'])) . '</span></div><small>' . h($m['email']) . (isset($m['n']) ? ' · ' . (int)$m['n'] . ' réservation' . ((int)$m['n'] > 1 ? 's' : '') . ' · ' . h(rs_mad((int)$m['s'])) : '') . '</small>' . ($del ? '<div class="acts">' . $del . '</div>' : '') . '</li>';
    }
    $body = '';
    if ($L['kind'] === 'auto') {
        $r = promo_rule($L);
        $sk = '<option value="">Tous</option>'; foreach (B_KIND as $k => $v) $sk .= '<option value="' . $k . '"' . ($r['kind'] === $k ? ' selected' : '') . '>' . h($v) . '</option>';
        $body .= '<p class="rs-sub">Cette liste se remplit toute seule avec les clients qui ont <b>payé</b> au moins ' . (int)$r['min_n'] . ' réservation' . ((int)$r['min_n'] > 1 ? 's' : '') . ((int)$r['min_mad'] ? ' pour au moins ' . h(rs_mad((int)$r['min_mad'] * 100)) : '') . ($r['kind'] ? ' (' . h(B_KIND[$r['kind']]) . ')' : '') . '. Les réservations de test, annulées ou remboursées ne comptent pas.</p>'
          . ($edit ? '<details class="sv-card flat pr-new"><summary class="sv-btn ghost">Modifier les seuils</summary><form method="post" action="' . $self . '"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="rule">'
            . field('Au moins … réservations payées', 'min_n', 'number', 'min="1"', (string)$r['min_n']) . field('Et au moins … MAD dépensés (0 = peu importe)', 'min_mad', 'number', 'min="0"', (string)$r['min_mad'])
            . '<label class="sv-f"><span>Service</span><select name="skind">' . $sk . '</select></label><button class="sv-btn">Enregistrer</button></form></details>' : '');
    } elseif ($edit) {
        $body .= '<form method="post" action="' . $self . '" class="sv-card flat"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="add"><h2>Ajouter quelqu\'un</h2>'
          . field('Nom', 'name', 'text', 'maxlength="120" autocomplete="off"') . field('E-mail', 'email', 'email', 'autocomplete="off"')
          . '<label class="sv-f"><span>Langue de l\'e-mail</span><select name="lang"><option value="fr">Français</option><option value="en">English</option><option value="es">Español</option></select></label>'
          . '<label class="sv-f"><span>Ou en vrac : une personne par ligne, « Nom, e-mail »</span><textarea name="bulk" rows="4" placeholder="Karim Alaoui, karim@exemple.com&#10;Sarah Martin, sarah@exemple.com, en"></textarea></label>'
          . '<button class="sv-btn">Ajouter</button></form>';
    }
    $del = $edit ? '<p>' . pr_form($self, '<input type="hidden" name="do" value="delete"><button class="sv-btn ghost danger-o">Supprimer cette liste</button>', 'Supprimer cette liste ?') . '</p>' : '';
    shell($u, 'promos', $L['name'], '<div class="rs"><p class="pr-back"><a href="/promos">← Codes promo</a></p><header class="rs-h"><h1>' . h($L['name']) . '</h1><p>' . ($L['kind'] === 'auto' ? 'Liste tirée des clients du site' : 'Liste manuelle') . ' · ' . count($mem) . ' destinataire' . (count($mem) > 1 ? 's' : '') . '</p></header>'
      . pr_flash_html() . $body . ($rows ? '<ul class="pr-codes">' . $rows . '</ul>' : '<div class="rs-empty"><b>Liste vide</b><span>' . ($L['kind'] === 'auto' ? 'Aucun client ne correspond encore à ces seuils.' : 'Ajoutez les premiers destinataires ci-dessus.') . '</span></div>') . $del . '</div>' . rs_js());
}

/* ---------- Todos los codigos (de todas las campanas) ---------- */
function promo_all(array $u): never {
    $st = (string)($_GET['s'] ?? ''); $q = trim((string)($_GET['q'] ?? '')); $W = pr_status_sql($st); $p = [];
    if ($q !== '') { $W .= ' AND (c.code LIKE ? OR c.email LIKE ? OR c.name LIKE ? OR c.redeemed_ref LIKE ?)'; $e = fn($x) => '%' . str_replace(['%', '_'], ['\\%', '\\_'], mb_substr($x, 0, 60)) . '%'; $nc = promo_norm($q); array_push($p, $e($nc !== '' ? $nc : $q), $e($q), $e($q), $e($q)); }
    $W = str_replace(["status=", "status IN"], ["c.status=", "c.status IN"], $W);
    $tot = (int)q("SELECT COUNT(*) n FROM promo_codes c WHERE 1=1$W", $p)->fetch()['n'];
    $rows = ''; $camps = [];
    foreach (q("SELECT c.*, k.name camp_name FROM promo_codes c JOIN promo_campaigns k ON k.id=c.campaign_id WHERE k.trashed_at IS NULL$W ORDER BY COALESCE(c.redeemed_at, c.created_at) DESC, c.id DESC LIMIT 200", $p)->fetchAll() as $c) {
        $camps[$c['campaign_id']] ??= q('SELECT * FROM promo_campaigns WHERE id=?', [$c['campaign_id']])->fetch();
        $rows .= pr_row($c, $camps[$c['campaign_id']], false, '/promos/c/' . $c['campaign_id']);
    }
    $tabs = ''; foreach (PR_TABS as $k => $lbl) $tabs .= '<a class="rs-tab' . ($st === $k ? ' on' : '') . '" href="/promos/codes' . ($k !== '' ? '?s=' . $k : '') . '">' . h($lbl) . '</a>';
    shell($u, 'promos', 'Tous les codes', '<div class="rs"><p class="pr-back"><a href="/promos">← Codes promo</a></p><header class="rs-h"><h1>Tous les codes</h1><p>Chaque code de toutes les campagnes : état, qui l\'a utilisé, quand, et la réservation correspondante.</p></header>'
      . '<nav class="rs-tabs">' . $tabs . '</nav><form class="rs-flt" method="get"><input type="hidden" name="s" value="' . h($st) . '"><input class="q" type="search" name="q" placeholder="Code, nom, e-mail ou réservation" value="' . h($q) . '"><button class="sv-btn">Chercher</button></form>'
      . '<p class="rs-count">' . $tot . ' code' . ($tot > 1 ? 's' : '') . '</p>' . ($rows ? '<ul class="pr-codes">' . $rows . '</ul>' : '<div class="rs-empty"><b>Aucun code</b><span>Rien ne correspond à ce filtre.</span></div>') . '</div>');
}
