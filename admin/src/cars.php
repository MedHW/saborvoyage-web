<?php
declare(strict_types=1);
/* Véhicules (/vehicules), réservé à la direction (propriétaires) : la même liste que dans l'application (vehicle.php).
   Ajout, modification, retrait. Retirer désactive la voiture : son historique reste. */
function cars_route(array $u, string $path, string $method): never {
    if (($u['role'] ?? '') !== 'owner') { http_response_code(403); shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Cette page est réservée à la direction.</p>'); }
    ensure_tc_schema(); ensure_app_schema(); veh_schema();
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
            default => [false, 'do'],
        };
        if ($okc) { header('Location: /vehicules?ok=1', true, 303); exit; }
        $msg = ['plate' => 'Immatriculation invalide (3 à 20 lettres, chiffres ou tirets).', 'dup' => 'Cette immatriculation existe déjà.', 'emoji' => 'Mascotte inconnue.', 'car' => 'Voiture introuvable.'][$err] ?? 'Action impossible.';
    }
    $tok = h(csrf());
    $pick = fn(string $cur) => '<fieldset class="vc-e"><legend>Mascotte</legend>' . implode('', array_map(fn($e) => '<label><input type="radio" name="emoji" value="' . $e . '"' . ($cur === $e ? ' checked' : '') . '><span>' . $e . '</span></label>', VEH_EMOJIS)) . '</fieldset>';
    $fields = fn(array $c) => '<div class="vc-f"><label>Immatriculation<input name="plate" required maxlength="20" value="' . h($c['plate']) . '" autocomplete="off"></label><label>Nom du véhicule<input name="label" maxlength="60" value="' . h($c['label']) . '" autocomplete="off" placeholder="Vito noir"></label></div>' . $pick($c['emoji']);
    $rows = '';
    foreach (veh_cars_view() as $c) {
        $km = $c['last'] && $c['last']['km'] !== null ? number_format($c['last']['km'], 0, ',', ' ') . ' km · ' . $c['by'] : 'Pas encore de relevé';
        $rows .= '<details class="vc"><summary><span class="vc-m">' . ($c['emoji'] !== '' ? h($c['emoji']) : '·') . '</span><span><b>' . h($c['label'] !== '' ? $c['label'] : $c['plate']) . '</b><small>' . h($c['plate'] . ' · ' . $km) . '</small></span><i>Modifier</i></summary>'
            . '<form method="post" action="/vehicules"><input type="hidden" name="csrf" value="' . $tok . '"><input type="hidden" name="id" value="' . $c['id'] . '">' . $fields($c)
            . '<p class="vc-a"><button class="sv-btn" name="do" value="save">Enregistrer</button><button class="vc-off" name="do" value="off" formnovalidate>Retirer ce véhicule</button></p></form></details>';
    }
    $css = '<style>.vcs{max-width:720px}.vcs h1{margin:0 0 4px}.vc-s{color:var(--ink2,#6F6A5E);margin:0 0 18px}.vc{border:1px solid var(--line);border-radius:16px;margin-bottom:10px;background:var(--card,#fff)}.vc summary{display:flex;align-items:center;gap:14px;padding:12px 16px;cursor:pointer;list-style:none}.vc summary::-webkit-details-marker{display:none}.vc summary>span:nth-child(2){flex:1;display:grid;gap:2px}.vc small{color:var(--ink2,#6F6A5E)}.vc i{font-style:normal;font-weight:600;font-size:14px}.vc-m{font-size:34px;line-height:1;width:44px;text-align:center}.vc form{padding:0 16px 14px}.vc-f{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px}.vc-f label{display:grid;gap:4px;font-weight:600;font-size:14px}.vc-e{border:0;padding:0;margin:14px 0;display:flex;flex-wrap:wrap;gap:6px}.vc-e legend{font-weight:600;font-size:14px;padding:0 0 6px}.vc-e input{position:absolute;opacity:0}.vc-e span{display:grid;place-items:center;width:46px;height:46px;border:1px solid var(--line);border-radius:12px;font-size:25px;cursor:pointer}.vc-e input:checked+span{border:2px solid currentColor}.vc-e input:focus-visible+span{outline:2px solid currentColor;outline-offset:2px}.vc-a{display:flex;gap:14px;align-items:center;flex-wrap:wrap}.vc-off{background:none;border:0;color:inherit;text-decoration:underline;cursor:pointer;font:inherit}</style>';
    shell($u, 'cars', 'Véhicules', $css . '<div class="vcs"><h1>Véhicules</h1><p class="vc-s">La mascotte est celle posée près du compteur : elle doit se voir sur la photo du kilométrage.</p>'
        . ($msg !== '' ? '<p class="er" role="alert">' . h($msg) . '</p>' : '')
        . ($rows ?: '<p>Aucun véhicule enregistré.</p>')
        . '<details class="vc"' . ($rows === '' || $msg !== '' ? ' open' : '') . '><summary><span class="vc-m">＋</span><span><b>Ajouter un véhicule</b></span></summary><form method="post" action="/vehicules"><input type="hidden" name="csrf" value="' . $tok . '">'
        . $fields(['plate' => '', 'label' => '', 'emoji' => '']) . '<p class="vc-a"><button class="sv-btn" name="do" value="add">Ajouter</button></p></form></details></div>');
}
