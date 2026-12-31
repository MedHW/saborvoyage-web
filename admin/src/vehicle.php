<?php
/* Estado del vehículo y jefe de conductores.
   - app_veh: registro SOLO de añadir (nada se edita ni se borra). Cada fila = una declaración de un chófer sobre su coche:
     kilometraje (con referencia de foto) y revisión de aceite, batería, frenos, AdBlue, agua del parabrisas, neumáticos, luces.
   - Jefe de conductores = un chófer con cal_users.fleet=1. Hereda TODAS las restricciones de chófer (ve solo sus trayectos, sin importes)
     y además, solo en servidor, puede leer posición, tareas, clientes y coches de los demás chóferes (veh_fleet_view). */

const VEH_CHECKS = ['oil', 'battery', 'brakes', 'adblue', 'washer', 'tyres', 'lights'];   // 0 correcto · 1 vigilar · 2 problema
const VEH_PHASES = ['start', 'end', 'check'];
/** Muñequito de cada coche: el mismo que va junto al cuadro y sale en la foto del cuentakilómetros. Solo de esta lista. */
const VEH_EMOJIS = ['🐪', '🦊', '🦁', '🐯', '🐻', '🐼', '🐨', '🐵', '🐸', '🐧', '🦉', '🦅', '🐢', '🐙', '🦄', '🐝', '🐞', '🐬', '🐘', '🦒', '🐴', '🐶', '🐱', '🐰'];

function veh_schema(): void {
    static $done = false; if ($done) return; $done = true;
    $p = db();
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $cols = implode(', ', array_map(fn($c) => "$c TINYINT NOT NULL DEFAULT 0", VEH_CHECKS));
    $p->exec("CREATE TABLE IF NOT EXISTS app_veh (id $ai, driver_id INT NOT NULL, ev VARCHAR(64) NOT NULL DEFAULT '', phase VARCHAR(6) NOT NULL, km INT NULL, km_photo VARCHAR(20) NOT NULL DEFAULT '', $cols, note VARCHAR(300) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL)$eng");
    $p->exec("CREATE TABLE IF NOT EXISTS app_car (id $ai, plate VARCHAR(20) NOT NULL UNIQUE, label VARCHAR(60) NOT NULL DEFAULT '', active TINYINT NOT NULL DEFAULT 1, created_at VARCHAR(19) NOT NULL)$eng");
    $p->exec("CREATE TABLE IF NOT EXISTS app_car_fix (id $ai, car_id INT NOT NULL, item VARCHAR(8) NOT NULL, veh_id INT NOT NULL, by_name VARCHAR(80) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL)$eng");   // averías resueltas (solo se añade)
    try { $p->query('SELECT emoji FROM app_car LIMIT 1'); } catch (Throwable $e) { try { $p->exec("ALTER TABLE app_car ADD COLUMN emoji VARCHAR(16) NOT NULL DEFAULT ''"); } catch (Throwable $e2) {} }
    try { $p->query('SELECT car_id FROM app_veh LIMIT 1'); } catch (Throwable $e) { try { $p->exec('ALTER TABLE app_veh ADD COLUMN car_id INT NOT NULL DEFAULT 0'); } catch (Throwable $e2) {} }
    try { $p->query('SELECT fleet FROM cal_users LIMIT 1'); } catch (Throwable $e) { try { $p->exec('ALTER TABLE cal_users ADD COLUMN fleet TINYINT NOT NULL DEFAULT 0'); } catch (Throwable $e2) {} }
}

/** Jefe de conductores: chófer activo marcado como tal. Nunca otro rol. */
function app_is_fleet(?array $u): bool {
    if (!$u || empty($u['id']) || tc_role($u) !== 'driver') return false;
    veh_schema();
    $r = q('SELECT fleet FROM cal_users WHERE id=? AND active=1', [$u['id']])->fetch();
    return $r && (int)$r['fleet'] === 1;
}

