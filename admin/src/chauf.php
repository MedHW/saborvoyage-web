<?php
declare(strict_types=1);
require_once __DIR__ . '/langx.php';
/* Voiture avec chauffeur privé (à l'heure) : réglages, prix, pages d'administration.
   Les prix sont fixés dans l'admin (doc « tarif/chauf ») par ville et par durée ; aucun prix n'est inventé : sans prix, la durée n'est pas proposée en ligne.
   Même règle que pour les autres services : le serveur recalcule tout, le navigateur n'envoie jamais un prix. */

const CHAUF_DURS = ['d2' => 50, 'd5' => 100, 'd8' => 200, 'd12' => 500];            // identifiant => kilomètres inclus par défaut
const CHAUF_HOURS = ['d2' => 2, 'd5' => 5, 'd8' => 8, 'd12' => 12];                  // heures maximum de chaque durée
const CHAUF_LABEL = ['d2' => 'Jusqu\'à 2 h', 'd5' => '4 à 5 h', 'd8' => '7 à 8 h', 'd12' => 'Jusqu\'à 12 h'];
const CHAUF_CITIES = ['Marrakech', 'Casablanca', 'Rabat', 'Fès', 'Tanger', 'Agadir', 'Essaouira', 'Ouarzazate', 'Tétouan', 'Meknès', 'Chefchaouen', 'Errachidia', 'Taghazout', 'Mohammedia'];
const CHAUF_LEAD_H = 12;        // le chauffeur se réserve au moins 12 h avant la prise en charge
const CHAUF_KM_EXTRA = 5;       // MAD par kilomètre au-delà du kilométrage inclus
const CHAUF_CANCEL_DAYS = 5;    // annulation : remboursement intégral au-delà, rien en deçà
const CHAUF_SLOGAN = 'Votre voiture, votre chauffeur, à l\'heure.';

function chauf_num($v): ?float {
    if ($v === '' || $v === null) return null;
    $x = (float)str_replace([' ', ','], ['', '.'], (string)$v);
    return $x > 0 && $x < 1000000 ? $x : null;
}
/** Réglages nettoyés : km par durée, prix de base par durée, tableau par ville, délai minimum, textes « à définir ». */
function chauf_conf(): array {
    $c = doc_get('tarif', 'chauf') ?? [];
    $km = []; $base = [];
    foreach (CHAUF_DURS as $id => $def) {
        $k = chauf_num($c['km'][$id] ?? null); $km[$id] = $k !== null && $k <= 5000 ? (int)round($k) : $def;
        $base[$id] = chauf_num($c['base'][$id] ?? null);
    }
    $cities = [];
    foreach (is_array($c['cities'] ?? null) ? $c['cities'] : [] as $r) {
        $name = s_clean($r['city'] ?? '', 60); if ($name === '') continue;
        $p = []; foreach (CHAUF_DURS as $id => $_) $p[$id] = chauf_num($r['p'][$id] ?? null);
        $cities[] = ['city' => $name, 'p' => $p];
    }
    return ['on' => !in_array($c['on'] ?? true, [false, 0, '0', 'off', 'non'], true), 'km' => $km, 'base' => $base, 'cities' => $cities,
            'lead_h' => $lh = max(0, min(168, (int)round((float)($c['lead_h'] ?? CHAUF_LEAD_H)))), 'lead' => $lh * 60,
            'km_extra' => ($ke = chauf_num($c['km_extra'] ?? null)) !== null && $ke <= 1000 ? round($ke, 2) : CHAUF_KM_EXTRA, 'cancel_days' => CHAUF_CANCEL_DAYS,
            'over_h' => s_clean($c['over_h'] ?? '', 300), 'over_km' => s_clean($c['over_km'] ?? '', 300), 'end_city' => s_clean($c['end_city'] ?? '', 300),
            'slogan' => s_clean($c['slogan'] ?? '', 120)];
}
/** Estimation de départ (MAD, pour une voiture standard, sans choix de véhicule). Base = Marrakech ; autres villes : coefficient puis arrondi à 50 MAD.
    Repère : tarif Transfers existant (berline : 50 km = 380-410, 100 km = 650-700, 200 km = 1 080-1 130) + temps de chauffeur. */
