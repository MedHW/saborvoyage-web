# Sincronización de un logement nuevo con Airbnb y Booking

- **Fecha:** 2026-12-29
- **Quién:** Mohamed con Claude
- **Entorno:** código (aún no desplegado)

## Qué se ha hecho
Cuando se añadía un apartamento nuevo, la página Calendriers mostraba el enlace «Enviar a Airbnb/Booking» sin su clave secreta hasta recargar la página. Airbnb y Booking recibían un enlace que da error 404 y nunca leían nada. Ahora el servidor entrega la clave en el mismo momento en que se guarda el logement, y si todavía no existe, la pantalla pide guardarlo en lugar de enseñar un enlace roto. Se añade una prueba automática para que no vuelva a pasar.

## Por qué
Mohamed avisó de que los apartamentos nuevos no se sincronizaban con Booking ni Airbnb aunque se pusiera el enlace.

## Cambios de contenido (fotos, textos y precios)
Ninguno.

## Cómo se ha comprobado
Prueba nueva `admin/tests/ical_new_unit_test.php` (clave por apartamento nuevo, iCal exportado, lectura automática incluye el apartamento nuevo) y `acc_lead_test.php`. No probado en la web real.

## Cómo deshacerlo
Revertir el PR. Los enlaces ya existentes no cambian.

## Pendiente
Para los apartamentos ya creados con el fallo: abrir Contenu › Calendriers, recargar la página y volver a copiar el enlace «Envoyer» en Airbnb/Booking (el enlace antiguo sin clave no funciona).