/** Solo dirección con edición (ni recepción ni coordinación) nombra jefe y gestiona la ficha de coches. */
function veh_can_manage(array $u): bool { return app_can_add($u) && tc_sees_money($u); }
/** Dirección nombra o quita al jefe de conductores. Solo sobre cuentas de chófer. */
function veh_set_fleet(array $by, int $driverId, bool $on): array {
    veh_schema();
    if (!veh_can_manage($by)) return [false, 'forbidden'];
    $d = q("SELECT * FROM cal_users WHERE id=? AND role='driver' AND active=1", [$driverId])->fetch();
    if (!$d) return [false, 'notfound'];
    q('UPDATE cal_users SET fleet=? WHERE id=?', [$on ? 1 : 0, $d['id']]);
    audit('cal_user_fleet', ['id' => $by['id'], 'username' => 'cal:' . $by['username']], 'user', 'cal:' . $d['username'], $on ? 'on' : 'off');
    app_rev_bump();
    return [true, ''];
}

/** Registra una declaración del coche. Solo un chófer (jefe incluido) y solo sobre sí mismo; si hay trayecto, debe ser suyo. */
function veh_log(array $u, string $ev, string $phase, array $d): array {
    veh_schema();
    if (tc_role($u) !== 'driver' || !in_array($phase, VEH_PHASES, true)) return [false, 'forbidden'];
    if ($ev !== '') {
        $s = app_find($ev, null);
        if (!$s || ($s['who'] ?? '') !== tc_label($u)) return [false, 'service'];
    }
    $km = $d['km'] ?? null;
    if ($km !== null && $km !== '') {
        if (!is_numeric($km) || (int)$km != $km || $km < 0 || $km > 3000000) return [false, 'km'];
        $km = (int)$km;
    } else $km = null;
    if ($phase !== 'check' && $km === null) return [false, 'km'];   // al empezar y al acabar el kilometraje es obligatorio
    $photo = (string)($d['km_photo'] ?? '');
    if ($photo !== '' && !preg_match('/^\d{1,12}$/', $photo)) return [false, 'photo'];
    $vals = [];
    foreach (VEH_CHECKS as $c) { $v = $d[$c] ?? 0; if (!in_array($v, [0, 1, 2, '0', '1', '2'], true)) return [false, 'check']; $vals[$c] = (int)$v; }
    $note = trim(mb_substr(strip_tags((string)($d['note'] ?? '')), 0, 300));
    $car = (int)($d['car_id'] ?? 0);
    if ($car === 0) { $lm = veh_last((int)$u['id']); $car = $lm ? (int)$lm['car_id'] : 0; }   // sin elegir, el último coche que usó
    if ($car > 0 && !q('SELECT 1 FROM app_car WHERE id=? AND active=1', [$car])->fetch()) return [false, 'car'];
    $floor = $car > 0 ? veh_floor($car) : ((($last = veh_last((int)$u['id'])) && $last['km'] !== null) ? (int)$last['km'] : null);
    $warn = $km !== null && $floor !== null && $km < $floor ? 'lower' : '';   // lo enviado desde un servicio se registra igual, marcado; la declaración manual ($d['strict']) se rechaza
    if ($warn !== '' && $car > 0 && !empty($d['strict'])) return [false, 'km_low'];
    if ($phase !== 'end') veh_alert_chief($u, $car, $vals, $note);   // antes de escribir: se compara con el estado anterior
    q('INSERT INTO app_veh (car_id,driver_id,ev,phase,km,km_photo,' . implode(',', VEH_CHECKS) . ',note,created_at) VALUES (?,?,?,?,?,?,' . implode(',', array_fill(0, count(VEH_CHECKS), '?')) . ',?,?)',
        array_merge([$car, $u['id'], $ev, $phase, $km, $photo], array_values($vals), [$note, gmdate('Y-m-d H:i:s')]));
    app_rev_bump();
    return [true, $warn];
}

