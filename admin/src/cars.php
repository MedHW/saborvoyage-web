<?php
declare(strict_types=1);
/* Véhicules (/vehicules), réservé à la direction (propriétaires) : la même liste que dans l'application (vehicle.php).
   Ajout, modification, retrait. Retirer désactive la voiture : son historique reste. */
function cars_route(array $u, string $path, string $method): never {
    if (($u['role'] ?? '') !== 'owner' && !(($u['role'] ?? '') === 'gestion' && $method === 'GET')) { http_response_code(403); shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Cette page est réservée à la direction.</p>'); }
    ensure_tc_schema(); ensure_app_schema(); veh_schema(); ensure_task_schema();
    if ($path !== '/vehicules') { http_response_code(404); shell($u, 'cars', 'Introuvable', '<p>Page introuvable.</p>'); }
    $msg = '';
    if ($method === 'POST') {
        if (!csrf_ok((string)($_POST['csrf'] ?? ''))) { http_response_code(403); shell($u, 'cars', 'Véhicules', '<p>Page expirée : rechargez-la.</p>'); }
        $do = (string)($_POST['do'] ?? ''); $id = (int)($_POST['id'] ?? 0);
        $plate = (string)($_POST['plate'] ?? ''); $label = (string)($_POST['label'] ?? ''); $emoji = (string)($_POST['emoji'] ?? '');
        $who = ['id' => $u['id'], 'username' => $u['username']];
        [$okc, $err] = match ($do) {
            'add' => veh_car_insert($who, $plate, $label, $emoji),
            'save' => veh_car_update($who, $id, $plate, $label, $emoji),
            'off' => veh_car_disable($who, $id),
            'fix' => veh_fault_fix($who, $id, (string)($_POST['item'] ?? ''), (string)($u['name'] ?? $u['username'])),
            'km' => veh_km_fix($who, $id, (string)($_POST['km'] ?? ''), (string)($_POST['why'] ?? '')),
            default => [false, 'do'],
        };
        if ($okc) { header('Location: /vehicules?ok=1', true, 303); exit; }
        $msg = ['plate' => 'Immatriculation invalide (3 à 20 lettres, chiffres ou tirets).', 'dup' => 'Cette immatriculation existe déjà.', 'emoji' => 'Mascotte inconnue.', 'car' => 'Voiture introuvable.', 'km' => 'Kilométrage invalide.', 'none' => 'Cette panne est déjà réglée.'][$err] ?? 'Action impossible.';
    }
    $tok = h(csrf());
    $pick = fn(string $cur) => '<fieldset class="vc-e"><legend>Mascotte</legend>' . implode('', array_map(fn($e) => '<label><input type="radio" name="emoji" value="' . $e . '"' . ($cur === $e ? ' checked' : '') . '><span>' . $e . '</span></label>', VEH_EMOJIS)) . '</fieldset>';
    $fields = fn(array $c) => '<div class="vc-f"><label>Immatriculation<input name="plate" required maxlength="20" value="' . h($c['plate']) . '" autocomplete="off"></label><label>Nom du véhicule<input name="label" maxlength="60" value="' . h($c['label']) . '" autocomplete="off" placeholder="Vito noir"></label></div>' . $pick($c['emoji']);
    $rows = ''; $ro = ($u['role'] ?? '') === 'gestion';   // Gestion : l'état de chaque voiture, sans formulaire
    foreach (veh_cars_view() as $c) {
        $cur = veh_floor($c['id']); $km = $cur !== null ? number_format($cur, 0, ',', ' ') . ' km' : 'Pas encore de relevé';
        if ($ro) { $nf = count($c['faults']); $rows .= '<div class="vc"><div style="display:flex;gap:12px;align-items:center;padding:12px 14px"><span class="vc-m">' . ($c['emoji'] !== '' ? h($c['emoji']) : '·') . '</span><span><b>' . h($c['label'] !== '' ? $c['label'] : $c['plate']) . '</b><br><small>' . h($c['plate'] . ' · ' . $km) . '</small></span><i style="margin-left:auto">' . ($nf ? '<u>' . $nf . ($nf > 1 ? ' pannes' : ' panne') . '</u>' : 'Aucune panne') . '</i></div></div>'; continue; }
        $rows .= '<details class="vc"><summary><span class="vc-m">' . ($c['emoji'] !== '' ? h($c['emoji']) : '·') . '</span><span><b>' . h($c['label'] !== '' ? $c['label'] : $c['plate']) . '</b><small>' . h($c['plate'] . ' · ' . $km) . '</small></span><i>' . ($c['faults'] ? '<u>' . count($c['faults']) . (count($c['faults']) > 1 ? ' pannes' : ' panne') . '</u>' : 'Ouvrir') . '</i></summary>' . cars_faults($c, $tok) . cars_log($c['id'])
            . '<form method="post" action="/vehicules" class="vc-k"><input type="hidden" name="csrf" value="' . $tok . '"><input type="hidden" name="id" value="' . $c['id'] . '"><label>Corriger le kilométrage<input name="km" inputmode="numeric" required maxlength="9" autocomplete="off"></label><label>Motif<input name="why" maxlength="120" autocomplete="off"></label><button class="sv-btn" name="do" value="km">Corriger</button></form>'
            . '<form method="post" action="/vehicules"><input type="hidden" name="csrf" value="' . $tok . '"><input type="hidden" name="id" value="' . $c['id'] . '">' . $fields($c)
            . '<p class="vc-a"><button class="sv-btn" name="do" value="save">Enregistrer</button><button class="vc-off" name="do" value="off" formnovalidate>Retirer ce véhicule</button></p></form></details>';
    }
    $css = '<style>.vcs{max-width:720px}.vcs h1{margin:0 0 4px}.vc-s{color:var(--ink2,#565a63);margin:0 0 18px}.vc{border:1px solid var(--line);border-radius:16px;margin-bottom:10px;background:var(--card,#fff)}.vc summary{display:flex;align-items:center;gap:14px;padding:12px 16px;cursor:pointer;list-style:none}.vc summary::-webkit-details-marker{display:none}.vc summary>span:nth-child(2){flex:1;display:grid;gap:2px}.vc small{color:var(--ink2,#565a63)}.vc i{font-style:normal;font-weight:600;font-size:14px}.vc-m{font-size:34px;line-height:1;width:44px;text-align:center}.vc form{padding:0 16px 14px}.vc-f{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px}.vc-f label{display:grid;gap:4px;font-weight:600;font-size:14px}.vc-e{border:0;padding:0;margin:14px 0;display:flex;flex-wrap:wrap;gap:6px}.vc-e legend{font-weight:600;font-size:14px;padding:0 0 6px}.vc-e input{position:absolute;opacity:0}.vc-e span{display:grid;place-items:center;width:46px;height:46px;border:1px solid var(--line);border-radius:12px;font-size:25px;cursor:pointer}.vc-e input:checked+span{border:2px solid currentColor}.vc-e input:focus-visible+span{outline:2px solid currentColor;outline-offset:2px}.vc-a{display:flex;gap:14px;align-items:center;flex-wrap:wrap}.vc-off{background:none;border:0;color:inherit;text-decoration:underline;cursor:pointer;font:inherit}.vc i u{text-decoration:none;color:#A23B22}.vc-p{list-style:none;margin:0;padding:0 16px 12px}.vc-p li{display:flex;gap:12px;align-items:center;flex-wrap:wrap;padding:10px 0;border-top:1px solid var(--line)}.vc-p li>span{flex:1;min-width:200px;display:grid;gap:2px}.vc-p form{padding:0}.vc-h{list-style:none;margin:0;padding:0 16px 10px}.vc-h li{padding:10px 0;border-top:1px solid var(--line);display:grid;gap:3px}.vc-h a{color:inherit}.vc-w{color:#A23B22;font-weight:600}.vc-k{display:flex;flex-wrap:wrap;gap:10px;align-items:end;border-bottom:1px solid var(--line);margin-bottom:12px}.vc-k label{display:grid;gap:4px;font-weight:600;font-size:14px}</style>';
    shell($u, 'cars', 'Véhicules', $css . '<div class="vcs"><h1>Véhicules</h1><p class="vc-s">La mascotte est celle posée près du compteur : elle doit se voir sur la photo du kilométrage.</p>'
        . ($msg !== '' ? '<p class="er" role="alert">' . h($msg) . '</p>' : '')
        . ($rows ?: '<p>Aucun véhicule enregistré.</p>')
        . ($ro ? '</div>' : '<details class="vc"' . ($rows === '' || $msg !== '' ? ' open' : '') . '><summary><span class="vc-m">＋</span><span><b>Ajouter un véhicule</b></span></summary><form method="post" action="/vehicules"><input type="hidden" name="csrf" value="' . $tok . '">'
        . $fields(['plate' => '', 'label' => '', 'emoji' => '']) . '<p class="vc-a"><button class="sv-btn" name="do" value="add">Ajouter</button></p></form></details></div>'));
}

/** Carnet d'une voiture : services (départ, arrivée, photos), relevés saisis à la main, corrections et chiffres refusés. Le plus récent d'abord. */
function cars_log(int $car, int $max = 30): string {
    $km = fn($n) => $n === null ? '—' : number_format((int)$n, 0, ',', ' ') . ' km';
    $at = fn(string $s) => (new DateTime($s, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Africa/Casablanca'))->format('d/m/Y H:i');
    $li = [];
    foreach (q('SELECT * FROM app_task WHERE car_id=? ORDER BY started_at DESC LIMIT ' . $max, [$car])->fetchAll() as $t) {
        $s = json_decode((string)$t['snap'], true) ?: []; $ph = []; $warn = [];
        foreach (q("SELECT * FROM app_rec WHERE ev=? AND kind IN ('odo_start','odo_end','km_mark') ORDER BY id", [$t['ev']])->fetchAll() as $r) {
            if ($r['file']) $ph[$r['kind']] = '<a href="/suivi/photo?id=' . (int)$r['file'] . '" target="_blank" rel="noopener">photo ' . ($r['kind'] === 'odo_start' ? 'départ' : 'arrivée') . '</a>';
            foreach (array_keys(json_decode((string)$r['data'], true) ?: []) as $k) $warn[] = ['low' => 'Inférieur au dernier relevé (envoyé sans réseau)', 'high' => 'Grand écart avec le dernier relevé, confirmé', 'short' => 'Moins que la distance du trajet, confirmé'][$k] ?? $k;
        }
        $what = isset($s['from'], $s['to']) && $s['to'] !== '' ? $s['from'] . ' → ' . $s['to'] : (string)($s['label'] ?? $t['ev']);
        $li[] = [$t['started_at'], '<b>' . h($km($t['km_start']) . ' → ' . $km($t['km_end'])) . '</b><span>' . h($t['who'] . ' · ' . $what) . '</span><small>' . h($at($t['started_at'])) . ($ph ? ' · ' . implode(' · ', $ph) : '') . '</small>' . ($warn ? '<span class="vc-w">' . h(implode(' · ', array_unique($warn))) . '</span>' : '')];
    }
    foreach (q("SELECT v.*, u.name FROM app_veh v LEFT JOIN cal_users u ON u.id=v.driver_id WHERE v.car_id=? AND v.ev='' ORDER BY v.id DESC LIMIT " . $max, [$car])->fetchAll() as $r)
        $li[] = [$r['created_at'], '<b>' . h($r['km'] === null ? 'État déclaré' : $km($r['km'])) . '</b><span>' . h($r['phase'] === 'fix' ? 'Corrigé par la direction · ' . $r['note'] : 'Relevé · ' . $r['name']) . '</span><small>' . h($at($r['created_at'])) . '</small>'];
    foreach (q("SELECT * FROM app_rec WHERE kind='km_no' ORDER BY id DESC LIMIT 200")->fetchAll() as $r)
        if ((int)((json_decode((string)$r['data'], true) ?: [])['car'] ?? 0) === $car) $li[] = [$r['created_at'], '<b class="vc-w">' . h($km($r['num']) . ' refusé') . '</b><span>' . h($r['by_name']) . '</span><small>' . h($at($r['created_at'])) . '</small>'];
    usort($li, fn($a, $b) => strcmp($b[0], $a[0]));
    return $li ? '<ul class="vc-h">' . implode('', array_map(fn($x) => '<li>' . $x[1] . '</li>', array_slice($li, 0, $max))) . '</ul>' : '';
}

/** Pannes ouvertes d'une voiture, avec le bouton « réglée », puis les dernières réparations. */
function cars_faults(array $c, string $tok): string {
    $n = ['oil' => 'Huile', 'battery' => 'Batterie', 'brakes' => 'Freins', 'adblue' => 'AdBlue', 'washer' => 'Lave-glace', 'tyres' => 'Pneus', 'lights' => 'Feux'];
    $at = fn(string $s) => (new DateTime($s, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Africa/Casablanca'))->format('d/m/Y H:i');
    $o = '';
    foreach ($c['faults'] as $f) $o .= '<li><span><b class="vc-w">' . h($n[$f['item']]) . '</b><small>' . h($f['by'] . ' · ' . $at($f['at']) . ($f['note'] !== '' ? ' · ' . $f['note'] : '')) . ($f['photo'] ? ' · <a href="/suivi/photo?id=' . $f['photo'] . '" target="_blank" rel="noopener">photo</a>' : '') . '</small></span>'
        . '<form method="post" action="/vehicules"><input type="hidden" name="csrf" value="' . $tok . '"><input type="hidden" name="id" value="' . $c['id'] . '"><input type="hidden" name="item" value="' . $f['item'] . '"><button class="sv-btn" name="do" value="fix">Réglée</button></form></li>';
    foreach ($c['fixed'] as $f) $o .= '<li><small>' . h($n[$f['item']] . ' · réglée par ' . $f['by'] . ' · ' . $at($f['at'])) . '</small></li>';
    return $o !== '' ? '<ul class="vc-p">' . $o . '</ul>' : '';
}
