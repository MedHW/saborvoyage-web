<?php
/* Guide protegido por contraseña. La contraseña no esta en el repositorio: solo su huella (bcrypt).
   Para cambiarla: php -r 'echo password_hash("NUEVA", PASSWORD_BCRYPT, ["cost"=>12]);' y sustituir HASH. */
declare(strict_types=1);
const HASH = '$2y$12$E1IoCR8g3ixlSm2yrzBP2uqMGBjqNzlhtf79sLD/W4v.woYrGdGOG';
session_name('svguide');
session_set_cookie_params(['lifetime' => 0, 'path' => '/guideforyou', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
session_start();
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
$err = '';
if (isset($_GET['sortir'])) { $_SESSION = []; session_destroy(); header('Location: ./'); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    /* les essais se comptent par IP dans un fichier : effacer le cookie ne remet pas le compteur à zéro */
    $tf = sys_get_temp_dir() . '/svguide-' . sha1(($_SERVER['REMOTE_ADDR'] ?? '') . __FILE__);
    $t = is_file($tf) ? (array)json_decode((string)@file_get_contents($tf), true) : [];
    $t = array_values(array_filter($t, fn($x) => is_int($x) && $x > time() - 900));
    if (count($t) >= 8) { $err = 'Trop d\'essais. Réessayez dans 15 minutes. / Demasiados intentos. Prueba en 15 minutos.'; }
    elseif (password_verify((string)($_POST['pw'] ?? ''), HASH)) { session_regenerate_id(true); $_SESSION['ok'] = 1; $_SESSION['tries'] = []; @unlink($tf); header('Location: ./'); exit; }
    else { $t[] = time(); $_SESSION['tries'] = $t; @file_put_contents($tf, json_encode($t), LOCK_EX); usleep(700000); $err = 'Mot de passe incorrect. / Contraseña incorrecta.'; }
}
if (!empty($_SESSION['ok'])) { header('Content-Type: text/html; charset=utf-8'); readfile(__DIR__ . '/guide.html'); exit; }
?><!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Guide Sabor Voyage</title>
<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#2A1610;font:16px/1.5 system-ui,sans-serif;color:#2A1A12}form{background:#fff;border-radius:20px;padding:28px 24px;width:min(380px,92vw)}h1{margin:0 0 4px;font-size:22px}p{margin:0 0 16px;color:#6E5A4C}input{width:100%;box-sizing:border-box;font:inherit;font-size:16px;height:50px;padding:0 14px;border:1px solid #E0D0BE;border-radius:12px;margin-bottom:12px}button{width:100%;height:50px;border:0;border-radius:12px;background:#B4532A;color:#fff;font:inherit;font-weight:700;cursor:pointer}.e{color:#B3261E;font-weight:600}</style></head>
<body><form method="post"><h1>Guide Sabor Voyage</h1><p>Mot de passe / Contraseña</p><?php if ($err) echo '<p class="e">' . htmlspecialchars($err) . '</p>'; ?><input type="password" name="pw" autocomplete="current-password" autofocus required><button>Entrer / Entrar</button></form></body></html>