const CHAUF_SEED_BASE = ['d2' => 400, 'd5' => 750, 'd8' => 1200, 'd12' => 2400];
const CHAUF_SEED_COEF = ['Marrakech' => 1.0, 'Agadir' => 1.0, 'Essaouira' => 1.0, 'Ouarzazate' => 1.05, 'Fès' => 1.05, 'Rabat' => 1.1, 'Casablanca' => 1.1, 'Tanger' => 1.1];
/** Villes ouvertes le 28-12-2026 : même barème que la ville voisine déjà en ligne (Taghazout = Agadir, Meknès = Fès, Errachidia = Ouarzazate, Tétouan et Chefchaouen = Tanger, Mohammedia = Casablanca). */
const CHAUF_SEED_COEF_V2 = ['Tétouan' => 1.1, 'Meknès' => 1.05, 'Chefchaouen' => 1.1, 'Errachidia' => 1.05, 'Taghazout' => 1.0, 'Mohammedia' => 1.1];
/** Villes sans repère propre dans le catalogue des lieux : centre et rayon (km à vol d'oiseau). Ne sert qu'au chauffeur privé ; les prix des transferts ne changent pas. */
const CHAUF_CENTRES = ['Mohammedia' => [33.6861, -7.3830, 9.0]];
/** Ville d'un point de prise en charge pour le chauffeur privé : toujours calculée par le serveur à partir des coordonnées. */
function chauf_city_of(float $la, float $ln): string {
    foreach (CHAUF_CENTRES as $city => [$a, $b, $r]) if (haversine_km([$la, $ln], [$a, $b]) <= $r) return $city;
    return city_of($la, $ln);
}
/** Une seule fois par étape (marqueurs « chauf_px_v1 » et « chauf_px_v2 » dans meta) : remplit UNIQUEMENT les prix encore vides. Un prix saisi à la main n'est jamais touché. */
function chauf_prices_migrate(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $ai = is_mysql() ? 'MEDIUMTEXT' : 'TEXT';
        db()->exec("CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v $ai NOT NULL)" . (is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : ''));
        if (!q("SELECT 1 FROM docs WHERE kind='exc' LIMIT 1")->fetch()) return;   // base neuve : rien à compléter encore
        $empty = fn($v) => chauf_num($v) === null;
        /* v1 : les 8 premières villes ; v2 (28-12-2026) : 6 villes de plus. Chaque étape ne passe qu'une fois. */
        foreach (['chauf_px_v1' => CHAUF_SEED_COEF, 'chauf_px_v2' => CHAUF_SEED_COEF_V2] as $mark => $coef) {
            if (q('SELECT 1 FROM meta WHERE k=?', [$mark])->fetch()) continue;
            $d = doc_get('tarif', 'chauf') ?? [];
            $n = 0;
            foreach (CHAUF_SEED_BASE as $id => $v) if ($empty($d['base'][$id] ?? null)) { $d['base'][$id] = $v; $n++; }
            $rows = is_array($d['cities'] ?? null) ? $d['cities'] : [];
            foreach ($coef as $city => $k) {
                $i = null; foreach ($rows as $j => $r) if (norm_txt((string)($r['city'] ?? '')) === norm_txt($city)) $i = $j;
                if ($i === null) { $rows[] = ['city' => $city, 'p' => []]; $i = array_key_last($rows); }
                foreach (CHAUF_SEED_BASE as $id => $v) if ($empty($rows[$i]['p'][$id] ?? null)) { $rows[$i]['p'][$id] = (int)(round($v * $k / 50) * 50); $n++; }
            }
            $d['cities'] = $rows; $d['o'] = $d['o'] ?? 99;
            if (!isset($d['on'])) $d['on'] = true;
            doc_put('tarif', 'chauf', $d, 'migration');
            q('INSERT INTO meta (k,v) VALUES (?,?)', [$mark, gmdate('Y-m-d H:i:s') . ' · ' . $n]);
        }
    } catch (Throwable $e) { error_log('chauf_prices_migrate: ' . $e->getMessage()); }
}
/** Prix (MAD) d'une durée dans une ville : prix de la ville, sinon prix de base ; null = non proposé. */
function chauf_price(array $conf, string $city, string $dur): ?int {
    if (!isset(CHAUF_DURS[$dur])) return null;
    foreach ($conf['cities'] as $r) if (norm_txt($r['city']) === norm_txt($city)) {
        $p = $r['p'][$dur] ?? $conf['base'][$dur];
        return $p !== null && $p > 0 ? (int)round($p) : null;
    }
    return null;
}
function chauf_dur_label(string $dur, string $lang = 'fr'): string {
    static $L = ['fr' => ['d2' => 'jusqu\'à 2 h', 'd5' => '4 à 5 h', 'd8' => '7 à 8 h', 'd12' => 'jusqu\'à 12 h'], 'en' => ['d2' => 'up to 2 h', 'd5' => '4 to 5 h', 'd8' => '7 to 8 h', 'd12' => 'up to 12 h'],
        'es' => ['d2' => 'hasta 2 h', 'd5' => '4 a 5 h', 'd8' => '7 a 8 h', 'd12' => 'hasta 12 h'], 'ar' => ['d2' => 'حتى ساعتين', 'd5' => 'من 4 إلى 5 ساعات', 'd8' => 'من 7 إلى 8 ساعات', 'd12' => 'حتى 12 ساعة']];
    return ($L[$lang] ?? langx('chauf_dur')[$lang] ?? $L['fr'])[$dur] ?? $dur;
}
/** Réservation « chauffeur » : ville + durée + point de prise en charge (Google, vérifié par le serveur) + date et heure. */
function chauf_price_booking(array $in): array {
    $conf = chauf_conf();
    if (!$conf['on']) throw new BookingError('Ce service n\'est pas ouvert à la réservation en ligne.', 400, ['code' => 'closed']);
    $city = s_clean($in['city'] ?? '', 60); $dur = (string)($in['dur'] ?? '');
    $price = chauf_price($conf, $city, $dur);
    if ($price === null) throw new BookingError('Cette durée n\'est pas proposée dans cette ville. Écrivez-nous sur WhatsApp.', 400, ['code' => 'chauf']);
    $row = null; foreach ($conf['cities'] as $r) if (norm_txt($r['city']) === norm_txt($city)) $row = $r;
    $pick = resolve_place($in['pick'] ?? null, 'pick');
    /* le point de prise en charge doit être dans la ville choisie : la ville vient des coordonnées du serveur, jamais du navigateur */
    $cz = chauf_city_of((float)$pick['lat'], (float)$pick['lng']);
    if ($cz === '' || norm_txt($cz) !== norm_txt($row['city'])) throw new BookingError('Le point de prise en charge doit se trouver à ' . $row['city'] . '. Choisissez-le de nouveau dans la liste.', 400, ['code' => 'place']);
    $d = ok_date($in['d'] ?? ''); $t = ok_time($in['t'] ?? '');
    $limit = (new DateTime('now', new DateTimeZone('Africa/Casablanca')))->modify('+' . $conf['lead'] . ' minutes')->format('Y-m-d H:i');
    if (!essai_bypass() && $d . ' ' . $t < $limit) throw new BookingError('Le chauffeur se réserve au moins ' . $conf['lead_h'] . ' h à l\'avance. Le plus tôt possible : ' . substr($limit, 8, 2) . '/' . substr($limit, 5, 2) . ' à ' . substr($limit, 11, 5) . '.', 400, ['code' => 'lead', 'lead' => $conf['lead'], 'earliest' => $limit]);
    $sign = s_clean($in['sign'] ?? '', 60);
    [$totC, $fo] = flash_total('chauf', '', $d, $price * 100);   // offre flash : à la date du service
    return ['kind' => 'chauf', 'item_id' => $dur, 'unit_id' => '', 'label' => 'Chauffeur privé · ' . $row['city'] . ' · ' . chauf_dur_label($dur), 'starts' => $d, 'ends' => $d, 'total_c' => $totC,
        'details' => ['city' => $row['city'], 'dur' => $dur, 'hours' => CHAUF_HOURS[$dur], 'km_incl' => $conf['km'][$dur], 'km_extra' => $conf['km_extra'], 'cancel_days' => $conf['cancel_days'], 'pick' => ['name' => $pick['name'], 'city' => $cz, 'lat' => $pick['lat'], 'lng' => $pick['lng'], 'src' => $pick['src']],
            'date' => $d, 'time' => $t, 'pax' => max(1, min(8, (int)($in['pax'] ?? 1))), 'sign' => $sign, 'notes' => s_clean($in['notes'] ?? '', 500), 'alerts' => $pick['alert'], 'map' => 'https://www.google.com/maps/search/?api=1&query=' . $pick['lat'] . ',' . $pick['lng']]];
}

