<?php
declare(strict_types=1);
/* tasks.saborvoyage.com : liste de tâches partagée (Mohamed + Badr). Un seul fichier de données JSON, verrouillé à l'écriture. */
$users = require __DIR__ . '/users.php';
$DATA = $GLOBALS['DATA'] = __DIR__ . '/data/tasks.json';
$FAILS = __DIR__ . '/data/fails.json';
const TERMS = ['short', 'medium', 'long'];
const STATES = ['todo', 'doing', 'done'];

ini_set('session.use_strict_mode', '1');
session_set_cookie_params(['lifetime' => 60 * 60 * 24 * 30, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Strict']);
session_name('svtasks');
session_start();

function out($d, int $c = 200): void { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

/* Fichier JSON avec verrou : lit, applique $fn, réécrit. */
function with_file(string $f, callable $fn) {
    $h = fopen($f, 'c+'); if (!$h) out(['error' => 'storage'], 500);
    flock($h, LOCK_EX);
    $raw = stream_get_contents($h); $d = $raw ? json_decode($raw, true) : null;
    // première utilisation : on charge les macro-tâches de départ (seed.json), une seule fois
    if ($f === $GLOBALS['DATA'] && !$d && is_file(__DIR__ . '/seed.json')) $d = json_decode((string)file_get_contents(__DIR__ . '/seed.json'), true);
    $res = $fn($d ?: []);
    [$new, $ret] = $res;
    if ($new !== null) { ftruncate($h, 0); rewind($h); fwrite($h, json_encode($new, JSON_UNESCAPED_UNICODE)); fflush($h); }
    flock($h, LOCK_UN); fclose($h);
    return $ret;
}

$me = $_SESSION['u'] ?? null;
if ($me && !isset($users[$me])) { $me = null; unset($_SESSION['u']); }

if (isset($_GET['a'])) {
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'tasks') out(['error' => 'bad request'], 400);
    $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $act = $_GET['a'] ?? '';

    if ($act === 'login') {
        $u = (string)($in['user'] ?? ''); $pw = (string)($in['pin'] ?? '');
        $ip = $_SERVER['REMOTE_ADDR'] ?? '?';
        $key = $ip . '|' . $u; $now = time();
        // 5 erreurs => blocage 15 minutes (par adresse + utilisateur)
        $locked = with_file($FAILS, function ($f) use ($key, $now) {
            foreach ($f as $k => $v) if ($v['t'] < $now - 900) unset($f[$k]);
            $l = isset($f[$key]) && $f[$key]['n'] >= 5;
            return [$f, $l ? max(1, (int)ceil(($f[$key]['t'] + 900 - $now) / 60)) : 0];
        });
        if ($locked) out(['error' => 'locked', 'minutes' => $locked], 429);
        $ok = isset($users[$u]) && password_verify($pw, $users[$u]['hash']);
        if (!$ok) {
            usleep(400000);
            with_file($FAILS, function ($f) use ($key, $now) { $f[$key] = ['n' => ($f[$key]['n'] ?? 0) + 1, 't' => $now]; return [$f, 0]; });
            out(['error' => 'bad'], 401);
        }
        with_file($FAILS, function ($f) use ($key) { unset($f[$key]); return [$f, 0]; });
        session_regenerate_id(true); $_SESSION['u'] = $u;
        out(['ok' => true, 'me' => $users[$u]['name']]);
    }
    if ($act === 'logout') { $_SESSION = []; session_destroy(); out(['ok' => true]); }
    if (!$me) out(['error' => 'auth'], 401);

    if ($act === 'list') {
        // Les tâches de départ (id « seedNN ») sont signées Claude, même si elles ont été chargées avant ce réglage
        $tasks = with_file($DATA, function ($d) {
            $t = $d['tasks'] ?? []; $ch = false;
            foreach ($t as $i => $r) if (strpos($r['id'], 'seed') === 0 && ($r['by'] ?? '') !== 'Claude') { $t[$i]['by'] = 'Claude'; $ch = true; }
            return [$ch ? ['tasks' => $t] : null, $t];
        });
        out(['me' => $users[$me]['name'], 'tasks' => $tasks]);
    }
    if ($act === 'add' || $act === 'upd' || $act === 'del') {
        $r = with_file($DATA, function ($d) use ($act, $in, $me, $users) {
            $t = $d['tasks'] ?? []; $now = time();
            if ($act === 'add') {
                $txt = trim((string)($in['text'] ?? '')); $term = $in['term'] ?? '';
                if ($txt === '' || mb_strlen($txt) > 300 || !in_array($term, TERMS, true)) return [null, ['error' => 'invalid']];
                array_unshift($t, ['id' => bin2hex(random_bytes(6)), 'text' => $txt, 'term' => $term, 'state' => 'todo', 'by' => $users[$me]['name'], 'at' => $now, 'up' => $now]);
                return [['tasks' => $t], ['ok' => true]];
            }
            $id = (string)($in['id'] ?? '');
            foreach ($t as $i => $row) {
                if ($row['id'] !== $id) continue;
                if ($act === 'del') { array_splice($t, $i, 1); return [['tasks' => $t], ['ok' => true]]; }
                if (isset($in['text'])) { $x = trim((string)$in['text']); if ($x === '' || mb_strlen($x) > 300) return [null, ['error' => 'invalid']]; $row['text'] = $x; }
                if (isset($in['term'])) { if (!in_array($in['term'], TERMS, true)) return [null, ['error' => 'invalid']]; $row['term'] = $in['term']; }
                if (isset($in['state'])) { if (!in_array($in['state'], STATES, true)) return [null, ['error' => 'invalid']]; $row['state'] = $in['state']; }
                $row['up'] = $now; $t[$i] = $row;
                return [['tasks' => $t], ['ok' => true]];
            }
            return [null, ['error' => 'missing']];
        });
        out($r, isset($r['error']) ? 400 : 200);
    }
    out(['error' => 'unknown'], 404);
}

header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex, nofollow');
$v = (string)max(filemtime(__DIR__ . '/app.js'), filemtime(__DIR__ . '/app.css'));
?><!doctype html>
<html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#1C1B18">
<title>Tasks · Sabor Voyages</title>
<link rel="icon" href="logo.png"><link rel="stylesheet" href="app.css?v=<?= $v ?>">
</head><body class="ui"><div id="app"></div><script src="app.js?v=<?= $v ?>"></script></body></html>
