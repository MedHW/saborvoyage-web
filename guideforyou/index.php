<?php
/* Guide protegido por contraseña. La contraseña no esta en el repositorio: solo su huella (bcrypt).
   Para cambiarla: php -r 'echo password_hash("NUEVA", PASSWORD_BCRYPT, ["cost"=>12]);' y sustituir HASH. */
declare(strict_types=1);
/* La clave real vive fuera del repositorio: ~/sabor-private/guide-pw.txt (una línea, junto a public_html). Si no existe, vale la huella de abajo. */
$GP = dirname(__DIR__, 2) . '/sabor-private/guide-pw.txt';
$GP = is_file($GP) ? trim((string)@file_get_contents($GP)) : '';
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
    elseif (($GP !== '' ? hash_equals($GP, (string)($_POST['pw'] ?? '')) : password_verify((string)($_POST['pw'] ?? ''), HASH))) { session_regenerate_id(true); $_SESSION['ok'] = 1; $_SESSION['tries'] = []; @unlink($tf); header('Location: ./'); exit; }
    else { $t[] = time(); $_SESSION['tries'] = $t; @file_put_contents($tf, json_encode($t), LOCK_EX); usleep(700000); $err = 'Mot de passe incorrect. / Contraseña incorrecta.'; }
}
if (!empty($_SESSION['ok'])) { header('Content-Type: text/html; charset=utf-8'); readfile(__DIR__ . '/guide.html'); exit; }
?><!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Guide Sabor Voyage</title>
<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#2A1610;font:16px/1.5 system-ui,sans-serif;color:#2A1A12}form{background:#fff;border-radius:20px;padding:28px 24px;width:min(380px,92vw)}h1{margin:0 0 4px;font-size:22px}p{margin:0 0 16px;color:#6E5A4C}input{width:100%;box-sizing:border-box;font:inherit;font-size:16px;height:50px;padding:0 14px;border:1px solid #E0D0BE;border-radius:12px;margin-bottom:12px}button{width:100%;height:50px;border:0;border-radius:12px;background:#B4532A;color:#fff;font:inherit;font-weight:700;cursor:pointer}.e{color:#B3261E;font-weight:600}</style></head>
<body><form method="post"><h1>Guide Sabor Voyage</h1><p>Mot de passe / Contraseña</p><?php if ($err) echo '<p class="e">' . htmlspecialchars($err) . '</p>'; ?><input type="password" name="pw" autocomplete="current-password" autofocus required><button>Entrer / Entrar</button></form><script>/* Ojo para ver la contraseña en todos los campos de contraseña (también los que se crean después). */
(function () {
  var css = '.pwx{position:relative;display:block;width:100%}.pwx>input{padding-right:48px!important;width:100%;box-sizing:border-box}.pwx>.pwe{position:absolute;right:4px;top:50%;transform:translateY(-50%);width:40px;height:40px;border:0!important;background:none!important;color:#6F655C;cursor:pointer;display:flex;align-items:center;justify-content:center;padding:0!important;margin:0!important;border-radius:8px;min-height:0!important}.pwx>.pwe:hover{color:#1C1B18}.pwx>.pwe svg{width:22px;height:22px;pointer-events:none}';
  var st = document.createElement('style'); st.textContent = css; (document.head || document.documentElement).appendChild(st);
  var EYE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
  var OFF = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3l18 18M10.6 5.1A10 10 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4.2M6.6 6.6A17 17 0 0 0 2 12s3.6 7 10 7a9.8 9.8 0 0 0 4-.8M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';
  function wrap(i) {
    if (i.dataset.pwx || !i.parentNode) return; i.dataset.pwx = '1';
    var w = document.createElement('span'); w.className = 'pwx'; i.parentNode.insertBefore(w, i); w.appendChild(i);
    var b = document.createElement('button'); b.type = 'button'; b.className = 'pwe'; b.tabIndex = -1; b.setAttribute('aria-label', 'Afficher / Mostrar / Show'); b.innerHTML = EYE;
    b.onmousedown = function (e) { e.preventDefault(); };
    b.onclick = function () { var show = i.type === 'password'; i.type = show ? 'text' : 'password'; b.innerHTML = show ? OFF : EYE; i.focus(); };
    w.appendChild(b);
  }
  function scan() { var l = document.querySelectorAll('input[type=password]'); for (var k = 0; k < l.length; k++) wrap(l[k]); }
  var t; function later() { clearTimeout(t); t = setTimeout(scan, 30); }
  scan(); document.addEventListener('DOMContentLoaded', scan);
  if (window.MutationObserver) new MutationObserver(later).observe(document.documentElement, { childList: true, subtree: true });
})();
</script></body></html>
