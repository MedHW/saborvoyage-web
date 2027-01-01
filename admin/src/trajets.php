<?php
declare(strict_types=1);
/* Trajets personnalisés (1-janv., Mohamed) : un prix fixe d'une VILLE entière à une autre ville, ou d'une ville à un AÉROPORT (et inversement).
   « Agadir » ne comprend pas l'aéroport d'Agadir : Agadir → Essaouira et Aéroport d'Agadir → Essaouira sont deux trajets distincts, chacun son prix.
   Les règles vivent dans le document tarif/conf, clé « special » (la même que celle lue par special_rule() sur le serveur) : cette page n'est que la liste et son éditeur.
   Direction et Coordination voient EXACTEMENT la même liste. Direction modifie tout ; Coordination ne change que les PRIX, et seulement si la direction a allumé l'interrupteur (meta gst_tr_prix).
   Les anciennes règles sur un lieu précis (hôtel, riad…) restent visibles à part, intactes : c'est à la direction de décider. */
function trp_cities(): array {
    $o = []; foreach (loc_base() as $b) if ($b['type'] !== 'air' && !in_array(norm_txt($b['city']), ['agafay', 'ourika', 'imlil', 'oukaimeden', 'lalla takerkoust'], true)) $o[$b['city']] = true;
    $o = array_keys($o); sort($o, SORT_LOCALE_STRING); return $o;
}
function trp_airports(): array { $o = []; foreach (loc_base() as $b) if ($b['type'] === 'air') $o[$b['id']] = $b['name']; return $o; }
function trp_switch_on(): bool { return nt_meta_get('gst_tr_prix') === '1'; }
/** Qui peut changer les prix de cette liste : la direction toujours ; Coordination seulement si l'interrupteur est allumé. */
function trp_can_price(array $u): bool { $r = (string)($u['role'] ?? ''); return $r === 'owner' || ($r === 'gestion' && trp_switch_on()); }
function trp_can_structure(array $u): bool { return ($u['role'] ?? '') === 'owner'; }
/** Genre d'une extrémité : 'city', 'air' (un aéroport du catalogue) ou 'precise' (tout autre lieu). */
function trp_kind(array $e): string {
    if (($e['t'] ?? '') === 'city') return 'city';
    if (($e['t'] ?? '') === 'place' && (loc_base()[$e['v'] ?? '']['type'] ?? '') === 'air') return 'air';
    return 'precise';
}
function trp_label(array $e): string {
    if (($e['t'] ?? '') === 'city') return (string)$e['v'];
    if (($e['t'] ?? '') === 'gid') return (string)($e['n'] ?? '') !== '' ? (string)$e['n'] : 'Lieu Google';
    return (string)(loc_base()[$e['v'] ?? '']['name'] ?? ($e['v'] ?? ''));
}
function trp_rules(): array { return tarif_conf()['special']; }
function trp_sig(array $r): string { return substr(sha1(json_encode([$r['from'], $r['to']])), 0, 10); }
function trp_end_parse(string $kind, string $val): ?array {
    if ($kind === 'city') return in_array($val, trp_cities(), true) ? ['t' => 'city', 'v' => $val] : null;
    if ($kind === 'air') return isset(trp_airports()[$val]) ? ['t' => 'place', 'v' => $val] : null;
    return null;
}
function trp_save(array $u, array $list, string $detail): void {
    $old = doc_get('tarif', 'conf') ?? []; $new = $old; $new['special'] = array_values($list);
    if ($old != $new) { rev_save('tarif', 'conf', 'modification', $old, (string)$u['username']); doc_put('tarif', 'conf', $new, (string)$u['username']); }
    audit('trajets_perso', $u, 'tarif', 'conf', $detail);
}
function trp_price(string $s): int { $n = (int)round((float)str_replace([' ', ','], ['', '.'], $s)); return $n > 0 && $n < 100000 ? $n : 0; }
/** Applique une action de la page ; renvoie le message d'erreur ('' si tout va bien). Le serveur décide, jamais le navigateur. */
function trp_do(array $u, string $do, array $p): string {
    $list = trp_rules(); $i = null;
    if (in_array($do, ['price', 'on', 'del', 'both'], true)) { foreach ($list as $k => $r) if (trp_sig($r) === (string)($p['sig'] ?? '')) $i = $k; if ($i === null) return 'Trajet introuvable : rechargez la page.'; }
    if ($do === 'price') {
        if (!trp_can_price($u)) return 'Vous ne pouvez pas changer les prix de cette liste.';
        $pr = trp_price((string)($p['price'] ?? '')); if (!$pr) return 'Indiquez un prix en MAD.';
        $old = $list[$i]['price']; $list[$i]['price'] = $pr;
        trp_save($u, $list, trp_label($list[$i]['from']) . ' ↔ ' . trp_label($list[$i]['to']) . ' : ' . $old . ' → ' . $pr . ' MAD'); return '';
    }
    if (!trp_can_structure($u)) return 'Seule la direction ajoute, retire ou désactive un trajet.';
    if ($do === 'on') { $list[$i]['on'] = !$list[$i]['on']; trp_save($u, $list, trp_label($list[$i]['from']) . ' ↔ ' . trp_label($list[$i]['to']) . ($list[$i]['on'] ? ' : activé' : ' : désactivé')); return ''; }
    if ($do === 'both') { $list[$i]['both'] = !$list[$i]['both']; trp_save($u, $list, trp_label($list[$i]['from']) . ' ↔ ' . trp_label($list[$i]['to']) . ($list[$i]['both'] ? ' : aller et retour' : ' : aller seulement')); return ''; }
    if ($do === 'del') { $r = $list[$i]; array_splice($list, $i, 1); trp_save($u, $list, trp_label($r['from']) . ' ↔ ' . trp_label($r['to']) . ' : retiré'); return ''; }
    if ($do === 'add') {
        $f = trp_end_parse((string)($p['fk'] ?? ''), (string)($p['fv'] ?? '')); $t = trp_end_parse((string)($p['tk'] ?? ''), (string)($p['tv'] ?? ''));
        if (!$f || !$t) return 'Choisissez le départ et l\'arrivée dans les listes.';
        if ($f == $t) return 'Le départ et l\'arrivée sont identiques.';
        $pr = trp_price((string)($p['price'] ?? '')); if (!$pr) return 'Indiquez un prix en MAD.';
        $both = ($p['both'] ?? '1') !== '0';
        foreach ($list as $r) if (($r['from'] == $f && $r['to'] == $t) || (($r['both'] || $both) && $r['from'] == $t && $r['to'] == $f)) return 'Ce trajet existe déjà (modifiez son prix dans la liste).';
        $list[] = ['from' => $f, 'to' => $t, 'price' => $pr, 'both' => $both, 'on' => true];
        trp_save($u, $list, trp_label($f) . ($both ? ' ↔ ' : ' → ') . trp_label($t) . ' : ajouté à ' . $pr . ' MAD'); return '';
    }
    if ($do === 'switch') { nt_meta_set('gst_tr_prix', ($p['v'] ?? '') === '1' ? '1' : '0'); audit('trajets_perso_switch', $u, '', '', 'Coordination peut changer les prix : ' . (($p['v'] ?? '') === '1' ? 'oui' : 'non')); return ''; }
    return 'Action impossible.';
}
function trp_route(array $u, string $path, string $method): never {
    $role = (string)($u['role'] ?? '');
    if (!in_array($role, ['owner', 'gestion', 'manager'], true)) { http_response_code(403); shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Cette page est réservée à la direction.</p>'); }
    $err = '';
    if ($method === 'POST') {
        if (!csrf_ok((string)($_POST['csrf'] ?? ''))) { http_response_code(403); shell($u, 'trajets-perso', 'Trajets', '<p>Page expirée : rechargez-la.</p>'); }
        $err = trp_do($u, (string)($_POST['do'] ?? ''), $_POST);
        if ($err === '') { header('Location: /trajets-perso?m=ok', true, 303); exit; }
        http_response_code((str_contains($err, 'ne pouvez pas') || str_starts_with($err, 'Seule')) ? 403 : 422);
    }
    trp_view($u, (string)($_GET['m'] ?? ''), $err);
}
function trp_view(array $u, string $msg, string $err): never {
    $cp = trp_can_price($u); $cs = trp_can_structure($u); $tok = '<input type="hidden" name="csrf" value="' . h(csrf()) . '">';
    $rows = ''; $prec = ''; $n = 0;
    foreach (trp_rules() as $r) {
        $kf = trp_kind($r['from']); $kt = trp_kind($r['to']); $p = $kf === 'precise' || $kt === 'precise';
        $f = trp_label($r['from']); $t = trp_label($r['to']); $sig = h(trp_sig($r));
        $tag = static fn(string $k): string => $k === 'air' ? 'Aéroport' : ($k === 'city' ? 'Ville' : 'Lieu précis');
        $form = fn(string $do, string $in) => '<form method="post" action="/trajets-perso">' . $tok . '<input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="sig" value="' . $sig . '">' . $in . '</form>';
        $priceCell = $cp ? $form('price', '<input class="tp-in" name="price" type="number" min="1" max="99999" inputmode="numeric" value="' . (int)$r['price'] . '" aria-label="Prix en MAD"><button class="tp-b">OK</button>') : '<b>' . number_format((int)$r['price'], 0, ',', ' ') . ' MAD</b>';
        $acts = $cs ? $form('on', '<button class="tp-b ghost">' . ($r['on'] ? 'Désactiver' : 'Activer') . '</button>') . $form('both', '<button class="tp-b ghost">' . ($r['both'] ? 'Aller seulement' : 'Aller et retour') . '</button>') . '<form method="post" action="/trajets-perso" data-c="Retirer ce trajet de la liste ?">' . $tok . '<input type="hidden" name="do" value="del"><input type="hidden" name="sig" value="' . $sig . '"><button class="tp-b ghost bad">Retirer</button></form>' : '';
        $tr = '<tr data-q="' . h(mb_strtolower($f . ' ' . $t)) . '" data-p="' . (int)$r['price'] . '" data-n="' . h(mb_strtolower($f)) . '" data-k="' . ($p ? 'precise' : ($kf === 'air' || $kt === 'air' ? 'air' : 'city')) . '"' . ($r['on'] ? '' : ' class="off"') . '>'
            . '<td><b>' . h($f) . '</b><small>' . $tag($kf) . '</small></td><td class="tp-ar">' . ($r['both'] ? '⇄' : '→') . '</td><td><b>' . h($t) . '</b><small>' . $tag($kt) . '</small></td>'
            . '<td class="tp-pr">' . $priceCell . (!empty($r['pv']) ? '<small>Prix propres à chaque véhicule</small>' : '<small>Tous véhicules</small>') . '</td><td class="tp-st">' . ($r['on'] ? 'Actif' : 'Désactivé') . '</td><td class="tp-ac">' . $acts . '</td></tr>';
        if ($p) $prec .= $tr; else { $rows .= $tr; $n++; }
    }
    $th = '<thead><tr><th><button type="button" data-s="n">Départ</button></th><th></th><th>Arrivée</th><th><button type="button" data-s="p">Prix</button></th><th>État</th><th></th></tr></thead>';
    $opt = function (array $l, string $sel = '') { $o = ''; foreach ($l as $k => $v) $o .= '<option value="' . h((string)$k) . '">' . h($v) . '</option>'; return $o; };
    $cit = array_combine(trp_cities(), trp_cities()); $air = trp_airports();
    $end = fn(string $w, string $lab) => '<fieldset><legend>' . $lab . '</legend><select name="' . $w . 'k" data-k><option value="city">Ville entière</option><option value="air">Aéroport</option></select>'
        . '<select name="' . $w . 'v" data-city>' . $opt($cit) . '</select><select name="' . $w . 'v" data-air disabled hidden>' . $opt($air) . '</select></fieldset>';
    $add = $cs ? '<details class="tp-add"><summary>Ajouter un trajet</summary><form method="post" action="/trajets-perso">' . $tok . '<input type="hidden" name="do" value="add">' . $end('f', 'Départ') . $end('t', 'Arrivée')
        . '<label>Prix (MAD)<input class="tp-in" name="price" type="number" min="1" max="99999" inputmode="numeric" required></label><label class="tp-ck"><input type="checkbox" name="both" value="1" checked> Aussi dans l\'autre sens</label><button class="tp-b">Ajouter</button></form></details>' : '';
    $sw = $cs ? '<form method="post" action="/trajets-perso" class="tp-sw">' . $tok . '<input type="hidden" name="do" value="switch"><input type="hidden" name="v" value="' . (trp_switch_on() ? '0' : '1') . '"><span>Coordination peut changer les prix de cette liste : <b>' . (trp_switch_on() ? 'oui' : 'non') . '</b></span><button class="tp-b ghost">' . (trp_switch_on() ? 'Éteindre' : 'Allumer') . '</button></form>' : '';
    $who = $cs ? '' : '<p class="tp-note">' . ($cp ? 'La direction vous a ouvert le changement de prix : vous pouvez modifier les prix, rien d\'autre.' : 'Vous voyez la même liste que la direction, en lecture seule.') . '</p>';
    $o = '<h1>Trajets personnalisés</h1><p class="tp-lead">Un prix fixe d\'une ville à une autre, ou d\'une ville à un aéroport. « Agadir » ne comprend pas l\'aéroport d\'Agadir : ce sont deux trajets différents.</p>'
        . ($msg === 'ok' ? '<p class="tp-ok" role="status">Enregistré.</p>' : '') . ($err !== '' ? '<p class="tp-bad" role="alert">' . h($err) . '</p>' : '') . $who . $sw
        . '<div class="tp-bar"><input type="search" id="tp-q" placeholder="Filtrer par nom" aria-label="Filtrer par nom"><select id="tp-k" aria-label="Type"><option value="">Tous</option><option value="city">Ville ↔ ville</option><option value="air">Avec un aéroport</option></select><span id="tp-c">' . $n . ' trajets</span></div>'
        . '<table class="tp-t" id="tp-t">' . $th . '<tbody>' . ($rows ?: '<tr class="tp-empty"><td colspan="6">Aucun trajet personnalisé pour le moment.</td></tr>') . '</tbody></table>' . $add;
    if ($prec !== '') $o .= '<h2 class="tp-h2">Lieux précis (anciens trajets)</h2><p class="tp-lead">Ces trajets visent un hôtel ou une adresse, pas une ville. Ils sont gardés tels quels, prix compris. À la direction de décider de les garder ou de les retirer.</p><table class="tp-t">' . $th . '<tbody>' . $prec . '</tbody></table>';
    shell($u, 'trajets-perso', 'Trajets personnalisés', '<link rel="stylesheet" href="/assets/trajets.css?v=' . av('trajets.css') . '"><div class="tp">' . $o . '</div><script src="/assets/trajets.js?v=' . av('trajets.js') . '"></script>');
}