/* ---------- Administration : Chauffeur privé > Durées et kilomètres ---------- */
function chauf_admin_page(array $u): never {
    $err = ''; $ok = ''; $edit = can_edit($u);
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée : rechargez la page.';
        elseif (!$edit) $err = 'Votre rôle est en lecture seule.';
        else {
            $d = ['on' => !empty($_POST['on']), 'km' => [], 'base' => [], 'cities' => [], 'lead_h' => max(0, min(168, (int)($_POST['lead_h'] ?? CHAUF_LEAD_H))), 'km_extra' => chauf_num($_POST['km_extra'] ?? null) ?? CHAUF_KM_EXTRA, 'over_h' => s_clean($_POST['over_h'] ?? '', 300),
                  'end_city' => s_clean($_POST['end_city'] ?? '', 300), 'slogan' => s_clean($_POST['slogan'] ?? '', 120)];
            foreach (CHAUF_DURS as $id => $def) {
                $k = chauf_num($_POST['km'][$id] ?? null); $d['km'][$id] = $k !== null && $k <= 5000 ? (int)round($k) : $def;
                $b = chauf_num($_POST['base'][$id] ?? null); $d['base'][$id] = $b !== null ? (int)round($b) : '';
            }
            $seen = [];
            foreach ((array)($_POST['city'] ?? []) as $i => $name) {
                $name = s_clean($name, 60); if ($name === '' || isset($seen[norm_txt($name)])) continue; $seen[norm_txt($name)] = 1;
                if (!empty($_POST['rm'][$i])) continue;
                $p = []; foreach (CHAUF_DURS as $id => $_) { $v = chauf_num($_POST['cp'][$i][$id] ?? null); $p[$id] = $v !== null ? (int)round($v) : ''; }
                $d['cities'][] = ['city' => $name, 'p' => $p];
            }
            $nc = s_clean($_POST['new_city'] ?? '', 60);
            if ($nc !== '' && !isset($seen[norm_txt($nc)])) $d['cities'][] = ['city' => $nc, 'p' => array_fill_keys(array_keys(CHAUF_DURS), '')];
            $d['o'] = 99;
            doc_put('tarif', 'chauf', $d, $u['username']);
            audit('chauf_reglages', $u, 'tarif', 'chauf', 'Chauffeur privé : durées, kilomètres et prix mis à jour (' . count($d['cities']) . ' ville(s))');
            $ok = 'Enregistré. Le site utilise ces prix tout de suite.';
        }
    }
    $c = chauf_conf();
    $rows = $c['cities'] ?: array_map(fn($n) => ['city' => $n, 'p' => array_fill_keys(array_keys(CHAUF_DURS), null)], CHAUF_CITIES);
    $ro = $edit ? '' : ' disabled';
    $inp = fn($n, $v, $ph = '') => '<input name="' . $n . '" inputmode="decimal" value="' . h($v === null ? '' : (string)(int)$v) . '" placeholder="' . h($ph) . '"' . $ro . '>';
    $head = ''; foreach (CHAUF_DURS as $id => $_) $head .= '<th>' . h(CHAUF_LABEL[$id]) . '</th>';
    $kmRow = ''; $baseRow = '';
    foreach (CHAUF_DURS as $id => $_) { $kmRow .= '<td>' . $inp("km[$id]", $c['km'][$id]) . '</td>'; $baseRow .= '<td>' . $inp("base[$id]", $c['base'][$id], '—') . '</td>'; }
    $cityRows = '';
    foreach ($rows as $i => $r) {
        $cityRows .= '<tr><td><input type="hidden" name="city[' . $i . ']" value="' . h($r['city']) . '"><b>' . h($r['city']) . '</b></td>';
        foreach (CHAUF_DURS as $id => $_) $cityRows .= '<td>' . $inp("cp[$i][$id]", $r['p'][$id], $c['base'][$id] !== null ? (string)(int)$c['base'][$id] : '—') . '</td>';
        $cityRows .= '<td>' . ($edit ? '<label class="chk"><input type="checkbox" name="rm[' . $i . ']" value="1"> Retirer</label>' : '') . '</td></tr>';
    }
    $tx = fn($label, $name, $val, $hint = '') => '<label class="sv-f"><span>' . $label . '</span><input name="' . $name . '" value="' . h($val) . '" maxlength="300"' . $ro . ' placeholder="À définir">' . ($hint ? '<small>' . $hint . '</small>' : '') . '</label>';
    $inner = '<h1>Chauffeur privé</h1>' . nt_flash($err, $ok)
      . '<p class="pg-s">Un prix fixe par ville et par durée, sans choix de voiture. Une durée sans prix n\'est pas proposée sur le site.</p>'
      . '<form method="post"><input type="hidden" name="csrf" value="' . h(csrf()) . '">'
      . '<div class="tr-gc"><label class="ch-sw row"><span><b>Réservation en ligne</b><small>Le service est ouvert aux clients du site</small></span><input type="checkbox" role="switch" name="on" value="1"' . ($c['on'] ? ' checked' : '') . $ro . '></label></div>'
      . '<h2>Durées et kilomètres</h2><div class="tw"><table class="mx"><thead><tr><th></th>' . $head . '<th></th></tr></thead><tbody>'
      . '<tr><td><b>Kilomètres inclus</b></td>' . $kmRow . '<td></td></tr>'
      . '<tr><td><b>Prix de base (MAD)</b><br><small>Valable pour toutes les villes sans prix propre</small></td>' . $baseRow . '<td></td></tr></tbody></table></div>'
      . '<h2>Prix par ville (MAD)</h2><p><small>Laissez vide pour utiliser le prix de base. Une ville absente de la liste n\'est pas proposée.</small></p>'
      . '<div class="tw"><table class="mx"><thead><tr><th>Ville</th>' . $head . '<th></th></tr></thead><tbody>' . $cityRows . '</tbody></table></div>'
      . ($edit ? '<label class="sv-f"><span>Ajouter une ville</span><input name="new_city" maxlength="60" placeholder="Ex. Chefchaouen"></label>' : '')
      . '<h2>Règles</h2><div class="sv-sec sv-2">'
      . '<label class="sv-f"><span>Délai minimum avant la prise en charge (heures)</span><input name="lead_h" inputmode="numeric" value="' . (int)$c['lead_h'] . '"' . $ro . '></label>'
      . '<label class="sv-f"><span>Kilomètre en plus (MAD par km au-delà du kilométrage inclus)</span><input name="km_extra" inputmode="decimal" value="' . h((string)$c['km_extra']) . '"' . $ro . '></label>'
      . $tx('Heures en plus (prix de l\'heure supplémentaire)', 'over_h', $c['over_h'], 'À définir avec l\'équipe. S\'affiche tel quel sur la page de l\'offre quand il est rempli.')
      . $tx('Fin de service dans une autre ville', 'end_city', $c['end_city'], 'Par défaut : le chauffeur dépose le client dans la même ville. Vide = même ville.')
      . '</div><h2>Slogan de la page</h2><div class="sv-sec">' . $tx('Phrase sous le formulaire (français ; traduite en EN, ES et AR si elle est connue)', 'slogan', $c['slogan'], 'Vide = « ' . h(CHAUF_SLOGAN) . ' »') . '</div>'
      . ($edit ? '<div class="sv-save"><button class="sv-btn">Enregistrer</button></div>' : '') . '</form>';
    shell($u, 'chauf', 'Chauffeur privé', $inner);
}

