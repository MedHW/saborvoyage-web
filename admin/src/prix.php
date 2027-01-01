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
    // Transferts et chauffeur privé : leurs prix ne se changent pas ici (décision de Mohamed, 30-déc). Seule la pause est permise.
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
/** Service (interrupteur de Équipe) dont dépend une clé de prix. */
function gp_svc(string $key): string { $p = explode(':', $key); return $p[0] === 'acc' ? 'acc' : ($p[0] === 'rc' ? 'rent' : ($p[0] === 'exc' ? pxr_exc_svc(doc_get('exc', (string)($p[1] ?? ''))) : ($p[0] === 'ch' ? 'chauf' : 'trf'))); }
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
    if (!pxr_can($u, gp_svc($key))) return 'Ce prix est réservé à la direction.';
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
    prix_view($u, $own, $msg, $err);
}

/** Une carte par service : photo, prix, en vente ou non, et l'état de l'appartement. Une touche ouvre la fiche (day.css). */
function prix_view(array $u, bool $own, string $msg, string $err): never {
    ensure_clean_schema(); $pct = gp_pct(); $refs = gp_refs(); $S = [];
    foreach (gp_items() as $i) { $p = explode(':', $i['key']); $id = $p[0] . ':' . $p[1] . ($p[0] === 'acc' ? ':' . $p[2] : '');
        $S[$id] ??= ['g' => $i['g'], 'n' => $i['n'], 'p' => [], 'ph' => $p[0] === 'rc' ? rent_photo($p[1]) : svc_photo($p[0], $p[1], $p[2] ?? ''), 'pause' => $p[0] === 'rc' ? '' : 'ps:' . $id, 'apt' => $p[0] === 'acc' ? $p[1] . '--' . $p[2] : '', 'k' => ['acc' => 'acc', 'exc' => 'exc', 'rc' => 'rent'][$p[0]], 'off' => false];
        if ($p[0] === 'rc') { $S[$id]['n'] = RENT_CATS[$p[1]]['n']; $S[$id]['g'] = 'Location de voitures'; }
        if ($p[0] === 'exc' && (doc_get('exc', $p[1])['t'] ?? '') === 'att') $S[$id]['g'] = 'Attractions';
        $S[$id]['p'][] = ['key' => $i['key'], 'v' => $i['p'], 'l' => $p[0] === 'rc' ? ($p[2] === 'auto' ? 'Boîte automatique, par 24 h' : 'Boîte manuelle, par 24 h') : ($p[0] === 'acc' ? 'Prix par nuit' : 'Prix')]; }
    $glob = []; foreach (gp_pauses() as $x) { $id = substr($x['key'], 3); if (isset($S[$id])) $S[$id]['off'] = $x['off']; elseif ($x['g'] === 'Logements' || $x['g'] === 'Excursions') $S[$id] = ['g' => $x['g'], 'n' => $x['n'], 'p' => [], 'ph' => svc_photo(...array_pad(explode(':', $id), 3, '')), 'pause' => $x['key'], 'apt' => str_starts_with($id, 'acc:') ? substr(strtr($id, [':' => '--']), 5) : '', 'k' => substr($id, 0, 3), 'off' => $x['off']]; else $glob[] = $x; }
    $tok = '<input type="hidden" name="csrf" value="' . h(csrf()) . '">'; $f = fn(string $do, string $key, string $in) => '<form method="post" action="/prix">' . $tok . '<input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="key" value="' . h($key) . '">' . $in . '</form>';
    $sw = fn(string $key, bool $off, string $name) => $f($off ? 'resume' : 'pause', $key, '<button class="prx-sw" role="switch" aria-checked="' . ($off ? 'false' : 'true') . '" aria-label="' . h($name) . ' : en vente"><i></i></button>');
    $G = ['Excursions' => [], 'Attractions' => [], 'Logements' => [], 'Location de voitures' => []]; foreach ($S as $id => $s) $G[$s['g']][$id] = $s;
    $o = ''; $tpl = '';
    foreach ($G as $g => $l) { if (!$l) continue; $o .= '<section class="prx-g"><h2>' . h($g === 'Logements' ? 'Appartements' : $g) . '</h2><div class="prx-l">';
        foreach ($l as $id => $s) { $lo = $s['p'] ? min(array_column($s['p'], 'v')) : 0; $st = $s['apt'] !== '' ? cl_state($s['apt'])['state'] : ''; $iss = $s['apt'] !== '' ? count(cl_open_issues($s['apt'])) : 0;
            $tag = $iss ? 'Problème' : ($st === 'clean' ? 'À nettoyer' : '');
            $o .= '<button type="button" class="prx-t k-' . $s['k'] . ($s['off'] ? ' off' : '') . '" data-o="' . h($id) . '"' . ($s['ph'] !== '' ? ' style="background-image:linear-gradient(#0001 8%,#0009 52%,#000e),url(\'' . h($s['ph']) . '\')"' : '') . '>' . ($tag ? '<em>' . $tag . '</em>' : '') . '<b class="notranslate">' . h($s['n']) . '</b><span>' . ($s['off'] ? 'En pause' : ($lo ? h(quo_mad($lo * 100)) . ' MAD' : 'En vente')) . '</span></button>';
            $c = '<div class="dy-fh k-' . $s['k'] . '"' . ($s['ph'] !== '' ? ' style="background-image:linear-gradient(#0002,#000b 62%,#000d),url(\'' . h($s['ph']) . '\')"' : '') . '><button type="button" class="dy-x" data-x aria-label="Fermer">' . n3_i('x', 22) . '</button><h2 class="notranslate">' . h($s['n']) . '</h2><p>' . h($g === 'Logements' ? 'Appartements' : $g) . '</p></div><div class="dy-fb">';
            if ($s['pause'] !== '') $c .= '<div class="prx-on"><div><b>En vente sur le site</b><small>' . ($s['off'] ? 'En pause : personne ne peut réserver.' : 'Les clients peuvent réserver.') . '</small></div>' . $sw($s['pause'], $s['off'], $s['n']) . '</div>';
            foreach ($s['p'] as $x) { $ref = (int)($refs[$x['key']] ?? $x['v']); [$a, $b] = gp_range($ref, $pct); $ok = $pct > 100 && pxr_can($u, gp_svc($x['key'])); $step = $x['v'] >= 1000 ? 50 : 10;
                $c .= $f('price', $x['key'], '<p>' . $x['l'] . '</p><div class="prx-p"><button type="button" data-d="-' . $step . '" aria-label="Baisser"' . ($ok ? '' : ' disabled') . '>−</button><input name="price" type="number" inputmode="numeric" value="' . $x['v'] . '" min="' . $a . '" max="' . $b . '" aria-label="Prix en MAD"' . ($ok ? '' : ' disabled') . '><span>MAD</span><button type="button" data-d="' . $step . '" aria-label="Monter"' . ($ok ? '' : ' disabled') . '>+</button></div>' . ($ok ? '<small class="prx-r"><span>Entre</span> ' . quo_mad($a * 100) . ' <span>et</span> ' . quo_mad($b * 100) . ' MAD</small><button class="prx-go">Enregistrer le prix</button>' : '')); }
            if ($s['p'] && $pct <= 100) $c .= '<p class="prx-r">' . ($own ? 'Fixez d\'abord la fourchette, en bas de la page.' : 'Le propriétaire n\'a pas encore ouvert les changements de prix.') . '</p>';
            if ($s['apt'] !== '') $c .= '<div class="dy-ac"><a href="/appartements/fiche?k=' . h(rawurlencode($s['apt'])) . '">État de l\'appartement</a></div>';
            $tpl .= '<template data-f="' . h($id) . '">' . $c . '</div></template>'; }
        $o .= '</div></section>'; }
    $sl = ''; foreach ($glob as $x) $sl .= '<div class="prx-on"><div><b>' . h($x['n']) . '</b><small>' . ($x['off'] ? 'En pause' : 'En vente') . '</small></div>' . $sw($x['key'], $x['off'], $x['n']) . '</div>';
    if ($sl !== '') $o .= '<section class="prx-g"><h2>Tout arrêter, tout reprendre</h2><p class="hint">Les prix des trajets viennent du site et ne se changent pas ici.</p><div class="prx-s">' . $sl . '</div></section>';
    if ($own) $o .= '<section class="prx-g"><h2>Fourchette de l\'équipe</h2><div class="prx-s prx-w"><form method="post" action="/prix">' . $tok . '<input type="hidden" name="do" value="pct"><label class="sv-f"><span>100 : aucun changement. 200 : de la moitié au double.</span><input type="number" name="pct" min="100" max="' . GP_PCT_MAX . '" value="' . $pct . '"></label><button class="sv-btn">Enregistrer</button></form>'
        . '<form method="post" action="/prix" data-c="Prendre les prix actuels comme nouvelle référence ?">' . $tok . '<input type="hidden" name="do" value="ref"><p>La fourchette se calcule à partir d\'un prix de référence.</p><button class="sv-btn ghost">Repartir des prix actuels</button></form></div></section>';
    shell($u, 'prix', 'Prix', '<link rel="stylesheet" href="/assets/day.css?v=' . av('day.css') . '"><link rel="stylesheet" href="/assets/prix.css?v=' . av('prix.css') . '"><div class="prx"><h1>Prix</h1>'
        . ($msg === 'ok' ? '<p class="rs-note ok" role="status">Enregistré.</p>' : '') . ($err !== '' ? '<p class="rs-note bad" role="alert">' . h($err) . '</p>' : '') . $o . $tpl . '</div><script src="/assets/prix.js?v=' . av('prix.js') . '"></script>');
}
