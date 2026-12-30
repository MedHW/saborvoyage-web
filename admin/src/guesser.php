<?php
declare(strict_types=1);
/* Guesser : « Magic Score » de 1 à 10 par jour (afflux de touristes à Marrakech). Réservé à la direction (propriétaire).
   Phase 1, sans clé ni coût : saison historique (estimation), vacances et fêtes déjà chargées pour les prix (règles 'sg'),
   événements saisis à la main, et nos propres réservations payées (réelles, jamais les tests).
   Phase 2 : météo (MET Norway, sans clé), trains (horaire type), vols (AeroDataBox)
   et trafic (Google Routes). Tout passe par le serveur, avec cache et plafonds ; les clés vivent dans ~/sabor-private/config.php
   ('aerodatabox_key', 'google_key'), jamais dans le navigateur ni le dépôt. Sans clé ou sans réponse, la source reste « à brancher ». */

const GS_SEASON = [5, 6, 7, 8, 7, 5, 6, 6, 7, 9, 6, 7];   // janvier..décembre : profil type, à affiner avec l'historique réel

/* Trains (Al Atlas) qui arrivent à Marrakech, par jour de la semaine (1 = lundi) : heure d'arrivée. Horaire type relevé sur une semaine
   (flux GTFS non officiel « oncf-gtfs », d'après les horaires publics de l'ONCF) : ni retards, ni horaires de Ramadan. */
const GS_RAIL = [1 => [0, 1, 9, 11, 14, 16, 18, 19, 20, 23], 2 => [0, 1, 9, 14, 16, 18, 19, 20, 23], 3 => [0, 1, 9, 14, 16, 18, 19, 20, 23], 4 => [0, 1, 9, 14, 16, 18, 19, 20, 23],
                 5 => [0, 1, 9, 11, 12, 13, 15, 17, 21, 22], 6 => [1, 6, 9, 14, 16, 18, 19, 20, 23], 7 => [0, 1, 9, 12, 14, 16, 18, 19, 20, 23]];
const GS_RAK = [31.6069, -8.0363];      // aéroport Marrakech-Ménara
const GS_CENTRE = [31.6258, -7.9891];   // place Jemaa el-Fna

function gs_allowed(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'gestion'], true); }

function gs_ensure(): void {
    static $done = false; if ($done) return; $done = true;
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    try { db()->exec("CREATE TABLE IF NOT EXISTS gs_events (id $ai, d1 VARCHAR(10) NOT NULL, d2 VARCHAR(10) NOT NULL, title VARCHAR(80) NOT NULL, boost TINYINT NOT NULL DEFAULT 2, created_by VARCHAR(40) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL)$eng"); } catch (Throwable $e) {}
}
function gs_events(): array { gs_ensure(); return q('SELECT id,d1,d2,title,boost FROM gs_events ORDER BY d1')->fetchAll(); }

/** Où commence un transfert : aéroport, gare ou ville (d'après les coordonnées et le nom du point de départ). */
function gs_place(array $f): string {
    if (isset($f['lat'], $f['lng']) && near_airport((float)$f['lat'], (float)$f['lng'])) return 'air';
    return preg_match('/\b(gare|station|oncf)\b/i', (string)($f['name'] ?? '')) ? 'rail' : 'city';
}
/** Réservations réelles et payées par jour de service ; pour les transferts, aussi par heure et par lieu de prise en charge. */
function gs_own(string $a, string $b): array {
    ensure_booking_schema();
    $o = [];
    foreach (q("SELECT starts_on,kind,details FROM bookings WHERE status='paid' AND starts_on>=? AND starts_on<=? AND " . sql_real(), [$a, $b])->fetchAll() as $r) {
        $d = (string)$r['starts_on']; $o[$d]['n'] = ($o[$d]['n'] ?? 0) + 1;
        if ($r['kind'] !== 'transfer') continue;
        $x = json_decode((string)$r['details'], true) ?: [];
        if (!preg_match('/^(\d{1,2}):/', (string)($x['time'] ?? ''), $m) || (int)$m[1] > 23) continue;
        $k = gs_place((array)($x['from'] ?? [])); $o[$d]['h'][$k][(int)$m[1]] = ($o[$d]['h'][$k][(int)$m[1]] ?? 0) + 1;
    }
    return $o;
}

