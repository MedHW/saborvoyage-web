<?php
declare(strict_types=1);
/* Prix rapides et pauses (30-déc, Khadija et Yassine) : l'équipe de gestion règle à la main le prix d'un appartement ou d'une excursion et met une excursion en pause.
   Le prix reste dans une fourchette autour d'un prix de RÉFÉRENCE : de réf × 100/pct jusqu'à réf × pct/100 (pct fixé par un propriétaire, 200 = de moitié à double).
   Tant que le propriétaire n'a pas fixé le pourcentage (ou s'il vaut 100), aucun prix ne bouge. La référence est le prix du moment, gardé à la première modification ;
   un propriétaire peut la remettre au prix actuel. Rien d'autre n'est modifié ici : le serveur vérifie la fourchette, jamais le navigateur. */
const GP_PCT_MAX = 500;
function gp_pct(): int { $v = (int)(nt_meta_get('gst_pct') ?? 100); return max(100, min(GP_PCT_MAX, $v)); }
function gp_refs(): array { $j = json_decode((string)(nt_meta_get('gst_ref') ?? ''), true); return is_array($j) ? $j : []; }
const GP_VEH = ['berline' => 'Berline', 'minivan' => 'Minivan', 'classev' => 'Classe V', 'landcruiser' => 'Land Cruiser'];
/** Tous les prix modifiables : clé stable, groupe, nom, prix actuel. Une clé ne désigne jamais autre chose qu'un prix déjà présent dans le service. */
function gp_items(): array {
    $o = []; $all = doc_all();
    foreach ($all['acc'] ?? [] as $a) foreach ($a['units'] ?? [] as $un) if (isset($un['id'], $un['p']) && is_numeric($un['p'])) $o[] = ['key' => 'acc:' . $a['id'] . ':' . $un['id'], 'g' => 'Logements', 'n' => trim((string)($a['name'] ?? $a['id'])) . ' · ' . trim((string)($un['n'] ?? $un['id'])), 'p' => (int)$un['p']];
    foreach ($all['exc'] ?? [] as $e) if (isset($e['id']) && is_numeric($e['p'] ?? null)) $o[] = ['key' => 'exc:' . $e['id'], 'g' => 'Excursions', 'n' => trim((string)($e['n'] ?? $e['id'])), 'p' => (int)$e['p']];
    foreach (['air' => 'Transfert aéroport', 'city' => 'Transfert ville'] as $tk => $tl) {
        $d = doc_get('tarif', $tk); if (!is_array($d)) continue;
        foreach ($d['bands'] ?? [] as $i => $bd) foreach (GP_VEH as $v => $vl) if (is_numeric($bd['p'][$v] ?? null) && (float)$bd['p'][$v] > 0) $o[] = ['key' => "tb:$tk:$i:$v", 'g' => 'Transferts', 'n' => $tl . ' · jusqu\'à ' . (int)($bd['km'] ?? 0) . ' km · ' . $vl, 'p' => (int)round((float)$bd['p'][$v])];
    }
    if (function_exists('chauf_conf')) foreach (chauf_conf()['cities'] as $r) foreach (CHAUF_LABEL as $dur => $dl) if ($r['p'][$dur] !== null) $o[] = ['key' => 'ch:' . $r['city'] . ':' . $dur, 'g' => 'Chauffeur privé', 'n' => $r['city'] . ' · ' . $dl, 'p' => (int)round($r['p'][$dur])];
    if (function_exists('rent_conf')) foreach (rent_conf()['cats'] as $id => $c) foreach (['auto' => 'automatique', 'man' => 'manuelle'] as $f => $fl) if ($c[$f] !== null) $o[] = ['key' => "rc:$id:$f", 'g' => 'Location de voitures', 'n' => $c['n'] . ' · boîte ' . $fl . ' (par 24 h)', 'p' => (int)round($c[$f])];
    return $o;
}
/** Services qu'on peut mettre en pause : clé, groupe, nom, en pause ? */
function gp_pauses(): array {
    $o = []; $all = doc_all();
    foreach ($all['acc'] ?? [] as $a) foreach ($a['units'] ?? [] as $un) if (isset($un['id'])) $o[] = ['key' => 'ps:acc:' . $a['id'] . ':' . $un['id'], 'g' => 'Logements', 'n' => trim((string)($a['name'] ?? $a['id'])) . ' · ' . trim((string)($un['n'] ?? $un['id'])), 'off' => svc_paused('ps:acc:' . $a['id'] . ':' . $un['id'])];
    foreach ($all['exc'] ?? [] as $e) if (isset($e['id'])) $o[] = ['key' => 'ps:exc:' . $e['id'], 'g' => 'Excursions', 'n' => trim((string)($e['n'] ?? $e['id'])), 'off' => !empty($e['soldout'])];
    foreach (['air' => 'Transferts aéroport', 'city' => 'Transferts ville'] as $tk => $tl) $o[] = ['key' => "ps:tf:$tk", 'g' => 'Transferts', 'n' => $tl, 'off' => svc_paused("ps:tf:$tk")];
    if (function_exists('chauf_conf')) $o[] = ['key' => 'ps:chauf', 'g' => 'Chauffeur privé', 'n' => 'Chauffeur privé', 'off' => !chauf_conf()['on']];
    if (function_exists('rent_conf')) $o[] = ['key' => 'ps:rent', 'g' => 'Location de voitures', 'n' => 'Location de voitures', 'off' => !rent_conf()['on']];
    return $o;
}
function gp_range(int $ref, int $pct): array { return [(int)ceil($ref * 100 / $pct), (int)floor($ref * $pct / 100)]; }
/** Écrit un prix dans le document du service. Renvoie [genre, id, ancien, nouveau] ou null si la clé ne désigne rien d'existant. */
function gp_apply(string $key, int $price): ?array {
    $p = explode(':', $key, 5);
    if ($p[0] === 'acc' && count($p) === 3) { $d = doc_get('acc', $p[1]); if (!$d) return null; $n = $d; $hit = false; foreach ($n['units'] ?? [] as $i => $un) if (($un['id'] ?? '') === $p[2] && isset($un['p'])) { $n['units'][$i]['p'] = $price; $hit = true; } return $hit ? ['acc', $p[1], $d, $n] : null; }
    if ($p[0] === 'exc' && count($p) === 2) { $d = doc_get('exc', $p[1]); if (!$d || !isset($d['p'])) return null; $n = $d; $n['p'] = $price; return ['exc', $p[1], $d, $n]; }
    if ($p[0] === 'tb' && count($p) === 4 && in_array($p[1], ['air', 'city'], true) && isset(GP_VEH[$p[3]])) { $d = doc_get('tarif', $p[1]); if (!$d || !isset($d['bands'][(int)$p[2]]['p'][$p[3]])) return null; $n = $d; $n['bands'][(int)$p[2]]['p'][$p[3]] = $price; return ['tarif', $p[1], $d, $n]; }
    if ($p[0] === 'ch' && count($p) === 3 && isset(CHAUF_LABEL[$p[2]])) { $d = doc_get('tarif', 'chauf'); if (!$d) return null; $n = $d; $hit = false; foreach ($n['cities'] ?? [] as $i => $r) if (norm_txt((string)($r['city'] ?? '')) === norm_txt($p[1]) && isset($r['p'][$p[2]]) && $r['p'][$p[2]] !== '') { $n['cities'][$i]['p'][$p[2]] = $price; $hit = true; } return $hit ? ['tarif', 'chauf', $d, $n] : null; }
    if ($p[0] === 'rc' && count($p) === 3 && in_array($p[2], ['auto', 'man'], true) && isset(RENT_CATS[$p[1]])) { $d = doc_get('rent', 'conf') ?? []; $n = $d; $n['cats'][$p[1]][$p[2]] = $price; return ['rent', 'conf', $d, $n]; }
    return null;
}
function gp_set_price(array $u, string $key, int $price): string {
    $pct = gp_pct(); if ($pct <= 100) return 'Le pourcentage n\'est pas encore fixé par le propriétaire.';
    $item = null; foreach (gp_items() as $i) if ($i['key'] === $key) $item = $i;
    if (!$item) return 'Service inconnu.';
    $refs = gp_refs(); $ref = (int)($refs[$key] ?? $item['p']); if ($ref <= 0) return 'Prix de référence invalide.';
    [$lo, $hi] = gp_range($ref, $pct);
    if ($price < $lo || $price > $hi) return 'Le prix doit rester entre ' . $lo . ' et ' . $hi . ' MAD.';
    $ap = gp_apply($key, $price); if (!$ap) return 'Service inconnu.';
    [$kind, $id, $old, $new] = $ap; $by = (string)$u['username'];
    if (!isset($refs[$key])) { $refs[$key] = $ref; nt_meta_set('gst_ref', json_encode($refs)); }
    if ($old != $new) { rev_save($kind, $id, 'modification', $old, $by); doc_put($kind, $id, $new, $by); }
    audit('prix_gestion', $u, $kind, $id, $key . ' : ' . $item['p'] . ' → ' . $price . ' MAD (référence ' . $ref . ')');
    return '';
}
function gp_set_pause(array $u, string $key, bool $off): string {
    $by = (string)$u['username']; $p = explode(':', $key, 4); $kind = ''; $id = ''; $old = null; $new = null;
    if (($p[0] ?? '') !== 'ps' || !in_array($key, array_column(gp_pauses(), 'key'), true)) return 'Service inconnu.';
    if ($p[1] === 'exc') { $kind = 'exc'; $id = $p[2]; $old = doc_get('exc', $id); $new = $old; if ($off) $new['soldout'] = true; else unset($new['soldout']); }
    elseif ($p[1] === 'acc' || $p[1] === 'tf') {   // dans meta, pas dans le document : l'éditeur complet ne peut pas le lever
        $r = q('SELECT v FROM meta WHERE k=?', ['gst_off'])->fetch(); $l = $r ? json_decode((string)$r['v'], true) : []; $l = is_array($l) ? $l : [];
        $l = array_values(array_filter($l, fn($k) => $k !== $key)); if ($off) $l[] = $key;
        nt_meta_set('gst_off', json_encode($l)); audit($off ? 'pause_gestion' : 'reprise_gestion', $u, $p[1], (string)($p[2] ?? ''), $key . ($off ? ' : mis en pause' : ' : remis en vente')); return '';
    }
    elseif ($p[1] === 'chauf') { $kind = 'tarif'; $id = 'chauf'; $old = doc_get('tarif', 'chauf') ?? []; $new = $old; $new['on'] = !$off; }
    elseif ($p[1] === 'rent') { $kind = 'rent'; $id = 'conf'; $old = doc_get('rent', 'conf') ?? []; $new = $old; $new['on'] = !$off; }
    if (!is_array($old) || !is_array($new)) return 'Service inconnu.';
    if ($old != $new) { rev_save($kind, $id, 'modification', $old, $by); doc_put($kind, $id, $new, $by); }
    audit($off ? 'pause_gestion' : 'reprise_gestion', $u, $kind, $id, $key . ($off ? ' : mis en pause' : ' : remis en vente'));
    return '';
}
function prix_route(array $u, string $path, string $method): never {
    $own = ($u['role'] ?? '') === 'owner';
    if (!$own && !in_array($u['role'] ?? '', ['gestion', 'manager'], true)) { http_response_code(403); shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Cette page est réservée à la direction.</p>'); }
    $msg = (string)($_GET['m'] ?? ''); $err = '';
    if ($method === 'POST') {
        if (!csrf_ok((string)($_POST['csrf'] ?? ''))) { http_response_code(403); shell($u, 'prix', 'Prix', '<p>Page expirée : rechargez-la.</p>'); }
        $do = (string)($_POST['do'] ?? ''); $key = (string)($_POST['key'] ?? '');
        if ($do === 'price') $err = gp_set_price($u, $key, (int)($_POST['price'] ?? 0));
        elseif ($do === 'pause' || $do === 'resume') $err = gp_set_pause($u, $key, $do === 'pause');
        elseif ($do === 'pct' && $own) { $v = (int)($_POST['pct'] ?? 100); nt_meta_set('gst_pct', (string)max(100, min(GP_PCT_MAX, $v))); audit('prix_gestion_pct', $u, '', '', 'Fourchette ' . max(100, min(GP_PCT_MAX, $v)) . ' %'); }
        elseif ($do === 'ref' && $own) { nt_meta_set('gst_ref', '{}'); audit('prix_gestion_ref', $u, '', '', 'Références remises aux prix actuels'); }
        else $err = 'Action impossible.';
        if ($err === '') { header('Location: /prix?m=ok', true, 303); exit; }
    }
    $pct = gp_pct(); $refs = gp_refs(); $o = '<h1>Prix et pauses</h1>';
    if ($msg === 'ok') $o .= '<p class="ok" role="status">Enregistré.</p>';
    if ($err !== '') $o .= '<p class="er" role="alert">' . h($err) . '</p>';
    $o .= $pct > 100 ? '<p class="hint">Chaque prix peut varier entre ' . (int)round(10000 / $pct) . ' % et ' . $pct . ' % du prix de référence.</p>' : '<p class="hint">Les prix ne peuvent pas être changés ici pour l\'instant : le propriétaire doit d\'abord fixer la fourchette.</p>';
    if ($own) $o .= '<form method="post" class="sv-card flat"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="pct"><label class="sv-f"><span>Fourchette autorisée à l\'équipe de gestion (100 = aucun changement ; 200 = de moitié à double)</span><input type="number" name="pct" min="100" max="' . GP_PCT_MAX . '" value="' . $pct . '"></label><button class="sv-btn">Enregistrer</button></form>'
        . '<form method="post" class="sv-card flat" onsubmit="return confirm(\'Prendre les prix actuels comme nouvelle référence ?\')"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="ref"><p class="hint">Après avoir changé un prix vous-même, remettez la référence aux prix actuels.</p><button class="sv-btn ghost">Prendre les prix actuels comme référence</button></form>';
    $g = ''; $rows = '<h2>Prix</h2>';
    foreach (gp_items() as $i) {
        if ($i['g'] !== $g) { $rows .= '<h3>' . h($i['g']) . '</h3>'; $g = $i['g']; }
        $ref = (int)($refs[$i['key']] ?? $i['p']); [$lo, $hi] = gp_range($ref, $pct); $csrf = '<input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="key" value="' . h($i['key']) . '">';
        $rows .= '<div class="sv-card flat"><b>' . h($i['n']) . '</b><form method="post" class="inl"><input type="hidden" name="do" value="price">' . $csrf . '<input type="number" name="price" value="' . $i['p'] . '" min="' . $lo . '" max="' . $hi . '" aria-label="Prix en MAD"' . ($pct > 100 ? '' : ' disabled') . '> MAD <small>(' . $lo . ' à ' . $hi . ')</small> <button class="sv-btn"' . ($pct > 100 ? '' : ' disabled') . '>Changer</button></form></div>';
    }
    $rows .= '<h2>Mettre en pause</h2>'; $g = '';
    foreach (gp_pauses() as $i) {
        if ($i['g'] !== $g) { $rows .= '<h3>' . h($i['g']) . '</h3>'; $g = $i['g']; }
        $rows .= '<div class="sv-card flat"><b>' . h($i['n']) . '</b>' . ($i['off'] ? ' <span class="sv-tm-b">En pause</span>' : '') . '<form method="post" class="inl"><input type="hidden" name="do" value="' . ($i['off'] ? 'resume' : 'pause') . '"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="key" value="' . h($i['key']) . '"><button class="sv-btn ghost">' . ($i['off'] ? 'Remettre en vente' : 'Mettre en pause') . '</button></form></div>';
    }
    shell($u, 'prix', 'Prix et pauses', $o . $rows);
}