/** Ficha de coches: matrícula única. Solo dirección (app_can_add) los da de alta o de baja; nunca se borran (se desactivan). */
function veh_cars(): array { veh_schema(); return array_map(fn($c) => ['id' => (int)$c['id'], 'plate' => $c['plate'], 'label' => $c['label'], 'emoji' => (string)$c['emoji']], q('SELECT * FROM app_car WHERE active=1 ORDER BY plate')->fetchAll()); }
function veh_plate(string $plate): ?string { $plate = strtoupper(trim(preg_replace('/\s+/', ' ', $plate))); return preg_match('/^[A-Z0-9 |-]{3,20}$/', $plate) ? $plate : null; }
/* Escritura de la ficha (sin control de rol: lo hacen quienes las llaman, la app con veh_can_manage y el admin solo para propietarios). */
function veh_car_insert(array $by, string $plate, string $label, string $emoji = ''): array {
    veh_schema();
    if (($plate = veh_plate($plate)) === null) return [false, 'plate'];
    if ($emoji !== '' && !in_array($emoji, VEH_EMOJIS, true)) return [false, 'emoji'];
    $label = trim(mb_substr(strip_tags($label), 0, 60));
    if ($old = q('SELECT id, active FROM app_car WHERE plate=?', [$plate])->fetch()) {   // matrícula ya conocida: se reactiva, sin perder su historial
        q('UPDATE app_car SET active=1 WHERE id=?', [$old['id']]);
        if ($label !== '') q('UPDATE app_car SET label=? WHERE id=?', [$label, $old['id']]);
        if ($emoji !== '') q('UPDATE app_car SET emoji=? WHERE id=?', [$emoji, $old['id']]);
    } else q('INSERT INTO app_car (plate,label,emoji,active,created_at) VALUES (?,?,?,1,?)', [$plate, $label, $emoji, gmdate('Y-m-d H:i:s')]);
    audit('car_add', $by, 'car', $plate, $emoji);
    app_rev_bump();
    return [true, ''];
}
function veh_car_update(array $by, int $id, string $plate, string $label, string $emoji): array {
    veh_schema();
    if (!q('SELECT 1 FROM app_car WHERE id=? AND active=1', [$id])->fetch()) return [false, 'car'];
    if (($plate = veh_plate($plate)) === null) return [false, 'plate'];
    if ($emoji !== '' && !in_array($emoji, VEH_EMOJIS, true)) return [false, 'emoji'];
    if (q('SELECT 1 FROM app_car WHERE plate=? AND id<>?', [$plate, $id])->fetch()) return [false, 'dup'];
    q('UPDATE app_car SET plate=?, label=?, emoji=? WHERE id=?', [$plate, trim(mb_substr(strip_tags($label), 0, 60)), $emoji, $id]);
    audit('car_edit', $by, 'car', $plate, $emoji);
    app_rev_bump();
    return [true, ''];
}
function veh_car_disable(array $by, int $id): array { veh_schema(); q('UPDATE app_car SET active=0 WHERE id=?', [$id]); audit('car_off', $by, 'car', (string)$id, ''); app_rev_bump(); return [true, '']; }
function veh_app_who(array $u): array { return ['id' => $u['id'], 'username' => 'cal:' . $u['username']]; }
function veh_car_add(array $by, string $plate, string $label, string $emoji = ''): array {
    return veh_can_manage($by) ? veh_car_insert(veh_app_who($by), $plate, $label, $emoji) : [false, 'forbidden'];
}
/** Cambiar el muñequito desde la app: solo dirección. */
function veh_car_emoji(array $by, int $id, string $emoji): array {
    veh_schema();
    if (!veh_can_manage($by)) return [false, 'forbidden'];
    if (!in_array($emoji, VEH_EMOJIS, true)) return [false, 'emoji'];
    $c = q('SELECT * FROM app_car WHERE id=? AND active=1', [$id])->fetch();
    return $c ? veh_car_update(veh_app_who($by), $id, $c['plate'], $c['label'], $emoji) : [false, 'car'];
}
function veh_car_off(array $by, int $id): array { return veh_can_manage($by) ? veh_car_disable(veh_app_who($by), $id) : [false, 'forbidden']; }
/** Último registro de ese coche (los kilómetros se comparan por coche, no por chófer). */
function veh_last_car(int $carId): ?array { veh_schema(); return $carId > 0 ? (q('SELECT * FROM app_veh WHERE car_id=? ORDER BY id DESC LIMIT 1', [$carId])->fetch() ?: null) : null; }

