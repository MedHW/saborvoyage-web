<?php
/* /en/, /es/ et /ar/ : la même page que index.html, avec la langue, le titre et la description traduits pour Google.
   Les fichiers (js, css, images) de /en/… et /es/… sont servis depuis la racine (voir .htaccess). */
$l = in_array($_GET['l'] ?? '', ['es', 'ar'], true) ? $_GET['l'] : 'en';
$h = @file_get_contents(__DIR__ . '/index.html');
if ($h === false) { http_response_code(500); exit; }
$meta = [
  'en' => ['Sabor Voyages · Keep travel simple · Transfers, stays and excursions in Morocco',
           'Tourism and transport agency in Morocco: private transfers from every airport in the country at a fixed price, apartments and villas with real photos, day excursions. Secure online booking and payment.'],
  'es' => ['Sabor Voyages · Keep travel simple · Traslados, alojamientos y excursiones en Marruecos',
           'Agencia de turismo y transporte en Marruecos: traslado privado desde todos los aeropuertos del país a precio fijo, apartamentos y villas con fotos reales, excursiones de un día. Reserva y pago en línea seguros.'],
  'ar' => ['Sabor Voyages · Keep travel simple · ترانسفير وإقامات ورحلات في المغرب',
           'وكالة سياحة ونقل في المغرب: ترانسفير خاص من كل مطارات البلاد بسعر ثابت، شقق وفيلات بصور حقيقية، ورحلات ليوم واحد. حجز ودفع آمنان عبر الإنترنت.'],
][$l];
$e = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$h = preg_replace('/<html lang="fr">/', '<html lang="' . $l . '"' . ($l === 'ar' ? ' dir="rtl" class="rtl"' : '') . '>', $h, 1);
$h = preg_replace('#<title>.*?</title>#s', '<title>' . $e($meta[0]) . '</title>', $h, 1);
$h = preg_replace('#<meta name="description" content="[^"]*">#', '<meta name="description" content="' . $e($meta[1]) . '">', $h, 1);
$h = str_replace('<link rel="canonical" href="https://saborvoyage.com/">', '<link rel="canonical" href="https://saborvoyage.com/' . $l . '/">', $h);
/* liens internes des <a> : /transferts devient /en/transferts */
$h = preg_replace('#(<a\b[^>]*?\shref=")/(?!/|en/|es/|ar/)#', '$1/' . $l . '/', $h);
/* arabe : écriture de droite à gauche, police arabe et corrections de mise en page */
if ($l === 'ar') {
  $h = str_replace('</head>', '<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap" rel="stylesheet">' . "\n" . '<link rel="stylesheet" href="/rtl.css?v=20261214a">' . "\n</head>", $h);
}
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
header('Content-Language: ' . $l);
echo $h;
