<?php
declare(strict_types=1);
/* Prix rapides et pauses (30-déc, Khadija et Yassine) : l'équipe de gestion règle à la main le prix d'un appartement ou d'une excursion et met une excursion en pause.
   Le prix reste dans une fourchette autour d'un prix de RÉFÉRENCE : de réf × 100/pct jusqu'à réf × pct/100 (pct fixé par un propriétaire, 200 = de moitié à double).
   Tant que le propriétaire n'a pas fixé le pourcentage (ou s'il vaut 100), aucun prix ne bouge. La référence est le prix du moment, gardé à la première modification ;
   un propriétaire peut la remettre au prix actuel. Rien d'autre n'est modifié ici : le serveur vérifie la fourchette, jamais le navigateur. */
const GP_PCT_MAX = 500;
function gp_pct(): int { $v = (int)(nt_meta_get('gst_pct') ?? 100); return max(100, min(GP_PCT_MAX, $v)); }
function gp_refs(): array { $j = json_decode((string)(nt_meta_get('gst_ref') ?? ''), true); return is_array($j) ? $j : []; }
function gp_items(): array {
    $o = []; $all = doc_all();
    foreach ($all['acc'] ?? [] as $a) foreach ($a['units'] ?? [] as $un) if (isset($un['id'], $un['p']) && is_numeric($un['p'])) $o[] = ['key' => 'acc:' . $a['id'] . ':' . $un['id'], 'g' => 'Logements', 'n' => trim((string)($a['name'] ?? $a['id'])) . ' · ' . trim((string)($un['n'] ?? $un['id'])), 'p' => (int)$un['p']];
    foreach ($all['exc'] ?? [] as $e) if (isset($e['id']) && is_numeric($e['p'] ?? null)) $o[] = ['key' => 'exc:' . $e['id'], 'g' => 'Excursions', 'n' => trim((string)($e['n'] ?? $e['id'])), 'p' => (int)$e['p'], 'off' => !empty($e['soldout'])];
    return $o;
}
function gp_range(int $ref, int $pct): array { return [(int)ceil($ref * 100 / $pct), (int)floor($ref * $pct / 100)]; }
function gp_set_price(array $u, string $key, int $price): string {
    $pct = gp_pct(); if ($pct <= 100) return 'Le pourcentage n\'est pas encore fixé par le propriétaire.';
    $item = null; foreach (gp_items() as $i) if ($i['key'] === $key) $item = $i;
    if (!$item) return 'Service inconnu.';
    $refs = gp_refs(); $ref = (int)($refs[$key] ?? $item['p']); if ($ref <= 0) return 'Prix de référence invalide.';
    [$lo, $hi] = gp_range($ref, $pct);
    if ($price < $lo || $price > $hi) return 'Le prix doit rester entre ' . $lo . ' et ' . $hi . ' MAD.';
    $parts = explode(':', $key); $by = (string)$u['username'];
    $d = doc_get($parts[0], $parts[1]); if (!$d) return 'Service inconnu.';
    $old = $d;
    if ($parts[0] === 'acc') { $hit = false; foreach ($d['units'] as $i => $un) if (($un['id'] ?? '') === ($parts[2] ?? '')) { $d['units'][$i]['p'] = $price; $hit = true; } if (!$hit) return 'Service inconnu.'; }
    else $d['p'] = $price;
    if (!isset($refs[$key])) { $refs[$key] = $ref; nt_meta_set('gst_ref', json_encode($refs)); }
    if ($old != $d) { rev_save($parts[0], $parts[1], 'modification', $old, $by); doc_put($parts[0], $parts[1], $d, $by); }
    audit('prix_gestion', $u, $parts[0], $parts[1], $key . ' : ' . $item['p'] . ' → ' . $price . ' MAD (référence ' . $ref . ')');
    return '';
}
function gp_set_pause(array $u, string $key, bool $off): string {
    $parts = explode(':', $key); if (($parts[0] ?? '') !== 'exc' || !isset($parts[1])) return 'Service inconnu.';
    $d = doc_get('exc', $parts[1]); if (!$d) return 'Service inconnu.';
    $old = $d; if ($off) $d['soldout'] = true; else unset($d['soldout']);
    if ($old != $d) { rev_save('exc', $parts[1], 'modification', $old, (string)$u['username']); doc_put('exc', $parts[1], $d, (string)$u['username']); }
    audit($off ? 'pause_gestion' : 'reprise_gestion', $u, 'exc', $parts[1], $off ? 'Excursion mise en pause (complet)' : 'Excursion remise en vente');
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
    $g = ''; $rows = '';
    foreach (gp_items() as $i) {
        if ($i['g'] !== $g) { $rows .= '<h2>' . h($i['g']) . '</h2>'; $g = $i['g']; }
        $ref = (int)($refs[$i['key']] ?? $i['p']); [$lo, $hi] = gp_range($ref, $pct); $csrf = '<input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="key" value="' . h($i['key']) . '">';
        $rows .= '<div class="sv-card flat"><b>' . h($i['n']) . '</b>' . (!empty($i['off']) ? ' <span class="sv-tm-b">En pause</span>' : '')
            . '<form method="post" class="inl"><input type="hidden" name="do" value="price">' . $csrf . '<input type="number" name="price" value="' . $i['p'] . '" min="' . $lo . '" max="' . $hi . '" aria-label="Prix en MAD"' . ($pct > 100 ? '' : ' disabled') . '> MAD <small>(' . $lo . ' à ' . $hi . ')</small> <button class="sv-btn"' . ($pct > 100 ? '' : ' disabled') . '>Changer</button></form>'
            . ($i['g'] === 'Excursions' ? '<form method="post" class="inl"><input type="hidden" name="do" value="' . (!empty($i['off']) ? 'resume' : 'pause') . '">' . $csrf . '<button class="sv-btn ghost">' . (!empty($i['off']) ? 'Remettre en vente' : 'Mettre en pause') . '</button></form>' : '') . '</div>';
    }
    shell($u, 'prix', 'Prix et pauses', $o . $rows);
}