/* ---------- Mises à jour en attente : tableau de cartes (capture + commentaire) ---------- */
function pend_schema(): void {
    static $done = false; if ($done) return; $done = true;
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    db()->exec("CREATE TABLE IF NOT EXISTS pend_updates (id VARCHAR(16) NOT NULL PRIMARY KEY, title VARCHAR(160) NOT NULL, note VARCHAR(1000) NOT NULL DEFAULT '', img VARCHAR(80) NOT NULL DEFAULT '', state VARCHAR(8) NOT NULL DEFAULT 'wait', by_name VARCHAR(80) NOT NULL DEFAULT '', at_ts INT NOT NULL DEFAULT 0)$eng");
    if (!q("SELECT 1 FROM pend_updates WHERE id='seed-vehicules'")->fetch())
        q('INSERT INTO pend_updates (id,title,note,img,state,by_name,at_ts) VALUES (?,?,?,?,?,?,?)', ['seed-vehicules', 'Choix du véhicule (chauffeur privé)',
            'Afficher les voitures avec leur prix, trier du moins cher au plus cher ou l\'inverse, filtrer par nombre de passagers et par Standard ou Premium. Les voitures se saisissent dans l\'admin avec des étiquettes à choix fermés. En attente : on ne sait pas encore quelles voitures seront disponibles.', 'assets/pend/vehicules.png', 'wait', 'Sabor Voyage', 1781700000]);
}
function pend_list(): array { pend_schema(); return q('SELECT * FROM pend_updates ORDER BY at_ts DESC, id')->fetchAll(); }
function pend_img_url(string $img): string {
    if (preg_match('/^assets\/pend\/[a-z0-9_-]+\.(png|jpg)$/', $img)) return '/' . $img;
    if (preg_match('/^a:([a-f0-9]{20})$/', $img, $m)) return '/uploads/' . $m[1] . '.jpg';
    return '';
}
function pend_save_image(): string {
    $f = $_FILES['img'] ?? null;
    if (!$f || ($f['error'] ?? 4) === UPLOAD_ERR_NO_FILE) return '';
    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 8_000_000) throw new BookingError('Capture trop lourde (8 Mo maximum).');
    if (essai_env()) throw new BookingError('Envoi de photos désactivé dans l\'environnement d\'essai.');
    $info = @getimagesize($f['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] * $info[1] > 40_000_000) throw new BookingError('Image non reconnue (JPG, PNG ou WebP).');
    $im = @imagecreatefromstring((string)file_get_contents($f['tmp_name']));
    if (!$im) throw new BookingError('Image non reconnue.');
    $w = imagesx($im); $hh = imagesy($im); $k = min(1, 1600 / max($w, $hh));
    if ($k < 1) $im = imagescale($im, (int)round($w * $k), (int)round($hh * $k));
    $name = bin2hex(random_bytes(10));
    if (!is_dir(__DIR__ . '/../uploads')) mkdir(__DIR__ . '/../uploads', 0755, true);
    imagejpeg($im, __DIR__ . "/../uploads/$name.jpg", 84);
    return 'a:' . $name;
}
function pend_page(array $u): never {
    $err = ''; $ok = ''; $edit = can_edit($u);
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        pend_schema();
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée : rechargez la page.';
        elseif (!$edit) $err = 'Votre rôle est en lecture seule.';
        else try {
            $do = (string)($_POST['do'] ?? '');
            if ($do === 'add') {
                $title = s_clean($_POST['title'] ?? '', 160); if ($title === '') throw new BookingError('Donnez un titre à la mise à jour.');
                $img = pend_save_image();
                q('INSERT INTO pend_updates (id,title,note,img,state,by_name,at_ts) VALUES (?,?,?,?,?,?,?)', [bin2hex(random_bytes(6)), $title, s_clean($_POST['note'] ?? '', 1000), $img, 'wait', mb_substr($u['username'], 0, 80), time()]);
                audit('pend_ajout', $u, 'pend', '', $title); $ok = 'Ajouté.';
            } else {
                $id = (string)($_POST['id'] ?? ''); if (!preg_match('/^[a-z0-9-]{1,16}$/i', $id)) throw new BookingError('Introuvable.');
                if ($do === 'done' || $do === 'wait') { q('UPDATE pend_updates SET state=? WHERE id=?', [$do, $id]); $ok = 'Mis à jour.'; }
                elseif ($do === 'del') { q('DELETE FROM pend_updates WHERE id=?', [$id]); audit('pend_suppr', $u, 'pend', $id, ''); $ok = 'Supprimé.'; }
                elseif ($do === 'note') { q('UPDATE pend_updates SET title=?, note=? WHERE id=?', [s_clean($_POST['title'] ?? '', 160) ?: 'Sans titre', s_clean($_POST['note'] ?? '', 1000), $id]); $ok = 'Enregistré.'; }
            }
        } catch (BookingError $e) { $err = $e->getMessage(); }
    }
    $cards = ''; $n = 0;
    foreach (pend_list() as $r) {
        $done = $r['state'] === 'done'; if (!$done) $n++;
        $src = pend_img_url((string)$r['img']);
        $cards .= '<article class="pn-card' . ($done ? ' done' : '') . '">' . ($src ? '<a href="' . h($src) . '" target="_blank" rel="noopener"><img src="' . h($src) . '" alt="" loading="lazy"></a>' : '<div class="pn-noimg">Pas de capture</div>')
          . '<div class="pn-b"><span class="bd ' . ($done ? 'bd-paid' : 'bd-pending') . '">' . ($done ? 'Fait' : 'En attente') . '</span>'
          . ($edit ? '<form method="post"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="note"><input type="hidden" name="id" value="' . h($r['id']) . '"><input class="pn-t" name="title" value="' . h($r['title']) . '" maxlength="160" aria-label="Titre"><textarea name="note" rows="4" maxlength="1000" aria-label="Commentaire">' . h($r['note']) . '</textarea><button class="sv-btn ghost">Enregistrer le texte</button></form>'
              . '<form method="post" class="pn-act"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="id" value="' . h($r['id']) . '"><button class="sv-btn ghost" name="do" value="' . ($done ? 'wait' : 'done') . '">' . ($done ? 'Remettre en attente' : 'Marquer comme fait') . '</button><button class="sv-btn ghost" name="do" value="del" onclick="return confirm(\'Supprimer cette carte ?\')">Supprimer</button></form>'
            : '<h3>' . h($r['title']) . '</h3><p>' . nl2br(h($r['note'])) . '</p>') . '</div></article>';
    }
    $new = $edit ? '<details class="sv-card flat"><summary class="sv-btn">Ajouter une mise à jour</summary><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="add">'
      . '<label class="sv-f"><span>Titre</span><input name="title" required maxlength="160"></label><label class="sv-f"><span>Capture (JPG, PNG ou WebP)</span><input type="file" name="img" accept="image/jpeg,image/png,image/webp"></label>'
      . '<label class="sv-f"><span>Commentaire</span><textarea name="note" rows="3" maxlength="1000"></textarea></label><button class="sv-btn">Ajouter</button></form></details>' : '';
    $inner = '<h1>Mises à jour en attente</h1>' . nt_flash($err, $ok) . '<p class="pg-s">Ce qui est décidé mais pas encore construit : une capture et un commentaire par carte. ' . $n . ' en attente.</p>' . $new
      . '<div class="pn-board">' . ($cards ?: '<p>Rien en attente.</p>') . '</div>'
      . '<style>.pn-board{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:16px;margin-top:18px}.pn-card{background:#fff;border:1px solid var(--line,#DDE0E5);border-radius:var(--rl);overflow:hidden;display:flex;flex-direction:column}.pn-card.done{opacity:.6}.pn-card img{display:block;width:100%;height:170px;object-fit:cover;object-position:top;background:#EBEDF0;border-bottom:1px solid var(--line,#DDE0E5)}.pn-noimg{height:170px;display:grid;place-items:center;color:#565a63;background:#EBEDF0}.pn-b{padding:14px 16px;display:grid;gap:8px}.pn-t{font-weight:600;width:100%}.pn-b textarea{width:100%}.pn-act{display:flex;gap:8px;flex-wrap:wrap}.pn-b p{margin:0;white-space:pre-line}</style>';
    shell($u, 'pend', 'Mises à jour en attente', $inner);
}