/* ---------- Sources externes (essai) ---------- */
/** Clé d'un service : config locale, sinon ~/sabor-private/config.php. Jamais renvoyée au navigateur. */
function gs_key(string $k): string {
    static $p = null;
    if (!empty(cfg()['gs_fixture'])) return 'fixture';
    if ($p === null) { $p = []; foreach (private_dirs() as $d) if (is_file($d . '/config.php')) { $x = @include $d . '/config.php'; if (is_array($x)) { $p = $x; break; } } }
    return trim((string)(cfg()[$k] ?? $p[$k] ?? ''), " \t\n\r'\"");
}
/** Appel court (5 s). Avec 'gs_fixture' dans la config (tests), lit le fichier du même nom et ne sort jamais sur le réseau. */
function gs_http(string $name, string $method, string $url, array $hdr = [], ?array $json = null): ?array {
    if ($fx = (string)(cfg()['gs_fixture'] ?? '')) { $f = "$fx/$name.json"; return is_file($f) ? json_decode(str_replace('{D1}', ics_add_days(app_now()->format('Y-m-d'), 1), (string)file_get_contents($f)), true) : null; }
    if (!function_exists('curl_init')) return null;
    $ch = curl_init($url); $hdr[] = 'Accept: application/json'; $hdr[] = 'User-Agent: SaborVoyageGuesser/1.0 saborvoyage.com';
    if ($json !== null) $hdr[] = 'Content-Type: application/json';
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_HTTPHEADER => $hdr, CURLOPT_ENCODING => '']);
    if ($json !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json));
    $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $j = $r === false || $code !== 200 ? null : json_decode((string)$r, true);
    return is_array($j) ? $j : null;
}
/** Cache en base (table meta). Un échec est retenu 10 minutes pour ne pas ralentir chaque ouverture. */
function gs_cached(string $k, int $ttl, callable $fn, int $retry = 600): ?array {
    try { $c = json_decode((string)nt_meta_get($k), true); } catch (Throwable $e) { $c = null; }
    if (is_array($c) && time() - (int)($c['t'] ?? 0) < (is_array($c['d'] ?? null) ? $ttl : $retry)) return is_array($c['d'] ?? null) ? $c['d'] : null;
    try { $d = $fn(); } catch (Throwable $e) { $d = null; }
    try { nt_meta_set($k, json_encode(['t' => time(), 'd' => $d])); } catch (Throwable $e) {}
    return $d;
}
/** Plafond d'appels par période (jour ou mois) : true si l'appel est encore permis, et il est compté. */
function gs_quota(string $k, int $max, int $add = 1): bool {
    try { $n = (int)nt_meta_get($k); if ($n + $add > $max) return false; nt_meta_set($k, (string)($n + $add)); return true; } catch (Throwable $e) { return false; }
}
/** Météo de Marrakech par jour (environ 9 jours) : mini, maxi, pluie en mm, ciel. Source : MET Norway (CC BY 4.0), sans clé. */
function gs_weather(): ?array {
    return gs_cached('gs:wx', 3600, function () {
        $r = gs_http('met', 'GET', 'https://api.met.no/weatherapi/locationforecast/2.0/compact?lat=31.63&lon=-8');
        $ts = $r['properties']['timeseries'] ?? null; if (!is_array($ts)) return null;
        $o = [];
        foreach ($ts as $e) {
            try { $t = (new DateTime((string)($e['time'] ?? '')))->setTimezone(app_tz()); } catch (Throwable $x) { continue; }
            $d = $t->format('Y-m-d'); $i = $e['data']['instant']['details'] ?? []; if (!isset($i['air_temperature'])) continue;
            $v = (float)$i['air_temperature']; $o[$d] ??= ['lo' => $v, 'hi' => $v, 'mm' => 0.0, 'n' => 0, 'cl' => []];
            $o[$d]['lo'] = min($o[$d]['lo'], $v); $o[$d]['hi'] = max($o[$d]['hi'], $v); $o[$d]['n']++;
            $o[$d]['mm'] += (float)($e['data']['next_1_hours']['details']['precipitation_amount'] ?? $e['data']['next_6_hours']['details']['precipitation_amount'] ?? 0);
            if ((int)$t->format('G') >= 9 && (int)$t->format('G') <= 19) $o[$d]['cl'][] = (float)($i['cloud_area_fraction'] ?? 0);
        }
        $out = [];
        foreach ($o as $d => $x) if ($x['n'] >= 3) $out[$d] = ['lo' => (int)round($x['lo']), 'hi' => (int)round($x['hi']), 'mm' => round($x['mm'], 1),
            'sky' => $x['mm'] >= 1 ? 'rain' : ($x['cl'] && array_sum($x['cl']) / count($x['cl']) > 65 ? 'cloud' : 'sun')];
        return $out ?: null;
    });
}
/** Arrivées prévues à Marrakech-Ménara ce jour-là, par heure locale, et vols annulés. AeroDataBox (clé 'aerodatabox_key') ; deux appels, une fois par jour, 90 par mois au plus. */
function gs_flights(string $day): ?array {
    $key = gs_key('aerodatabox_key'); if ($key === '') return null;
    return gs_cached('gs:fl:' . $day, 86400, function () use ($day, $key) {
        if (!gs_quota('gs:fln:' . gmdate('Y-m'), 90, 2)) return null;   // offre gratuite : 400 unités par mois, partagées entre l'essai et le réel
        $h = array_fill(0, 24, 0); $x = 0; $seen = [];
        foreach ([['00:00', '11:59'], ['12:00', '23:59']] as $i => [$a, $b]) {
            $r = gs_http('adb' . $i, 'GET', "https://aerodatabox.p.rapidapi.com/flights/airports/iata/RAK/{$day}T$a/{$day}T$b?direction=Arrival&withCancelled=true&withCodeshared=false&withCargo=false&withPrivate=false&withLeg=false&withLocation=false",
                ['X-RapidAPI-Key: ' . $key, 'X-RapidAPI-Host: aerodatabox.p.rapidapi.com']);
            if (!is_array($r['arrivals'] ?? null)) return null;
            foreach ($r['arrivals'] as $f) {
                $m = $f['movement'] ?? $f['arrival'] ?? []; $t = (string)($m['scheduledTime']['local'] ?? $m['scheduledTimeLocal'] ?? '');
                if (!preg_match('/^(\d{4}-\d{2}-\d{2})[ T](\d{2}):/', $t, $mm) || $mm[1] !== $day) continue;
                $id = ($f['number'] ?? '') . $t; if (isset($seen[$id])) continue; $seen[$id] = 1;
                if (stripos((string)($f['status'] ?? ''), 'cancel') !== false) { $x++; continue; }
                $h[(int)$mm[2]]++;
            }
        }
        return ['h' => $h, 'x' => $x];
    }, 21600);
}
/** Trajet aéroport → centre en ce moment, avec et sans circulation. Google Routes (clé 'google_key', API « Routes » activée) ; un appel par quart d'heure, 60 par jour au plus. */
function gs_traffic(): ?array {
    $key = gs_key('google_key'); if ($key === '') return null;
    return gs_cached('gs:tr', 900, function () use ($key) {
        if (!gs_quota('gs:trn:' . gmdate('Y-m-d'), 60)) return null;
        $ll = fn(array $p) => ['location' => ['latLng' => ['latitude' => $p[0], 'longitude' => $p[1]]]];
        $r = gs_http('routes', 'POST', 'https://routes.googleapis.com/directions/v2:computeRoutes', ['X-Goog-Api-Key: ' . $key, 'X-Goog-FieldMask: routes.duration,routes.staticDuration'],
            ['origin' => $ll(GS_RAK), 'destination' => $ll(GS_CENTRE), 'travelMode' => 'DRIVE', 'routingPreference' => 'TRAFFIC_AWARE']);
        $d = (int)($r['routes'][0]['duration'] ?? 0); $s = (int)($r['routes'][0]['staticDuration'] ?? 0); if ($d < 60 || $s < 60) return null;
        return ['min' => (int)round($d / 60), 'base' => (int)round($s / 60), 'lvl' => $d / $s >= 1.5 ? 2 : ($d / $s >= 1.2 ? 1 : 0)];
    });
}

