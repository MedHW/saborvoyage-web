<?php
declare(strict_types=1);
/* Admin > Terrain > Partenaires : répertoire des partenaires de sous-traitance (bus, minivans, 4x4, hébergeurs, activités).
   Fiches de contact classées par ville, capacité, véhicule, public accueilli et activités. Direction uniquement (propriétaire et gérant) :
   contrôlé ici ET par sup_section_of('/partenaires') = '#dir' ET par le menu. Ce sont des données de tiers : jamais exposées en dehors de cette page.
   N'a aucun lien avec les propositions de sous-traitance (partner.php) : ce répertoire est un carnet, pas un contrat. */

const PD_CAPS = ['6', '12', '17', '50'];
const PD_VEHS = ['bus' => 'Bus', 'minivan' => 'Minivan', '4x4' => '4x4'];

function pd_dir(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'manager'], true); }
function pd_schema(): void {
    static $done = false; if ($done) return; $done = true;
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT'; $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    db()->exec("CREATE TABLE IF NOT EXISTS pd_partners (id $ai, name VARCHAR(80) NOT NULL, city VARCHAR(60) NOT NULL DEFAULT '', person VARCHAR(80) NOT NULL DEFAULT '', phone VARCHAR(40) NOT NULL DEFAULT '', email VARCHAR(160) NOT NULL DEFAULT '',
        caps VARCHAR(80) NOT NULL DEFAULT '', vehs VARCHAR(80) NOT NULL DEFAULT '', hosts VARCHAR(240) NOT NULL DEFAULT '', acts VARCHAR(240) NOT NULL DEFAULT '', note VARCHAR(400) NOT NULL DEFAULT '',
        active TINYINT NOT NULL DEFAULT 1, created_at VARCHAR(19) NOT NULL, updated_at VARCHAR(19) NOT NULL, updated_by VARCHAR(40) NOT NULL DEFAULT '')$eng");
}
/** Étiquettes libres : « familles, groupes » → ['familles','groupes'] (sans doublon, 30 caractères, 12 au plus). */
function pd_tags($v): array {
    $out = []; foreach (preg_split('/[,;\n]+/', is_array($v) ? implode(',', array_map('strval', $v)) : (string)$v) as $t) { $t = s_clean($t, 30); if ($t !== '') $out[mb_strtolower($t)] ??= $t; }
    return array_slice(array_values($out), 0, 12);
}
function pd_csv(array $a): string { return implode(',', $a); }
function pd_list(string $s): array { return $s === '' ? [] : array_values(array_filter(explode(',', $s), fn($x) => $x !== '')); }
function pd_phone(string $p): string { return preg_replace('/[^0-9+ ().-]/', '', s_clean($p, 40)) ?? ''; }
function pd_email(string $e): string { $e = s_clean($e, 160); return filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : ''; }
function pd_cities(): array { $o = []; foreach (q("SELECT DISTINCT city FROM pd_partners WHERE city<>'' ORDER BY city")->fetchAll() as $r) $o[] = (string)$r['city']; return $o; }
function pd_back(string $to, string $msg = ''): never { rs_flash($msg !== '' ? $msg : null, null); header('Location: ' . $to, true, 303); exit; }