/* ---------- Tâches : la même liste que calendar.saborvoyage.com (table cal_tasks), à jour toutes les quelques secondes ---------- */
function admin_tasks_label(array $u): string { return mb_substr((string)($u['username'] ?? 'admin'), 0, 80); }
function admin_tasks_api(array $u, string $method): never {
    tc_tasks_boot();
    if ($method === 'GET') json_out(['me' => admin_tasks_label($u), 'tasks' => tc_tasks_list()]);
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in) || !csrf_ok((string)($in['csrf'] ?? ''))) json_out(['error' => 'csrf'], 403);
    if (!can_edit($u)) json_out(['error' => 'forbidden'], 403);
    $act = (string)($in['a'] ?? '');
    if (!in_array($act, ['add', 'upd', 'del'], true)) json_out(['error' => 'unknown'], 404);
    [$ok, $e] = tc_tasks_do(['name' => admin_tasks_label($u), 'username' => $u['username']], $act, $in);
    $ok ? json_out(['ok' => true]) : json_out(['error' => $e], 400);
}
function admin_tasks_page(array $u): never {
    $boot = '<script>window.TK=' . json_encode(['csrf' => csrf(), 'user' => admin_tasks_label($u), 'api' => '/api/tasks', 'poll' => 8000, 'ro' => !can_edit($u)], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ';</script><script src="/assets/tk.js?v=' . av('tk.js') . '"></script>';
    $inner = '<p class="pg-s">La même liste que dans l\'onglet « Tâches » de <b>calendar.saborvoyage.com</b> : ce que vous changez ici apparaît là-bas, et l\'inverse, en quelques secondes.</p><div id="app" class="tk"></div>' . $boot . '<link rel="stylesheet" href="/assets/tk.css?v=' . av('tk.css') . '">';
    shell($u, 'tasks', 'Tâches', $inner);
}