/** Notes brutes puis rang 1..10 (le 1 = jour le plus calme de la fenêtre, le 10 = le plus chargé). 'why' : ce qui pousse la note, avec son nom. */
function gs_days(string $from, int $n = 365, array $wx = []): array {
    $rules = array_map(fn($r) => is_array($r) ? ['from' => ''] + $r : $r, sg_rules());   // les vacances comptent ici dès maintenant, même si la hausse de prix ne démarre que plus tard
    $rules = array_values(array_filter($rules, fn($r) => is_array($r) && ($r['k'] ?? '') !== 'ete'));   // l'été est déjà dans le profil de saison
    $ev = gs_events(); $own = gs_own($from, ics_add_days($from, $n));
    $raw = []; $why = [];
    for ($i = 0, $d = $from; $i < $n; $i++, $d = ics_add_days($d, 1)) {
        $x = GS_SEASON[(int)substr($d, 5, 2) - 1] + (((int)date('N', strtotime($d))) >= 5 ? .6 : 0); $w = [];
        if ($s = px_surge($rules, $d)) { $x += min(2.5, $s['pct'] / 30 * 1.5); $w[] = ['k' => 'vac', 'n' => (string)$s['n']]; }
        foreach ($ev as $e) if ($d >= $e['d1'] && $d <= $e['d2']) { $x += (int)$e['boost']; $w[] = ['k' => 'ev', 'n' => (string)$e['title']]; }
        if (!empty($own[$d]['n'])) { $x += min(2, $own[$d]['n'] * .25); $w[] = ['k' => 'own', 'n' => (string)$own[$d]['n']]; }
        if (($wx[$d]['mm'] ?? 0) >= 5) { $x -= .5; $w[] = ['k' => 'wx', 'n' => 'Pluie']; }   // une vraie journée de pluie vide un peu les rues
        $raw[$d] = $x; $why[$d] = $w;
    }
    $s = array_values($raw); sort($s); $c = count($s); $out = [];
    foreach ($raw as $d => $x) {
        $lo = 0; foreach ($s as $k => $v) if ($v < $x) $lo = $k + 1;   // rang du premier égal
        $out[] = ['d' => $d, 's' => max(1, min(10, (int)ceil(($c > 1 ? $lo / ($c - 1) : .5) * 9 + 1 - 1e-9))), 'w' => $why[$d]];
    }
    return $out;
}

