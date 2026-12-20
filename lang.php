<?php
/* /en/, /es/ et /ar/ : la même page que index.html, avec la langue, le titre et la description traduits pour Google.
   Les fichiers (js, css, images) de /en/… et /es/… sont servis depuis la racine (voir .htaccess). */
$l = in_array($_GET['l'] ?? '', ['es', 'ar'], true) ? $_GET['l'] : 'en';
$h = @file_get_contents(__DIR__ . '/index.html');
if ($h === false) { http_response_code(500); exit; }
$meta = [
  'en' => ['Sabor Voyage · Direct provider · Transfers, stays and excursions in Morocco',
           'Direct provider in Morocco, no middlemen: private transfers at a fixed price, apartments with real photos and day excursions. Secure online booking and payment.'],
  'es' => ['Sabor Voyage · Operador directo · Traslados, alojamientos y excursiones en Marruecos',
           'Operador directo en Marruecos, sin intermediarios: traslados privados a precio fijo, alojamientos con fotos reales y excursiones. Reserva y pago en línea seguros.'],
  'ar' => ['Sabor Voyage · مزوّد مباشر · ترانسفير وإقامات ورحلات في المغرب',
           'مزوّد مباشر في المغرب بلا وسطاء: ترانسفير خاص بسعر ثابت، إقامات بصور حقيقية ورحلات. حجز ودفع آمنان عبر الإنترنت.'],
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
