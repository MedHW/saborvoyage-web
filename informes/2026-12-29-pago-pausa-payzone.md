# Aviso de pago en pausa mientras Payzone no responde

- **Fecha:** 2026-12-29
- **Quién:** Claude, a petición de Mohamed
- **Entorno:** web real (pendiente de que Mohamed autorice publicarlo)

## Qué se ha hecho
Si el pago con Payzone está en pausa, el cliente ya no llega a la página de error de Payzone. Ve un aviso breve, en el idioma de su reserva, con un botón de WhatsApp de la empresa. La reserva queda guardada como pendiente y nada se marca como pagado.

## Por qué
Payzone muestra «Forbidden» a todos los clientes (referencias 30962b y d4368a). Mientras lo resuelven, el cliente debe poder contactarnos.

## Cambios de contenido (fotos, textos y precios)
Ninguno. El número de WhatsApp es el que ya está en Admin > Réglages.

## Cómo se ha comprobado
Sintaxis revisada. Las pruebas automáticas de pago desactivan la pausa para seguir probando el flujo normal.

## Cómo deshacerlo
Para reactivar el pago: en `admin/src/pay.php` cambiar `PAY_PAUSED` a `false` (o poner `'paused' => false` dentro de `payments` en `config.local.php`).

## Pendiente
Que Payzone resuelva el error; después, reactivar el pago y probar con una tarjeta real.
