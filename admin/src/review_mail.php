<?php
declare(strict_types=1);
require_once __DIR__ . '/langx.php';
require_once __DIR__ . '/langx.php';
/* Correo de reseña tras el servicio. Austero: foto, tres frases, un botón.
   El enlace depende de dónde reservó el cliente: web → Google Maps (config 'review_google' en config.local.php),
   Booking / Airbnb → el enlace de reseña de cada alojamiento. Aquí solo se construye el mensaje y se envía una PRUEBA a mano;
   ningún envío automático está activo. */

const REVIEW_T = [
    'fr' => ['subj' => 'Votre avis compte', 'hello' => 'Bonjour', 'body' => 'Merci pour votre confiance. Si vous avez 30 secondes, votre avis nous aidera à progresser.',
             'btn' => ['google' => 'Laisser un avis sur Google', 'booking' => 'Laisser un avis sur Booking', 'airbnb' => 'Laisser un avis sur Airbnb'], 'bye' => 'Shukran,', 'sign' => 'The Sabor Voyage Team'],
    'en' => ['subj' => 'Your opinion matters', 'hello' => 'Hello', 'body' => 'Thank you for your trust. If you have 30 seconds, your review will help us improve.',
             'btn' => ['google' => 'Leave a review on Google', 'booking' => 'Leave a review on Booking', 'airbnb' => 'Leave a review on Airbnb'], 'bye' => 'Shukran,', 'sign' => 'The Sabor Voyage Team'],
    'es' => ['subj' => 'Su opinión nos importa', 'hello' => 'Hola', 'body' => 'Gracias por su confianza. Si tiene 30 segundos, su opinión nos ayudará a progresar.',
             'btn' => ['google' => 'Dejar una reseña en Google', 'booking' => 'Dejar una reseña en Booking', 'airbnb' => 'Dejar una reseña en Airbnb'], 'bye' => 'Shukran,', 'sign' => 'The Sabor Voyage Team'],
    'ar' => ['subj' => 'رأيكم يهمنا', 'hello' => 'مرحباً', 'body' => 'شكراً على ثقتكم. إذا كان لديكم 30 ثانية، فإن رأيكم سيساعدنا على التقدّم.',
             'btn' => ['google' => 'اترك تقييماً على Google', 'booking' => 'اترك تقييماً على Booking', 'airbnb' => 'اترك تقييماً على Airbnb'], 'bye' => 'شكراً،', 'sign' => 'The Sabor Voyage Team'],
];

/** Enlace de reseña de Google Maps: el del admin (E-mails) y, si falta, el de config.local.php ('review_google'). '' si ninguno es válido. */
function review_url_ok(string $u): bool { return strlen($u) <= 500 && preg_match('#^https://[^\s<>"\']+$#', $u) === 1; }
function review_google_url(): string {
    foreach ([(string)(bureau_get('review')['google'] ?? ''), (string)(cfg()['review_google'] ?? '')] as $u) { $u = trim($u); if (review_url_ok($u)) return $u; }
    return '';
}

/** [asunto, html, texto] para un cliente. $src: google | booking | airbnb. */
function review_mail_build(string $lang, string $src, string $url, string $prenom = '', ?string $label = null): array {
    $T = REVIEW_T[$lang] ?? langx('review')[$lang] ?? REVIEW_T['fr']; $src = isset($T['btn'][$src]) || $label !== null ? $src : 'google';
    if ($label !== null) $T['btn'][$src] = $label;   // correo de opinión en la web propia (cv.php): el botón lleva a la página de Sabor Voyage
    $img = public_base() . '/img/resena-gato.jpg';
    $hello = $T['hello'] . ($prenom !== '' ? ' ' . $prenom : '') . ($lang === 'ar' ? '،' : ',');
    $ff = 'font-family:Arial,Helvetica,sans-serif';
    $dir = $lang === 'ar' ? 'rtl' : 'ltr'; $al = $lang === 'ar' ? 'right' : 'left';
    $sky = '#ecbb7e'; $ink = '#3a1d10';
    $hasImg = is_file(dirname(__DIR__, 2) . '/img/resena-gato.jpg');
    $html = '<!doctype html><html lang="' . h($lang) . '" dir="' . $dir . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light only"><title>' . h($T['subj']) . '</title></head>'
      . '<body style="margin:0;padding:0;background:#EFE8DE;' . $ff . ';color:' . $ink . '"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#EFE8DE"><tr><td align="center" style="padding:24px 10px">'
      . '<table role="presentation" width="520" cellpadding="0" cellspacing="0" bgcolor="' . $sky . '" style="max-width:520px;width:100%;background:' . $sky . ';border-radius:4px">'
      . '<tr><td bgcolor="' . $sky . '" style="background:' . $sky . ';padding:30px 34px 6px;text-align:' . $al . ';font-size:17px;line-height:1.65;border-radius:4px 4px 0 0"><p style="margin:0 0 26px;color:#8a4a2a;font-size:11px;letter-spacing:.16em;text-transform:uppercase">Sabor Voyage · Keep travel simple</p><p style="margin:0 0 14px;font-weight:bold">' . h($hello) . '</p><p style="margin:0 0 24px">' . h($T['body']) . '</p>'
      . mail_button($url, $T['btn'][$src]) . '<p style="margin:26px 0 0">' . h($T['bye']) . '<br><b>' . h($T['sign']) . '</b></p></td></tr>'
      . ($hasImg ? '<tr><td bgcolor="' . $sky . '" style="background:' . $sky . ';line-height:0;font-size:0;border-radius:0 0 4px 4px"><img src="' . h($img) . '" alt="" width="520" style="display:block;width:100%;height:auto;border:0;border-radius:0 0 4px 4px"></td></tr>' : '')
      . '</table></td></tr></table></body></html>';
    $text = $hello . "\n\n" . $T['body'] . "\n\n" . $T['btn'][$src] . ' : ' . $url . "\n\n" . $T['bye'] . "\n" . $T['sign'] . "\n";
    return [$T['subj'], $html, $text];
}

/** Correo de reseña de una reserva de la web: el idioma sale de la reserva (bookings.lang, guardado al reservar), nunca de un parámetro manual.
    Reserva sin idioma válido → FR. Reservas de la web → Google Maps ('' si falta el enlace: no se envía). */
function review_mail_for_booking(array $b): ?array {
    $lang = strtolower(trim((string)($b['lang'] ?? '')));
    if (!isset(REVIEW_T[$lang]) && !isset(langx('review')[$lang])) $lang = 'fr';
    $url = review_google_url();
    if ($url === '') return null;
    $name = trim((string)($b['customer_name'] ?? ''));
    return review_mail_build($lang, 'google', $url, (string)(preg_split('/\s+/u', $name)[0] ?? ''));
}
