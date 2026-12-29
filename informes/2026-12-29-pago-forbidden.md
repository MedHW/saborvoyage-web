# Error «Forbidden» al pagar

- **Fecha:** 2026-12-29
- **Quién:** Claude, a petición de Mohamed
- **Entorno:** web real (pendiente de probar con pago real)

## Qué se ha hecho
La página intermedia que envía al cliente a Payzone dejaba de enviar el origen de la web («Referrer-Policy: no-referrer»). Ahora envía solo el dominio (`origin`), sin la dirección completa ni datos de la reserva.

## Por qué
Un cliente vio «Forbidden · #Ref: 30962b» al pagar. Nuestra web responde bien, así que el bloqueo viene probablemente del lado de Payzone, que suele rechazar envíos sin origen. Es la causa más probable, no está confirmada.

## Cambios de contenido (fotos, textos y precios)
Ninguno.

## Cómo se ha comprobado
Sintaxis revisada y la web responde con normalidad. Falta un pago real de prueba tras desplegar.

## Cómo deshacerlo
Volver `origin` a `no-referrer` en `admin/src/pay.php` (función de redirección a Payzone).

## Pendiente
Si sigue saliendo «Forbidden», escribir a Payzone con la referencia 30962b, la hora (10:11, 29-dic) y el dominio admin.saborvoyage.com, para que digan qué regla bloquea (origen, IP o dominio no autorizado).