/** Courbes d'exemple, UNIQUEMENT dans l'environnement d'essai et quand demain n'a aucun transfert : pour voir l'écran rempli. Toujours marquées « Exemple ». */
function gs_demo_hours(): array {
    $g = fn(float $h, float $c, float $w, float $a) => $a * exp(-(($h - $c) ** 2) / (2 * $w * $w));
    $o = ['air' => [], 'rail' => [], 'city' => []];
    for ($h = 0; $h < 24; $h++) {
        $o['air'][] = (int)round($g($h, 9, 1.6, 6) + $g($h, 14, 1.4, 9) + $g($h, 17.5, 1.3, 7) + $g($h, 22, 1.5, 10));
        $o['rail'][] = (int)round($g($h, 8.5, 1.2, 4) + $g($h, 13, 1.5, 3) + $g($h, 19, 1.4, 5));
        $o['city'][] = (int)round($g($h, 11, 2, 5) + $g($h, 16.5, 2.4, 6) + $g($h, 21, 1.5, 4));
    }
    return $o;
}

function gs_data(): array {
    $today = app_now()->format('Y-m-d'); $tom = ics_add_days($today, 1); $live = true;   // sources externes : partout (propriété seulement), depuis le 29 décembre
    $own = gs_own($tom, $tom)[$tom] ?? []; $hours = [];
    foreach (['air', 'rail', 'city'] as $k) $hours[$k] = array_map(fn($h) => (int)($own['h'][$k][$h] ?? 0), range(0, 23));
    $mine = $hours; $units = ['air' => 'tr', 'rail' => 'tr', 'city' => 'tr'];
    $wx = $live ? gs_weather() : null; $fl = $live ? gs_flights($tom) : null; $tr = $live ? gs_traffic() : null;
    if ($fl) { $hours['air'] = $fl['h']; $units['air'] = 'fl'; }
    if ($live) { $c = array_count_values(GS_RAIL[(int)date('N', strtotime($tom))]); $hours['rail'] = array_map(fn($h) => (int)($c[$h] ?? 0), range(0, 23)); $units['rail'] = 'tn'; }
    $ex = [];   // lieux encore sans donnée demain, dans l'essai : courbe d'exemple, marquée
    if (essai_env()) { $dm = gs_demo_hours(); foreach ($hours as $k => $v) if (!array_sum($v)) { $hours[$k] = $dm[$k]; $ex[] = $k; } }
    $off = fn(string $key) => $live ? (gs_key($key) === '' ? 'key' : 'err') : 'later';
    return ['today' => $today, 'tomorrow' => $tom, 'days' => gs_days($today, 365, $wx ?? []), 'hours' => $hours, 'units' => $units, 'mine' => $mine, 'demo' => (bool)$ex, 'ex' => $ex,
            'cancel' => $fl['x'] ?? null, 'wx' => $wx ?: new stdClass, 'traffic' => $tr, 'events' => gs_events(),
            'sources' => [['k' => 'vac', 'on' => true], ['k' => 'own', 'on' => true], ['k' => 'ev', 'on' => true], ['k' => 'season', 'on' => true, 'est' => true],
                          ['k' => 'flights', 'on' => (bool)$fl] + ($fl ? [] : ['why' => $off('aerodatabox_key')]), ['k' => 'rail', 'on' => $live, 'est' => true],
                          ['k' => 'weather', 'on' => (bool)$wx] + ($wx ? [] : ['why' => $live ? 'err' : 'later']), ['k' => 'traffic', 'on' => (bool)$tr] + ($tr ? [] : ['why' => $off('google_key')])]];
}

