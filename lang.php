<?php
/* /en/ et /es/ : la même page que index.html, avec la langue, le titre et la description traduits pour Google.
   Les fichiers (js, css, images) de /en/… et /es/… sont servis depuis la racine (voir .htaccess). */
$l = ($_GET['l'] ?? '') === 'es' ? 'es' : 'en';
$h = @file_get_contents(__DIR__ . '/index.html');
if ($h === false) { http_response_code(500); exit; }
$meta = [
  'en' => ['Sabor Voyages · Keep travel simple · Transfers, stays and excursions in Morocco',
           'Travel agency in Morocco: private transfers from every airport in the country at a fixed price, apartments and villas with real photos, day excursions. Secure online booking and payment.'],
  'es' => ['Sabor Voyages · Keep travel simple · Traslados, alojamientos y excursiones en Marruecos',
           'Agencia de viajes en Marruecos: traslado privado desde todos los aeropuertos del país a precio fijo, apartamentos y villas con fotos reales, excursiones de un día. Reserva y pago en línea seguros.'],
][$l];
$e = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$h = preg_replace('/<html lang="fr">/', '<html lang="' . $l . '">', $h, 1);
$h = preg_replace('#<title>.*?</title>#s', '<title>' . $e($meta[0]) . '</title>', $h, 1);
$h = preg_replace('#<meta name="description" content="[^"]*">#', '<meta name="description" content="' . $e($meta[1]) . '">', $h, 1);
$h = str_replace('<link rel="canonical" href="https://saborvoyage.com/">', '<link rel="canonical" href="https://saborvoyage.com/' . $l . '/">', $h);
/* liens internes des <a> : /transferts devient /en/transferts */
$h = preg_replace('#(<a\b[^>]*?\shref=")/(?!/|en/|es/)#', '$1/' . $l . '/', $h);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
header('Content-Language: ' . $l);
echo $h;
