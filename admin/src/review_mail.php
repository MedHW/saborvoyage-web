<?php
declare(strict_types=1);
/* Correo de reseña tras el servicio. Austero: foto, tres frases, un botón.
   El enlace depende de dónde reservó el cliente: web → Google Maps (config 'review_google' en config.local.php),
   Booking / Airbnb → el enlace de reseña de cada alojamiento. Aquí solo se construye el mensaje y se envía una PRUEBA a mano;
   ningún envío automático está activo. */

const REVIEW_T = [
    'fr' => ['subj' => 'Votre avis compte', 'hello' => 'Bonjour', 'body' => 'Nous espérons avoir été à la hauteur. Un avis de votre part nous aiderait à grandir et à faire honneur à notre devise : Keep travel simple.',
             'btn' => ['google' => 'Laisser un avis sur Google', 'booking' => 'Laisser un avis sur Booking', 'airbnb' => 'Laisser un avis sur Airbnb'], 'bye' => 'Shukran,', 'sign' => 'Sabor Travel Team'],
    'en' => ['subj' => 'Your opinion matters', 'hello' => 'Hello', 'body' => 'We hope we lived up to it. A review from you would help us keep growing and do justice to our motto: Keep travel simple.',
             'btn' => ['google' => 'Leave a review on Google', 'booking' => 'Leave a review on Booking', 'airbnb' => 'Leave a review on Airbnb'], 'bye' => 'Shukran,', 'sign' => 'Sabor Travel Team'],
    'es' => ['subj' => 'Su opinión nos importa', 'hello' => 'Hola', 'body' => 'Esperamos haber estado a la altura. Nos encantaría que nos dejase una reseña para seguir creciendo y hacer justicia a nuestro lema: Keep travel simple.',
             'btn' => ['google' => 'Dejar una reseña en Google', 'booking' => 'Dejar una reseña en Booking', 'airbnb' => 'Dejar una reseña en Airbnb'], 'bye' => 'Shukran,', 'sign' => 'Sabor Travel Team'],
];

/** Enlace de reseña de Google Maps de la empresa ('' si aún no está configurado). */
function review_google_url(): string { $u = trim((string)(cfg()['review_google'] ?? '')); return preg_match('#^https://[^\s<>"\']+$#', $u) ? $u : ''; }

/** [asunto, html, texto] para un cliente. $src: google | booking | airbnb. */
function review_mail_build(string $lang, string $src, string $url, string $prenom = ''): array {
    $T = REVIEW_T[$lang] ?? REVIEW_T['fr']; $src = isset($T['btn'][$src]) ? $src : 'google';
    $img = public_base() . '/img/resena-gato.jpg';
    $hello = $T['hello'] . ($prenom !== '' ? ' ' . $prenom : '') . ',';
    $ff = 'font-family:Arial,Helvetica,sans-serif';
    $html = '<!doctype html><html lang="' . h($lang) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . h($T['subj']) . '</title></head>'
      . '<body style="margin:0;padding:0;background:#EFE8DE;' . $ff . ';color:#1A1512"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#EFE8DE"><tr><td align="center" style="padding:24px 10px">'
      . '<table role="presentation" width="520" cellpadding="0" cellspacing="0" style="max-width:520px;width:100%;background:#FBF8F3;border-radius:4px">'
      . (is_file(dirname(__DIR__, 2) . '/img/resena-gato.jpg') ? '<tr><td><img src="' . h($img) . '" alt="" width="520" style="display:block;width:100%;height:auto;border:0;border-radius:4px 4px 0 0"></td></tr>' : '')
      . '<tr><td style="padding:32px 32px 8px;font-size:16px;line-height:1.65"><p style="margin:0 0 14px">' . h($hello) . '</p><p style="margin:0 0 24px">' . h($T['body']) . '</p>'
      . mail_button($url, $T['btn'][$src]) . '<p style="margin:28px 0 0">' . h($T['bye']) . '<br><b>' . h($T['sign']) . '</b></p></td></tr>'
      . '<tr><td style="padding:18px 32px 26px;color:#8d8579;font-size:12px;letter-spacing:.14em;text-transform:uppercase">Sabor Voyage · Keep travel simple</td></tr></table></td></tr></table></body></html>';
    $text = $hello . "\n\n" . $T['body'] . "\n\n" . $T['btn'][$src] . ' : ' . $url . "\n\n" . $T['bye'] . "\n" . $T['sign'] . "\n";
    return [$T['subj'], $html, $text];
}