/** Kilometraje por debajo del cual no tiene sentido: el mayor declarado desde la última corrección de dirección. NUNCA sale hacia un chófer. */
function veh_floor(int $carId): ?int {
    veh_schema();
    if ($carId <= 0) return null;
    $fix = q("SELECT id FROM app_veh WHERE car_id=? AND phase='fix' ORDER BY id DESC LIMIT 1", [$carId])->fetch();
    $m = q('SELECT MAX(km) m FROM app_veh WHERE car_id=? AND id>=?', [$carId, (int)($fix['id'] ?? 0)])->fetch()['m'] ?? null;
    return $m === null ? null : (int)$m;
}
/** Corrección de dirección: una línea nueva que fija el valor; las anteriores quedan. Sin control de rol: el admin solo para propietarios. */
function veh_km_fix(array $by, int $carId, string $km, string $note): array {
    veh_schema();
    $km = preg_replace('/[\s.,\x{a0}\x{202f}]/u', '', $km);
    if (!q('SELECT 1 FROM app_car WHERE id=? AND active=1', [$carId])->fetch()) return [false, 'car'];
    if (!preg_match('/^\d{1,7}$/', (string)$km) || (int)$km > 3000000) return [false, 'km'];
    $l = veh_last_car($carId); $vals = array_map(fn($c) => (int)($l[$c] ?? 0), VEH_CHECKS);   // el estado del coche no cambia
    q('INSERT INTO app_veh (car_id,driver_id,ev,phase,km,km_photo,' . implode(',', VEH_CHECKS) . ',note,created_at) VALUES (?,?,?,?,?,?,' . implode(',', array_fill(0, count(VEH_CHECKS), '?')) . ',?,?)',
        array_merge([$carId, 0, '', 'fix', (int)$km, ''], $vals, [trim(mb_substr(strip_tags($by['username'] . ($note !== '' ? ' · ' . $note : '')), 0, 300)), gmdate('Y-m-d H:i:s')]));
    audit('car_km', $by, 'car', (string)$carId, $km);
    app_rev_bump();
    return [true, ''];
}

/** Averías abiertas de un coche: un punto marcado «problema» después de la última resolución. Varios avisos = una sola avería, la del primero. */
function veh_faults(int $carId): array {
    veh_schema(); $o = [];
    foreach (VEH_CHECKS as $k) {
        $fix = (int)(q('SELECT MAX(veh_id) m FROM app_car_fix WHERE car_id=? AND item=?', [$carId, $k])->fetch()['m'] ?? 0);
        $r = q("SELECT v.*, u.name FROM app_veh v LEFT JOIN cal_users u ON u.id=v.driver_id WHERE v.car_id=? AND v.phase IN ('start','check') AND v.$k=2 AND v.id>? ORDER BY v.id LIMIT 1", [$carId, $fix])->fetch();
        if (!$r) continue;
        $photo = $r['ev'] !== '' && function_exists('ensure_task_schema') ? q("SELECT file FROM app_rec WHERE ev=? AND kind='car' AND file IS NOT NULL ORDER BY id DESC LIMIT 1", [$r['ev']])->fetch() : null;
        $o[] = ['item' => $k, 'by' => (string)$r['name'], 'at' => (string)$r['created_at'], 'note' => (string)$r['note'], 'photo' => $photo ? (int)$photo['file'] : null];
    }
    return $o;
}
/** Dar por resuelta una avería. Sin control de rol: la app lo comprueba (jefe o dirección) y el admin solo para propietarios. */
function veh_fault_fix(array $by, int $carId, string $item, string $name): array {
    veh_schema();
    if (!in_array($item, VEH_CHECKS, true) || !in_array($item, array_column(veh_faults($carId), 'item'), true)) return [false, 'none'];
    $last = (int)q('SELECT MAX(id) m FROM app_veh WHERE car_id=?', [$carId])->fetch()['m'];
    q('INSERT INTO app_car_fix (car_id,item,veh_id,by_name,created_at) VALUES (?,?,?,?,?)', [$carId, $item, $last, mb_substr($name, 0, 80), gmdate('Y-m-d H:i:s')]);
    audit('car_fix', $by, 'car', (string)$carId, $item);
    app_rev_bump();
    return [true, ''];
}
function veh_fixed(int $carId, int $max = 3): array { veh_schema(); return array_map(fn($r) => ['item' => $r['item'], 'by' => $r['by_name'], 'at' => $r['created_at']], q('SELECT * FROM app_car_fix WHERE car_id=? ORDER BY id DESC LIMIT ' . max(1, $max), [$carId])->fetchAll()); }

