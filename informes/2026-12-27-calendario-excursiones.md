# Calendario de precios y fechas cerradas para todas las excursiones

- **Fecha:** 2026-12-27
- **Quién:** Mohamed con Claude
- **Entorno:** rama de pruebas (essai) antes de la web real

## Qué se ha hecho
El calendario de precios que ya tenían las atracciones se abre a todas las excursiones. En Admin > Prix & saisons cada excursión aparece en la lista, con su calendario: precio de un día, temporadas y, nuevo, «Fermer ces dates à la réservation» para bloquear fechas. En la web, al elegir la fecha se abre el calendario con el precio por persona de cada día; los días cerrados salen tachados y no se pueden elegir. El precio que se muestra es el mismo que cobra el servidor, que además rechaza un día cerrado.

## Por qué
Petición de Mohamed (tarea D del 27-dic): calendario de excursiones como el de los apartamentos, con filtro por actividad, bloqueo de fechas y precio por día.

## Cambios de contenido (fotos, textos y precios)
Ninguno. Ningún precio se ha tocado: mientras no se guarde un precio de día o una temporada, cada excursión cobra el precio de su ficha. Los precios los gestiona Badr en el admin.

## Cómo se ha comprobado
- Pruebas del servidor (`admin/tests/exc_px_test.php`, `perms_test.php`, `exc_min_test.php`, `exc_soldout_test.php`, `promo_att_test.php`): todas correctas; se añadieron casos de precio por día en excursiones y de día cerrado rechazado.
- Calendario de la web en móvil (390 px) revisado con captura: precios por día, días cerrados tachados.
- Recepción sigue sin ver ni tocar estos calendarios (claves `x-…`), comprobado en `perms_test.php`. Falta la prueba a mano con cada rol (dirección, recepción, chófer) en essai, también en la pestaña Admin de la app.

## Cómo deshacerlo
Revertir el PR. Los datos guardados (precios de día, días cerrados) quedan en el admin sin efecto: los precios de la ficha vuelven a ser los únicos usados en excursiones.

## Pendiente
Prueba por rol en essai antes de fusionar. El test `tests/pay-amounts.test.js` ya fallaba en main en este entorno (no relacionado).