/** Valide et enregistre une fiche ; renvoie [id, erreur]. */
function pd_save(array $by, int $id, array $in): array {
    pd_schema();
    $name = s_clean($in['name'] ?? '', 80); if ($name === '') return [0, 'Indiquez le nom du partenaire.'];
    $caps = array_values(array_intersect(PD_CAPS, array_map('strval', (array)($in['caps'] ?? []))));
    $vehs = array_values(array_intersect(array_keys(PD_VEHS), array_map('strval', (array)($in['vehs'] ?? []))));
    $row = [$name, s_clean($in['city'] ?? '', 60), s_clean($in['person'] ?? '', 80), pd_phone((string)($in['phone'] ?? '')), pd_email((string)($in['email'] ?? '')), pd_csv($caps), pd_csv($vehs),
        mb_substr(pd_csv(pd_tags($in['hosts'] ?? '')), 0, 240), mb_substr(pd_csv(pd_tags($in['acts'] ?? '')), 0, 240), s_clean($in['note'] ?? '', 400)];
    if (trim((string)($in['email'] ?? '')) !== '' && $row[4] === '') return [0, 'Cette adresse e-mail n’est pas valide.'];
    $who = substr((string)($by['username'] ?? ''), 0, 40);
    if ($id > 0) {
        if (!q('SELECT 1 FROM pd_partners WHERE id=?', [$id])->fetch()) return [0, 'Fiche introuvable.'];
        q('UPDATE pd_partners SET name=?, city=?, person=?, phone=?, email=?, caps=?, vehs=?, hosts=?, acts=?, note=?, updated_at=?, updated_by=? WHERE id=?', array_merge($row, [now_utc(), $who, $id]));
        audit('partenaire_fiche', $by, 'partner_dir', (string)$id, $name);
    } else {
        q('INSERT INTO pd_partners (name,city,person,phone,email,caps,vehs,hosts,acts,note,active,created_at,updated_at,updated_by) VALUES (?,?,?,?,?,?,?,?,?,?,1,?,?,?)', array_merge($row, [now_utc(), now_utc(), $who]));
        $id = (int)db()->lastInsertId(); audit('partenaire_ajoute', $by, 'partner_dir', (string)$id, $name);
    }
    return [$id, ''];
}

function pd_css(): string {
    return '<style>.pd-top{display:flex;gap:10px;flex-wrap:wrap;margin:0 0 14px;align-items:center}.pd-top a.b,.pd-top button,.pd-f button{font:600 14px Inter,system-ui,sans-serif;padding:9px 14px;border:1px solid #cbd2d9;border-radius:3px;background:#fff;color:#1b2430;text-decoration:none;cursor:pointer}'
      . '.pd-top a.pri,.pd-f button.pri{background:#a8553a;border-color:#a8553a;color:#fff}.pd-q{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 14px}.pd-q input,.pd-q select,.pd-f input[type=text],.pd-f input[type=email],.pd-f input[type=tel],.pd-f textarea{padding:8px 10px;border:1px solid #cbd2d9;border-radius:3px;font:inherit;min-width:0;max-width:100%}'
      . '.pd-c{border:1px solid #e3e7eb;border-radius:3px;padding:12px 14px;margin:0 0 8px;background:#fff}.pd-c h2{margin:0 0 2px;font-size:16px}.pd-c small{color:#5b6672}.pd-c .t{display:flex;gap:6px;flex-wrap:wrap;margin:8px 0 0}'
      . '.pd-t{display:inline-block;padding:2px 9px;border-radius:99px;font-size:12px;font-weight:600;background:#f3ece7;color:#6b3a28}.pd-t.v{background:#e9eef4;color:#274b73}.pd-t.k{background:#eaf3ee;color:#1f5c40}.pd-t.a{background:#f4f0e2;color:#6c5a12}'
      . '.pd-c .ct{margin:8px 0 0;display:flex;gap:14px;flex-wrap:wrap;font-size:14px}.pd-f{max-width:640px}.pd-f label{display:block;margin:12px 0 4px;font-weight:600;font-size:14px}.pd-f .ch{display:flex;gap:8px;flex-wrap:wrap}.pd-f .ch label{font-weight:500;margin:0;padding:7px 11px;border:1px solid #cbd2d9;border-radius:3px;display:flex;gap:6px;align-items:center}'
      . '.pd-f input[type=text],.pd-f input[type=email],.pd-f input[type=tel],.pd-f textarea{width:100%;box-sizing:border-box}.pd-f .row{display:flex;gap:10px;flex-wrap:wrap;margin-top:18px}.pd-f small{color:#5b6672;display:block;margin-top:3px}.pd-m{padding:9px 12px;background:#eef6f1;border:1px solid #bfdccb;border-radius:3px;margin:0 0 12px}</style>';
}
function pd_chips(array $r): string {
    $o = '';
    foreach (pd_list((string)$r['caps']) as $c) $o .= '<span class="pd-t">' . h($c) . ' pers.</span>';
    foreach (pd_list((string)$r['vehs']) as $v) $o .= '<span class="pd-t v">' . h(PD_VEHS[$v] ?? $v) . '</span>';
    foreach (pd_list((string)$r['hosts']) as $v) $o .= '<span class="pd-t k">' . h($v) . '</span>';
    foreach (pd_list((string)$r['acts']) as $v) $o .= '<span class="pd-t a">' . h($v) . '</span>';
    return $o;
}
function pd_flash(): string { $f = rs_flash_take(); return ($f['ok'] ? '<p class="pd-m">' . h((string)$f['ok']) . '</p>' : '') . ($f['err'] ? '<p class="pd-m" style="background:#fbeeee;border-color:#e3b4b0">' . h((string)$f['err']) . '</p>' : ''); }