/** Último estado declarado de ese coche (sin kilometraje): el chófer lo ve relleno y lo confirma. La fila de llegada no cuenta, no revisa nada. */
function veh_state(int $carId): ?array {
    veh_schema();
    $r = q("SELECT * FROM app_veh WHERE car_id=? AND phase IN ('start','check') ORDER BY id DESC LIMIT 1", [$carId])->fetch();
    if (!$r) return null;
    $c = []; foreach (VEH_CHECKS as $k) $c[$k] = (int)$r[$k];
    $open = array_column(veh_faults($carId), null, 'item');   // lo abierto sigue en «problema»; lo resuelto después vuelve a bien
    foreach (VEH_CHECKS as $k) {
        if (isset($open[$k])) $c[$k] = 2;
        elseif ($c[$k] === 2 && q('SELECT 1 FROM app_car_fix WHERE car_id=? AND item=? AND veh_id>=?', [$carId, $k, $r['id']])->fetch()) $c[$k] = 0;
    }
    $notes = implode(' · ', array_unique(array_filter(array_column($open, 'note'))));
    return ['checks' => $c, 'note' => in_array(2, $c, true) ? ($notes !== '' ? $notes : (string)$r['note']) : '', 'at' => (string)$r['created_at']];
}
/** La fila con el último estado revisado (la de llegada no trae revisión). */
function veh_with_state(array $row, int $carId): array {
    if ($st = veh_state($carId)) { foreach ($st['checks'] as $k => $v) $row[$k] = $v; $row['note'] = $st['note']; }
    return $row;
}
/** Un punto que pasa a «problema»: aviso al jefe de conductores, encargado de los coches. */
function veh_alert_chief(array $u, int $car, array $vals, string $note): void {
    if (!function_exists('app_notify') || $car <= 0) return;
    $was = veh_state($car)['checks'] ?? [];
    if (!array_filter(VEH_CHECKS, fn($k) => $vals[$k] === 2 && ($was[$k] ?? 0) !== 2)) return;
    $plate = (string)(q('SELECT plate FROM app_car WHERE id=?', [$car])->fetch()['plate'] ?? '');
    foreach (q("SELECT * FROM cal_users WHERE role='driver' AND fleet=1 AND active=1 AND id<>?", [$u['id']])->fetchAll() as $b) {
        $l = app_lang_of($b);
        app_notify((int)$b['id'], 'issue', app_t('issue', $l, APP_ISSUES['car'][$l]) . ' · ' . $plate, trim(tc_label($u) . ($note !== '' ? ' · ' . $note : '')), '', 'veh:' . $car . ':' . $b['id'] . ':' . bin2hex(random_bytes(3)), tc_label($u));
    }
}