/** Ajoute un événement (dates valides, titre, poids 1 à 4). Renvoie null, ou le message d'erreur. $who : nom pour le journal. */
function gs_event_add(array $in, array $who): ?string {
    gs_ensure();
    $ok = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4));
    $a = $in['d1'] ?? ''; $b = ($in['d2'] ?? '') ?: $a; $t = mb_substr(trim(strip_tags((string)($in['title'] ?? ''))), 0, 80); $bo = max(1, min(4, (int)($in['boost'] ?? 2)));
    if (!$ok($a) || !$ok($b) || $b < $a || $t === '' || (int)q('SELECT COUNT(*) c FROM gs_events')->fetch()['c'] >= 500) return 'Dates ou titre invalides.';
    q('INSERT INTO gs_events (d1,d2,title,boost,created_by,created_at) VALUES (?,?,?,?,?,?)', [$a, $b, $t, $bo, mb_substr((string)$who['username'], 0, 40), gmdate('Y-m-d H:i:s')]);
    audit('guesser_event_add', $who, 'guesser', '', "$t $a→$b +$bo");
    return null;
}
function gs_event_del(int $id, array $who): void { gs_ensure(); q('DELETE FROM gs_events WHERE id=?', [$id]); audit('guesser_event_del', $who, 'guesser', (string)$id); }
/** Ajout ou suppression demandés par l'écran (admin ou app) ; répond avec les données à jour. L'appelant a déjà vérifié le droit et le jeton. */
function gs_event_api(array $in, array $who): never {
    if (($in['do'] ?? '') === 'del') gs_event_del((int)($in['id'] ?? 0), $who);
    elseif ($err = gs_event_add($in, $who)) json_out(['error' => $err], 400);
    json_out(gs_data());
}

function gs_route(array $u, string $path, string $method): never {
    if (!gs_allowed($u)) { http_response_code(403); header('Content-Type: text/plain; charset=utf-8'); echo 'forbidden'; exit; }
    gs_ensure();
    if ($path === '/guesser/data') json_out(gs_data());
    if ($path === '/guesser/event' && $method === 'POST') {
        if (!csrf_ok($_SERVER['HTTP_X_CSRF'] ?? null)) json_out(['error' => 'csrf'], 403);
        $in = json_decode((string)file_get_contents('php://input'), true);
        gs_event_api(is_array($in) ? $in : [], $u);
    }
    if ($path !== '/guesser') { http_response_code(404); shell($u, 'guesser', 'Introuvable', '<h1>Page introuvable</h1>'); }
    shell($u, 'guesser', 'Guesser', '<link rel="stylesheet" href="/assets/guesser.css?v=' . av('guesser.css') . '"><div class="gs" id="gs" data-csrf="' . h(csrf()) . '"></div><script src="/assets/guesser.js?v=' . av('guesser.js') . '"></script>');
}
