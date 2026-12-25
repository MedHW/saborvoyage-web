<?php
/* Estado del vehículo y jefe de conductores.
   - app_veh: registro SOLO de añadir (nada se edita ni se borra). Cada fila = una declaración de un chófer sobre su coche:
     kilometraje (con referencia de foto) y revisión de aceite, batería, frenos, AdBlue, agua del parabrisas, neumáticos, luces.
   - Jefe de conductores = un chófer con cal_users.fleet=1. Hereda TODAS las restricciones de chófer (ve solo sus trayectos, sin importes)
     y además, solo en servidor, puede leer posición, tareas, clientes y coches de los demás chóferes (veh_fleet_view). */

const VEH_CHECKS = ['oil', 'battery', 'brakes', 'adblue', 'washer', 'tyres', 'lights'];   // 0 correcto · 1 vigilar · 2 problema
const VEH_PHASES = ['start', 'end', 'check'];

function veh_schema(): void {
    static $done = false; if ($done) return; $done = true;
    $p = db();
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $cols = implode(', ', array_map(fn($c) => "$c TINYINT NOT NULL DEFAULT 0", VEH_CHECKS));
    $p->exec("CREATE TABLE IF NOT EXISTS app_veh (id $ai, driver_id INT NOT NULL, ev VARCHAR(64) NOT NULL DEFAULT '', phase VARCHAR(6) NOT NULL, km INT NULL, km_photo VARCHAR(20) NOT NULL DEFAULT '', $cols, note VARCHAR(300) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL)$eng");
    $p->exec("CREATE TABLE IF NOT EXISTS app_car (id $ai, plate VARCHAR(20) NOT NULL UNIQUE, label VARCHAR(60) NOT NULL DEFAULT '', active TINYINT NOT NULL DEFAULT 1, created_at VARCHAR(19) NOT NULL)$eng");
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
    $last = $car > 0 ? veh_last_car($car) : veh_last((int)$u['id']);
    $warn = $km !== null && $last && $last['km'] !== null && $km < (int)$last['km'] ? 'lower' : '';   // se registra igual, pero la dirección y el jefe lo ven marcado
    q('INSERT INTO app_veh (car_id,driver_id,ev,phase,km,km_photo,' . implode(',', VEH_CHECKS) . ',note,created_at) VALUES (?,?,?,?,?,?,' . implode(',', array_fill(0, count(VEH_CHECKS), '?')) . ',?,?)',
        array_merge([$car, $u['id'], $ev, $phase, $km, $photo], array_values($vals), [$note, gmdate('Y-m-d H:i:s')]));
    app_rev_bump();
    return [true, $warn];
}

/** Ficha de coches: matrícula única. Solo dirección (app_can_add) los da de alta o de baja; nunca se borran (se desactivan). */
function veh_cars(): array { veh_schema(); return array_map(fn($c) => ['id' => (int)$c['id'], 'plate' => $c['plate'], 'label' => $c['label']], q('SELECT * FROM app_car WHERE active=1 ORDER BY plate')->fetchAll()); }
function veh_car_add(array $by, string $plate, string $label): array {
    veh_schema();
    if (!veh_can_manage($by)) return [false, 'forbidden'];
    $plate = strtoupper(trim(preg_replace('/\s+/', ' ', $plate)));
    if (!preg_match('/^[A-Z0-9 |-]{3,20}$/', $plate)) return [false, 'plate'];
    if (q('SELECT 1 FROM app_car WHERE plate=?', [$plate])->fetch()) { q('UPDATE app_car SET active=1 WHERE plate=?', [$plate]); return [true, '']; }
    q('INSERT INTO app_car (plate,label,active,created_at) VALUES (?,?,1,?)', [$plate, trim(mb_substr(strip_tags($label), 0, 60)), gmdate('Y-m-d H:i:s')]);
    audit('car_add', ['id' => $by['id'], 'username' => 'cal:' . $by['username']], 'car', $plate, '');
    return [true, ''];
}
function veh_car_off(array $by, int $id): array { veh_schema(); if (!veh_can_manage($by)) return [false, 'forbidden']; q('UPDATE app_car SET active=0 WHERE id=?', [$id]); return [true, '']; }
/** Último registro de ese coche (los kilómetros se comparan por coche, no por chófer). */
function veh_last_car(int $carId): ?array { veh_schema(); return $carId > 0 ? (q('SELECT * FROM app_veh WHERE car_id=? ORDER BY id DESC LIMIT 1', [$carId])->fetch() ?: null) : null; }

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
    $svc = app_services(today_ma(), null);   // sin filtro por calendario: el jefe ve todas las tareas de los chóferes
    $out = [];
    foreach (app_fleet(null) as $f) {
        $tasks = [];
        foreach ($svc as $s) if (($s['who'] ?? '') === $f['name'] && ($s['type'] ?? '') !== 'acc') $tasks[] = ['id' => $s['id'], 'time' => (string)$s['time'], 'type' => $s['type'], 'state' => $s['state'], 'from' => (string)($s['from'] ?? ''), 'to' => (string)($s['to'] ?? ''), 'label' => (string)($s['label'] ?? ''), 'client' => (string)($s['client'] ?? ''), 'pax' => (int)($s['pax'] ?? 0)];
        usort($tasks, fn($a, $b) => strcmp($a['time'], $b['time']));
        $l = veh_last((int)$f['id']);
        $f['tasks'] = $tasks; $f['veh'] = $l ? veh_row($l) : null; $f['me'] = (int)$f['id'] === (int)$viewer['id'];
        $out[] = $f;
    }
    return $out;
}
/** Cada coche con su último kilometraje y revisión, y quién lo declaró. Para el jefe y la dirección; sin importes. */
function veh_cars_view(): array {
    $o = [];
    foreach (veh_cars() as $c) {
        $l = veh_last_car($c['id']); $d = $l ? q('SELECT name FROM cal_users WHERE id=?', [$l['driver_id']])->fetch() : null;
        $o[] = $c + ['last' => $l ? veh_row($l) : null, 'by' => $d ? (string)$d['name'] : ''];
    }
    return $o;
}