function veh_row(array $r): array {
    $o = ['car_id' => (int)($r['car_id'] ?? 0), 'id' => (int)$r['id'], 'ev' => $r['ev'], 'phase' => $r['phase'], 'km' => $r['km'] === null ? null : (int)$r['km'], 'photo' => $r['km_photo'], 'note' => $r['note'], 'at' => $r['created_at']];
    foreach (VEH_CHECKS as $c) $o[$c] = (int)$r[$c];
    return $o;
}
function veh_last(int $driverId): ?array { veh_schema(); return q('SELECT * FROM app_veh WHERE driver_id=? ORDER BY id DESC LIMIT 1', [$driverId])->fetch() ?: null; }
function veh_history(int $driverId, int $limit = 20): array {
    veh_schema();
    return array_map('veh_row', q('SELECT * FROM app_veh WHERE driver_id=? ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)), [$driverId])->fetchAll());
}

/** Vista del jefe: cada chófer con posición, tareas del día (con nombre del cliente), último kilometraje y revisión. SIN importes. */
function veh_fleet_view(array $viewer): array {
    if (!app_is_fleet($viewer)) return [];   // la comprobación vive aquí y no en la ruta: no hay forma de llegar sin ella
    veh_schema();
    $cars = array_column(veh_cars(), null, 'id');
    $svc = app_services(today_ma(), null);   // sin filtro por calendario: el jefe ve todas las tareas de los chóferes
    $out = [];
    foreach (app_fleet(null) as $f) {
        $tasks = [];
        foreach ($svc as $s) if (($s['who'] ?? '') === $f['name'] && ($s['type'] ?? '') !== 'acc') $tasks[] = ['id' => $s['id'], 'time' => (string)$s['time'], 'type' => $s['type'], 'state' => $s['state'], 'from' => (string)($s['from'] ?? ''), 'to' => (string)($s['to'] ?? ''), 'label' => (string)($s['label'] ?? ''), 'client' => (string)($s['client'] ?? ''), 'pax' => (int)($s['pax'] ?? 0)];
        usort($tasks, fn($a, $b) => strcmp($a['time'], $b['time']));
        $l = veh_last((int)$f['id']);
        $f['tasks'] = $tasks; $f['veh'] = $l ? veh_with_state(veh_row($l), (int)$l['car_id']) : null; $f['car'] = $l ? ($cars[(int)$l['car_id']] ?? null) : null; $f['me'] = (int)$f['id'] === (int)$viewer['id'];
        $out[] = $f;
    }
    return $out;
}
/** Cada coche con su último kilometraje y revisión, y quién lo declaró. Para el jefe y la dirección; sin importes. */
function veh_cars_view(): array {
    $o = [];
    foreach (veh_cars() as $c) {
        $l = veh_last_car($c['id']); $d = $l ? q('SELECT name FROM cal_users WHERE id=?', [$l['driver_id']])->fetch() : null;
        $o[] = $c + ['last' => $l ? veh_with_state(['km' => veh_floor($c['id'])] + veh_row($l), $c['id']) : null, 'by' => $d ? (string)$d['name'] : '', 'faults' => veh_faults($c['id']), 'fixed' => veh_fixed($c['id'])];
    }
    usort($o, fn($a, $b) => (count($b['faults']) <=> count($a['faults'])) ?: strcmp($a['plate'], $b['plate']));   // los coches con averías primero
    return $o;
}

/* ---------- Chef des chauffeurs : répartir les services (31-déc) ----------
   Le chef voit les trajets et excursions des 7 prochains jours (sans prix, sans e-mail, sans téléphone) et les confie à un chauffeur
   ou à lui-même, tant que le service n'a pas commencé. Toutes les règles sont ici, côté serveur ; l'écran ne fait que les dessiner. */
const CREW_DAYS = 7;
/** Chauffeurs actifs, avec accès et non retirés : les seuls à qui l'on peut confier un service. */
function crew_pickable(): array {
    $o = []; foreach (q("SELECT * FROM cal_users WHERE role='driver' AND active=1 AND removed_at='' AND pass_hash<>'' ORDER BY name, username")->fetchAll() as $d) $o[tc_label($d)] = ['id' => (int)$d['id'], 'name' => tc_label($d), 'chief' => (int)($d['fleet'] ?? 0) === 1];
    $col = tc_colors(array_keys($o)); foreach ($o as $n => &$x) $x['color'] = $col[$n] ?? '#555';
    return array_values($o);
}
/** Services à répartir : trajets et excursions (jamais check-in/out, jamais TEST), avec seulement ce qu'il faut pour choisir. */
function crew_plan(array $u): array {
    if (!app_is_fleet($u)) return ['forbidden' => true];
    $t = today_ma(); $evs = [];
    $sv = app_services_range($t, ics_add_days($t, CREW_DAYS - 1));
    $sv = array_values(array_filter($sv, fn($s) => ($s['type'] ?? '') !== 'acc'));
    $th = third_map(array_column($sv, 'id')); $me = tc_label($u); $out = [];
    foreach ($sv as $s) {
        $ref = (string)($s['ref'] ?? ''); $ptn = $ref !== '' && function_exists('ptn_active') ? ptn_active($ref) : null;
        $out[] = ['id' => (string)$s['id'], 'day' => (string)$s['day'], 'time' => (string)($s['time'] ?? ''), 'type' => (string)$s['type'], 'label' => (string)($s['label'] ?? ''),
            'from' => (string)($s['from'] ?? ''), 'to' => (string)($s['to'] ?? ''), 'pax' => $s['pax'] ?? '', 'client' => (string)($s['client'] ?? ''), 'who' => (string)($s['who'] ?? ''),
            'state' => (string)($s['state'] ?? 'todo'), 'mine' => ($s['who'] ?? '') === $me, 'locked' => isset($th[$s['id']]) || (bool)$ptn];
    }
    usort($out, fn($a, $b) => [$a['day'], $a['time']] <=> [$b['day'], $b['time']]);
    return ['days' => CREW_DAYS, 'today' => $t, 'services' => $out, 'drivers' => crew_pickable()];
}
/** Confie (ou retire, who vide) un service non commencé. Retourne [ok, nom|message, http]. */
function crew_assign(array $u, string $ev, string $who): array {
    if (!app_is_fleet($u)) return [false, 'forbidden', 403];
    if (!preg_match('/^SV-[A-Z0-9]{7}(-out|-back)?$/', $ev)) return [false, 'Service inconnu.', 400];
    $plan = crew_plan($u); $s = null; foreach ($plan['services'] as $x) if ($x['id'] === $ev) { $s = $x; break; }
    if (!$s) return [false, 'Service introuvable parmi les 7 prochains jours.', 404];
    if ($s['state'] !== 'todo' || (function_exists('task_get') && ($tk = task_get($ev)) && $tk['status'] !== 'run')) return [false, 'Ce service a déjà commencé : le chauffeur ne change plus.', 409];
    if ($s['locked']) return [false, 'Service confié à un tiers : seule la direction le reprend.', 409];
    $who = trim($who);
    if ($who !== '' && !in_array($who, array_column($plan['drivers'], 'name'), true)) return [false, 'Choisissez un chauffeur de la liste.', 400];
    $as = ['id' => null, 'username' => (string)$u['username'], 'name' => tc_label($u), 'role' => 'boss', 'level' => 'edit', 'cals' => 'tr,ex,ac'];   // droit limité à cette seule action, décidé ci-dessus
    [$ok, $r] = svc_assign($as, $ev, $who);
    if ($ok) audit('crew_assign', ['id' => (int)$u['id'], 'username' => 'cal:' . $u['username']], 'service', $ev, $who === '' ? 'retiré' : $who);
    return [$ok, $r, $ok ? 200 : 400];
}