function pd_route(array $u, string $path, string $method): never {
    if (!pd_dir($u)) { http_response_code(403); page('Accès refusé', '<main class="pn"><p>Cette page est réservée à la direction.</p></main>'); }
    pd_schema();
    $by = ['id' => (int)($u['id'] ?? 0), 'username' => (string)($u['username'] ?? '')];
    if ($method === 'POST') {
        if (!csrf_ok((string)($_POST['csrf'] ?? ''))) { http_response_code(403); page('Session expirée', '<main class="pn"><p>Session expirée : rechargez la page.</p></main>'); }
        $do = (string)($_POST['do'] ?? ''); $id = (int)($_POST['id'] ?? 0);
        if ($path === '/partenaires/fiche' && $do === 'save') {
            [$nid, $err] = pd_save($by, $id, $_POST);
            if ($err !== '') { rs_flash(null, $err); header('Location: /partenaires/fiche' . ($id ? '?id=' . $id : ''), true, 303); exit; }
            pd_back('/partenaires', 'Fiche enregistrée.');
        }
        if ($path === '/partenaires/fiche' && ($do === 'archive' || $do === 'restore') && $id > 0) {
            q('UPDATE pd_partners SET active=?, updated_at=?, updated_by=? WHERE id=?', [$do === 'restore' ? 1 : 0, now_utc(), substr($by['username'], 0, 40), $id]);
            audit($do === 'restore' ? 'partenaire_restaure' : 'partenaire_archive', $by, 'partner_dir', (string)$id);
            pd_back('/partenaires' . ($do === 'archive' ? '' : '?arch=1'), $do === 'restore' ? 'Fiche rétablie.' : 'Fiche archivée.');
        }
        http_response_code(404); page('Introuvable', '<main class="pn"><p>Page introuvable.</p></main>');
    }
    if ($path === '/partenaires/fiche') {
        $id = (int)($_GET['id'] ?? 0); $r = $id ? q('SELECT * FROM pd_partners WHERE id=?', [$id])->fetch() : null;
        if ($id && !$r) { http_response_code(404); shell($u, 'terrain', 'Introuvable', pd_css() . '<p>Fiche introuvable. <a href="/partenaires">← Retour</a></p>'); }
        $r = $r ?: ['id' => 0, 'name' => '', 'city' => '', 'person' => '', 'phone' => '', 'email' => '', 'caps' => '', 'vehs' => '', 'hosts' => '', 'acts' => '', 'note' => '', 'active' => 1];
        $chk = fn(string $n, string $v, string $l, array $on) => '<label><input type="checkbox" name="' . $n . '[]" value="' . h($v) . '"' . (in_array($v, $on, true) ? ' checked' : '') . '> ' . h($l) . '</label>';
        $caps = pd_list((string)$r['caps']); $vehs = pd_list((string)$r['vehs']);
        $dl = '<datalist id="pd-cities">' . implode('', array_map(fn($c) => '<option value="' . h($c) . '">', array_unique(array_merge(pd_cities(), ['Marrakech', 'Agadir', 'Essaouira', 'Ouarzazate', 'Merzouga', 'Fès', 'Casablanca', 'Rabat', 'Tanger'])))) . '</datalist>';
        $h = pd_css() . '<p><a href="/partenaires">← Partenaires</a></p><h1>' . ($id ? h((string)$r['name']) : 'Nouveau partenaire') . '</h1>' . pd_flash()
          . '<form class="pd-f" method="post" action="/partenaires/fiche"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="' . (int)$id . '">'
          . '<label for="pd-n">Nom</label><input type="text" id="pd-n" name="name" maxlength="80" required value="' . h((string)$r['name']) . '">'
          . '<label for="pd-c">Ville</label><input type="text" id="pd-c" name="city" maxlength="60" list="pd-cities" value="' . h((string)$r['city']) . '">' . $dl
          . '<label for="pd-p">Contact</label><input type="text" id="pd-p" name="person" maxlength="80" placeholder="Nom de la personne" value="' . h((string)$r['person']) . '">'
          . '<label for="pd-t">Téléphone / WhatsApp</label><input type="tel" id="pd-t" name="phone" maxlength="40" placeholder="+212 6…" value="' . h((string)$r['phone']) . '">'
          . '<label for="pd-e">E-mail</label><input type="email" id="pd-e" name="email" maxlength="160" value="' . h((string)$r['email']) . '">'
          . '<label>Capacité du groupe</label><div class="ch">' . implode('', array_map(fn($c) => $chk('caps', $c, $c . ' personnes', $caps), PD_CAPS)) . '</div>'
          . '<label>Véhicule</label><div class="ch">' . implode('', array_map(fn($k, $l) => $chk('vehs', $k, $l, $vehs), array_keys(PD_VEHS), PD_VEHS)) . '</div>'
          . '<label for="pd-h">Public accueilli</label><input type="text" id="pd-h" name="hosts" maxlength="240" placeholder="Familles, groupes, couples…" value="' . h(implode(', ', pd_list((string)$r['hosts']))) . '"><small>Séparez par des virgules.</small>'
          . '<label for="pd-a">Activités sous-traitées</label><input type="text" id="pd-a" name="acts" maxlength="240" placeholder="Quad, montgolfière, cuisine…" value="' . h(implode(', ', pd_list((string)$r['acts']))) . '"><small>Séparez par des virgules.</small>'
          . '<label for="pd-o">Note</label><textarea id="pd-o" name="note" rows="3" maxlength="400">' . h((string)$r['note']) . '</textarea>'
          . '<div class="row"><button class="pri" type="submit">Enregistrer</button><a class="b" href="/partenaires" style="padding:9px 14px">Annuler</a></div></form>';
        if ($id) $h .= '<form class="pd-f" method="post" action="/partenaires/fiche" style="margin-top:18px"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="' . ((int)$r['active'] ? 'archive' : 'restore') . '"><input type="hidden" name="id" value="' . $id . '"><button type="submit">' . ((int)$r['active'] ? 'Archiver cette fiche' : 'Rétablir cette fiche') . '</button></form>';
        shell($u, 'terrain', 'Partenaire', $h);
    }
    if ($path !== '/partenaires') { http_response_code(404); shell($u, 'terrain', 'Introuvable', '<p>Page introuvable.</p>'); }
    $arch = !empty($_GET['arch']); $fc = s_clean($_GET['city'] ?? '', 60); $fk = (string)($_GET['cap'] ?? ''); $fv = (string)($_GET['veh'] ?? ''); $fs = s_clean($_GET['q'] ?? '', 60);
    $rows = q('SELECT * FROM pd_partners WHERE active=? ORDER BY city, name', [$arch ? 0 : 1])->fetchAll();
    $rows = array_values(array_filter($rows, function ($r) use ($fc, $fk, $fv, $fs) {
        if ($fc !== '' && mb_strtolower((string)$r['city']) !== mb_strtolower($fc)) return false;
        if (in_array($fk, PD_CAPS, true) && !in_array($fk, pd_list((string)$r['caps']), true)) return false;
        if (isset(PD_VEHS[$fv]) && !in_array($fv, pd_list((string)$r['vehs']), true)) return false;
        if ($fs !== '' && mb_stripos(implode(' ', [$r['name'], $r['person'], $r['hosts'], $r['acts'], $r['note']]), $fs) === false) return false;
        return true;
    }));
    $opt = fn(array $kv, string $cur) => implode('', array_map(fn($k, $l) => '<option value="' . h((string)$k) . '"' . ((string)$k === $cur ? ' selected' : '') . '>' . h($l) . '</option>', array_keys($kv), $kv));
    $cities = array_combine(pd_cities(), pd_cities()) ?: [];
    $h = pd_css() . '<h1>Partenaires</h1>' . pd_flash()
      . '<div class="pd-top"><a class="b pri" href="/partenaires/fiche">Ajouter un partenaire</a><a class="b" href="/partenaires' . ($arch ? '' : '?arch=1') . '">' . ($arch ? 'Voir les fiches actives' : 'Fiches archivées') . '</a></div>'
      . '<form class="pd-q" method="get" action="/partenaires">' . ($arch ? '<input type="hidden" name="arch" value="1">' : '')
      . '<select name="city" aria-label="Ville"><option value="">Toutes les villes</option>' . $opt($cities, $fc) . '</select>'
      . '<select name="cap" aria-label="Capacité"><option value="">Toutes capacités</option>' . $opt(array_combine(PD_CAPS, array_map(fn($c) => $c . ' personnes', PD_CAPS)), $fk) . '</select>'
      . '<select name="veh" aria-label="Véhicule"><option value="">Tous véhicules</option>' . $opt(PD_VEHS, $fv) . '</select>'
      . '<input type="search" name="q" value="' . h($fs) . '" placeholder="Nom, activité…" aria-label="Recherche"><button type="submit">Filtrer</button></form>';
    if (!$rows) $h .= '<p>' . ($fc . $fk . $fv . $fs !== '' ? 'Aucun partenaire ne correspond à ce filtre.' : ($arch ? 'Aucune fiche archivée.' : 'Aucun partenaire pour l’instant. Ajoutez le premier.')) . '</p>';
    $last = null;
    foreach ($rows as $r) {
        if ($r['city'] !== $last) { $h .= '<h3 style="margin:18px 0 8px">' . h($r['city'] !== '' ? (string)$r['city'] : 'Sans ville') . '</h3>'; $last = $r['city']; }
        $wa = preg_replace('/\D/', '', (string)$r['phone']);
        $h .= '<div class="pd-c"><h2><a href="/partenaires/fiche?id=' . (int)$r['id'] . '">' . h((string)$r['name']) . '</a></h2>' . ($r['person'] !== '' ? '<small>' . h((string)$r['person']) . '</small>' : '')
          . '<div class="t">' . pd_chips($r) . '</div>'
          . ($r['phone'] . $r['email'] !== '' ? '<div class="ct">' . ($r['phone'] !== '' ? '<a href="tel:' . h(preg_replace('/[^0-9+]/', '', (string)$r['phone'])) . '">' . h((string)$r['phone']) . '</a>' . (strlen((string)$wa) >= 8 ? '<a href="https://wa.me/' . h((string)$wa) . '" rel="noopener">WhatsApp</a>' : '') : '') . ($r['email'] !== '' ? '<a href="mailto:' . h((string)$r['email']) . '">' . h((string)$r['email']) . '</a>' : '') . '</div>' : '')
          . ($r['note'] !== '' ? '<p style="margin:8px 0 0;color:#5b6672">' . h((string)$r['note']) . '</p>' : '') . '</div>';
    }
    shell($u, 'terrain', 'Partenaires', $h);
}
