<?php
/* /en/, /es/, /ar/, /de/, /ru/, /zh/, /ja/ et /ko/ : la même page que index.html, avec la langue, le titre et la description traduits pour Google.
   Les fichiers (js, css, images) de /en/… et /es/… sont servis depuis la racine (voir .htaccess). */
$l = in_array($_GET['l'] ?? '', ['es', 'ar', 'de', 'ru', 'zh', 'ja', 'ko'], true) ? $_GET['l'] : 'en';
$h = @file_get_contents(__DIR__ . '/index.html');
if ($h === false) { http_response_code(500); exit; }
$meta = [
  'en' => ['Sabor Voyage · Direct provider · Transfers, stays and excursions in Morocco',
           'Direct provider in Morocco, no middlemen: private transfers at a fixed price, apartments with real photos and day excursions. Secure online booking and payment.'],
  'es' => ['Sabor Voyage · Operador directo · Traslados, alojamientos y excursiones en Marruecos',
           'Operador directo en Marruecos, sin intermediarios: traslados privados a precio fijo, alojamientos con fotos reales y excursiones. Reserva y pago en línea seguros.'],
  'ar' => ['Sabor Voyage · مزوّد مباشر · ترانسفير وإقامات ورحلات في المغرب',
           'مزوّد مباشر في المغرب بلا وسطاء: ترانسفير خاص بسعر ثابت، إقامات بصور حقيقية ورحلات. حجز ودفع آمنان عبر الإنترنت.'],
  'de' => ['Sabor Voyage · Direktanbieter · Transfers, Unterkünfte und Ausflüge in Marokko',
           'Direktanbieter in Marokko, ohne Zwischenhändler: private Transfers zum Festpreis, Unterkünfte mit echten Fotos und Tagesausflüge. Sichere Buchung und Zahlung online.'],
  'ru' => ['Sabor Voyage · Напрямую, без посредников · Трансферы, жильё и экскурсии в Марокко',
           'Напрямую в Марокко, без посредников: индивидуальные трансферы по фиксированной цене, жильё с настоящими фото и экскурсии. Безопасное бронирование и оплата онлайн.'],
  'zh' => ['Sabor Voyage · 直营服务商 · 摩洛哥接送、住宿与行程',
           '摩洛哥直营服务商，无中间商：固定价格的私人接送、实拍照片的住宿与一日行程。在线预订与支付，安全可靠。'],
  'ja' => ['Sabor Voyage · 直接手配 · モロッコの送迎・宿泊・ツアー',
           '仲介なしでモロッコから直接手配。定額料金のプライベート送迎、実際の写真で選べる宿泊先、日帰りツアー。オンラインで安全に予約・決済。'],
  'ko' => ['Sabor Voyage · 직접 운영 · 모로코 트랜스퍼, 숙소, 투어',
           '중개인 없이 모로코에서 직접 운영합니다. 고정 요금 프라이빗 트랜스퍼, 실제 사진으로 고르는 숙소, 당일 투어. 안전한 온라인 예약과 결제.'],
][$l];
$e = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$h = preg_replace('/<html lang="fr">/', '<html lang="' . $l . '"' . ($l === 'ar' ? ' dir="rtl" class="rtl"' : '') . '>', $h, 1);
$h = preg_replace('#<title>.*?</title>#s', '<title>' . $e($meta[0]) . '</title>', $h, 1);
$h = preg_replace('#<meta name="description" content="[^"]*">#', '<meta name="description" content="' . $e($meta[1]) . '">', $h, 1);
$h = str_replace('<link rel="canonical" href="https://saborvoyage.com/">', '<link rel="canonical" href="https://saborvoyage.com/' . $l . '/">', $h);
/* liens internes des <a> : /transferts devient /en/transferts */
$h = preg_replace('#(<a\b[^>]*?\shref=")/(?!/|en/|es/|ar/|de/|ru/|zh/|ja/|ko/)#', '$1/' . $l . '/', $h);
/* arabe : écriture de droite à gauche, police arabe et corrections de mise en page */
if ($l === 'ar') {
  $h = str_replace('</head>', '<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap" rel="stylesheet">' . "\n" . '<link rel="stylesheet" href="/rtl.css?v=20261229k">' . "\n</head>", $h);
}
/* allemand, russe, chinois, japonais, coréen : polices du système pour ces écritures et ajustements de mise en page */
if (in_array($l, ['de', 'ru', 'zh', 'ja', 'ko'], true)) {
  $h = str_replace('</head>', '<link rel="stylesheet" href="/lang-x.css?v=20261228a">' . "\n</head>", $h);
}
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
header('Content-Language: ' . $l);
echo $h;
